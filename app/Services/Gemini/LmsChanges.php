<?php

namespace App\Services\Gemini;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Ask AI's write side (user's ask, 2026-12-23): "jo bhi karne ko kahoon, ye
 * kare, review karaye, phir permission lekar kaam kar de".
 *
 * Two halves, never one:
 *
 *  1. propose() — the model's `propose_change` tool. It finds exactly the rows
 *     a change would touch, through the same pinned queries the reads use,
 *     checks every field and value, and lays it out for a review card. It
 *     changes nothing (it even runs inside the toolbox's rolled-back
 *     transaction).
 *  2. apply() — only when the user presses "Yes, do it" on that card. It
 *     checks the login again (its write access may have been taken away in
 *     between), finds the same rows again, makes the change through the
 *     models (so their own delete cascades run), and writes a row to
 *     assistant_changes saying who changed what, before and after.
 *
 * Who may change what: the main Super Admin every area; a sub super admin only
 * the areas ticked for it on Users (read only until then); school logins never
 * (LmsAccess::writeModulesFor). A sub super admin pinned to one school stays
 * pinned for changes too.
 *
 * What is never done here, whoever asks:
 *  - money with receipts and a ledger behind it (fee, salary, transport and
 *    platform payments, the ledger, online payments) and generated report
 *    cards — their own screens keep those in step;
 *  - adding or deleting a student, teacher, login or school — their screens
 *    make the login, the fees and the rest together, or clean them up;
 *  - ids, schools, who a login is or what it may open (role, permissions …),
 *    passwords, tokens and other secrets.
 */
class LmsChanges
{
    public const MAX_PER_QUESTION = 5;

    private const MAX_UPDATE = 200;

    private const MAX_DELETE = 50;

    private const MAX_CREATE = 50;

    /** New records in one change, all its schools together. */
    private const MAX_COPIES = 200;

    /** Rows a review card lists: every one a change may touch (2026-12-24). */
    private const PREVIEW_ROWS = 200;

    /** A value on the card is shown whole; this only stops a runaway one. */
    private const PREVIEW_CHARS = 5000;

    /** "Every school", as people and the model say it. */
    private const EVERY_SCHOOL = ['all', 'all schools', 'every school', 'sab', 'sabhi', 'sab schools', 'sabhi schools', 'sabhi school'];

    private const ASK_WHICH_SCHOOL = 'The school the user named fits several. Do not choose, and do not take all of them: list them and ask the user which one, and propose it after they answer. Nothing was proposed.';

    /** Fields that hold one of a few codes no column type tells: code => what it means. */
    private const CODES = [
        'announcements.type' => ['all' => 'Everyone (students and teachers)', 'user' => 'Students', 'teacher' => 'Teachers'],
    ];

    /** The longest text a record's own screen takes. */
    private const LONGEST = [
        'announcements.announcement_name' => 1000, 'announcements.announcement_content' => 3000,
    ];

    /** What a new record cannot do without, though its columns would allow it. */
    private const NEEDED = [
        'announcements' => ['announcement_name', 'announcement_content'],
        'calendar_events' => ['title', 'date'],
    ];

    /** Changed only from their own screens. */
    public const READ_ONLY = [
        'fee_payments', 'ledger', 'salary_payments', 'transport_fee_payments',
        'platform_fee_payments', 'payment_transactions', 'report_cards',
    ];

    /** Whole in one row, so they may be added here. */
    public const ADDABLE = [
        'announcements', 'calendar_events', 'books', 'rules', 'transport_routes',
        'seating_rooms', 'admission_enquiries',
    ];

    /** And may be deleted here. */
    public const REMOVABLE = [
        'announcements', 'calendar_events', 'books', 'rules', 'transport_routes',
        'seating_rooms', 'admission_enquiries', 'school_enquiries', 'homework',
        'website_contacts', 'demo_requests',
    ];

    /** No change touches these, on any record. */
    private const LOCKED = ['id', 'organization_id', 'user_id', 'created_at', 'updated_at', 'deleted_at', 'email_verified_at', 'last_login_at', 'class_ids'];

    /** Nor these on a login: who it is and what it may open. */
    private const LOCKED_ON_LOGINS = ['role', 'permissions', 'allowed_organization_id', 'ai_write_modules', 'organization_id'];

    /** Fields of a linked login (user.*) that may be changed with its record. */
    private const LINKED_EDITABLE = ['name', 'email', 'mobile_number', 'is_active'];

    /** Platform logins are never in reach of a change, whatever the record type. */
    private const PLATFORM_ROLES = ['super-admin', 'sub-super-admin'];

    public function __construct(private readonly LmsScope $scope, private readonly LmsToolbox $toolbox) {}

    // ══════════════════════════════════════════════════════════════════
    // The tool the model sees
    // ══════════════════════════════════════════════════════════════════

    public static function declaration(LmsScope $scope): array
    {
        $areas = implode(', ', LmsAccess::labels(array_values(array_intersect($scope->modules, $scope->writeModules))));

        $pair = [
            'type'       => 'OBJECT',
            'properties' => [
                'field' => ['type' => 'STRING', 'description' => 'Field name exactly as describe_data spells it, e.g. "phone" or "user.is_active".'],
                'value' => ['type' => 'STRING', 'description' => 'The new value. For a class, section, subject, exam or route field a NAME works, e.g. "NURSERY". "true"/"false" for on/off fields. Leave out to empty the field.'],
            ],
            'required' => ['field'],
        ];

        $where = [
            'type'       => 'OBJECT',
            'properties' => [
                'field' => ['type' => 'STRING', 'description' => 'Field name, exactly as describe_data spells it.'],
                'op'    => ['type' => 'STRING', 'enum' => ['eq', 'ne', 'gt', 'gte', 'lt', 'lte', 'like', 'in', 'is_null', 'not_null', 'empty', 'not_empty'], 'description' => 'Comparison.'],
                'value' => ['type' => 'STRING', 'description' => 'Value to compare with; for "in", separate with commas.'],
            ],
            'required' => ['field', 'op'],
        ];

        $properties = [
            'action'   => ['type' => 'STRING', 'enum' => ['update', 'create', 'delete'], 'description' => 'update = change fields on records that exist; create = add new records; delete = remove records.'],
            'entity'   => ['type' => 'STRING', 'description' => 'Record type from describe_data, e.g. "students", "schools", "announcements".'],
            'ids'      => ['type' => 'ARRAY', 'items' => ['type' => 'INTEGER'], 'description' => 'For update / delete: the ids of exactly the rows meant, as query_records returned them (ask it for the "id" field). The safest way to name rows.'],
            'where'    => ['type' => 'ARRAY', 'items' => $where, 'description' => 'For update / delete, instead of or as well as ids: filters, all of which must hold (at most 8).'],
            'search'   => ['type' => 'STRING', 'description' => 'For update / delete: free text matched against the record type\'s searchable fields.'],
            'standard' => ['type' => 'STRING', 'description' => 'For update / delete: only rows of this class, by its exact NAME.'],
            'section'  => ['type' => 'STRING', 'description' => 'For update / delete: only rows of this section, by its exact NAME.'],
            'changes'  => ['type' => 'ARRAY', 'items' => $pair, 'description' => 'For update: each field to set and its new value. For create of ONE record: its fields.'],
            'rows'     => ['type' => 'ARRAY', 'items' => [
                'type'       => 'OBJECT',
                'properties' => ['fields' => ['type' => 'ARRAY', 'items' => $pair, 'description' => 'This record\'s fields.']],
                'required'   => ['fields'],
            ], 'description' => 'For create of SEVERAL DIFFERENT records at once: one entry per record. Not for the same record in several schools — that is `schools`.'],
            'summary'  => ['type' => 'STRING', 'description' => 'One short line in the user\'s own language saying what this change does — it heads the review card.'],
        ];

        if ($scope->readsWholePlatform()) {
            $properties = [
                'school'  => ['type' => 'STRING', 'description' => 'For update / delete: only rows of this one school, by its full name or serial number. Leave out for rows of every school.'],
                'schools' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING'], 'description' => 'For create: the schools to add the record(s) in — full names or serial numbers, or ["all"] for every active school. Give the record ONCE: each school named here gets its own copy. Never repeat a record in `rows` to reach more schools.'],
            ] + $properties;
        }

        return [
            'name'        => 'propose_change',
            'description' => 'Ask to CHANGE data: update fields of existing records, add new records, or delete records. '
                . 'It changes NOTHING by itself — it puts a review card in front of the user, and the change is made only if they press "Yes, do it" on it. '
                . 'Look the rows up with the read tools first, and name exactly the rows meant (ids are best). One call per change. '
                . 'An announcement\'s `type` is who it is for: all (students and teachers), user (students) or teacher; a class (standard_id) only with user. '
                . 'A student\'s or teacher\'s name and active status are on the record AND its login (user.name, user.is_active): change both. '
                . 'Areas this login may change: ' . ($areas ?: 'none') . '.',
            'parameters'  => [
                'type'       => 'OBJECT',
                'properties' => $properties,
                'required'   => ['action', 'entity', 'summary'],
            ],
        ];
    }

    // ══════════════════════════════════════════════════════════════════
    // 1. propose — check it and lay it out; change nothing
    // ══════════════════════════════════════════════════════════════════

    /**
     * @return array{plan?:array<string,mixed>,reply:array<string,mixed>}
     */
    public function propose(array $a): array
    {
        $action = strtolower(trim((string) ($a['action'] ?? '')));
        $key    = trim((string) ($a['entity'] ?? ''));

        if (! in_array($action, ['update', 'create', 'delete'], true)) {
            return $this->no('Say whether this is an update, a create or a delete.');
        }

        if ($refusal = self::refusal($this->scope, $action, $key)) {
            return $this->no($refusal);
        }

        $entity  = LmsDataMap::entity($this->scope, $key);
        $columns = LmsDataMap::columns($entity['model']);

        if ($columns === []) {
            return $this->no('That module is not set up on this installation, so there is nothing to change.');
        }

        try {
            return $action === 'create'
                ? $this->proposeCreate($a, $key, $entity, $columns, $this->schoolsToAddIn($a))
                : $this->proposeOnRows($action, $a, $key, $entity, $columns, $this->schoolOfRows($a));
        } catch (ChangeRefused $e) {
            return $this->no($e->getMessage());
        }
    }

    /** Every school the model named: `schools` and `school` together. */
    private function schoolNames(array $a): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn ($name) => is_scalar($name) ? trim((string) $name) : '',
            array_merge((array) ($a['schools'] ?? []), [$a['school'] ?? '']),
        ))));
    }

    /**
     * The schools new records go to. A pinned login: its own, whatever was
     * named. Every school = the active ones.
     *
     * @return array<int,int>
     */
    private function schoolsToAddIn(array $a): array
    {
        if ($forced = $this->scope->forcedOrganizationId()) {
            return [$forced];
        }

        $names = $this->schoolNames($a);

        if ($names === []) {
            throw new ChangeRefused('Which school is this for? If the user did not say, ask them; for every school give schools ["all"]. Nothing was proposed.');
        }

        foreach ($names as $name) {
            if (in_array(mb_strtolower($name), self::EVERY_SCHOOL, true)) {
                if ($this->toolbox->unsureSchools() !== []) {
                    throw new ChangeRefused(self::ASK_WHICH_SCHOOL);
                }

                $ids = Organization::query()->where('status', 1)->orderBy('name')->pluck('id')->map(fn ($id) => (int) $id)->all();

                return $ids ?: throw new ChangeRefused('There is no active school. Nothing was proposed.');
            }
        }

        $ids = array_values(array_unique(array_map(fn (string $name) => $this->schoolNamed($name), $names)));
        $this->sureOfSchools($ids);

        return $ids;
    }

    /** The one school an update / delete is held to, or null for every school. */
    private function schoolOfRows(array $a): ?int
    {
        if ($forced = $this->scope->forcedOrganizationId()) {
            return $forced;
        }

        $names = $this->schoolNames($a);

        if ($names === [] || array_filter($names, fn ($n) => in_array(mb_strtolower($n), self::EVERY_SCHOOL, true))) {
            return null;
        }

        if (count($names) > 1) {
            throw new ChangeRefused('For an update or delete give one school a call. Nothing was proposed.');
        }

        $id = $this->schoolNamed($names[0]);
        $this->sureOfSchools([$id]);

        return $id;
    }

    /** In many schools' names, so they tell no school from another. */
    private const COMMON_WORDS = ['the', 'of', 'and', 'school', 'schools', 'college', 'colleges'];

    /** "All of them", said about schools. */
    private const MANY = '/\b(all|every|each|both|sab|sabhi|sabke|saare|sare|har|dono|teeno|teenon|charo|charon|colleges|schools)\b|सभी|सब|दोनों|तीनों|हर/iu';

    /**
     * The schools the model chose, held against the user's own words. "Inter
     * College mein" fits three schools: naming one of them in full is the
     * model's guess, and taking all three is not what was said. Words that
     * name no school ("usme bhi", "pehle wale mein") lean on the chat, and pass.
     *
     * @param  array<int,int>  $chosen
     */
    private function sureOfSchools(array $chosen): void
    {
        $said = $this->wordsOf($this->toolbox->userSaid());

        if ($said === []) {
            return;
        }

        $fits = [];
        foreach (Organization::query()->get(['id', 'name', 'serial_number']) as $school) {
            $words = array_diff($this->wordsOf($school->name . ' ' . $school->serial_number), self::COMMON_WORDS);
            $fits[(int) $school->id] = array_values(array_filter($words, fn (string $word) => $this->wasSaid($word, $said)));
        }

        foreach ($chosen as $id) {
            $mine = $fits[$id] ?? [];

            if ($mine === []) {
                continue;
            }

            $alike = array_keys(array_filter($fits, fn (array $theirs) => array_diff($mine, $theirs) === []));

            if (count($alike) > 1 && ! (array_diff($alike, $chosen) === [] && preg_match(self::MANY, $this->toolbox->userSaid()))) {
                $this->toolbox->unsureOfSchools($alike);

                throw new ChangeRefused(self::ASK_WHICH_SCHOOL . ' They are: ' . Organization::query()->whereKey($alike)->orderBy('name')->pluck('name')->implode(', ') . '.');
            }
        }
    }

    /** @return array<int,string> */
    private function wordsOf(string $text): array
    {
        return array_values(array_unique(preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: []));
    }

    /** Said, give or take one letter in a longer word. */
    private function wasSaid(string $word, array $said): bool
    {
        if (in_array($word, $said, true)) {
            return true;
        }

        return strlen($word) >= 6 && array_filter($said, fn (string $s) => strlen($s) >= 5 && levenshtein($word, $s) <= 1) !== [];
    }

    /**
     * Exactly the school meant. Part of a name is taken only when one school
     * has it: "Inter College" fits three, and a change must not pick one.
     */
    private function schoolNamed(string $name): int
    {
        $exact = Organization::query()
            ->where(fn ($w) => $w->where('name', $name)->orWhere('serial_number', $name))
            ->limit(2)->pluck('id');

        // The user's words fitted several schools: which one is theirs to say,
        // not for the next call to pick (or to take them all).
        if ($exact->count() === 1 && in_array((int) $exact[0], $this->toolbox->unsureSchools(), true)) {
            throw new ChangeRefused(self::ASK_WHICH_SCHOOL);
        }

        if ($exact->count() === 1) {
            return (int) $exact[0];
        }

        $like = Organization::query()->where('name', 'like', '%' . addcslashes($name, '%_\\') . '%')->orderBy('name')->limit(10)->get(['id', 'name', 'serial_number']);

        if ($like->isEmpty()) {
            throw new ChangeRefused("No school by the name or serial number \"{$name}\". Nothing was proposed — check the school's name with search_schools.");
        }

        if ($like->count() > 1) {
            $this->toolbox->unsureOfSchools($like->pluck('id')->map(fn ($id) => (int) $id)->all());

            throw new ChangeRefused("\"{$name}\" fits several schools: " . $like->map(fn ($o) => $o->name . ' (' . $o->serial_number . ')')->implode(', ') . '. Ask the user which one, then use its full name or serial number. Nothing was proposed.');
        }

        return (int) $like[0]->id;
    }

    /**
     * Why this login may not do this to this record type at all, or null.
     * Asked again when the change is approved.
     */
    public static function refusal(LmsScope $scope, string $action, string $key): ?string
    {
        $entity = LmsDataMap::entity($scope, $key);

        if (! $entity) {
            return 'No such record type for this login. Call describe_data for the list.';
        }

        $module = LmsDataMap::moduleOf($key);

        if (! $scope->canWrite($module)) {
            return sprintf(
                'This login may only READ %s, so nothing was changed. Tell the user that plainly, and that the main Super Admin can give this login write access to %s from Users (Ask AI).',
                LmsAccess::label($module),
                LmsAccess::label($module),
            );
        }

        if (in_array($key, self::READ_ONLY, true)) {
            return 'Payments, the ledger and report cards are changed only from their own screens, so that receipts and the ledger stay in step. Nothing was changed — tell the user which screen does it.';
        }

        if ($action === 'create' && ! in_array($key, self::ADDABLE, true)) {
            return 'New ' . str_replace('_', ' ', $key) . ' are added from their own screen (it makes the login, fees and the rest together). Nothing was changed — tell the user which screen does it. Records that may be added here: ' . implode(', ', array_values(array_intersect(self::ADDABLE, array_keys(LmsDataMap::forScope($scope))))) . '.';
        }

        if ($action === 'delete' && ! in_array($key, self::REMOVABLE, true)) {
            return ucfirst(str_replace('_', ' ', $key)) . ' are deleted only from their own screen, which cleans up everything linked to them. Nothing was changed — tell the user which screen does it, or offer to mark the record inactive instead.';
        }

        return null;
    }

    private function proposeOnRows(string $action, array $a, string $key, array $entity, array $columns, ?int $orgId): array
    {
        $query = $this->rowsQuery($key, $entity, $orgId);

        // The rows meant, named: ids and/or filters. A change to "everything"
        // is not something to make by asking.
        $ids     = $this->ids($a['ids'] ?? []);
        $clauses = $this->exactClauses($query, $a, $entity, $columns, $orgId, $named);
        $search  = trim((string) ($a['search'] ?? ''));

        if ($ids === [] && $clauses === [] && ! $named && $search === '') {
            throw new ChangeRefused('Name the rows to ' . $action . ': their ids from query_records, or filters. Nothing was proposed.');
        }

        if ($search !== '' && array_intersect($entity['search'] ?? [], $columns) === []) {
            throw new ChangeRefused('This record type has no searchable fields; name the rows by ids or filters instead.');
        }

        if ($ids !== []) {
            $query->whereKey($ids);
        }

        [, $rejected] = $this->toolbox->narrowRows($query, ['where' => $clauses, 'search' => $search ?: null], $entity, $columns, $orgId);

        if ($rejected !== []) {
            // Dropping a filter would widen the change — refuse instead.
            throw new ChangeRefused('These filters were not understood: ' . implode('; ', $rejected) . '. Nothing was proposed.');
        }

        $count = (clone $query)->count();
        $max   = $action === 'delete' ? self::MAX_DELETE : self::MAX_UPDATE;

        if ($count === 0) {
            throw new ChangeRefused('No rows match, so there is nothing to ' . $action . '.');
        }

        if ($count > $max) {
            throw new ChangeRefused("{$count} rows match — more than {$max} cannot be {$action}d at once. Narrow it (a class, a school) and ask again.");
        }

        $models = $query->orderBy($query->getModel()->getKeyName())->get();

        return $action === 'delete'
            ? $this->layOutDelete($a, $key, $entity, $columns, $orgId, $models->all())
            : $this->layOutUpdate($a, $key, $entity, $columns, $orgId, $models->all());
    }

    /** @param array<int,Model> $models */
    private function layOutUpdate(array $a, string $key, array $entity, array $columns, ?int $orgId, array $models): array
    {
        $rowOrg = $orgId ?? $this->singleOrganization($models, $columns);
        [$changes, $linked] = $this->values((array) ($a['changes'] ?? []), $key, $entity, $columns, $rowOrg, false);

        if ($changes === [] && $linked === []) {
            throw new ChangeRefused('Say which fields to change and to what. Nothing was proposed.');
        }

        $fields  = array_merge(array_keys($changes), array_map(fn ($f) => 'user.' . $f, array_keys($linked)));
        $heads   = array_map(fn ($f) => $this->heading($f), $fields);
        $ids     = [];
        $preview = [];
        $items   = [];
        $schools = $orgId ? [] : $this->schoolNamesOf($models, $columns);

        foreach ($models as $model) {
            $before = $this->current($model, $entity, array_keys($changes), array_keys($linked));
            $after  = array_merge(
                $changes,
                array_combine(array_map(fn ($f) => 'user.' . $f, array_keys($linked)), array_values($linked)) ?: [],
            );

            $differs = false;
            foreach ($after as $field => $value) {
                if ((string) ($before[$field] ?? '') !== (string) ($value ?? '')) {
                    $differs = true;
                }
            }

            if (! $differs) {
                continue;
            }

            $ids[] = (int) $model->getKey();

            if (count($preview) < self::PREVIEW_ROWS) {
                $row = [$this->name($model, $entity)];
                foreach ($fields as $field) {
                    // A field this row already has the new value of: just the value.
                    $was   = $this->show($before[$field] ?? null, $field);
                    $now   = $this->show($after[$field] ?? null, $field);
                    $row[] = $was === $now ? $now : $was . ' → ' . $now;
                }
                $preview[] = $row;
                $items[]   = [
                    'name'   => $row[0],
                    'school' => $schools[(int) $model->getAttribute('organization_id')] ?? '',
                    'fields' => array_map(fn ($field) => [
                        'label' => $this->heading($field, $key),
                        'was'   => $this->full($before[$field] ?? null, $field, $key, $entity),
                        'now'   => $this->full($after[$field] ?? null, $field, $key, $entity),
                    ], $fields),
                ];
            }
        }

        if ($ids === []) {
            throw new ChangeRefused('Every one of those rows already has those values, so nothing would change.');
        }

        $n     = count($ids);
        $label = $this->label($key, $n);

        return $this->plan($a, [
            'action'  => 'update',
            'entity'  => $key,
            'org'     => $orgId,
            'ids'     => $ids,
            'changes' => $changes,
            'linked'  => $linked,
            'title'   => "Change {$n} {$label}",
            'school'  => $this->schoolOf($orgId ?? $rowOrg, $models, $columns),
            'head'    => array_merge(['Record'], $heads),
            'rows'    => $preview,
            'items'   => $items,
            'more'    => max(0, $n - count($preview)),
        ]);
    }

    /** @param array<int,Model> $models */
    private function layOutDelete(array $a, string $key, array $entity, array $columns, ?int $orgId, array $models): array
    {
        $show = array_values(array_slice(array_diff(
            array_intersect(array_merge($entity['search'] ?? [], ['date', 'status', 'type']), $columns),
            ['id'],
        ), 0, 3));

        $ids = $preview = $items = [];
        $schools = $orgId ? [] : $this->schoolNamesOf($models, $columns);

        foreach ($models as $model) {
            $ids[] = (int) $model->getKey();

            if (count($preview) < self::PREVIEW_ROWS) {
                $row = [$this->name($model, $entity)];
                foreach ($show as $field) {
                    $row[] = $this->show($model->getAttribute($field), $field);
                }
                $preview[] = $row;
                $items[]   = [
                    'name'   => $row[0],
                    'school' => $schools[(int) $model->getAttribute('organization_id')] ?? '',
                    'fields' => array_map(fn ($field) => [
                        'label' => $this->heading($field, $key),
                        'now'   => $this->full($model->getAttributes()[$field] ?? null, $field, $key, $entity),
                    ], $show),
                ];
            }
        }

        $n = count($ids);

        return $this->plan($a, [
            'action' => 'delete',
            'entity' => $key,
            'org'    => $orgId,
            'ids'    => $ids,
            'title'  => "Delete {$n} " . $this->label($key, $n),
            'school' => $this->schoolOf($orgId ?? $this->singleOrganization($models, $columns), $models, $columns),
            'head'   => array_merge(['Record'], array_map(fn ($f) => $this->heading($f), $show)),
            'rows'   => $preview,
            'items'  => $items,
            'more'   => max(0, $n - count($preview)),
        ]);
    }

    private function proposeCreate(array $a, string $key, array $entity, array $columns, array $orgIds): array
    {
        if (! in_array('organization_id', $columns, true)) {
            throw new ChangeRefused('This record type cannot be added here. Nothing was proposed.');
        }

        $given = [];
        foreach ((array) ($a['rows'] ?? []) as $row) {
            $given[] = (array) (((array) $row)['fields'] ?? []);
        }
        if ($given === [] && ! empty($a['changes'])) {
            $given[] = (array) $a['changes'];
        }

        if ($given === []) {
            throw new ChangeRefused('Give the new record\'s fields. Nothing was proposed.');
        }

        if (count($given) > self::MAX_CREATE) {
            throw new ChangeRefused('At most ' . self::MAX_CREATE . ' records can be added at once.');
        }

        if (count($given) * count($orgIds) > self::MAX_COPIES) {
            throw new ChangeRefused('That is more than ' . self::MAX_COPIES . ' new records in all; ask for fewer records or schools at once.');
        }

        $required = array_merge($this->requiredColumns($entity['model']), self::NEEDED[$key] ?? []);
        $names    = Organization::query()->whereKey($orgIds)->pluck('name', 'id');
        $copies   = [];
        $rows     = [];

        // A class, section … by name is a different row in every school, so the
        // fields are worked out for each; the card shows them once.
        foreach ($orgIds as $orgId) {
            $rows = [];

            foreach ($given as $pairs) {
                try {
                    [$values] = $this->values($pairs, $key, $entity, $columns, $orgId, true);
                } catch (ChangeRefused $e) {
                    throw new ChangeRefused((count($orgIds) > 1 ? ($names[$orgId] ?? 'A school') . ': ' : '') . $e->getMessage());
                }

                if ($key === 'announcements') {
                    $values += ['type' => empty($values['standard_id']) ? 'all' : 'user'];

                    if (! empty($values['standard_id']) && $values['type'] !== 'user') {
                        throw new ChangeRefused('Only an announcement for students (type "user") can be for one class. Nothing was proposed.');
                    }
                }

                $values = array_filter($values, fn ($v) => $v !== null);

                $missing = array_values(array_diff($required, array_keys($values), ['organization_id', 'user_id']));
                if ($missing !== []) {
                    throw new ChangeRefused('A new ' . str_replace('_', ' ', $key) . ' also needs: ' . implode(', ', $missing) . '. Ask the user for them. Nothing was proposed.');
                }

                // The same record twice in one school is never what was asked.
                if (in_array($values, $rows, false)) {
                    throw new ChangeRefused('The same record was given more than once, and every copy would go to the SAME school. Give it once; to add it in several schools name them in `schools` (["all"] for every school). Nothing was proposed.');
                }

                $rows[]   = $values;
                $copies[] = ['org' => $orgId, 'values' => $values];
            }
        }

        $head  = array_values(array_unique(array_merge(...array_map('array_keys', $rows))));
        $n     = count($rows);
        $many  = count($orgIds);
        $orgId = $many === 1 ? $orgIds[0] : null;
        $title = "Add {$n} " . $this->label($key, $n) . ($many > 1 ? ($n > 1 ? " in each of {$many} schools" : " in {$many} schools") : '');

        return $this->plan($a, [
            'action' => 'create',
            'entity' => $key,
            'org'    => $orgId,
            'copies' => $copies,
            'title'  => $title,
            'school' => $orgId ? $this->toolbox->schoolLabel($orgId) : "{$many} schools",
            'schools' => array_map(fn ($id) => (string) ($names[$id] ?? "school #{$id}"), $orgIds),
            'head'   => array_map(fn ($f) => $this->heading($f), $head),
            'rows'   => array_map(fn (array $row) => array_map(fn ($f) => $this->show($row[$f] ?? null, $f), $head), array_slice($rows, 0, self::PREVIEW_ROWS)),
            'items'  => array_map(fn (array $row) => [
                'name'   => '',
                'school' => '',
                'fields' => array_map(fn ($f) => ['label' => $this->heading($f, $key), 'now' => $this->full($row[$f], $f, $key, $entity)], array_keys($row)),
            ], $rows),
            'note'   => $key === 'announcements' ? 'It shows in the school app at once, and a notification goes to everyone it is for.' : '',
            'more'   => max(0, $n - self::PREVIEW_ROWS),
        ]);
    }

    /** The plan the card shows and apply() makes, and what the model is told. */
    private function plan(array $a, array $plan): array
    {
        $plan['module']  = LmsDataMap::moduleOf($plan['entity']);
        $plan['summary'] = Str::limit(trim((string) ($a['summary'] ?? '')), 300, '…');

        return [
            'plan'  => $plan,
            'reply' => [
                'status'    => 'waiting for the user\'s approval — NOTHING has changed yet',
                'card'      => $plan['title'] . ' (' . (! empty($plan['schools']) ? implode(', ', $plan['schools']) : $plan['school']) . ')',
                'check'     => 'Compare the card with what the user asked: the action, the schools, the rows and every value. If anything differs, say so plainly.',
                'tell_user' => 'Say in one or two lines what will change, and ask them to check the card below and press "Yes, do it". Do not say it is done: it is made only when they press it.',
            ],
        ];
    }

    private function no(string $why): array
    {
        return ['reply' => ['error' => $why]];
    }

    // ══════════════════════════════════════════════════════════════════
    // 2. apply — the user pressed "Yes, do it"
    // ══════════════════════════════════════════════════════════════════

    /**
     * @return array{ok:bool,text:string}
     */
    public static function apply(User $user, array $plan): array
    {
        $scope = LmsScope::for($user);
        $key   = (string) ($plan['entity'] ?? '');

        if (! $scope) {
            return ['ok' => false, 'text' => 'This login cannot make changes.'];
        }

        if ($refusal = self::refusal($scope, (string) ($plan['action'] ?? ''), $key)) {
            return ['ok' => false, 'text' => 'Not done: this login may no longer make this change. Nothing was changed.'];
        }

        $forced = $scope->forcedOrganizationId();
        $orgId  = $plan['org'] ?? null;

        if ($forced && $orgId && (int) $orgId !== $forced) {
            return ['ok' => false, 'text' => 'Not done: that school is outside this login. Nothing was changed.'];
        }

        foreach ((array) ($plan['copies'] ?? []) as $copy) {
            if ($forced && (int) $copy['org'] !== $forced) {
                return ['ok' => false, 'text' => 'Not done: that school is outside this login. Nothing was changed.'];
            }
        }

        $orgId   = $forced ?: ($orgId ? (int) $orgId : null);
        $entity  = LmsDataMap::entity($scope, $key);
        $changes = new self($scope, new LmsToolbox($scope));

        try {
            $result = DB::transaction(fn () => $changes->make($user, $plan, $key, $entity, $orgId));
        } catch (ChangeRefused $e) {
            return ['ok' => false, 'text' => 'Not done: ' . $e->getMessage() . ' Nothing was changed.'];
        } catch (\Throwable $e) {
            Log::warning('assistant.change failed', ['user' => $user->id, 'entity' => $key, 'error' => $e->getMessage()]);

            return ['ok' => false, 'text' => 'Not done: the database refused it (' . Str::limit($e->getMessage(), 160) . '). Nothing was changed.'];
        }

        return ['ok' => true, 'text' => $result];
    }

    private function make(User $user, array $plan, string $key, array $entity, ?int $orgId): string
    {
        $action = (string) $plan['action'];
        $before = $after = [];
        $ids    = [];

        if ($action === 'create') {
            $columns = LmsDataMap::columns($entity['model']);

            // (A card made before 2026-12-24 has its rows in `create`, all for one school.)
            $copies = (array) ($plan['copies'] ?? array_map(fn ($values) => ['org' => $orgId, 'values' => $values], (array) ($plan['create'] ?? [])));
            $orgs   = array_values(array_unique(array_map(fn ($copy) => (int) $copy['org'], $copies)));

            if (Organization::query()->whereKey($orgs)->count() !== count($orgs)) {
                throw new ChangeRefused('one of those schools is no longer there — ask again.');
            }

            foreach ($copies as $copy) {
                $values = (array) $copy['values'];
                /** @var Model $model */
                $model = new $entity['model'];
                $extra = ['organization_id' => (int) $copy['org']];

                if (in_array('user_id', $columns, true) && ! array_key_exists('user_id', $values)) {
                    $extra['user_id'] = $user->id;
                }

                $model->forceFill(array_merge($values, $extra))->save();
                $ids[]                        = (int) $model->getKey();
                $after[(int) $model->getKey()] = $values + ['organization_id' => (int) $copy['org']];
            }
        } else {
            $wanted = array_map('intval', (array) ($plan['ids'] ?? []));
            $models = $this->rowsQuery($key, $entity, $orgId)->whereKey($wanted)->lockForUpdate()->get();

            if ($models->count() !== count($wanted)) {
                throw new ChangeRefused('some of those rows have changed or gone since the card was made — ask again.');
            }

            $changes = (array) ($plan['changes'] ?? []);
            $linked  = (array) ($plan['linked'] ?? []);

            foreach ($models as $model) {
                $id = (int) $model->getKey();
                $before[$id] = $this->current($model, $entity, array_keys($changes), array_keys($linked));
                $ids[] = $id;

                if ($action === 'delete') {
                    $before[$id] = $model->getAttributes();
                    $model->delete();
                    continue;
                }

                if ($changes !== []) {
                    $model->forceFill($changes)->save();
                }

                if ($linked !== [] && ($login = $this->login($model, $entity))) {
                    $login->forceFill($linked)->save();
                }

                $after[$id] = $this->current($model->refresh(), $entity, array_keys($changes), array_keys($linked));
            }
        }

        if (Schema::hasTable('assistant_changes')) {
            DB::table('assistant_changes')->insert([
                'user_id'         => $user->id,
                'organization_id' => $orgId,
                'action'          => $action,
                'entity'          => $key,
                'summary'         => Str::limit((string) ($plan['title'] ?? '') . ' — ' . (string) ($plan['summary'] ?? ''), 1000),
                'row_ids'         => json_encode($ids),
                'before'          => $before ? json_encode($before, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) : null,
                'after'           => $after ? json_encode($after, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) : null,
                'created_at'      => now(),
                'updated_at'      => now(),
            ]);
        }

        Log::info('assistant.change made', ['user' => $user->id, 'action' => $action, 'entity' => $key, 'org' => $orgId, 'rows' => count($ids)]);

        $n    = count($ids);
        $what = $this->label($key, $n);

        return match ($action) {
            'create' => "Done — {$n} {$what} added" . (count($orgs ?? []) > 1 ? ' in ' . count($orgs) . ' schools' : '') . '.',
            'delete' => "Done — {$n} {$what} deleted.",
            default  => "Done — {$n} {$what} changed.",
        };
    }

    // ══════════════════════════════════════════════════════════════════
    // Plumbing
    // ══════════════════════════════════════════════════════════════════

    /** The rows a change may reach: pinned like a read, platform logins never. */
    private function rowsQuery(string $key, array $entity, ?int $orgId): Builder
    {
        // A school has no organization_id of its own: named, it is that one row.
        $query = $key === 'schools' && $orgId
            ? $entity['model']::query()->whereKey($orgId)
            : $this->toolbox->rowsFor($entity, $orgId);

        if (! $query) {
            throw new ChangeRefused('That record type cannot be changed from this panel.');
        }

        if ($key === 'logins') {
            $query->where(fn ($w) => $w->whereNull('role')->orWhereNotIn('role', self::PLATFORM_ROLES));
        }

        return $query;
    }

    /** @return array<int,int> */
    private function ids(mixed $given): array
    {
        return array_values(array_unique(array_filter(
            array_map(fn ($id) => is_numeric($id) ? (int) $id : 0, (array) $given),
            fn (int $id) => $id > 0,
        )));
    }

    /**
     * The model's filters, with every name of a class, section, subject …
     * turned into exactly the rows of that name (not "contains": "Class 1"
     * must not reach Class 10) and put on the query here, and the standard /
     * section arguments the same way, so a name that matches nothing matches
     * no row. What is left goes through query_records' own filters.
     *
     * @param  bool  $named  set when a filter by name was put on the query
     */
    private function exactClauses(Builder $query, array $a, array $entity, array $columns, ?int $orgId, ?bool &$named = false): array
    {
        $named = false;
        $clauses = array_values(array_map(fn ($c) => (array) $c, (array) ($a['where'] ?? [])));

        foreach (['standard' => 'standard_id', 'section' => 'section_id'] as $arg => $column) {
            $name = trim((string) ($a[$arg] ?? ''));
            if ($name === '') {
                continue;
            }
            if (! in_array($column, $columns, true)) {
                throw new ChangeRefused("These records have no {$arg}; name the rows another way.");
            }
            $clauses[] = ['field' => $column, 'op' => 'eq', 'value' => $name];
        }

        if (count($clauses) > 8) {
            throw new ChangeRefused('At most 8 filters. Nothing was proposed.');
        }

        $rest = [];

        foreach ($clauses as $clause) {
            $field = $this->toolbox->fieldFor(trim((string) ($clause['field'] ?? '')), $entity);
            $value = $clause['value'] ?? null;
            $op    = strtolower((string) ($clause['op'] ?? 'eq'));

            if (isset(LmsDataMap::LABELS[$field]) && in_array($field, $columns, true) && is_scalar($value)
                && in_array($op, ['eq', 'ne', 'in', 'like'], true) && ! preg_match('/^\d+(\s*,\s*\d+)*$/', trim((string) $value))) {
                $ids = [];
                foreach (array_map('trim', explode(',', (string) $value)) as $name) {
                    $ids = array_merge($ids, $this->idsNamedExactly($field, $name, $orgId));
                }

                if ($op === 'ne') {
                    $query->whereNotIn($field, $ids ?: [0]);
                } else {
                    $ids === [] ? $query->whereRaw('1 = 0') : $query->whereIn($field, $ids);
                }

                $named = true;

                continue;
            }

            $rest[] = $clause;
        }

        return $rest;
    }

    /** @return array<int,int> */
    private function idsNamedExactly(string $field, string $name, ?int $orgId): array
    {
        $target = LmsDataMap::LABELS[$field];
        $query  = $target['model']::query()->where($target['column'], $name);

        if ($orgId && in_array('organization_id', LmsDataMap::columns($target['model']), true)) {
            $query->where('organization_id', $orgId);
        }

        return $query->limit(200)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * The fields and values a change sets, checked and turned into what the
     * column holds.
     *
     * @return array{0:array<string,mixed>,1:array<string,mixed>}  [own fields, linked login's fields]
     */
    private function values(array $pairs, string $key, array $entity, array $columns, ?int $orgId, bool $creating): array
    {
        $own = $linked = [];
        $table = (new $entity['model'])->getTable();
        $linkedFields = $this->toolbox->linkedFields($entity);

        foreach ($pairs as $pair) {
            $pair  = (array) $pair;
            $asked = trim((string) ($pair['field'] ?? ''));
            $value = $pair['value'] ?? null;

            if ($asked === '') {
                continue;
            }

            $field = $this->toolbox->fieldFor($asked, $entity);

            if (str_contains($field, '.')) {
                [$relation, $sub] = explode('.', $field, 2);

                if ($creating || $relation !== 'user' || ! in_array($field, $linkedFields, true) || ! in_array($sub, self::LINKED_EDITABLE, true)) {
                    throw new ChangeRefused("\"{$asked}\" cannot be changed here.");
                }

                $linked[$sub] = $this->cast('users', $sub, $value);

                continue;
            }

            if (! in_array($field, $columns, true)) {
                throw new ChangeRefused("No field \"{$asked}\" on " . str_replace('_', ' ', $key) . '. Check describe_data. Nothing was proposed.');
            }

            if (in_array($field, self::LOCKED, true) || ($key === 'logins' && in_array($field, self::LOCKED_ON_LOGINS, true))
                || ($key === 'schools' && in_array($field, ['serial_number'], true))) {
                throw new ChangeRefused("\"{$asked}\" is never changed here. Nothing was proposed.");
            }

            if (isset(LmsDataMap::LABELS[$field]) && $value !== null && $value !== '') {
                $value = $this->idForName($field, (string) $value, $orgId);
            }

            $own[$field] = $this->allowed($key, $table, $field, $this->cast($table, $field, $value));
        }

        if ($creating && $own === []) {
            throw new ChangeRefused('Give the new record\'s fields. Nothing was proposed.');
        }

        return [$own, $linked];
    }

    /**
     * The value, if the field may hold it: one of its codes, not longer than
     * its screen takes. A value no screen would save is refused, not saved.
     */
    private function allowed(string $key, string $table, string $field, mixed $value): mixed
    {
        if ($value === null || ! is_string($value)) {
            return $value;
        }

        $codes = array_keys(self::CODES["{$key}.{$field}"] ?? []);

        if ($codes === [] && preg_match("/^enum\((.+)\)$/i", $this->columnTypes($table)[$field] ?? '', $m)) {
            $codes = str_getcsv($m[1], ',', "'", '');
        }

        if ($codes !== []) {
            foreach ($codes as $code) {
                if (strcasecmp($code, $value) === 0) {
                    return $code;
                }
            }

            throw new ChangeRefused("\"{$field}\" is one of: " . implode(', ', $codes) . " — not \"{$value}\". Nothing was proposed.");
        }

        $longest = self::LONGEST["{$key}.{$field}"] ?? null;

        if ($longest && mb_strlen($value) > $longest) {
            throw new ChangeRefused("\"{$field}\" may be at most {$longest} characters; this is " . mb_strlen($value) . '. Nothing was proposed.');
        }

        return $value;
    }

    /** @var array<string,array<string,string>> */
    private array $types = [];

    /** @return array<string,string>  column => its full type, e.g. "tinyint(1)" */
    private function columnTypes(string $table): array
    {
        try {
            return $this->types[$table] ??= array_column(Schema::getColumns($table), 'type', 'name');
        } catch (\Throwable) {
            return $this->types[$table] = [];
        }
    }

    /** A class, section … given by name (or id), as the id of that one row. */
    private function idForName(string $field, string $value, ?int $orgId): int
    {
        $target = LmsDataMap::LABELS[$field];
        $pinned = $orgId && in_array('organization_id', LmsDataMap::columns($target['model']), true);
        $what   = str_replace('_id', '', $field);

        if (is_numeric($value)) {
            $query = $target['model']::query()->whereKey((int) $value);
            if ($pinned) {
                $query->where('organization_id', $orgId);
            }
            if (! $query->exists()) {
                throw new ChangeRefused("No {$what} #{$value} in this school.");
            }

            return (int) $value;
        }

        if (! $orgId && in_array('organization_id', LmsDataMap::columns($target['model']), true)) {
            throw new ChangeRefused("Name the school, so the {$what} \"{$value}\" can be found in it.");
        }

        $ids = $this->idsNamedExactly($field, $value, $orgId);

        if (count($ids) !== 1) {
            throw new ChangeRefused(count($ids) === 0
                ? "No {$what} named \"{$value}\" in this school."
                : "Several {$what}s are named \"{$value}\"; give the id from query_records instead.");
        }

        return $ids[0];
    }

    /** A value as its column holds it: 1/0 for on/off, dates as dates … */
    private function cast(string $table, string $column, mixed $value): mixed
    {
        if ($value === null || (is_string($value) && in_array(strtolower(trim($value)), ['', 'null'], true))) {
            return null;
        }

        try {
            $type = strtolower((string) Schema::getColumnType($table, $column));
        } catch (\Throwable) {
            $type = '';
        }

        $text = is_bool($value) ? ($value ? 'true' : 'false') : trim((string) $value);

        if (str_contains($type, 'int') || str_contains($type, 'bool')) {
            $flags = ['true' => 1, 'yes' => 1, 'active' => 1, 'on' => 1, 'haan' => 1, 'false' => 0, 'no' => 0, 'inactive' => 0, 'off' => 0, 'nahi' => 0];
            if (isset($flags[strtolower($text)])) {
                return $flags[strtolower($text)];
            }
            if (preg_match('/^-?\d+$/', $text)) {
                return (int) $text;
            }
            throw new ChangeRefused("\"{$column}\" holds a whole number, not \"{$text}\".");
        }

        if (preg_match('/decimal|numeric|float|double|real/', $type)) {
            if (! is_numeric(str_replace(',', '', $text))) {
                throw new ChangeRefused("\"{$column}\" holds a number, not \"{$text}\".");
            }

            return (float) str_replace(',', '', $text);
        }

        if ($type === 'date' || str_contains($type, 'datetime') || str_contains($type, 'timestamp')) {
            try {
                $at = Carbon::parse($text);
            } catch (\Throwable) {
                throw new ChangeRefused("\"{$text}\" is not a date \"{$column}\" can hold.");
            }

            return $type === 'date' ? $at->format('Y-m-d') : $at->format('Y-m-d H:i:s');
        }

        return Str::limit($text, 5000, '');
    }

    /** Columns a new row must be given: NOT NULL, no default, not filled by the database. */
    private function requiredColumns(string $modelClass): array
    {
        try {
            $columns = Schema::getColumns((new $modelClass)->getTable());
        } catch (\Throwable) {
            return [];
        }

        return array_values(array_map(
            fn (array $c) => $c['name'],
            array_filter($columns, fn (array $c) => ! $c['nullable'] && $c['default'] === null && empty($c['auto_increment'])
                && ! in_array($c['name'], ['id', 'created_at', 'updated_at'], true)),
        ));
    }

    /** The fields a change touches, as they are now (user.* from the login). */
    private function current(Model $model, array $entity, array $own, array $linked): array
    {
        $now = [];
        foreach ($own as $field) {
            $now[$field] = $model->getAttributes()[$field] ?? null;
        }

        if ($linked !== []) {
            $login = $this->login($model, $entity);
            foreach ($linked as $field) {
                $now['user.' . $field] = $login?->getAttributes()[$field] ?? null;
            }
        }

        return $now;
    }

    private function login(Model $model, array $entity): ?User
    {
        $spec = $entity['related']['user'] ?? null;
        $id   = $spec ? (int) ($model->getAttribute($spec['column']) ?? 0) : 0;

        return $id > 0 ? User::query()->whereKey($id)->whereNotIn('role', self::PLATFORM_ROLES)->first() : null;
    }

    /** What a card calls a row: its name, title … or its login's name. */
    private function name(Model $model, array $entity): string
    {
        foreach (['full_name', 'name', 'title', 'exam_name', 'route_name', 'fee_label', 'announcement_name', 'heading', 'event_name', 'book_name', 'room_name', 'topic', 'subject', 'admission_no', 'employee_id', 'email'] as $column) {
            $value = trim((string) ($model->getAttributes()[$column] ?? ''));
            if ($value !== '') {
                return Str::limit($value, 60);
            }
        }

        if ($login = $this->login($model, $entity)) {
            return Str::limit((string) $login->name, 60);
        }

        return '#' . $model->getKey();
    }

    /** A value as a card shows it: a class by its name, not its id. */
    private function show(mixed $value, string $field = ''): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if (isset(LmsDataMap::LABELS[$field]) && is_numeric($value)) {
            $target = LmsDataMap::LABELS[$field];
            $name   = $target['model']::query()->whereKey((int) $value)->value($target['column']);
            if ($name !== null && $name !== '') {
                return Str::limit((string) $name, 80);
            }
        }

        return Str::limit(is_scalar($value) ? (string) $value : json_encode($value), 80);
    }

    /** A value on the card as a person reads it, and whole: nothing is cut. */
    private function full(mixed $value, string $field, string $key, array $entity): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        if (isset(LmsDataMap::LABELS[$field])) {
            return $this->show($value, $field);
        }

        if (isset(self::CODES["{$key}.{$field}"][(string) (is_scalar($value) ? $value : '')])) {
            return self::CODES["{$key}.{$field}"][(string) $value];
        }

        $column = str_replace('user.', '', $field);
        $type   = strtolower($this->columnTypes($field === $column ? (new $entity['model'])->getTable() : 'users')[$column] ?? '');

        if ($type === 'tinyint(1)' || $type === 'boolean') {
            return $column === 'is_active' ? ($value ? 'Active' : 'Inactive') : ($value ? 'Yes' : 'No');
        }

        if (is_string($value) && preg_match('/^(\d{4}-\d{2}-\d{2})( 00:00:00)?$/', $value, $m)) {
            return Carbon::parse($m[1])->format('D, d M Y');
        }

        return Str::limit(is_scalar($value) ? (string) $value : (string) json_encode($value, JSON_UNESCAPED_UNICODE), self::PREVIEW_CHARS);
    }

    /**
     * @param  array<int,Model>  $models
     * @return array<int,string>  school id => name, for rows of several schools
     */
    private function schoolNamesOf(array $models, array $columns): array
    {
        if (! in_array('organization_id', $columns, true)) {
            return [];
        }

        return Organization::query()
            ->whereKey(array_values(array_unique(array_map(fn (Model $m) => (int) $m->getAttribute('organization_id'), $models))))
            ->pluck('name', 'id')->all();
    }

    /** "standard_id" → "Class", "user.is_active" → "Login: is active". */
    private function heading(string $field, string $key = ''): string
    {
        if ($key === 'announcements') {
            $own = ['announcement_name' => 'Title', 'announcement_content' => 'Message', 'type' => 'For'][$field] ?? null;
            if ($own) {
                return $own;
            }
        }

        $names = [
            'standard_id' => 'class', 'section_id' => 'section', 'subject_id' => 'subject',
            'student_detail_id' => 'student', 'exam_id' => 'exam', 'transportation_id' => 'route',
            'admin_employee_id' => 'employee',
        ];

        if (str_starts_with($field, 'user.')) {
            return 'Login: ' . str_replace('_', ' ', substr($field, 5));
        }

        return ucfirst(str_replace('_', ' ', $names[$field] ?? $field));
    }

    private function label(string $key, int $n): string
    {
        $label = str_replace('_', ' ', $key);

        return $n === 1 ? (Str::singular($label) ?: $label) : $label;
    }

    /** @param array<int,Model> $models */
    private function schoolOf(?int $orgId, array $models, array $columns): string
    {
        if ($orgId) {
            return $this->toolbox->schoolLabel($orgId);
        }

        return in_array('organization_id', $columns, true) ? 'Several schools' : 'SuperLMS';
    }

    /** @param array<int,Model> $models */
    private function singleOrganization(array $models, array $columns): ?int
    {
        if (! in_array('organization_id', $columns, true)) {
            return null;
        }

        $orgs = array_values(array_unique(array_map(fn (Model $m) => (int) $m->getAttribute('organization_id'), $models)));

        return count($orgs) === 1 && $orgs[0] > 0 ? $orgs[0] : null;
    }
}
