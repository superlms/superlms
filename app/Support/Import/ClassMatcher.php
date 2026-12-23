<?php

namespace App\Support\Import;

use App\Models\Student\Section;
use App\Models\Student\Standard;
use Illuminate\Support\Collection;

/**
 * A class and section as a school's file writes them — "VI-B", "6th", "Class
 * 6 / B", "KG 1" — found among the classes the school has. What is not surely
 * one of them is left for a person to pick; nothing is guessed.
 */
class ClassMatcher
{
    private const ROMAN = ['i' => 1, 'ii' => 2, 'iii' => 3, 'iv' => 4, 'v' => 5, 'vi' => 6, 'vii' => 7, 'viii' => 8, 'ix' => 9, 'x' => 10, 'xi' => 11, 'xii' => 12];

    private const WORDS = [
        'first' => 1, 'second' => 2, 'third' => 3, 'fourth' => 4, 'fifth' => 5, 'sixth' => 6, 'seventh' => 7, 'eighth' => 8, 'ninth' => 9, 'tenth' => 10, 'eleventh' => 11, 'twelfth' => 12,
        'one' => 1, 'two' => 2, 'three' => 3, 'four' => 4, 'five' => 5, 'six' => 6, 'seven' => 7, 'eight' => 8, 'nine' => 9, 'ten' => 10, 'eleven' => 11, 'twelve' => 12,
    ];

    /** The same class under its other names. */
    private const SAME = [
        'lkg' => 'lkg', 'l k g' => 'lkg', 'lower kg' => 'lkg', 'lower kindergarten' => 'lkg', 'junior kg' => 'lkg', 'jr kg' => 'lkg', 'kg 1' => 'lkg',
        'ukg' => 'ukg', 'u k g' => 'ukg', 'upper kg' => 'ukg', 'upper kindergarten' => 'ukg', 'senior kg' => 'ukg', 'sr kg' => 'ukg', 'kg 2' => 'ukg',
        'nursery' => 'nursery', 'nur' => 'nursery', 'nurs' => 'nursery', 'nry' => 'nursery', 'nursary' => 'nursery', 'नर्सरी' => 'nursery',
        'pg' => 'play group', 'play group' => 'play group', 'playgroup' => 'play group', 'play' => 'play group', 'play school' => 'play group',
        'pre primary' => 'pre primary', 'pp' => 'pre primary', 'एलकेजी' => 'lkg', 'यूकेजी' => 'ukg',
    ];

    /** @var Collection<int, array{id: int, name: string, key: string, sections: list<array{id: int, name: string, key: string}>}> */
    private Collection $classes;

    public function __construct(int $orgId)
    {
        $standards = Standard::where('organization_id', $orgId)->orderBy('order')->orderBy('id')->get(['id', 'name']);
        $sections  = Section::whereIn('standard_id', $standards->pluck('id'))->orderBy('id')->get(['id', 'name', 'standard_id'])->groupBy('standard_id');

        $this->classes = $standards->map(fn ($s) => [
            'id'       => (int) $s->id,
            'name'     => (string) $s->name,
            'key'      => self::classKey((string) $s->name),
            'sections' => ($sections[$s->id] ?? collect())->map(fn ($x) => [
                'id' => (int) $x->id, 'name' => (string) $x->name, 'key' => self::sectionKey((string) $x->name, (string) $s->name),
            ])->values()->all(),
        ])->keyBy('id');
    }

    /** @return Collection the school's classes, each with its sections, for the pickers */
    public function classes(): Collection
    {
        return $this->classes;
    }

    /** Whether this section is that class's own. */
    public function owns(?int $standardId, ?int $sectionId): bool
    {
        return $standardId && $sectionId
            && in_array($sectionId, array_column($this->classes[$standardId]['sections'] ?? [], 'id'), true);
    }

    /** A class's only section, when it has just one. */
    public function soleSection(?int $standardId): ?int
    {
        $sections = $this->classes[$standardId]['sections'] ?? [];

        return count($sections) === 1 ? $sections[0]['id'] : null;
    }

    /** The class and section a line's own words mean, as one text: how lines are put in groups. */
    public static function groupKey(string $class, string $section): string
    {
        return mb_substr(mb_strtolower(trim($class)), 0, 70) . '|' . mb_substr(mb_strtolower(trim($section)), 0, 70);
    }

    /**
     * @return array{standard: ?int, section: ?int} null for what the words do not settle
     */
    public function match(string $class, string $section): array
    {
        $standard = $this->findClass(self::classKey($class));

        // "6-A", "VI B", "6A": the section behind the class. After a letter it
        // needs a space or a dash, or "VII" would read as section I of Class 6.
        if (!$standard && preg_match('/^(?:(.*\S)[\s\-_\/.()]+|(.*\d))([a-z])\)?$/iu', trim($class), $m)) {
            $standard = $this->findClass(self::classKey($m[1] !== '' ? $m[1] : $m[2]));
            $section  = trim($section) !== '' ? $section : $m[3];
        }

        if (!$standard) {
            return ['standard' => null, 'section' => null];
        }

        return ['standard' => $standard, 'section' => $this->sectionIn($standard, $section)];
    }

    /**
     * Where a line goes: what was picked for it — the first of these that is
     * still a class of the school — else what its own words mean.
     *
     * @param  list<array{standard_id?: ?int, section_id?: ?int}>  $picks
     * @return array{standard: ?int, section: ?int}
     */
    public function place(string $class, string $section, array $picks): array
    {
        foreach ($picks as $pick) {
            $standard = (int) ($pick['standard_id'] ?? 0);
            if ($standard && $this->classes->has($standard)) {
                $picked = (int) ($pick['section_id'] ?? 0) ?: null;

                return ['standard' => $standard, 'section' => $this->owns($standard, $picked) ? $picked : $this->sectionIn($standard, $section)];
            }
        }

        return $this->match($class, $section);
    }

    private function findClass(string $key): ?int
    {
        if ($key === '') {
            return null;
        }

        $same = $this->classes->where('key', $key);
        if ($same->count() === 1) {
            return $same->first()['id'];
        }
        if ($same->count() > 1) {
            return null;
        }

        // "11" where the school has the one "11 science".
        if (ctype_digit($key)) {
            $wider = $this->classes->filter(fn ($c) => str_starts_with($c['key'], $key . ' '));

            return $wider->count() === 1 ? $wider->first()['id'] : null;
        }

        return null;
    }

    /** The section of a class that these words mean, or null. */
    public function sectionIn(int $standardId, string $section): ?int
    {
        // None written: the class's only section, as the forms take it.
        if (Clean::blank($section)) {
            return $this->soleSection($standardId);
        }

        $key  = self::sectionKey($section, $this->classes[$standardId]['name']);
        $same = array_values(array_filter($this->classes[$standardId]['sections'], fn ($s) => $s['key'] === $key));

        return count($same) === 1 ? $same[0]['id'] : null;
    }

    /** "Class VI", "6th", "Std. 6" → "6"; "XI Science" → "11 science"; "KG-1" → "lkg". */
    public static function classKey(string $name): string
    {
        $name = ImportFields::plain(str_replace(['(', ')'], ' ', $name));
        $name = preg_replace('/(\d)([\p{L}])/u', '$1 $2', $name);      // 6a → 6 a, 6th → 6 th
        $name = preg_replace('/([\p{L}])(\d)/u', '$1 $2', (string) $name); // kg1 → kg 1

        $tokens = [];
        foreach (explode(' ', (string) $name) as $token) {
            if ($token === '' || in_array($token, ['class', 'std', 'standard', 'grade', 'cls', 'kaksha', 'कक्षा', 'क्लास'], true)) {
                continue;
            }
            if (in_array($token, ['st', 'nd', 'rd', 'th', 'वी', 'वीं'], true) && $tokens && ctype_digit((string) end($tokens))) {
                continue;
            }
            // Only the class itself is a number: the "i" of "11 i" is a section.
            if (!$tokens || end($tokens) === 'kg') {
                $token = (string) (self::ROMAN[$token] ?? self::WORDS[$token] ?? $token);
            }
            $tokens[] = ctype_digit($token) ? (string) (int) $token : $token;
        }
        $key = implode(' ', $tokens);

        return self::SAME[$key] ?? $key;
    }

    /** "Section A", "sec-a", "(A)" and, in Class 6, "6-A" → "a". Also Import → Classes' (ClassCreator). */
    public static function sectionKey(string $name, string $class): string
    {
        $key = ImportFields::plain(str_replace(['(', ')'], ' ', $name));
        $key = trim((string) preg_replace('/(^|\s)(section|sec|div|division|सेक्शन|वर्ग)(?=\s|$)/u', ' ', $key));

        if (preg_match('/^(.*\S)\s*([a-z])$/u', $key, $m) && self::classKey($m[1]) !== '' && self::classKey($m[1]) === self::classKey($class)) {
            return $m[2];
        }

        return trim((string) preg_replace('/\s+/', ' ', $key));
    }
}
