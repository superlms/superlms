<?php

namespace App\Support;

use App\Livewire\SuperAdmin\Payroll;
use App\Models\SuperAdmin\SuperAdminAttendance;
use App\Models\SuperAdmin\SuperAdminEmployee;
use App\Models\SuperAdmin\SuperAdminPayslip;
use App\Models\SuperAdmin\SuperAdminSalaryAdjustment;
use App\Models\SuperAdmin\SuperAdminSalaryPayment;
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
 * Loss of pay is Payroll's own rule: the month's first absent is a paid
 * leave, each after it cuts a day, a half day half of one; a day not marked
 * is paid.
 *
 * Once a finished month is paid or its slip given, its figures are kept
 * (super_admin_payslips), so a later raise or edit never rewrites them.
 * "Recalculate" works them out afresh.
 */
class StaffPayroll
{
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
        return Carbon::parse($month . '-01')->addMonthNoOverflow()->day(self::payDay())->startOfDay();
    }

    /** One month of one employee, worked out from its marks and extras. */
    public static function calculate(SuperAdminEmployee $emp, string $month, Collection $marks, Collection $extras): array
    {
        $base = (float) $emp->salary;
        $days = (int) Carbon::parse($month . '-01')->daysInMonth;
        $n    = $marks->map(fn ($r) => (string) $r->status)->countBy();

        $absent    = (int) ($n['absent'] ?? 0);
        $half      = (int) ($n['half_day'] ?? 0);
        $paidLeave = min($absent, Payroll::PAID_LEAVES_A_MONTH);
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
            $deductions[] = $line('Loss of Pay (' . self::days($cutDays) . ' ' . ($cutDays == 1.0 ? 'day' : 'days') . ')', $lop);
        }
        foreach (['Provident Fund' => $emp->pf, 'Professional Tax' => $emp->professional_tax, 'TDS (Income Tax)' => $emp->tds] as $label => $amount) {
            if ((float) $amount > 0) {
                $deductions[] = $line($label, $amount);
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
        $marks = SuperAdminAttendance::whereIn('super_admin_employee_id', $ids)
            ->whereDate('date', '>=', $from . '-01')
            ->whereDate('date', '<=', Carbon::parse($to . '-01')->endOfMonth()->toDateString())
            ->get()->groupBy(fn ($r) => $key($r->super_admin_employee_id, Carbon::parse($r->date)->format('Y-m')));

        $extras = $slips = collect();
        if (self::ready()) {
            $extras = SuperAdminSalaryAdjustment::whereIn('super_admin_employee_id', $ids)->whereBetween('month', [$from, $to])
                ->orderBy('id')->get()->groupBy(fn ($r) => $key($r->super_admin_employee_id, $r->month));
            $slips = SuperAdminPayslip::whereIn('super_admin_employee_id', $ids)->whereBetween('month', [$from, $to])
                ->get()->keyBy(fn ($r) => $key($r->super_admin_employee_id, $r->month));
        }

        $out = [];
        for ($m = Carbon::parse($from . '-01'); $m->format('Y-m') <= $to; $m->addMonthNoOverflow()) {
            $ym = $m->format('Y-m');
            foreach ($employees as $emp) {
                $k     = $key($emp->id, $ym);
                $live  = self::calculate($emp, $ym, $marks->get($k, collect()), $extras->get($k, collect()));
                $kept  = $slips->get($k)?->data['figures'] ?? null;
                $out[$emp->id][$ym] = ($kept ?: $live) + [
                    'fixed' => (bool) $kept,
                    'stale' => $kept && ($kept['cut_days'] != $live['cut_days'] || $kept['present'] != $live['present']),
                ];
            }
        }

        return $out;
    }

    public static function of(SuperAdminEmployee $emp, string $month): array
    {
        return self::figures(collect([$emp]), $month, $month)[$emp->id][$month];
    }

    /** Keep a finished month's figures as they are now (once). */
    public static function fix(SuperAdminEmployee $emp, string $month): void
    {
        if (!self::ready() || !self::over($month)) {
            return;
        }
        $figures = self::of($emp, $month);
        unset($figures['fixed'], $figures['stale']);

        SuperAdminPayslip::firstOrCreate(
            ['super_admin_employee_id' => $emp->id, 'month' => $month],
            ['data' => ['figures' => $figures, 'person' => self::person($emp)]]
        );
    }

    /** Work the month out afresh from today's salary, attendance and extras. */
    public static function release(int $empId, string $month): void
    {
        if (self::ready()) {
            SuperAdminPayslip::where('super_admin_employee_id', $empId)->where('month', $month)->delete();
        }
    }

    /**
     * The month's payout: a row for everyone on the payroll that month —
     * working, joined by its end, or paid in it — with what is due and by when.
     */
    public static function payout(Collection $all, string $month): Collection
    {
        $end      = Carbon::parse($month . '-01')->endOfMonth();
        $payments = SuperAdminSalaryPayment::where('month', $month)->where('status', 'paid')->get()->groupBy('super_admin_employee_id');
        $people   = $all->filter(fn ($e) => $payments->has($e->id)
            || ($e->is_active && (!$e->joining_date || Carbon::parse($e->joining_date)->lte($end))))->values();
        $figures  = self::figures($people, $month, $month);
        $due      = self::dueDate($month);

        return $people->map(function ($emp) use ($figures, $payments, $month, $due) {
            $f    = $figures[$emp->id][$month];
            $paid = round((float) $payments->get($emp->id, collect())->sum('amount'), 2);
            $left = max(0, round($f['net'] - $paid, 2));

            return [
                'emp'    => $emp,
                'f'      => $f,
                'paid'   => $paid,
                'left'   => $left,
                'extra'  => max(0, round($paid - $f['net'], 2)),
                'last'   => $payments->get($emp->id, collect())->max('payment_date'),
                'status' => match (true) {
                    $left <= 0                 => $f['net'] > 0 || $paid > 0 ? 'paid' : 'nil',
                    !self::over($month)        => 'running',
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
     * @return array<string, float>
     */
    public static function olderDues(Collection $all, string $before): array
    {
        $from = AcademicYear::start()->format('Y-m');
        $to   = Carbon::parse($before . '-01')->subMonthNoOverflow()->format('Y-m');
        $live = $all->where('is_active', true)->values();
        if ($to < $from || $live->isEmpty()) {
            return [];
        }

        $paid = SuperAdminSalaryPayment::where('status', 'paid')->whereBetween('month', [$from, $to])->get()
            ->groupBy(fn ($p) => $p->super_admin_employee_id . '|' . $p->month)->map->sum('amount');

        $out = [];
        foreach (self::figures($live, $from, $to) as $id => $months) {
            $emp    = $live->firstWhere('id', $id);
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

    /** The employee's details as the slip prints them. */
    public static function person(SuperAdminEmployee $emp): array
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

    /** @return array{0: string, 1: string} the salary slip's bytes and file name */
    public static function slip(SuperAdminEmployee $emp, string $month): array
    {
        self::fix($emp, $month);
        $kept    = self::ready() ? SuperAdminPayslip::where('super_admin_employee_id', $emp->id)->where('month', $month)->first() : null;
        $logo    = public_path('admin-image/SuperLMS logo.png');
        $data    = [
            'platform' => \App\Services\SuperAdminLedgerService::platformDetails(),
            'logoSrc'  => is_file($logo) ? $logo : null,
            'month'    => Carbon::parse($month . '-01'),
            'number'   => 'PS-' . str_replace('-', '', $month) . '-' . $emp->code,
            'f'        => $kept?->data['figures'] ?? self::of($emp, $month),
            'person'   => $kept?->data['person'] ?? self::person($emp),
            'payments' => SuperAdminSalaryPayment::where('super_admin_employee_id', $emp->id)->where('month', $month)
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
            $bytes = $draw(PdfFonts::faceCss());
        } catch (\Throwable $e) {
            logger()->warning('Salary slip fonts failed: ' . $e->getMessage());
            $bytes = $draw('');
        }

        return [$bytes, 'salary_slip_' . \Illuminate\Support\Str::slug($emp->name, '_') . '_' . str_replace('-', '_', $month) . '.pdf'];
    }
}
