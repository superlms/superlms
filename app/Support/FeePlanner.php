<?php

namespace App\Support;

use App\Models\AcademicSession;
use App\Models\Organization;
use App\Models\Student\StudentDetail;
use App\Models\SuperAdmin\SchoolSession;
use App\Models\SuperAdmin\SuperAdminFeePayment;
use App\Models\SuperAdmin\SuperAdminFeeStructure;
use App\Services\ActivityNotifier;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The SuperLMS fee of each school in the coming sessions, set ahead (Super
 * Admin → Session → Fee Plan) and moved from one session to the next.
 *
 * A plan is the same row the Fees screen keeps — super_admin_fee_structures,
 * one a year — so it is in force by itself the moment its session is (see
 * FeeAccess::academicYear()), and does nothing until then.
 *
 * Only sessions after the live one are changed from here; the live one's fee
 * is changed on Fees. A plan that money has come in on is never removed nor
 * turned into another kind: the database drops a plan's payments with it.
 */
class FeePlanner
{
    public const PLANS = [
        'per_student' => 'Per Student',
        'monthly'     => 'Monthly',
        'one_time'    => 'One Time',
    ];

    public const LABEL = 'Annual Platform Fee';

    // ─── Sessions ────────────────────────────────────────────────────────────

    /** The live session, then every one after it, in order. */
    public static function sessions(): Collection
    {
        $live = FeeAccess::academicYear();

        return AcademicSession::switchable()
            ->filter(fn (AcademicSession $s) => strcmp($s->feeYear(), $live) >= 0)
            ->sortBy(fn (AcademicSession $s) => $s->starts_on->timestamp)
            ->values();
    }

    /** Whether a session's fees are set from here: it comes after the live one. */
    public static function canPlan(?AcademicSession $session): bool
    {
        return $session !== null && strcmp($session->feeYear(), FeeAccess::academicYear()) > 0;
    }

    /** Whether any fee plan or payment is kept under a session's year. */
    public static function inUse(AcademicSession $session): bool
    {
        // withoutGlobalScopes: a sub super-admin of one school must not free
        // a session that another school's fee is in.
        return (bool) rescue(fn () => SuperAdminFeeStructure::withoutGlobalScopes()->forYear($session->feeYear())->exists()
            || SuperAdminFeePayment::withoutGlobalScopes()->forYear($session->feeYear())->exists(), false, false);
    }

    // ─── One plan ────────────────────────────────────────────────────────────

    /** A school's active plan of a year, as the Fees screen reads it. */
    public static function plan(int $orgId, string $year): ?SuperAdminFeeStructure
    {
        return SuperAdminFeeStructure::forOrg($orgId)->forYear($year)->active()
            ->whereIn('fee_type', ['one_time', 'per_student'])
            ->first();
    }

    /** 'per_student', 'monthly' or 'one_time' (a quarterly row from before reads as one sum, as on Fees). */
    public static function kind(SuperAdminFeeStructure $fs): string
    {
        return match (true) {
            $fs->fee_type === 'per_student'            => 'per_student',
            $fs->installment_frequency === 'monthly'   => 'monthly',
            default                                    => 'one_time',
        };
    }

    /** Money that has come in on a plan. */
    public static function received(SuperAdminFeeStructure $fs): float
    {
        return round((float) SuperAdminFeePayment::where('super_admin_fee_structure_id', $fs->id)->sum('amount'), 2);
    }

    /** A one time / monthly plan's whole sum. */
    private static function total(SuperAdminFeeStructure $fs): float
    {
        return round(!empty($fs->period_amounts)
            ? (float) array_sum($fs->period_amounts)
            : (float) ($fs->total_amount ?? $fs->amount), 2);
    }

    /** "₹90 / student" ("/ active student" when it is for those only), "₹1,000 / month", "₹12,000 / year" (months that differ: their sum). */
    public static function rate(SuperAdminFeeStructure $fs): string
    {
        $inr  = fn (float $v) => '₹' . number_format($v, fmod($v, 1.0) === 0.0 ? 0 : 2);
        $kind = self::kind($fs);

        if ($kind === 'per_student') {
            return $inr((float) $fs->amount) . ($fs->forActiveOnly() ? ' / active student' : ' / student');
        }
        if ($kind === 'monthly') {
            $months = array_unique(array_map('floatval', array_filter((array) $fs->period_amounts, fn ($v) => $v !== null && (float) $v > 0)));
            if (count($months) === 1) {
                return $inr(reset($months)) . ' / month';
            }
        }

        return $inr(self::total($fs)) . ' / year';
    }

    /** The months (or the one sum) of a year: [['key' => '2027-04', 'label' => 'Apr 2027'], …]. */
    public static function periods(string $year, string $kind): array
    {
        return (new SuperAdminFeeStructure([
            'academic_year'         => $year,
            'installment_frequency' => $kind === 'monthly' ? 'monthly' : 'yearly',
        ]))->installmentPeriods();
    }

    /**
     * Save a school's plan of a year.
     *
     * @param array{kind:string, amount?:float, months?:array<string,?float>, label?:?string, collect_from?:string, pay_from?:?string, applies_to?:string} $plan
     *        amount: a student's fee, or a One Time fee; months: a Monthly one's, null for none that month;
     *        applies_to: 'all' or 'active' — whom a Per Student fee is for
     *
     * @throws \DomainException when money has come in on a plan of another kind
     */
    public static function save(int $orgId, string $year, array $plan): SuperAdminFeeStructure
    {
        $kind    = $plan['kind'];
        $type    = $kind === 'per_student' ? 'per_student' : 'one_time';
        $student = $kind === 'per_student' && ($plan['collect_from'] ?? FeeAccess::FROM_SCHOOL) === FeeAccess::FROM_STUDENT;

        $values = [
            'standard_id' => null,
            'fee_label'   => trim((string) ($plan['label'] ?? '')) ?: self::LABEL,
            'is_active'   => true,
        ] + SuperAdminFeeStructure::appliesToValue($kind === 'per_student' && ($plan['applies_to'] ?? 'all') === 'active' ? 'active' : 'all');

        if ($kind === 'per_student') {
            $values += [
                'amount' => round((float) $plan['amount'], 2), 'total_amount' => null,
                'installment_frequency' => null, 'period_amounts' => null,
            ];
        } else {
            $amounts = $kind === 'monthly'
                ? array_map(fn ($v) => $v === null ? null : round((float) $v, 2), $plan['months'])
                : [self::periods($year, 'one_time')[0]['key'] => round((float) $plan['amount'], 2)];
            $total   = round((float) array_sum($amounts), 2);

            $values += [
                'amount' => round($total / max(1, count($amounts)), 2), 'total_amount' => $total,
                'installment_frequency' => $kind === 'monthly' ? 'monthly' : 'yearly', 'period_amounts' => $amounts,
            ];
        }

        $saved = DB::transaction(function () use ($orgId, $year, $kind, $type, $values, $student, $plan) {
            // One plan a school a year: two saves at once wait for each other here.
            Organization::whereKey($orgId)->lockForUpdate()->first(['id']);

            $now = self::plan($orgId, $year);
            if ($now && self::kind($now) !== $kind) {
                self::refuseIfPaid($now, 'change its type');
            }
            SuperAdminFeeStructure::forOrg($orgId)->forYear($year)
                ->where('fee_type', '!=', $type)->get()
                ->each(function (SuperAdminFeeStructure $other) {
                    self::refuseIfPaid($other, 'change its type');
                    $other->delete();
                });

            return SuperAdminFeeStructure::updateOrCreate(
                ['organization_id' => $orgId, 'academic_year' => $year, 'fee_type' => $type],
                SuperAdminFeeStructure::withPayFrom(
                    SuperAdminFeeStructure::withCollectFrom($values, $student ? FeeAccess::FROM_STUDENT : FeeAccess::FROM_SCHOOL),
                    $student ? ($plan['pay_from'] ?? null) : null
                )
            );
        });

        // Whom it is for may have changed: an advance on a student it is no longer for moves on, as on Fees.
        SuperAdminFeeAllocator::settle($saved);

        return $saved;
    }

    /** Take a school's plan of a year away — never one that money has come in on. */
    public static function remove(int $orgId, string $year): bool
    {
        return DB::transaction(function () use ($orgId, $year) {
            Organization::whereKey($orgId)->lockForUpdate()->first(['id']);

            $plan = self::plan($orgId, $year);
            if (!$plan) {
                return false;
            }
            self::refuseIfPaid($plan, 'remove it');

            return (bool) $plan->delete();
        });
    }

    private static function refuseIfPaid(SuperAdminFeeStructure $fs, string $to): void
    {
        $received = self::received($fs);
        if (abs($received) > 0.004 || SuperAdminFeePayment::where('super_admin_fee_structure_id', $fs->id)->exists()) {
            throw new \DomainException('₹' . number_format($received, 2) . ' has come in on this plan. To ' . $to
                . ', first delete its payments on Fees — they would be lost with it.');
        }
    }

    // ─── Moving schools to the next session ──────────────────────────────────

    /**
     * A plan as it would be in another year — for save(), or null when it
     * can't be carried (a class-wise fee from before).
     *
     * @param string $how 'same', 'rupees' (₹ more a student, a month or on the sum) or 'percent'; to the nearest rupee
     */
    public static function carry(SuperAdminFeeStructure $from, string $toYear, string $how = 'same', float $by = 0): ?array
    {
        if (!in_array($from->fee_type, ['one_time', 'per_student'], true)) {
            return null;
        }

        $raise = fn (float $v) => match (true) {
            $v <= 0            => $v,
            $how === 'rupees'  => round($v + $by),
            $how === 'percent' => round($v * (1 + $by / 100)),
            default            => $v,
        };
        $kind = self::kind($from);
        $plan = ['kind' => $kind, 'label' => $from->fee_label];

        if ($kind === 'monthly') {
            $old = (array) $from->period_amounts;
            if (!array_filter($old)) {
                return null;   // no amount a month to carry
            }

            // April to April, May to May…
            $oldKeys = array_column(self::periods((string) $from->academic_year, 'monthly'), 'key');
            foreach (array_column(self::periods($toYear, 'monthly'), 'key') as $i => $key) {
                $v = $old[$oldKeys[$i]] ?? null;
                $plan['months'][$key] = $v === null ? null : $raise((float) $v);
            }

            return $plan;
        }

        $plan['amount'] = $raise($kind === 'per_student' ? (float) $from->amount : self::total($from));
        if ($plan['amount'] <= 0) {
            return null;
        }

        return $kind === 'per_student'
            ? $plan + ['collect_from' => FeeAccess::collectFrom($from), 'applies_to' => $from->forActiveOnly() ? 'active' : 'all']
            : $plan;
    }

    /**
     * What a plan not saved yet looks like for a school of $students: its
     * rate, and what it should bring in (on its active students alone, when
     * it is for them).
     */
    public static function preview(array $plan, string $year, int $orgId, int $students): array
    {
        $months = $plan['months'] ?? [];
        $fs     = (new SuperAdminFeeStructure)->forceFill([
            'organization_id'       => $orgId,
            'applies_to'            => $plan['applies_to'] ?? 'all',
            'fee_type'              => $plan['kind'] === 'per_student' ? 'per_student' : 'one_time',
            'installment_frequency' => ['monthly' => 'monthly', 'one_time' => 'yearly'][$plan['kind']] ?? null,
            'amount'                => $plan['amount'] ?? 0,
            'total_amount'          => $plan['kind'] === 'one_time' ? $plan['amount'] : null,
            'period_amounts'        => $plan['kind'] === 'monthly' ? $months : null,
            'academic_year'         => $year,
        ]);

        return ['rate' => self::rate($fs), 'expected' => SuperAdminFeeTotals::expected($fs, $students)];
    }

    /**
     * Give schools their plan in a later session and mark them Continuing. A
     * school that already has one there keeps it. One notice for them all.
     *
     * @param array<int, array> $plans school id → plan for save()
     * @return int how many were moved
     */
    public static function move(AcademicSession $to, array $plans): int
    {
        if (!self::canPlan($to)) {
            throw new \DomainException("{$to->name} is not a coming session.");
        }

        $moved = DB::transaction(function () use ($to, $plans) {
            $moved = [];
            foreach ($plans as $orgId => $plan) {
                // Read through the user's own limits: a school they may not see is left out.
                $name = Organization::whereKey($orgId)->value('name');
                if ($name === null || self::plan((int) $orgId, $to->feeYear())) {
                    continue;
                }

                SuperAdminFeeStructure::withoutEvents(fn () => self::save((int) $orgId, $to->feeYear(), $plan));
                SchoolSession::updateOrCreate(
                    ['organization_id' => $orgId, 'academic_session_id' => $to->id],
                    ['status' => 'continuing']
                );
                $moved[] = $name;
            }

            return $moved;
        });

        FeeAccess::flush();

        if ($moved) {
            ActivityNotifier::toSuperAdmins(
                'Schools moved to ' . $to->name,
                count($moved) . (count($moved) === 1 ? ' school has' : ' schools have') . " a fee plan for {$to->name}: " . implode(', ', $moved) . '.',
                ['type' => 'school_fee_structure']
            );
        }

        return count($moved);
    }

    // ─── The table ───────────────────────────────────────────────────────────

    /**
     * Every school against every session given, read in a few queries:
     * rows (the school, its students now, and a cell a session: plan, rate,
     * expected, received, status, note) and totals a session.
     *
     * A Per Student fee is counted on the students there are now, so a coming
     * session's figure is an estimate.
     */
    public static function grid(Collection $sessions, string $search = ''): array
    {
        $years = $sessions->map(fn (AcademicSession $s) => $s->feeYear())->all();
        $orgs  = Organization::orderBy('name')->orderBy('id')->get(['id', 'name', 'logo', 'school_code', 'status']);
        $ids   = $orgs->pluck('id')->all();

        $students = StudentDetail::whereIn('organization_id', $ids ?: [0])
            ->selectRaw('organization_id, COUNT(*) as c')->groupBy('organization_id')->pluck('c', 'organization_id');
        $plans = SuperAdminFeeStructure::active()->whereIn('academic_year', $years ?: [''])
            ->whereIn('fee_type', ['one_time', 'per_student'])
            ->whereIn('organization_id', $ids ?: [0])->orderByDesc('id')->get()
            ->keyBy(fn ($fs) => $fs->organization_id . '|' . $fs->academic_year);   // the oldest wins, as plan() reads it
        $received = SuperAdminFeePayment::whereIn('academic_year', $years ?: [''])->whereIn('organization_id', $ids ?: [0])
            ->selectRaw('organization_id, academic_year, SUM(amount) as total')
            ->groupBy('organization_id', 'academic_year')->get()
            ->mapWithKeys(fn ($r) => [$r->organization_id . '|' . $r->academic_year => (float) $r->total]);
        $notes = SchoolSession::whereIn('academic_session_id', $sessions->pluck('id')->all() ?: [0])->get()
            ->keyBy(fn ($n) => $n->organization_id . '|' . $n->academic_session_id);

        $totals = $sessions->mapWithKeys(fn ($s) => [$s->id => ['expected' => 0.0, 'received' => 0.0, 'set' => 0, 'leaving' => 0.0]])->all();
        $rows   = [];

        foreach ($orgs as $org) {
            $kids = (int) ($students[$org->id] ?? 0);
            $row  = ['org' => $org, 'students' => $kids, 'cells' => []];

            foreach ($sessions as $session) {
                $key    = $org->id . '|' . $session->feeYear();
                $plan   = $plans->get($key);
                $note   = $notes->get($org->id . '|' . $session->id);
                $status = $note?->status ?? 'undecided';
                $cell   = [
                    'plan'     => $plan,
                    'kind'     => $plan ? self::kind($plan) : null,
                    'rate'     => $plan ? self::rate($plan) : null,
                    'expected' => $plan ? SuperAdminFeeTotals::expected($plan, $kids) : 0.0,
                    'received' => (float) ($received[$key] ?? 0),
                    'students_pay' => $plan ? $plan->collectsFromStudents() : false,
                    'pay_from' => $plan?->pay_from,
                    'status'   => $status,
                    'note'     => $note?->note,
                ];
                $row['cells'][$session->id] = $cell;

                $totals[$session->id]['expected'] += $cell['expected'];
                $totals[$session->id]['received'] += $cell['received'];
                $totals[$session->id]['set']      += $plan ? 1 : 0;
                $totals[$session->id]['leaving']  += $status === 'leaving' ? $cell['expected'] : 0;
            }

            $rows[] = $row;
        }

        $term = mb_strtolower(trim($search));

        return [
            'rows' => $term === '' ? $rows : array_values(array_filter($rows, fn ($r) => str_contains(
                mb_strtolower($r['org']->name . ' ' . $r['org']->school_code), $term
            ))),
            'totals'  => $totals,
            'schools' => $orgs->count(),
        ];
    }
}
