<?php

namespace App\Support;

use App\Livewire\SuperAdmin\Payroll;
use App\Models\SuperAdmin\SuperAdminAttendance;
use App\Models\SuperAdmin\SuperAdminEmployee;
use App\Models\SuperAdmin\SuperAdminEmployeeDocument;
use App\Models\SuperAdmin\SuperAdminPayslip;
use App\Models\SuperAdmin\SuperAdminSalaryAdjustment;
use App\Models\SuperAdmin\SuperAdminSalaryChange;
use App\Models\SuperAdmin\SuperAdminSalaryPayment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * What SuperLMS owes its own staff, month by month (Super Admin → Payroll).
 *
 *   Earnings   = the monthly salary (its break-up, when given) + the month's
 *                extra earnings (bonus, incentive …)
 *   Deductions = loss of pay by attendance + PF, professional tax and TDS set
 *                on the employee + the month's extra deductions (advance …)
 *   Net pay    = earnings − deductions
 *
 * Loss of pay is Payroll's own rule: the month's first absents (one, or as
 * many as Payroll Settings give) are paid leaves, each after them cuts a day,
 * a half day half of one; a day not marked is paid.
 *
 * Once a finished month is paid or its slip given, its figures are kept
 * (super_admin_payslips), so a later raise or edit never rewrites them.
 * "Recalculate" works them out afresh.
 */
class StaffPayroll
{
    // ── Whose payroll it is ─────────────────────────────────────────────────
    // A school's (Admin → Payroll) is App\Support\SchoolPayroll: the same sums
    // over its own people. Everything that differs is in this block.

    /** The employee's key on every record. */
    public const KEY = 'super_admin_employee_id';

    /** Salaries sent through Razorpay, and the office's own biometric machine. */
    public const TRANSFERS = true;
    public const MACHINE   = true;

    /** Where the employees' documents are kept (S3, private). */
    public const DOCS = 'superadmin/payroll/documents/';

    public const PLACE = 'company';

    protected const MODELS = [
        'payments'    => SuperAdminSalaryPayment::class,
        'adjustments' => SuperAdminSalaryAdjustment::class,
        'payslips'    => SuperAdminPayslip::class,
        'changes'     => SuperAdminSalaryChange::class,
        'documents'   => SuperAdminEmployeeDocument::class,
    ];

    public static function staff(): Builder
    {
        return SuperAdminEmployee::query();
    }

    /** Its records of a kind (MODELS), and only its own. */
    public static function rows(string $kind): Builder
    {
        return (static::MODELS[$kind])::query();
    }

    /** What a new record carries beside the employee. */
    public static function own(): array
    {
        return [];
    }

    public static function ofType(Collection $people, string $type): Collection
    {
        return $people->where('type', $type);
    }

    /** The marked days of these people between two dates: plain rows of emp_id, date, status and note. */
    public static function marks(Collection $employees, string $from, string $to): Collection
    {
        return SuperAdminAttendance::whereIn('super_admin_employee_id', $employees->pluck('id')->all())
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->toBase()->get(['super_admin_employee_id as emp_id', 'date', 'status', 'note']);
    }

    /** @return list<int> 0 Sunday … 6 Saturday */
    public static function weeklyOffs(): array
    {
        return StaffBiometric::settings()['weekly_offs'];
    }

    /** Late after, and the punch-out time: null where nobody is told late. */
    public static function clock(): array
    {
        $s = StaffBiometric::settings();

        return ['late_after' => $s['late_after'], 'punch_out' => $s['punch_out']];
    }

    /** Employee id => what is on its way to them through Razorpay for the month. */
    protected static function goingIn(string $month)
    {
        return SalaryPayouts::goingIn($month);
    }

    /** The salary slip's head. */
    protected static function letterhead(): array
    {
        $logo    = public_path('admin-image/SuperLMS logo.png');
        $company = \App\Services\SuperAdminLedgerService::platformDetails();

        return [
            'platform' => ['cin' => static::cin($company['cin'])] + $company,
            'logoSrc'  => is_file($logo) ? $logo : null,
        ];
    }

    /** Whether the employees have the pay fields (HRA … UAN) yet. */
    public static function payFieldsReady(): bool
    {
        return StaffBiometric::ready();
    }

    // ── The sums ────────────────────────────────────────────────────────────

    /** Whether the tables are there (not yet, for a moment, during a deploy). */
    public static function ready(): bool
    {
        $key = 'staff.payroll.ready';
        if (!app()->bound($key)) {
            try {
                $has = Schema::hasTable('super_admin_payslips') && Schema::hasTable('super_admin_salary_adjustments');
            } catch (\Throwable $e) {
                $has = false;
            }
            app()->instance($key, $has);
        }

        return (bool) app($key);
    }

    /** The employee's own heads in the split, and the documents kept for them (2026-12-26, later). */
    public static function splitReady(): bool
    {
        return static::has('staff.payroll.split', fn () => Schema::hasColumn('super_admin_employees', 'salary_split'));
    }

    public static function docsReady(): bool
    {
        return static::has('staff.payroll.docs', fn () => Schema::hasTable('super_admin_employee_documents'));
    }

    /** Increments and decrements, each from a month on. */
    public static function changesReady(): bool
    {
        return static::has('staff.payroll.changes', fn () => Schema::hasTable('super_admin_salary_changes'));
    }

    /** Absents a month that cost nothing (Payroll Settings). */
    public static function paidLeaves(): int
    {
        return min(31, max(0, (int) (Platform::get('payroll_paid_leaves') ?? Payroll::PAID_LEAVES_A_MONTH)));
    }

    /**
     * The monthly salary in a month: the one before the first change that
     * starts later, or today's. $changes: this person's, oldest first.
     */
    public static function salaryIn(Model $emp, string $month, ?Collection $changes = null): float
    {
        $changes ??= static::changesReady()
            ? static::rows('changes')->where(static::KEY, $emp->id)->orderBy('id')->get() : collect();
        $later = $changes->first(fn ($c) => $c->from_month > $month);

        return (float) ($later ? $later->old_salary : $emp->salary);
    }

    protected static function has(string $key, \Closure $check): bool
    {
        if (!app()->bound($key)) {
            try {
                $has = $check();
            } catch (\Throwable $e) {
                $has = false;
            }
            app()->instance($key, $has);
        }

        return (bool) app($key);
    }

    /** @return list<array{kind: string, label: string, amount: float}> */
    public static function ownHeads(Model $emp): array
    {
        $list = is_array($emp->salary_split) ? $emp->salary_split : [];

        return array_values(array_filter($list, fn ($x) => is_array($x) && isset($x['kind'], $x['label'], $x['amount']) && (float) $x['amount'] > 0));
    }

    /** The running month's salary earned by today: a day's pay for each day gone, less the days cut. */
    public static function soFar(array $f): float
    {
        return (float) max(0, round($f['per_day'] * (min(now()->day, $f['days']) - $f['cut_days'])));
    }

    /**
     * A new split goes on the slips already kept too, where it changes nobody's
     * money: the same salary, and either nothing paid yet or the same net pay.
     */
    public static function resplit(Model $emp): void
    {
        if (!static::ready()) {
            return;
        }
        $paid = static::rows('payments')->where(static::KEY, $emp->id)->where('status', 'paid')->pluck('month')->flip();
        foreach (static::rows('payslips')->where(static::KEY, $emp->id)->get() as $slip) {
            $f = $slip->data['figures'];
            if ((float) $f['base'] !== (float) $emp->salary) {
                continue;
            }
            $marks  = static::marks(collect([$emp]), $slip->month . '-01', Carbon::parse($slip->month . '-01')->endOfMonth()->toDateString());
            $extras = static::rows('adjustments')->where(static::KEY, $emp->id)->where('month', $slip->month)->orderBy('id')->get();
            $new    = static::calculate($emp, $slip->month, $marks, $extras);
            if (!$paid->has($slip->month) || $new['net'] == $f['net']) {
                $slip->update(['data' => ['figures' => $new, 'person' => static::person($emp)]]);
            }
        }
    }

    public static function isMonth(?string $month): bool
    {
        return (bool) preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', (string) $month);
    }

    /** A month that is over: it can be paid in full and its slip given. */
    public static function over(string $month): bool
    {
        return $month < now()->format('Y-m');
    }

    /** The day of the next month salaries are paid by. */
    public static function payDay(): int
    {
        return min(28, max(1, (int) (Platform::get('payroll_pay_day') ?? 7)));
    }

    public static function dueDate(string $month): Carbon
    {
        return Carbon::parse($month . '-01')->addMonthNoOverflow()->day(static::payDay())->startOfDay();
    }

    /** One month of one employee, worked out from its marks and extras. */
    public static function calculate(Model $emp, string $month, Collection $marks, Collection $extras, ?float $salary = null): array
    {
        $base = $salary ?? (float) $emp->salary;
        $days = (int) Carbon::parse($month . '-01')->daysInMonth;
        $n    = $marks->map(fn ($r) => (string) $r->status)->countBy();

        $absent    = (int) ($n['absent'] ?? 0);
        $half      = (int) ($n['half_day'] ?? 0);
        $paidLeave = min($absent, static::paidLeaves());
        $cutDays   = ($absent - $paidLeave) + 0.5 * $half;
        $perDay    = $days > 0 ? $base / $days : 0;
        $byDays    = max(0, round($base - $cutDays * $perDay));
        $lop       = max(0, $base - $byDays);

        // The break-up: what is not named is the basic salary.
        $parts = array_filter([
            'House Rent Allowance' => (float) $emp->hra,
            'Conveyance Allowance' => (float) $emp->conveyance,
            'Special Allowance'    => (float) $emp->special_allowance,
        ], fn ($v) => $v > 0);
        $own = static::ownHeads($emp);
        foreach ($own as $x) {
            if ($x['kind'] === 'earning') {
                $parts[$x['label']] = ($parts[$x['label']] ?? 0) + (float) $x['amount'];
            }
        }
        if (array_sum($parts) > $base) {
            $parts = [];
        }
        $line     = fn ($label, $amount) => ['label' => $label, 'amount' => round((float) $amount, 2)];
        $earnings = [$line('Basic Salary', $base - array_sum($parts))];
        foreach ($parts as $label => $amount) {
            $earnings[] = $line($label, $amount);
        }

        $deductions = [];
        if ($lop > 0) {
            $deductions[] = $line('Loss of Pay (' . static::days($cutDays) . ' ' . ($cutDays == 1.0 ? 'day' : 'days') . ')', $lop);
        }
        foreach (['Provident Fund' => $emp->pf, 'Professional Tax' => $emp->professional_tax, 'TDS (Income Tax)' => $emp->tds] as $label => $amount) {
            if ((float) $amount > 0) {
                $deductions[] = $line($label, $amount);
            }
        }
        foreach ($own as $x) {
            if ($x['kind'] === 'deduction') {
                $deductions[] = $line($x['label'], $x['amount']);
            }
        }
        foreach ($extras as $x) {
            $x->kind === 'earning'
                ? $earnings[] = $line($x->label, $x->amount)
                : $deductions[] = $line($x->label, $x->amount);
        }

        $gross = round(array_sum(array_column($earnings, 'amount')), 2);
        $cut   = round(array_sum(array_column($deductions, 'amount')), 2);

        return [
            'base'       => $base,
            'days'       => $days,
            'present'    => (int) ($n['present'] ?? 0),
            'absent'     => $absent,
            'half'       => $half,
            'leave'      => (int) ($n['leave'] ?? 0),
            'paid_leave' => $paidLeave,
            'cut_days'   => (float) $cutDays,
            'paid_days'  => (float) max(0, $days - $cutDays),
            'per_day'    => (float) $perDay,
            'lop'        => (float) $lop,
            'by_days'    => (float) $byDays,
            'earnings'   => $earnings,
            'deductions' => $deductions,
            'gross'      => $gross,
            'cut'        => $cut,
            'net'        => (float) max(0, round($gross - $cut)),
        ];
    }

    /** "2", "1.5" */
    public static function days(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
    }

    /**
     * These employees' figures for the months from $from to $to, each with
     * 'fixed' (kept on its slip) and 'stale' (attendance changed since).
     *
     * @return array<int, array<string, array>> [employee id][month]
     */
    public static function figures(Collection $employees, string $from, string $to): array
    {
        $ids   = $employees->pluck('id')->all();
        $key   = fn ($id, $month) => $id . '|' . $month;
        $marks = static::marks($employees, $from . '-01', Carbon::parse($to . '-01')->endOfMonth()->toDateString())
            ->groupBy(fn ($r) => $key($r->emp_id, substr((string) $r->date, 0, 7)));

        $extras = $slips = collect();
        if (static::ready()) {
            $extras = static::rows('adjustments')->whereIn(static::KEY, $ids)->whereBetween('month', [$from, $to])
                ->orderBy('id')->get()->groupBy(fn ($r) => $key($r->{static::KEY}, $r->month));
            $slips = static::rows('payslips')->whereIn(static::KEY, $ids)->whereBetween('month', [$from, $to])
                ->get()->keyBy(fn ($r) => $key($r->{static::KEY}, $r->month));
        }

        $changes = static::changesReady()
            ? static::rows('changes')->whereIn(static::KEY, $ids)->orderBy('id')->get()->groupBy(static::KEY) : collect();

        $out = [];
        for ($m = Carbon::parse($from . '-01'); $m->format('Y-m') <= $to; $m->addMonthNoOverflow()) {
            $ym = $m->format('Y-m');
            foreach ($employees as $emp) {
                $k     = $key($emp->id, $ym);
                $live  = static::calculate($emp, $ym, $marks->get($k, collect()), $extras->get($k, collect()), static::salaryIn($emp, $ym, $changes->get($emp->id, collect())));
                $kept  = $slips->get($k)?->data['figures'] ?? null;
                $out[$emp->id][$ym] = ($kept ?: $live) + [
                    'fixed' => (bool) $kept,
                    'stale' => $kept && ($kept['absent'] != $live['absent'] || $kept['half'] != $live['half'] || $kept['present'] != $live['present']),
                ];
            }
        }

        return $out;
    }

    /**
     * One person's salary account: every month from 1 April of the running
     * session (or the month they joined, when that is later) to this month —
     * the attendance marked in it, the salary it works out to, and what was
     * paid against it — with the totals. The running month is worked out on
     * what is marked so far.
     */
    public static function account(Model $emp): array
    {
        $start = AcademicYear::start()->startOfMonth();
        if ($emp->joining_date) {
            $joined = Carbon::parse($emp->joining_date)->startOfMonth();
            if ($joined->gt($start) && $joined->lte(now())) {
                $start = $joined;
            }
        }
        $now = now()->startOfMonth();

        // Each month as the Payout tab and the salary slip have it.
        $figures = static::figures(collect([$emp]), $start->format('Y-m'), $now->format('Y-m'))[$emp->id] ?? [];

        // What was paid, by the month it is recorded against.
        $payments = static::rows('payments')->where(static::KEY, $emp->id)
            ->where('status', 'paid')
            ->orderBy('payment_date')->orderBy('id')
            ->get()->groupBy('month');

        $months = [];
        $totalPayable = $totalPaid = 0.0;
        for ($m = $start->copy(); $m->lte($now); $m->addMonthNoOverflow()) {
            $ym   = $m->format('Y-m');
            $b    = $figures[$ym];
            $paid = $payments->get($ym, collect());

            $months[] = [
                'ym'         => $ym,
                'label'      => $m->format('F Y'),
                'running'    => $m->equalTo($now),
                'base'       => $b['base'],
                'present'    => $b['present'],
                'absent'     => $b['absent'],
                'half'       => $b['half'],
                'leave'      => $b['leave'],
                'payable'    => (float) $b['net'],
                'paid_leave' => $b['paid_leave'],
                'cut_days'   => $b['cut_days'],
                'per_day'    => (float) $b['per_day'],
                'deduction'  => (float) $b['lop'],
                'gross'      => (float) $b['gross'],
                'cut'        => (float) $b['cut'],
                'earnings'   => $b['earnings'],
                'deductions' => $b['deductions'],
                'days'       => $b['days'],
                'paid_days'  => (float) $b['paid_days'],
                'fixed'      => $b['fixed'],
                'stale'      => $b['stale'],
                'so_far'     => static::soFar($b),
                'paid'       => (float) $paid->sum('amount'),
                'payments'   => $paid->map(fn ($p) => [
                    'id'     => $p->id,
                    'amount' => (float) $p->amount,
                    'date'   => $p->payment_date?->format('d M Y') ?? '—',
                    'from'   => $p->paid_by,
                    'remark' => $p->remark,
                    'mode'   => $p->payment_mode,
                    'ref'    => $p->transaction_id,
                ])->values()->all(),
            ];

            $totalPayable += (float) $b['net'];
            $totalPaid    += (float) $paid->sum('amount');
        }

        return [
            'months'  => array_reverse($months),   // this month on top
            'payable' => $totalPayable,
            'paid'    => $totalPaid,
            'balance' => $totalPayable - $totalPaid,
        ];
    }

    public static function of(Model $emp, string $month): array
    {
        return static::figures(collect([$emp]), $month, $month)[$emp->id][$month];
    }

    /** Keep a finished month's figures as they are now (once). */
    public static function fix(Model $emp, string $month): void
    {
        if (!static::ready() || !static::over($month)) {
            return;
        }
        $figures = static::of($emp, $month);
        unset($figures['fixed'], $figures['stale']);

        static::rows('payslips')->firstOrCreate(
            [static::KEY => $emp->id, 'month' => $month],
            ['data' => ['figures' => $figures, 'person' => static::person($emp)]] + static::own()
        );
    }

    /** Work the month out afresh from today's salary, attendance and extras. */
    public static function release(int $empId, string $month): void
    {
        if (static::ready()) {
            static::rows('payslips')->where(static::KEY, $empId)->where('month', $month)->delete();
        }
    }

    /**
     * The month's payout: a row for everyone on the payroll that month —
     * working, joined by its end, or paid in it — with what is due and by when.
     * $figures: everyone's, already worked out for this month among others.
     */
    public static function payout(Collection $all, string $month, ?array $figures = null): Collection
    {
        $end      = Carbon::parse($month . '-01')->endOfMonth();
        $payments = static::rows('payments')->where('month', $month)->where('status', 'paid')->get()->groupBy(static::KEY);
        $people   = $all->filter(fn ($e) => $payments->has($e->id)
            || ($e->is_active && (!$e->joining_date || Carbon::parse($e->joining_date)->lte($end))))->values();
        $figures ??= static::figures($people, $month, $month);
        $due      = static::dueDate($month);
        $going    = static::goingIn($month);

        return $people->map(function ($emp) use ($figures, $payments, $month, $due, $going) {
            $f    = $figures[$emp->id][$month];
            $paid = round((float) $payments->get($emp->id, collect())->sum('amount'), 2);
            $left = max(0, round($f['net'] - $paid, 2));

            return [
                'emp'    => $emp,
                'f'      => $f,
                'paid'   => $paid,
                'left'   => $left,
                'going'  => (float) ($going[$emp->id] ?? 0),       // on its way through Razorpay
                'extra'  => max(0, round($paid - $f['net'], 2)),
                'last'   => $payments->get($emp->id, collect())->max('payment_date'),
                'status' => match (true) {
                    $left <= 0                 => $f['net'] > 0 || $paid > 0 ? 'paid' : 'nil',
                    !static::over($month)        => 'running',
                    now()->startOfDay()->gt($due) => 'overdue',
                    $paid > 0                  => 'part',
                    default                    => 'due',
                },
            ];
        });
    }

    /**
     * What is still unpaid from the finished months before this one, month =>
     * amount. An employee counts from the month they joined, and no earlier
     * than the month before they were added here: what was paid before Payroll
     * knew them is not a due.
     *
     * @param  array|null  $figures  everyone's, already worked out from the session's start to that month
     * @return array<string, float>
     */
    public static function olderDues(Collection $all, string $before, ?array $figures = null): array
    {
        $from = AcademicYear::start()->format('Y-m');
        $to   = Carbon::parse($before . '-01')->subMonthNoOverflow()->format('Y-m');
        $live = $all->where('is_active', true)->values();
        if ($to < $from || $live->isEmpty()) {
            return [];
        }

        $paid = static::rows('payments')->where('status', 'paid')->whereBetween('month', [$from, $to])->get()
            ->groupBy(fn ($p) => $p->{static::KEY} . '|' . $p->month)->map->sum('amount');

        $out = [];
        $figures ??= static::figures($live, $from, $to);
        foreach ($live as $emp) {
            $id     = $emp->id;
            $months = array_filter($figures[$id] ?? [], fn ($ym) => $ym >= $from && $ym <= $to, ARRAY_FILTER_USE_KEY);
            $starts = max(
                $emp->joining_date ? Carbon::parse($emp->joining_date)->format('Y-m') : $from,
                $emp->created_at ? $emp->created_at->copy()->subMonthNoOverflow()->format('Y-m') : $from,
            );
            foreach ($months as $ym => $f) {
                $left = $f['net'] - (float) ($paid[$id . '|' . $ym] ?? 0);
                if ($ym >= $starts && $left > 0) {
                    $out[$ym] = ($out[$ym] ?? 0) + $left;
                }
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * The months up to this one, oldest first, for the Payout tab's cards and
     * chart: what was to be paid, what was, what is left, and who is settled.
     *
     * @param  array  $figures  everyone's for those months
     */
    public static function trend(Collection $all, string $month, array $figures, int $months = 6): array
    {
        $first = Carbon::parse($month . '-01')->subMonthsNoOverflow($months - 1);
        $paid  = static::rows('payments')->where('status', 'paid')->whereBetween('month', [$first->format('Y-m'), $month])->toBase()
            ->get([static::KEY, 'month', 'amount'])->groupBy(fn ($p) => $p->{static::KEY} . '|' . $p->month)->map(fn ($g) => (float) $g->sum('amount'));
        $out   = ['labels' => [], 'net' => [], 'paid' => [], 'left' => [], 'settled' => []];
        for ($m = $first; $m->format('Y-m') <= $month; $m->addMonthNoOverflow()) {
            $ym  = $m->format('Y-m');
            $end = $m->copy()->endOfMonth();
            $net = $gone = $left = $settled = 0;
            foreach ($all as $e) {
                $got = $paid[$e->id . '|' . $ym] ?? null;
                if ($got === null && !($e->is_active && (!$e->joining_date || Carbon::parse($e->joining_date)->lte($end)))) {
                    continue;
                }
                $due      = max(0, round($figures[$e->id][$ym]['net'] - (float) $got, 2));
                $net     += $figures[$e->id][$ym]['net'];
                $gone    += (float) $got;
                $left    += $due;
                $settled += $due <= 0 ? 1 : 0;
            }
            foreach (['labels' => $m->format('M y'), 'net' => $net, 'paid' => $gone, 'left' => $left, 'settled' => $settled] as $k => $v) {
                $out[$k][] = $v;
            }
        }

        return $out;
    }

    /** The company's CIN: Profile → Platform Details, or About App's when none is given there. */
    protected static function cin(string $saved): string
    {
        if ($saved !== '') {
            return $saved;
        }
        try {
            return trim((string) \App\Models\AboutApp::query()->value('company_cin'));
        } catch (\Throwable $e) {
            return '';
        }
    }

    /** The employee's details as the slip prints them. */
    public static function person(Model $emp): array
    {
        return [
            'name'        => (string) $emp->name,
            'code'        => $emp->code,
            'designation' => (string) $emp->designation,
            'type'        => ucfirst((string) $emp->type),
            'joining'     => $emp->joining_date ? Carbon::parse($emp->joining_date)->format('d M Y') : '',
            'pan'         => (string) $emp->pan,
            'uan'         => (string) $emp->uan,
            'bank'        => (string) $emp->bank_name,
            'account'     => (string) $emp->bank_account_no,
            'ifsc'        => (string) $emp->bank_ifsc,
        ];
    }

    /** The slip's Total Working Days: the month without the weekly offs and the holidays marked. */
    public static function workDays(Model $emp, string $month): int
    {
        $first = Carbon::parse($month . '-01');
        $offs  = static::weeklyOffs();
        $free  = static::marks(collect([$emp]), $first->toDateString(), $first->copy()->endOfMonth()->toDateString())->where('status', 'holiday')
            ->pluck('date')->map(fn ($d) => (int) Carbon::parse($d)->format('j'))->all();

        $n = 0;
        for ($d = 1; $d <= $first->daysInMonth; $d++) {
            $n += in_array($first->copy()->day($d)->dayOfWeek, $offs, true) || in_array($d, $free, true) ? 0 : 1;
        }

        return $n;
    }

    /** @return array{0: string, 1: string} the salary slip's bytes and file name */
    public static function slip(Model $emp, string $month): array
    {
        static::fix($emp, $month);
        $kept    = static::ready() ? static::rows('payslips')->where(static::KEY, $emp->id)->where('month', $month)->first() : null;
        $data    = static::letterhead() + [
            'month'    => Carbon::parse($month . '-01'),
            'number'   => 'PS-' . str_replace('-', '', $month) . '-' . $emp->code,
            'f'        => $kept?->data['figures'] ?? static::of($emp, $month),
            'workDays' => static::workDays($emp, $month),
            'person'   => $kept?->data['person'] ?? static::person($emp),
            'payments' => static::rows('payments')->where(static::KEY, $emp->id)->where('month', $month)
                ->where('status', 'paid')->orderBy('payment_date')->orderBy('id')->get(),
        ];

        $draw = fn (string $fontCss) => \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.super-admin.salary-slip', $data + compact('fontCss'))
            ->setPaper('a4', 'portrait')
            ->setOption('dpi', 96)
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isFontSubsettingEnabled', true)
            ->setOption('fontDir', PdfFonts::cacheDir())
            ->setOption('fontCache', PdfFonts::cacheDir())
            ->setOption('defaultFont', 'DejaVu Sans')
            ->output();
        try {
            $bytes = $draw(PdfFonts::siteCss());
        } catch (\Throwable $e) {
            logger()->warning('Salary slip fonts failed: ' . $e->getMessage());
            $bytes = $draw('');
        }

        return [$bytes, 'salary_slip_' . \Illuminate\Support\Str::slug($emp->name, '_') . '_' . str_replace('-', '_', $month) . '.pdf'];
    }
}
