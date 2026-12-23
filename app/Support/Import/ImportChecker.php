<?php

namespace App\Support\Import;

use App\Helpers\CityGetHelper;
use App\Models\Student\StudentDetail;
use App\Models\SuperAdmin\DataImport;
use App\Models\SuperAdmin\DataImportRow;
use App\Models\Teacher\TeacherDetail;
use App\Models\User;
use App\Support\LoginIdentifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Goes through a file's lines before anyone is added, by the rules of the
 * school admin's own Add Student and Add Teacher forms, and says of each:
 *
 *   ready      can be added; `notes` says what was changed or left blank
 *   error      `errors` says which required detail is missing or wrong
 *   duplicate  the school has this person already, or an earlier line does
 *   skipped    left out by whoever is importing
 *
 * A required detail that is wrong stops the line. One the forms do not insist
 * on (an 11-digit Aadhaar) is left blank and noted, so a long list is not held
 * up by it.
 */
class ImportChecker
{
    private string $kind;
    private int    $orgId;
    private array  $mapping;
    private array  $fields;

    private ?ClassMatcher $classes = null;
    private array $classMap = [];

    /** @var array<string, bool> field => dates of it are written month first */
    private array $monthFirst = [];

    /** @var array<string, true> addresses that belong to a school account */
    private array $reserved = [];

    /** @var array<string, string> key => who has it, as the school stands now */
    private array $people = [];
    private array $seconds = [];

    /** @var array<string, string> lower-case state => as the forms list it */
    private array $states = [];

    /** Read from a PDF or photo: "[?]" marks what the AI could not read. */
    private bool $unclear = false;

    public function __construct(private readonly DataImport $import)
    {
        $this->kind     = $import->kind;
        $this->orgId    = (int) $import->organization_id;
        $this->mapping  = array_map('intval', $import->mapping ?? []);
        $this->fields   = ImportFields::for($this->kind);
        $this->classMap = (array) $import->option('class_map', []);
        $this->monthFirst = (array) $import->option('month_first', []);
        $this->unclear    = $import->option('source') === 'ai';

        if ($this->kind === ImportFields::STUDENTS) {
            $this->classes = new ClassMatcher($this->orgId);
        }

        foreach ((new CityGetHelper())->getState() as $state) {
            $this->states[mb_strtolower($state)] = $state;
        }

        $this->reserved = User::where(fn ($q) => $q->whereNotIn('role', LoginIdentifier::SHARED_ROLES)->orWhereNull('role'))
            ->whereNotNull('email')->pluck('email')
            ->mapWithKeys(fn ($e) => [mb_strtolower(trim($e)) => true])->all();

        $this->loadPeople();
    }

    public function classes(): ?ClassMatcher
    {
        return $this->classes;
    }

    /** Every line of the file not yet added. */
    public function checkAll(): void
    {
        $this->readDates();
        $this->check($this->import->rows()->where('status', '!=', 'added')->orderBy('id')->get());
    }

    /**
     * One line, after it was corrected — and those that were, or now are, the
     * same person as it, whose own answer hangs on this one.
     */
    public function checkOne(DataImportRow $row): void
    {
        $before = [$row->match_key, $row->second_key];
        $now    = $this->evaluate($row);

        $people  = array_filter([$before[0], $now['match_key']]);
        $seconds = array_filter([$before[1], $now['second_key']]);

        $this->check(
            $this->import->rows()->where('status', '!=', 'added')
                ->where(fn ($q) => $q->whereKey($row->id)
                    ->when($people, fn ($w) => $w->orWhereIn('match_key', $people))
                    ->when($seconds, fn ($w) => $w->orWhereIn('second_key', $seconds)))
                ->orderBy('id')->get()
        );
    }

    /** @param Collection<int, DataImportRow> $rows in the file's order */
    private function check(Collection $rows): void
    {
        $seenPeople  = [];
        $seenSeconds = [];
        $updates     = [];
        $now         = now();

        foreach ($rows as $row) {
            $r      = $this->evaluate($row);
            $where  = 'row ' . $row->row_no . ($this->manySheets() ? ' of ' . $row->sheet : '');
            $status = $r['errors'] ? 'error' : 'ready';

            if ($row->skip) {
                $status = 'skipped';
            } else {
                $second = $this->kind === ImportFields::STUDENTS ? 'Aadhaar number' : 'Employee ID';

                if ($r['match_key'] && isset($this->people[$r['match_key']])) {
                    $status       = 'duplicate';
                    $r['notes'][] = 'Already in this school: ' . $this->people[$r['match_key']];
                } elseif ($r['match_key'] && isset($seenPeople[$r['match_key']])) {
                    $status       = 'duplicate';
                    $r['notes'][] = 'Same person as ' . $seenPeople[$r['match_key']];
                } elseif ($r['second_key'] && ($has = $this->seconds[$r['second_key']] ?? $seenSeconds[$r['second_key']] ?? null)) {
                    if ($this->kind === ImportFields::STUDENTS) {
                        $status       = 'duplicate';
                        $r['notes'][] = "Same {$second} as {$has}";
                    } else {
                        // Another teacher's ID: this one needs their own.
                        $status                     = 'error';
                        $r['errors']['employee_id'] = "This Employee ID is already given to {$has}. Each teacher needs their own.";
                    }
                }

                if ($r['match_key'] && $status !== 'duplicate') {
                    $seenPeople[$r['match_key']] = $where;
                }
                if ($r['second_key'] && $status !== 'duplicate') {
                    $seenSeconds[$r['second_key']] ??= $where;
                }
            }

            $updates[] = [
                'id'             => $row->id,
                'data_import_id' => $row->data_import_id,
                'row_no'         => $row->row_no,
                'data'           => Crypt::encryptString(json_encode($r['data'])),
                'errors'         => json_encode((object) $r['errors']),
                'notes'          => json_encode(array_values($r['notes'])),
                'status'         => $status,
                'class_key'      => $r['class_key'],
                'match_key'      => $r['match_key'],
                'second_key'     => $r['second_key'],
                'updated_at'     => $now,
            ];
        }

        foreach (array_chunk($updates, 200) as $chunk) {
            DB::table('data_import_rows')->upsert($chunk, ['id'], ['data', 'errors', 'notes', 'status', 'class_key', 'match_key', 'second_key', 'updated_at']);
        }
    }

    /**
     * What a line would save, and what is wrong with it.
     *
     * @return array{data: array, errors: array<string, string>, notes: list<string>, class_key: ?string, match_key: ?string, second_key: ?string}
     */
    public function evaluate(DataImportRow $row): array
    {
        $row->setRelation('import', $this->import);

        $values = [];
        $errors = [];
        $notes  = [];

        foreach ($this->fields as $field => $def) {
            if (in_array($field, ['class', 'section'], true)) {
                continue;
            }

            $given = $row->given($field);
            $typed = array_key_exists($field, $row->edits ?? []);
            [$value, $error, $note] = $this->unclear && !$typed && str_contains($given, DocumentReader::UNCLEAR)
                ? [$given, '“' . $given . '” could not be read clearly.', null]
                : $this->clean($field, $given, $typed);

            if ($error === null && $value === '' && $def['required']) {
                $error = $def['label'] . ' is missing.';
            }
            if ($error !== null && !$def['required']) {
                $notes[] = $error . ' ' . $def['label'] . ' will be left blank.';
                [$value, $error] = ['', null];
            }
            if ($error !== null) {
                $errors[$field] = $error;
            }
            if ($note !== null) {
                $notes[] = $note . '.';
            }
            $values[$field] = $value;
        }

        $classKey = null;
        if ($this->classes) {
            [$classKey, $standard, $section, $wrong] = $this->placeInClass($row);
            $values['standard_id'] = $standard;
            $values['section_id']  = $section;
            $errors += $wrong;
        }

        return [
            'data'       => $values,
            'errors'     => $errors,
            'notes'      => $notes,
            'class_key'  => $classKey,
            'match_key'  => $this->kind === ImportFields::STUDENTS
                ? self::studentKey($values['name'], $values['father_name'], isset($errors['dob']) ? '' : $values['dob'])
                : self::teacherKey($values['name'], isset($errors['mobile']) ? '' : $values['mobile']),
            'second_key' => self::secondKey($values[$this->kind === ImportFields::STUDENTS ? 'aadhar_no' : 'employee_id']),
        ];
    }

    /** @return array{0: string, 1: string} the class and section as the file writes them */
    public function givenClass(DataImportRow $row): array
    {
        $class = $row->given('class');

        // No class column, but a sheet for each class: the sheet's name says it.
        if ($class === '' && !isset($this->mapping['class']) && $row->sheet && $this->classes->match($row->sheet, '')['standard']) {
            $class = $row->sheet;
        }

        return [Clean::blank($class) ? '' : $class, Clean::blank($row->given('section')) ? '' : $row->given('section')];
    }

    // ─────────────────────────────────────────────────────────────────────

    /** @return array{0: string, 1: ?string, 2: ?string} value, error, note */
    private function clean(string $field, string $raw, bool $typed): array
    {
        $label = $this->fields[$field]['label'];

        return match ($field) {
            'name'                                 => $this->kind === ImportFields::TEACHERS ? Clean::teacherName($raw) : Clean::text($raw, 50, $label),
            'father_name', 'mother_name', 'qualification' => Clean::text($raw, 50, $label),
            'dob'                                  => $this->cleanDate($field, $raw, $typed, true),
            'date_of_admission', 'date_of_joining' => $this->cleanDate($field, $raw, $typed, false),
            'gender'                               => Clean::gender($raw),
            'mobile', 'emergency_contact'          => Clean::mobile($raw),
            'email'                                => $this->cleanEmail($raw),
            'aadhar_no'                            => Clean::digits($raw, 12, $label),
            'pincode'                              => Clean::digits($raw, 6, $label),
            'state'                                => $this->cleanState($raw),
            'religion', 'employee_id'              => Clean::text($raw, 20, $label),
            'registration_number', 'appar_id'      => Clean::text($raw, 25, $label),
            'pen_no'                               => Clean::text($raw, 30, $label),
            'city'                                 => Clean::text($raw, 100, $label),
            'address'                              => Clean::text($raw, 1000, $label),
            default                                => Clean::text($raw, 250, $label),
        };
    }

    private function cleanDate(string $field, string $raw, bool $typed, bool $beforeToday): array
    {
        // A date typed on screen is always day first, as the box asks for it.
        [$value, $error, $note] = Clean::date($raw, !$typed && ($this->monthFirst[$field] ?? false));
        if ($error !== null || $value === '') {
            return [$value, $error, $note];
        }

        $today = now()->toDateString();
        if ($beforeToday ? $value >= $today : $value > $today) {
            return [$value, $this->fields[$field]['label'] . ' cannot be ' . Carbon::parse($value)->format('d/m/Y') . ', it is still to come.', null];
        }

        return [$value, null, $note];
    }

    private function cleanEmail(string $raw): array
    {
        [$value, $error, $note] = Clean::email($raw);

        return $error === null && isset($this->reserved[mb_strtolower($value)])
            ? [$value, 'This email belongs to a school account. Please use a different one.', null]
            : [$value, $error, $note];
    }

    private function cleanState(string $raw): array
    {
        if (Clean::blank($raw)) {
            return ['', null, null];
        }
        $state = $this->states[mb_strtolower(trim($raw))] ?? null;

        return $state ? [$state, null, null] : [$raw, "“{$raw}” is not in the list of states.", null];
    }

    /** @return array{0: string, 1: ?int, 2: ?int, 3: array<string, string>} group key, class, section, errors */
    private function placeInClass(DataImportRow $row): array
    {
        [$class, $section] = $this->givenClass($row);
        $key   = ClassMatcher::groupKey($class, $section);
        // Picked for this line, else for its whole group, else as the words say.
        $found = $this->classes->place($class, $section, [$row->edits ?? [], $this->classMap[$key] ?? []]);

        $errors = [];
        if (!$found['standard']) {
            $errors['class'] = $class === '' ? 'Class is missing.' : "“{$class}” is not a class of this school.";
        } elseif (!$found['section']) {
            $name = $this->classes->classes()[$found['standard']]['name'];
            $errors['section'] = $section === '' ? 'Section is missing.' : "“{$section}” is not a section of {$name}.";
        }

        return [$key, $found['standard'], $found['section'], $errors];
    }

    private function manySheets(): bool
    {
        return count((array) $this->import->option('sheets', [])) > 1;
    }

    /** Which date columns are written month first: said by the whole column, not a line. */
    private function readDates(): void
    {
        $dates = array_intersect_key($this->mapping, array_flip(['dob', 'date_of_admission', 'date_of_joining']));
        $given = array_fill_keys(array_keys($dates), []);

        foreach ($this->import->rows()->whereNotNull('raw')->orderBy('id')->cursor() as $row) {
            foreach ($dates as $field => $column) {
                $given[$field][] = (string) (($row->raw ?? [])[$column] ?? '');
            }
        }
        foreach ($given as $field => $values) {
            $this->monthFirst[$field] = Clean::monthFirst($values);
        }

        $this->import->setOption('month_first', $this->monthFirst);
        $this->import->save();
    }

    // ─── The same person twice ───────────────────────────────────────────

    /** Everyone the school has, by the keys the file's lines are looked up with. */
    private function loadPeople(): void
    {
        if ($this->kind === ImportFields::STUDENTS) {
            StudentDetail::where('organization_id', $this->orgId)->select(['id', 'full_name', 'father_name', 'dob', 'aadhar_no', 'admission_no'])
                ->orderBy('id')->each(function ($s) {
                    $who = trim($s->full_name . ($s->admission_no ? " ({$s->admission_no})" : ''));
                    if ($key = self::studentKey((string) $s->full_name, (string) $s->father_name, $s->dob ? $s->dob->toDateString() : '')) {
                        $this->people[$key] ??= $who;
                    }
                    if ($key = self::secondKey((string) $s->aadhar_no)) {
                        $this->seconds[$key] ??= $who;
                    }
                }, 1000);

            return;
        }

        TeacherDetail::with('user:id,name,mobile_number')->where('organization_id', $this->orgId)->orderBy('id')->each(function ($t) {
            $who = trim((string) $t->user?->name) ?: 'another teacher';
            if ($key = self::teacherKey((string) $t->user?->name, (string) ($t->user?->mobile_number ?: $t->phone))) {
                $this->people[$key] ??= $who . ($t->employee_id ? " ({$t->employee_id})" : '');
            }
            if ($key = self::secondKey((string) $t->employee_id)) {
                $this->seconds[$key] ??= $who;
            }
        }, 1000);
    }

    /** One child: the name, the father's name and the date of birth together. */
    public static function studentKey(string $name, string $father, string $dob): ?string
    {
        $name   = self::letters($name);
        $father = self::letters((string) preg_replace('/^\s*(late|lt|shri|shree|sri|sh|mr|dr|md|mohd)\b\.?\s*/iu', '', $father));

        return $name !== '' && $father !== '' && $dob !== '' ? self::hash("{$name}|{$father}|{$dob}") : null;
    }

    /** One teacher: the name and the mobile together. */
    public static function teacherKey(string $name, string $mobile): ?string
    {
        $name   = self::letters($name);
        $mobile = substr((string) preg_replace('/\D/', '', $mobile), -10);

        return $name !== '' && strlen($mobile) === 10 ? self::hash("{$name}|{$mobile}") : null;
    }

    public static function secondKey(string $value): ?string
    {
        $value = mb_strtolower(trim($value));

        return $value !== '' ? self::hash('second|' . $value) : null;
    }

    private static function letters(string $name): string
    {
        return (string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', mb_strtolower($name));
    }

    /** Keyed, so an Aadhaar number cannot be worked back from it. */
    private static function hash(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }
}
