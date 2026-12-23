<?php

namespace App\Support\Import;

use App\Models\Organization;
use App\Models\Student\Section;
use App\Models\Student\Standard;
use App\Support\StandardOrder;
use App\Support\StudentNumbers;
use Illuminate\Support\Facades\DB;

/**
 * Super Admin → Schools → a school → Other → Import → Classes: the school's
 * classes and their sections — from an Excel or CSV list, typed in, or
 * prepared by Super LMS AI — checked on screen and only then added, each the
 * way the admin's Add Class and Add Section add one (the next class code and
 * order, the school's board).
 *
 * Nothing is renamed, moved or deleted: a class the school has already only
 * gets the sections it does not have yet.
 */
class ClassCreator
{
    public const MAX_ROWS = 200;

    public const MAX_SECTIONS = 26;

    public function __construct(private readonly int $orgId)
    {
    }

    /** A class's name as typed: one line, single spaces. */
    public static function name(mixed $value): string
    {
        $value = is_scalar($value) ? (string) $value : '';

        return trim((string) preg_replace('/[\s\p{Z}]+/u', ' ', $value));
    }

    /**
     * The sections a cell names: "A, B, C", "A/B", "A B C", "A-D" or "A to D"
     * (letters in a run), "Section A and B". Each once, in the order written.
     *
     * @return list<string>
     */
    public static function sections(mixed $text): array
    {
        $text = self::name($text);
        if ($text === '') {
            return [];
        }

        // A run of letters: "A-D", "A to D", "A – D".
        if (preg_match('/^(?:sections?\s+)?([a-z])\s*(?:-|–|to)\s*([a-z])$/iu', $text, $m)) {
            [$from, $to] = [ord(strtoupper($m[1])), ord(strtoupper($m[2]))];
            if ($from < $to && $to - $from < self::MAX_SECTIONS) {
                return array_map('chr', range($from, $to));
            }
        }

        $text  = preg_replace('/\b(?:sections?|secs?)\b\.?/iu', ' ', $text);
        $parts = preg_split('/\s*(?:,|;|\/|\||&|\band\b|\+)\s*/iu', (string) $text) ?: [];

        // "A B C": single letters (or numbers) with only spaces between them.
        if (count($parts) === 1 && preg_match('/^(?:[\p{L}\d]{1,2}\s+)+[\p{L}\d]{1,2}$/u', trim($parts[0]))) {
            $parts = preg_split('/\s+/', trim($parts[0])) ?: [];
        }

        $out  = [];
        $seen = [];
        foreach ($parts as $part) {
            $part = self::name($part);
            $key  = mb_strtolower($part);
            if ($part !== '' && !isset($seen[$key])) {
                $seen[$key] = true;
                $out[]      = $part;
            }
        }

        return $out;
    }

    /**
     * The classes of a school's file: a "Class" column (and a "Section" one)
     * found by its heading, else the first two columns. A class on several
     * lines — one for each section — is one class with them all.
     *
     * @return list<array{name: string, sections: string}>
     *
     * @throws ImportException
     */
    public static function fromFile(string $path): array
    {
        $classes = [];   // classKey => [name, sections]

        foreach (SheetReader::sheets($path) as $sheet) {
            $grid = $sheet['grid'];
            [$at, $classCol, $sectionCol] = self::headings($grid);

            foreach ($grid as $rowNo => $cells) {
                if ($at !== null && $rowNo <= $at) {
                    continue;
                }
                $name = self::name($cells[$classCol] ?? '');
                if ($name === '' || ClassMatcher::classKey($name) === '') {
                    continue;
                }
                $key = ClassMatcher::classKey($name);
                $classes[$key] ??= ['name' => $name, 'sections' => []];
                foreach ($sectionCol !== null ? self::sections($cells[$sectionCol] ?? '') : [] as $s) {
                    if (!in_array(mb_strtolower($s), array_map('mb_strtolower', $classes[$key]['sections']), true)) {
                        $classes[$key]['sections'][] = $s;
                    }
                }
                if (count($classes) > self::MAX_ROWS) {
                    throw new ImportException('This file has more than ' . self::MAX_ROWS . ' classes. Please split it into smaller files.');
                }
            }
        }

        if ($classes === []) {
            throw new ImportException('No classes were found. The file needs a Class column, and a Section column if the classes have sections.');
        }

        return array_values(array_map(fn ($c) => ['name' => $c['name'], 'sections' => implode(', ', $c['sections'])], $classes));
    }

    /**
     * The headings line and the Class and Section columns: [line, class column, section column].
     *
     * @return array{0: ?int, 1: int, 2: ?int}
     */
    private static function headings(array $grid): array
    {
        $tried = 0;
        foreach ($grid as $rowNo => $cells) {
            if (++$tried > 20) {
                break;
            }
            // A heading is the word alone ("Class", "Class Name"), never a class ("Class 6").
            $class = $section = null;
            foreach ($cells as $i => $cell) {
                $plain = ImportFields::plain($cell);
                if ($section === null && preg_match('/^(?:sections?|sec|division|div|सेक्शन|वर्ग)(?:\s+\D*)?$/u', $plain)) {
                    $section = $i;
                } elseif ($class === null && preg_match('/^(?:class|classes|class name|name of class|standard|std|grade|कक्षा|क्लास)$/u', $plain)) {
                    $class = $i;
                }
            }
            if ($class !== null) {
                return [$rowNo, $class, $section];
            }
        }

        // No headings: the class first, its sections beside it.
        return [null, 0, 1];
    }

    /**
     * Each row as it would be added:
     *   new      a class the school does not have — added with its sections
     *   more     a class the school has — only its new sections are added
     *   there    a class the school has with all these sections — nothing to add
     *   error    what to correct first
     *   skipped  left out by hand
     *
     * @param  list<array{name?: mixed, sections?: mixed, skip?: mixed}>  $rows
     * @return list<array{status: string, name: string, class_id: ?int, add: list<string>, note: ?string}>
     */
    public function check(array $rows): array
    {
        $classes = (new ClassMatcher($this->orgId))->classes();
        $seen    = [];
        $out     = [];

        foreach (array_values($rows) as $i => $row) {
            $name     = self::name($row['name'] ?? '');
            $sections = self::sections($row['sections'] ?? '');
            $result   = ['status' => 'error', 'name' => $name, 'class_id' => null, 'add' => [], 'note' => null];

            if (!empty($row['skip'])) {
                $out[] = ['status' => 'skipped', 'note' => 'Left out'] + $result;
                continue;
            }

            $key = ClassMatcher::classKey($name);
            $out[] = match (true) {
                $name === '' || $key === ''                 => ['note' => 'Write the class name.'] + $result,
                mb_strlen($name) > 100                      => ['note' => 'The class name is too long (100 letters at most).'] + $result,
                isset($seen[$key])                          => ['note' => 'Already in the list above (row ' . ($seen[$key] + 1) . ').'] + $result,
                count($sections) > self::MAX_SECTIONS       => ['note' => 'At most ' . self::MAX_SECTIONS . ' sections in a class.'] + $result,
                collect($sections)->contains(fn ($s) => mb_strlen($s) > 50) => ['note' => 'A section name is too long (50 letters at most).'] + $result,
                default                                     => $this->place($classes, $name, $key, $sections) + $result,
            };
            $seen[$key] ??= $i;
        }

        return $out;
    }

    /** A class's row against the school's classes. */
    private function place($classes, string $name, string $key, array $sections): array
    {
        $exact = $classes->first(fn ($c) => mb_strtolower($c['name']) === mb_strtolower($name));
        $same  = $classes->where('key', $key);

        if (!$exact && $same->count() > 1) {
            return ['note' => 'The school has more than one class that reads as this (' . $same->pluck('name')->join(', ') . '). Write it as the school names it.'];
        }

        $class = $exact ?? $same->first();
        if (!$class) {
            return [
                'status' => 'new',
                'add'    => $sections,
                'note'   => $sections ? null : 'No section: students need one. Write its sections here, or add them later on the school\'s Class page.',
            ];
        }

        $has = array_column($class['sections'], 'key');
        $add = [];
        foreach ($sections as $s) {
            $k = ClassMatcher::sectionKey($s, $class['name']);
            if (!in_array($k, $has, true)) {
                $has[] = $k;
                $add[] = $s;
            }
        }

        return [
            'status'   => $add ? 'more' : 'there',
            'class_id' => (int) $class['id'],
            'name'     => $class['name'],
            'add'      => $add,
            'note'     => $add
                ? 'The school has ' . $class['name'] . '. Adds ' . (count($add) === 1 ? 'section ' : 'sections ') . implode(', ', $add) . '.'
                : 'The school has ' . $class['name'] . ($sections ? ' with ' . (count($sections) === 1 ? 'this section' : 'these sections') : '') . '.',
        ];
    }

    /** How many classes and sections the rows would add. @return array{classes: int, sections: int} */
    public static function counts(array $checked): array
    {
        $rows = collect($checked)->whereIn('status', ['new', 'more']);

        return [
            'classes'  => $rows->where('status', 'new')->count(),
            'sections' => $rows->sum(fn ($r) => count($r['add'])),
        ];
    }

    /**
     * Adds what the rows hold that the school does not have — checked again
     * here, all at once or not at all.
     *
     * @return array{classes: int, sections: int}
     */
    public function add(array $rows): array
    {
        $checked = $this->check($rows);
        $board   = (string) (Organization::whereKey($this->orgId)->value('education_board') ?? '');
        $added   = ['classes' => 0, 'sections' => 0];

        DB::transaction(function () use ($checked, $board, &$added) {
            foreach ($checked as $row) {
                if ($row['status'] === 'new') {
                    $class = Standard::create([
                        'name'            => $row['name'],
                        // As the admin's Add Class: the next code ("07") and the next order.
                        'code'            => StudentNumbers::nextStandardCode($this->orgId),
                        'board'           => $board,
                        'order'           => StandardOrder::next($this->orgId),
                        'is_active'       => true,
                        'organization_id' => $this->orgId,
                    ]);
                    $added['classes']++;
                    $classId = (int) $class->id;
                } elseif ($row['status'] === 'more') {
                    $classId = (int) $row['class_id'];
                } else {
                    continue;
                }

                foreach ($row['add'] as $section) {
                    // A name once per class, as the Add Section form keeps it.
                    if (Section::where('standard_id', $classId)->where('name', $section)->exists()) {
                        continue;
                    }
                    Section::create([
                        'name'            => $section,
                        'standard_id'     => $classId,
                        'is_active'       => true,
                        'organization_id' => $this->orgId,
                    ]);
                    $added['sections']++;
                }
            }
        });

        return $added;
    }
}
