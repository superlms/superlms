<?php

namespace App\Support\Import;

use App\Services\Gemini\GeminiClient;
use App\Services\Gemini\GeminiException;

/**
 * A school's list as a PDF or a photo, read by the panels' AI (Gemini) one
 * page or one photo at a time, into the same columns and rows an Excel file
 * gives (SheetReader). Nothing is corrected, guessed or filled in: what
 * cannot be read clearly is written "[?]", and the check screen
 * (ImportChecker) asks for it to be typed.
 */
class DocumentReader
{
    /** Words that stand where a part could not be read. */
    public const UNCLEAR = '[?]';

    public const MAX_PAGES = 60;

    public const MAX_PHOTOS = 20;

    /** Longest any one model may take over a page. */
    private const ATTEMPT_SECONDS = 55;

    /** @var array<string, string> what a file is, by what it starts with */
    public const TYPES = [
        'application/pdf' => 'PDF',
        'image/jpeg'      => 'photo',
        'image/png'       => 'photo',
        'image/webp'      => 'photo',
        'image/heic'      => 'photo',
        'image/heif'      => 'photo',
    ];

    /** The file's type when it is a PDF or a photo, by its first bytes (not its name). */
    public static function typeOf(string $bytes): ?string
    {
        $head = substr($bytes, 0, 1024);

        return match (true) {
            str_contains($head, '%PDF-')                                          => 'application/pdf',
            str_starts_with($head, "\xFF\xD8\xFF")                                  => 'image/jpeg',
            str_starts_with($head, "\x89PNG\r\n\x1a\n")                             => 'image/png',
            str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP'        => 'image/webp',
            in_array(substr($head, 4, 8), ['ftypheic', 'ftypheix', 'ftyphevc', 'ftyphevx'], true) => 'image/heic',
            in_array(substr($head, 4, 8), ['ftypmif1', 'ftypmsf1', 'ftypheif'], true)              => 'image/heif',
            default                                                                 => null,
        };
    }

    /**
     * A PDF's pages, counted from the file itself where it says so plainly;
     * null when it keeps them packed (the AI then says how many).
     */
    public static function pdfPages(string $bytes): ?int
    {
        $n = preg_match_all('#/Type\s*/Page(?![a-zA-Z])#', $bytes);

        return $n > 0 ? $n : null;
    }

    public static function configured(): bool
    {
        return (bool) config('gemini.enabled', true) && app(GeminiClient::class)->configured();
    }

    /**
     * One page of a PDF ($page) or one photo ($page null): its headings and
     * rows, as written. $columns: the list's headings found so far, so a later
     * page gives its cells in the same order.
     *
     * @param  list<string>  $columns
     * @return array{is_list: bool, pages: ?int, headings: list<string>, rows: list<list<string>>}
     *
     * @throws ImportException when the page could not be read
     * @throws GeminiException when the AI is busy or could not be reached
     */
    public static function read(string $bytes, string $type, string $kind, ?int $page, array $columns = []): array
    {
        $client = app(GeminiClient::class)->preferring(
            explode(',', (string) config('gemini.import_models', '')),
            self::ATTEMPT_SECONDS,
        );

        $response = $client->generateContent([
            'systemInstruction' => ['parts' => [['text' => self::instruction($kind)]]],
            'contents'          => [[
                'role'  => 'user',
                'parts' => [
                    ['inline_data' => ['mime_type' => $type, 'data' => base64_encode($bytes)]],
                    ['text' => self::ask($page, $columns)],
                ],
            ]],
            'generationConfig'  => [
                'temperature'      => 0,
                'maxOutputTokens'  => 32768,
                'responseMimeType' => 'application/json',
                'responseSchema'   => [
                    'type'       => 'OBJECT',
                    'properties' => [
                        'is_list'  => ['type' => 'BOOLEAN'],
                        'pages'    => ['type' => 'INTEGER'],
                        'headings' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                        'rows'     => ['type' => 'ARRAY', 'items' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']]],
                    ],
                    'required'         => ['is_list', 'headings', 'rows'],
                    'propertyOrdering' => ['is_list', 'pages', 'headings', 'rows'],
                ],
            ],
        ], microtime(true) + 80);

        return self::answer($response, $page);
    }

    /** The AI's answer, made into headings and rows; repeated heading lines and empty lines dropped. */
    public static function answer(array $response, ?int $page = null): array
    {
        $where = $page ? "Page {$page}" : 'This photo';

        if ($blocked = data_get($response, 'promptFeedback.blockReason')) {
            throw new ImportException("{$where} could not be read ({$blocked}).");
        }
        $candidate = (array) data_get($response, 'candidates.0', []);
        if (($candidate['finishReason'] ?? '') === 'MAX_TOKENS') {
            throw new ImportException("{$where} has too much on it to read at once. Please split it into smaller pages or photos.");
        }

        $text = collect((array) data_get($candidate, 'content.parts', []))
            ->filter(fn ($p) => empty($p['thought']))->pluck('text')->implode('');
        $text = trim(preg_replace('/^```(?:json)?\s*|\s*```$/', '', trim($text)));
        $json = json_decode($text, true);
        if (!is_array($json)) {
            throw new ImportException("{$where} could not be read. Please try again.");
        }

        $headings = array_values(array_map(fn ($h) => self::cell($h), (array) ($json['headings'] ?? [])));
        $width    = count($headings);
        $plain    = array_map(fn ($h) => ImportFields::plain($h), $headings);

        $rows = [];
        foreach ((array) ($json['rows'] ?? []) as $row) {
            $cells = array_map(fn ($c) => self::cell($c), array_values((array) $row));
            $cells = array_slice(array_pad($cells, max($width, count($cells)), ''), 0, max($width, 1) + 5);
            $again = $width > 0 && array_map(fn ($c) => ImportFields::plain($c), array_slice($cells, 0, $width)) === $plain;
            if ($again || implode('', $cells) === '') {
                continue;
            }
            $rows[] = $cells;
        }

        $pages = isset($json['pages']) && is_numeric($json['pages']) ? max(1, (int) $json['pages']) : null;

        return [
            'is_list'  => (bool) ($json['is_list'] ?? $rows !== []) && $rows !== [],
            'pages'    => $pages,
            'headings' => $headings,
            'rows'     => $rows,
        ];
    }

    private static function cell(mixed $value): string
    {
        $value = is_scalar($value) ? (string) $value : '';

        return mb_substr(trim(preg_replace('/\s+/u', ' ', $value)), 0, 1000);
    }

    private static function instruction(string $kind): string
    {
        $who    = $kind === ImportFields::TEACHERS ? 'teachers' : 'students';
        $labels = implode(', ', array_map(fn ($f) => $f['label'], ImportFields::for($kind)));
        $unclear = self::UNCLEAR;

        return <<<TXT
        You copy a school's list of {$who} from a scanned or photographed page, or a PDF, into rows and columns.

        Copy, never change:
        - Copy every cell exactly as it is written: the same spelling, the same digits, the same dates in the same form, Hindi in Hindi script. Do not correct, translate, complete, format or guess anything.
        - Where a letter, a digit or a word cannot be read with certainty, write {$unclear} in its place (for example "98765{$unclear}210" or "Ra{$unclear}esh"). Never put a likely letter or digit there instead.
        - An empty cell stays empty.
        - One row for each person, in the order they are on the page. Leave out titles, totals, signatures, stamps and notes that are not a person's row.
        - If the page repeats the column headings, do not give them as a row.
        - If each page is a form for one person instead of a list, give one row for the form, and the form's labels as the headings.

        Headings:
        - Copy the list's own column headings as written.
        - If the list has no headings, name each column in English by what it holds, using these names where they fit: {$labels}.

        Say is_list false, with no rows, when the page holds no list or form of people.
        TXT;
    }

    private static function ask(?int $page, array $columns): string
    {
        $text = $page
            ? "Read only page {$page} of this document. Also say in \"pages\" how many pages the document has."
            : 'Read this photo.';

        if ($columns) {
            $text .= ' The list\'s columns, from its first page, are: ' . json_encode(array_values($columns), JSON_UNESCAPED_UNICODE)
                . '. Give these same headings in this same order, and each row\'s cells in that order;'
                . ' if this page has a column that is not among them, add its heading at the end.';
        }

        return $text;
    }
}
