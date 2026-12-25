<?php

namespace App\Services;

use App\Models\Admin\AdmissionEnquiry;
use App\Models\Admin\AdminSalaryPayment;
use App\Models\Admin\Fee\CustomFeePayment;
use App\Models\Admin\Fee\FeePayment;
use App\Models\Admin\LedgerTransaction;
use App\Models\Admin\TransportFeePayment;
use App\Models\Organization;
use App\Models\User;
use App\Support\CustomFee;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Single source of truth for the school Ledger.
 *
 * Credits  = fee payments (academic + transport + admission) + manual credits.
 * Expenses = paid staff salaries + manual expense entries.
 *
 * Automatic rows are read LIVE from their own tables (fee_payments,
 * transport_fee_payments, admission_enquiries, admin_salary_payments) and only
 * manual adjustments live in ledger_transactions — so nothing is ever double
 * counted and the numbers always reconcile with the Fee and Payroll modules.
 *
 * Each statement row is shaped like a bank line:
 *   ['date'=>Carbon, 'time'=>?string, 'sort_at'=>Carbon, 'type'=>'credit'|'expense',
 *    'amount'=>float, 'source'=>string, 'from'=>string, 'to'=>string,
 *    'mode'=>?string, 'party'=>string, 'reason'=>string, 'manual_id'=>?int,
 *    'by'=>?string]
 *
 * 'by' is whose entry it is — "Admin", "Sub-admin" or "Accounts", the role of
 * the school's user who recorded it — or null when the row does not say.
 *
 * A fee row also says what the panel's list shows of it: 'kind' (Academic,
 * Transport or Penalty) and the payer apart — 'student_name', 'father_name',
 * 'admission_no'. 'from' / 'party' / 'reason' stay as they were for the
 * statement PDF and the app.
 */
class LedgerService
{
    /** @var array<int,string> cache of org name by id, for From/To labels. */
    protected static array $orgNames = [];

    /** @var array<int,array{id: array<int,string>, name: array<string,string>}> the school's panel users, by id and by name. */
    protected static array $panelUsers = [];

    private const ROLE_LABELS = ['admin' => 'Admin', 'sub-admin' => 'Sub-admin', 'accounts' => 'Accounts'];

    /** The school's name as the rows carry it in From / To. */
    public static function schoolName(int $orgId): string
    {
        return self::orgName($orgId);
    }

    /**
     * Whose entry a row is: "Admin", "Sub-admin" or "Accounts". The tables keep
     * the recorder differently — a user id (transport fees, manual entries,
     * fees taken in the app) or the name typed into "Submitted by" / "Collected
     * by" / "Paid by", which the panels fill in with the signed-in user's own
     * name. Either is looked up among the school's panel users; anything else
     * (an online payment, a name nobody has) is left unsaid.
     */
    protected static function recordedBy(int $orgId, $who): ?string
    {
        if (!isset(self::$panelUsers[$orgId])) {
            $byId = $byName = [];
            foreach (User::where('organization_id', $orgId)->whereIn('role', array_keys(self::ROLE_LABELS))->get(['id', 'name', 'role']) as $user) {
                $label = self::ROLE_LABELS[$user->role];
                $byId[(int) $user->id] = $label;
                $name = mb_strtolower(trim((string) $user->name));
                // Two users of one name in different roles: the name alone does not say which.
                $byName[$name] = isset($byName[$name]) && $byName[$name] !== $label ? '' : $label;
            }
            self::$panelUsers[$orgId] = ['id' => $byId, 'name' => $byName];
        }

        $who = trim((string) $who);
        if ($who === '') {
            return null;
        }

        $label = ctype_digit($who)
            ? (self::$panelUsers[$orgId]['id'][(int) $who] ?? null)
            : (self::$panelUsers[$orgId]['name'][mb_strtolower($who)] ?? null);

        return $label ?: null;
    }

    /** Net balance across all time = total credits − total expenses. */
    public static function netBalance(int $orgId): float
    {
        return round(self::creditSum($orgId, null, null) - self::expenseSum($orgId, null, null), 2);
    }

    /** Balance carried forward into $start (everything strictly before it). */
    public static function openingBalance(int $orgId, ?Carbon $start): float
    {
        if (!$start) return 0.0;
        $before = $start->copy()->subDay()->endOfDay();
        return round(self::creditSum($orgId, null, $before) - self::expenseSum($orgId, null, $before), 2);
    }

    /** Sum of all credits within an (optional) inclusive date window. */
    public static function creditSum(int $orgId, ?Carbon $start, ?Carbon $end): float
    {
        $total = 0.0;

        $total += (float) self::dateScoped(
            FeePayment::where('organization_id', $orgId), 'payment_date', $start, $end
        )->sum('amount');

        if (Schema::hasTable('transport_fee_payments')) {
            $total += (float) self::dateScoped(
                TransportFeePayment::where('organization_id', $orgId), 'payment_date', $start, $end
            )->sum('amount');
        }

        // Custom Fee payments (App\Support\CustomFee) — none in a school without it.
        if (CustomFee::tracked()) {
            $total += (float) self::dateScoped(
                CustomFeePayment::where('organization_id', $orgId), 'payment_date', $start, $end
            )->sum('amount');
        }

        if (self::hasAdmissionFees()) {
            $total += (float) self::admissionQuery($orgId, $start, $end)->sum('collected_amount');
        }

        $total += (float) self::dateScoped(
            LedgerTransaction::where('organization_id', $orgId)->where('type', 'credit'), 'txn_date', $start, $end
        )->sum('amount');

        return round($total, 2);
    }

    /** Sum of all expenses within an (optional) inclusive date window. */
    public static function expenseSum(int $orgId, ?Carbon $start, ?Carbon $end): float
    {
        $total = 0.0;

        // Salaries: only those actually paid. payment_date can be null on older
        // rows, so fall back to the created date for windowing.
        $salary = AdminSalaryPayment::where('organization_id', $orgId)->where('status', 'paid');
        $salary = self::salaryDateScoped($salary, $start, $end);
        $total += (float) $salary->sum('amount');

        $total += (float) self::dateScoped(
            LedgerTransaction::where('organization_id', $orgId)->where('type', 'expense'), 'txn_date', $start, $end
        )->sum('amount');

        return round($total, 2);
    }

    /**
     * Detailed, date-ordered statement rows for a window (oldest first).
     */
    public static function entries(int $orgId, ?Carbon $start, ?Carbon $end): Collection
    {
        $rows   = collect();
        $school = self::orgName($orgId);

        // ── Fee payments (credit) ──────────────────────────────────────────
        self::dateScoped(FeePayment::where('organization_id', $orgId), 'payment_date', $start, $end)
            ->with('studentDetail:id,full_name,admission_no,father_name')
            ->orderBy('payment_date')
            ->get()
            ->each(function ($p) use ($rows, $school, $orgId) {
                $penalty = (float) ($p->penalty_amount ?? 0);
                // fee_type is academic|transport; an older blank row reads as academic.
                $label   = ucfirst((string) ($p->fee_type ?: 'academic')) . ' Fee';
                $student = self::studentLabel($p->studentDetail, $p->submitted_by ?: 'Student');
                $rows->push([
                    'date'    => Carbon::parse($p->payment_date),
                    'time'    => optional($p->created_at)->format('g:i A'),
                    'sort_at' => $p->created_at ?? Carbon::parse($p->payment_date),
                    'type'    => 'credit',
                    'amount'  => (float) $p->amount,
                    'source'  => $label,
                    'from'    => $student,
                    'to'      => $school,
                    'mode'    => $p->payment_mode,
                    'party'   => $student,
                    'reason'  => trim($label . ' collection'
                        . ($penalty > 0 ? ' (incl. penalty Rs. ' . number_format($penalty, 2) . ')' : '')
                        . ($p->receipt_number ? ' · ' . $p->receipt_number : '')),
                    'receipt' => $p->receipt_number,
                    'by'      => self::recordedBy($orgId, $p->submitted_by),
                ] + self::payer($p->studentDetail, ucfirst((string) ($p->fee_type ?: 'academic'))));
            });

        // ── Transport fee payments (credit) ────────────────────────────────
        if (Schema::hasTable('transport_fee_payments')) {
            self::dateScoped(TransportFeePayment::where('organization_id', $orgId), 'payment_date', $start, $end)
                ->with('studentDetail:id,full_name,admission_no,father_name')
                ->orderBy('payment_date')
                ->get()
                ->each(function ($p) use ($rows, $school, $orgId) {
                    $student = self::studentLabel($p->studentDetail);
                    $rows->push([
                        'date'    => Carbon::parse($p->payment_date),
                        'time'    => optional($p->created_at)->format('g:i A'),
                        'sort_at' => $p->created_at ?? Carbon::parse($p->payment_date),
                        'type'    => 'credit',
                        'amount'  => (float) $p->amount,
                        'source'  => 'Transport Fee',
                        'from'    => $student,
                        'to'      => $school,
                        'mode'    => $p->payment_mode,
                        'party'   => $student,
                        'reason'  => 'Transport fee collection'
                            . ($p->receipt_number ? ' · ' . $p->receipt_number : ''),
                        'receipt' => $p->receipt_number,
                        'by'      => self::recordedBy($orgId, $p->submitted_by),
                    ] + self::payer($p->studentDetail, 'Transport'));
                });
        }

        // ── Custom Fee payments (credit) — App\Support\CustomFee ───────────
        if (CustomFee::tracked()) {
            self::dateScoped(CustomFeePayment::where('organization_id', $orgId), 'payment_date', $start, $end)
                ->with('studentDetail:id,full_name,admission_no,father_name')
                ->orderBy('payment_date')
                ->get()
                ->each(function ($p) use ($rows, $school, $orgId) {
                    $student = self::studentLabel($p->studentDetail, $p->submitted_by ?: 'Student');
                    $rows->push([
                        'date'    => Carbon::parse($p->payment_date),
                        'time'    => optional($p->created_at)->format('g:i A'),
                        'sort_at' => $p->created_at ?? Carbon::parse($p->payment_date),
                        'type'    => 'credit',
                        'amount'  => (float) $p->amount,
                        'source'  => 'Fee',
                        'from'    => $student,
                        'to'      => $school,
                        'mode'    => $p->payment_mode,
                        'party'   => $student,
                        'reason'  => 'Fee collection' . ($p->receipt_number ? ' · ' . $p->receipt_number : ''),
                        'receipt' => $p->receipt_number,
                        'by'      => self::recordedBy($orgId, $p->submitted_by),
                    ] + self::payer($p->studentDetail, 'Fee'));
                });
        }

        // ── Admission fees (credit) ────────────────────────────────────────
        if (self::hasAdmissionFees()) {
            self::admissionQuery($orgId, $start, $end)->get()->each(function ($a) use ($rows, $school, $orgId) {
                $when = $a->fee_collected_at ?: $a->created_at;
                $rows->push([
                    'date'    => Carbon::parse($when),
                    'time'    => optional($a->created_at)->format('g:i A'),
                    'sort_at' => $a->created_at ?? Carbon::parse($when),
                    'type'    => 'credit',
                    'amount'  => (float) $a->collected_amount,
                    'source'  => 'Admission Fee',
                    'from'    => $a->student_name ?: 'Applicant',
                    'to'      => $school,
                    'mode'    => $a->payment_mode,
                    'party'   => $a->student_name ?: 'Applicant',
                    'reason'  => 'Admission fee collection'
                        . ($a->student_name ? ' · ' . $a->student_name : ''),
                    'by'      => self::recordedBy($orgId, $a->collected_by),
                    // The class applied for, for the panel's Class column.
                    'class_standard_id' => $a->standard_id ?? null,
                ]);
            });
        }

        // ── Salaries (expense) ─────────────────────────────────────────────
        $salaryQ = AdminSalaryPayment::with('employee:id,name')
            ->where('organization_id', $orgId)
            ->where('status', 'paid');
        self::salaryDateScoped($salaryQ, $start, $end)
            ->get()
            ->each(function ($s) use ($rows, $school, $orgId) {
                $when     = $s->payment_date ?: $s->created_at;
                $employee = $s->employee->name ?? 'Staff';
                $rows->push([
                    'date'    => Carbon::parse($when),
                    'time'    => optional($s->created_at)->format('g:i A'),
                    'sort_at' => $s->created_at ?? Carbon::parse($when),
                    'type'    => 'expense',
                    'amount'  => (float) $s->amount,
                    'source'  => 'Salary',
                    'from'    => $school,
                    'to'      => $employee,
                    'mode'    => $s->payment_mode,
                    'party'   => $employee,
                    'reason'  => 'Salary' . ($s->month ? ' · ' . $s->month : ''),
                    'by'      => self::recordedBy($orgId, $s->paid_by),
                ]);
            });

        // ── Manual entries (credit or expense) ─────────────────────────────
        self::dateScoped(LedgerTransaction::where('organization_id', $orgId), 'txn_date', $start, $end)
            ->orderBy('txn_date')
            ->get()
            ->each(function ($m) use ($rows, $school, $orgId) {
                if ($m->type === 'credit') {
                    $from = $m->party ?: '—';
                    $to   = $school;
                } else {
                    $from = $m->party ?: $school;
                    $to   = $m->party_to ?: '—';
                }
                $rows->push([
                    'date'      => Carbon::parse($m->txn_date),
                    'time'      => optional($m->created_at)->format('g:i A'),
                    'sort_at'   => $m->created_at ?? Carbon::parse($m->txn_date),
                    'type'      => $m->type,
                    'amount'    => (float) $m->amount,
                    'source'    => 'Manual',
                    'from'      => $from,
                    'to'        => $to,
                    'mode'      => $m->mode,
                    'party'     => $m->party ?: '—',
                    'reason'    => $m->reason ?: 'Manual entry',
                    'manual_id' => $m->id,
                    // Editable only inside the 7-day correction window.
                    'editable'  => $m->isEditable(),
                    // For credits, party_to carries the "Collected by" staff name.
                    'collected_by' => $m->type === 'credit' ? ($m->party_to ?: null) : null,
                    'by'           => self::recordedBy($orgId, $m->created_by),
                ]);
            });

        // Oldest first so a running balance reads top-to-bottom like a bank
        // statement. Tie-break on the created timestamp keeps same-day rows in
        // the order they were actually recorded.
        return $rows->sortBy([
            ['date', 'asc'],
            ['sort_at', 'asc'],
        ])->values();
    }

    /**
     * The panel's Class column (user's ask of 2026-11-25): each student's row
     * gets 'class' as the student list shows it — "CLASS 5-A", the student's
     * class and section now; an admission fee the class applied for; null for
     * the rest. Called on the rows on screen only (one page), not the window.
     */
    public static function withClasses(Collection $rows): Collection
    {
        $studentIds  = $rows->pluck('student_id')->filter()->unique()->values()->all();
        $standardIds = $rows->pluck('class_standard_id')->filter()->unique()->values()->all();

        $students = collect();
        if ($studentIds && Schema::hasColumn('student_details', 'standard_id') && Schema::hasTable('standards')) {
            $q = DB::table('student_details as sd')
                ->leftJoin('standards as st', 'st.id', '=', 'sd.standard_id')
                ->whereIn('sd.id', $studentIds)
                ->select('sd.id', 'st.name as standard');
            if (Schema::hasColumn('student_details', 'section_id') && Schema::hasTable('sections')) {
                $q->leftJoin('sections as se', 'se.id', '=', 'sd.section_id')->addSelect('se.name as section');
            }
            $students = $q->get()->keyBy('id');
        }
        $standards = $standardIds && Schema::hasTable('standards')
            ? DB::table('standards')->whereIn('id', $standardIds)->pluck('name', 'id')
            : collect();

        // As the student list writes it: the class, then the section's last letter.
        $label = function ($standard, $section = null): ?string {
            $standard = trim((string) $standard);
            if ($standard === '') {
                return null;
            }
            $letter = mb_strtoupper(mb_substr(trim((string) $section), -1));

            return $standard . ($letter !== '' ? '-' . $letter : '');
        };

        return $rows->map(function ($row) use ($students, $standards, $label) {
            $class = null;
            if (! empty($row['student_id']) && isset($students[$row['student_id']])) {
                $s     = $students[$row['student_id']];
                $class = $label($s->standard ?? null, $s->section ?? null);
            } elseif (! empty($row['class_standard_id'])) {
                $class = $label($standards[$row['class_standard_id']] ?? null);
            }
            $row['class'] = $class;

            return $row;
        });
    }

    // ── Helpers ────────────────────────────────────────────────────────────

    /** Apply an inclusive date window on a plain date column. */
    protected static function dateScoped($query, string $column, ?Carbon $start, ?Carbon $end)
    {
        if ($start) $query->whereDate($column, '>=', $start->toDateString());
        if ($end)   $query->whereDate($column, '<=', $end->toDateString());
        return $query;
    }

    /** Salary window using COALESCE(payment_date, created_at). */
    protected static function salaryDateScoped($query, ?Carbon $start, ?Carbon $end)
    {
        if ($start) {
            $query->whereRaw('DATE(COALESCE(payment_date, created_at)) >= ?', [$start->toDateString()]);
        }
        if ($end) {
            $query->whereRaw('DATE(COALESCE(payment_date, created_at)) <= ?', [$end->toDateString()]);
        }
        return $query;
    }

    /** Admission-fee credits: only rows that actually collected money. */
    protected static function admissionQuery(int $orgId, ?Carbon $start, ?Carbon $end)
    {
        $q = AdmissionEnquiry::where('organization_id', $orgId)
            ->whereNotNull('collected_amount')
            ->where('collected_amount', '>', 0);

        // Window on the collection date, falling back to created_at.
        if ($start) {
            $q->whereRaw('DATE(COALESCE(fee_collected_at, created_at)) >= ?', [$start->toDateString()]);
        }
        if ($end) {
            $q->whereRaw('DATE(COALESCE(fee_collected_at, created_at)) <= ?', [$end->toDateString()]);
        }
        return $q;
    }

    /** Guard against schema drift — the collected_* columns are lms:migrate-only. */
    protected static function hasAdmissionFees(): bool
    {
        return Schema::hasTable('admission_enquiries')
            && Schema::hasColumn('admission_enquiries', 'collected_amount');
    }

    /**
     * A fee payer reads as "Name (Admission No.)" so two students with the same
     * name are still told apart; the number is dropped when there isn't one.
     */
    protected static function studentLabel($student, string $fallback = 'Student'): string
    {
        $name = trim((string) ($student->full_name ?? ''));
        if ($name === '') {
            return $fallback;
        }

        $admission = trim((string) ($student->admission_no ?? ''));

        return $admission !== '' ? $name . ' (' . $admission . ')' : $name;
    }

    /**
     * What the panel's list shows of a fee row: the kind of fee and the payer's
     * name, father's name and admission number, each on its own (null when the
     * student is gone or the field is blank).
     */
    protected static function payer($student, string $kind): array
    {
        $text = fn ($value) => trim((string) $value) !== '' ? trim((string) $value) : null;

        return [
            'kind'         => $kind,
            'student_id'   => $student->id ?? null,
            'student_name' => $text($student->full_name ?? null),
            'father_name'  => $text($student->father_name ?? null),
            'admission_no' => $text($student->admission_no ?? null),
        ];
    }

    /** School name for the From/To labels, cached per request. */
    protected static function orgName(int $orgId): string
    {
        if (!array_key_exists($orgId, self::$orgNames)) {
            self::$orgNames[$orgId] = Organization::whereKey($orgId)->value('name') ?: 'School';
        }
        return self::$orgNames[$orgId];
    }
}
