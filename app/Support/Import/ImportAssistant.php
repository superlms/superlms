<?php

namespace App\Support\Import;

use App\Models\Organization;
use App\Services\Gemini\GeminiClient;
use App\Services\Gemini\GeminiException;

/**
 * Super Admin → Schools → a school → Other → Import → Super LMS AI: what the
 * Super Admin writes ("Classes Nursery to 12, each with sections A and B";
 * "add the student Aarav Sharma, father Rakesh, Class 6 A, born 15/08/2014…")
 * made by the panels' AI (Gemini) into lists of classes, students and
 * teachers — the same lists a file gives.
 *
 * It only prepares. Nothing is added here: each list goes to its own check
 * screen (Classes, Students, Teachers), where it is corrected and added only
 * on Import and a yes. It never deletes or changes anything, and has nothing
 * to do with fees, payments, salaries, passwords, logins or permissions.
 */
class ImportAssistant
{
    public const MAX_ASK = 4000;

    /** The most of each list one answer may carry. */
    public const MAX_CLASSES = ClassCreator::MAX_ROWS;
    public const MAX_PEOPLE  = 300;

    public static function configured(): bool
    {
        return DocumentReader::configured();
    }

    /**
     * @return array{reply: string, classes: list<array{name: string, sections: string}>, students: list<list<string>>, teachers: list<list<string>>}
     *
     * @throws ImportException when the answer cannot be used
     * @throws GeminiException when the AI is busy or could not be reached
     */
    public static function plan(Organization $org, string $ask): array
    {
        $classes = (new ClassMatcher((int) $org->id))->classes()
            ->map(fn ($c) => $c['name'] . ($c['sections'] ? ' (' . implode(', ', array_column($c['sections'], 'name')) . ')' : ''))
            ->values()->all();

        $response = app(GeminiClient::class)->generateContent([
            'systemInstruction' => ['parts' => [['text' => self::instruction($org, $classes)]]],
            'contents'          => [[
                'role'  => 'user',
                'parts' => [['text' => mb_substr(trim($ask), 0, self::MAX_ASK)]],
            ]],
            'generationConfig'  => [
                'temperature'      => 0,
                'maxOutputTokens'  => 16384,
                'responseMimeType' => 'application/json',
                'responseSchema'   => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'reply'    => ['type' => 'STRING'],
                        'classes'  => ['type' => 'ARRAY', 'items' => [
                            'type'       => 'OBJECT',
                            'properties' => [
                                'name'     => ['type' => 'STRING'],
                                'sections' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                            ],
                            'required'   => ['name'],
                        ]],
                        'students' => ['type' => 'ARRAY', 'items' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']]],
                        'teachers' => ['type' => 'ARRAY', 'items' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']]],
                    ],
                    'required'         => ['reply', 'classes', 'students', 'teachers'],
                    'propertyOrdering' => ['reply', 'classes', 'students', 'teachers'],
                ],
            ],
        ], microtime(true) + 45);

        return self::answer($response);
    }

    /** The headings of a student or teacher row, in the order the AI gives the cells. @return list<string> */
    public static function headings(string $kind): array
    {
        return array_values(array_map(fn ($f) => $f['label'], ImportFields::for($kind)));
    }

    /** The AI's answer, taken carefully: only what fits, each list cut to its most. */
    public static function answer(array $response): array
    {
        if (data_get($response, 'promptFeedback.blockReason')) {
            throw new ImportException('Super LMS AI could not take this. Please write it again in other words.');
        }
        $candidate = (array) data_get($response, 'candidates.0', []);
        if (($candidate['finishReason'] ?? '') === 'MAX_TOKENS') {
            throw new ImportException('That is too much at once. Please ask for fewer at a time, or upload the list as a file.');
        }

        $text = collect((array) data_get($candidate, 'content.parts', []))
            ->filter(fn ($p) => empty($p['thought']))->pluck('text')->implode('');
        $text = trim((string) preg_replace('/^```(?:json)?\s*|\s*```$/', '', trim($text)));
        $json = json_decode($text, true);
        if (!is_array($json)) {
            throw new ImportException('Super LMS AI did not answer clearly. Please try again.');
        }

        $list = fn (string $key) => is_array($json[$key] ?? null) ? array_values($json[$key]) : [];

        $classes = [];
        foreach (array_slice($list('classes'), 0, self::MAX_CLASSES) as $c) {
            $name = ClassCreator::name(is_array($c) ? ($c['name'] ?? '') : '');
            if ($name === '') {
                continue;
            }
            $sections  = array_map(fn ($s) => ClassCreator::name($s), array_filter((array) ($c['sections'] ?? []), 'is_scalar'));
            $classes[] = ['name' => mb_substr($name, 0, 120), 'sections' => implode(', ', array_filter($sections, fn ($s) => $s !== ''))];
        }

        return [
            'reply'    => mb_substr(trim((string) (is_scalar($json['reply'] ?? null) ? $json['reply'] : '')), 0, 1000),
            'classes'  => $classes,
            'students' => self::people($list('students'), ImportFields::STUDENTS),
            'teachers' => self::people($list('teachers'), ImportFields::TEACHERS),
        ];
    }

    /** @return list<list<string>> each row as long as the headings; empty rows dropped */
    private static function people(array $rows, string $kind): array
    {
        $width = count(self::headings($kind));
        $out   = [];
        foreach (array_slice($rows, 0, self::MAX_PEOPLE) as $row) {
            if (!is_array($row)) {
                continue;   // a row is a list of cells, never one text
            }
            $cells = array_map(
                fn ($c) => is_scalar($c) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $c)), 0, 1000) : '',
                array_slice(array_values($row), 0, $width),
            );
            $cells = array_pad($cells, $width, '');
            if (implode('', $cells) !== '') {
                $out[] = $cells;
            }
        }

        return $out;
    }

    private static function instruction(Organization $org, array $classes): string
    {
        $school   = $org->name;
        $has      = $classes ? implode('; ', $classes) : 'none yet';
        $students = json_encode(self::headings(ImportFields::STUDENTS), JSON_UNESCAPED_UNICODE);
        $teachers = json_encode(self::headings(ImportFields::TEACHERS), JSON_UNESCAPED_UNICODE);

        return <<<TXT
        You help the Super Admin of SuperLMS, a school management system, add data to one school: "{$school}".
        You only PREPARE lists of things to add. A person checks every list on screen and adds it themselves.

        What you can prepare:
        - classes: each class with its sections.
        - students: one row per student, its cells in exactly this order: {$students}
        - teachers: one row per teacher, its cells in exactly this order: {$teachers}

        The school's classes now (with their sections): {$has}

        Rules:
        - Use only what the message says. Never make up a person, a name, a number, an email or a date. A detail the message does not give is an empty cell.
        - Copy names, numbers and emails exactly as written; Hindi stays in Hindi script. Write a date as DD/MM/YYYY, and a gender as Male, Female or Other.
        - Ranges mean every class in them: "1 to 5" is Class 1, Class 2, Class 3, Class 4, Class 5. "Nursery to 12" includes Nursery, LKG and UKG before Class 1.
        - Name classes the way this school already names its classes. If it has none, write "Class 1" … "Class 12", and "Nursery", "LKG", "UKG".
        - Sections are what the message says ("A and B" → ["A", "B"]). Give no sections when the message names none.
        - For a student, the Class cell is the class as the message names it, and the Section cell its section.
        - Leave a list empty when the message asks for nothing of that kind.
        - You never delete, rename, move or change anything, and have nothing to do with fees, payments, salaries, passwords, logins, permissions or messages.
          If the message asks for any of that, or for anything that is not adding classes, sections, students or teachers, prepare nothing and say so.

        "reply": one or two short sentences, in the language and script the message is written in, saying what you prepared (how many classes, students, teachers) or why you could not, and that it is checked on the next screen before anything is added.
        TXT;
    }
}
