<?php

namespace App\Support;

use App\Models\SuperAdmin\SuperAdminAttendance;
use App\Models\SuperAdmin\SuperAdminSalaryPayment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Super Admin → Payroll → Analytics (2026-12-26): the staff, what they cost,
 * what has to go out now, what went out and when. Salaries are StaffPayroll's
 * figures, so every total agrees with the Payout tab.
 */
class StaffPayrollAnalytics
{
    public const MONTHS = 12;

    public static function build(Collection $all): array
    {
        $now    = now()->format('Y-m');
        $prev   = now()->subMonthNoOverflow()->format('Y-m');
        $from   = now()->startOfMonth()->subMonthsNoOverflow(self::MONTHS - 1);
        $active = $all->where('is_active', true)->values();
        $starts = fn ($e) => $e->joining_date
            ? Carbon::parse($e->joining_date)->format('Y-m')
            : ($e->created_at ? $e->created_at->format('Y-m') : $now);

        $payments = SuperAdminSalaryPayment::with('employee')->where('status', 'paid')
            ->orderByDesc('payment_date')->orderByDesc('id')->get();
        $paidIn   = fn (string $ym) => $payments->filter(fn ($p) => $p->payment_date?->format('Y-m') === $ym)->values();
        $sum      = fn ($c) => round((float) $c->sum('amount'), 2);

        // ── Month by month ──
        $figures = StaffPayroll::figures($active, $from->format('Y-m'), $now);
        $months  = ['labels' => [], 'salary' => [], 'paid' => [], 'out' => [], 'count' => [], 'people' => [], 'present' => []];
        $byFor   = $payments->groupBy('month');
        $marks   = SuperAdminAttendance::whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', now()->toDateString())->get(['super_admin_employee_id', 'date', 'status']);
        $marksBy = $marks->groupBy(fn ($r) => Carbon::parse($r->date)->format('Y-m'));
        for ($m = $from->copy(); $m->format('Y-m') <= $now; $m->addMonthNoOverflow()) {
            $ym  = $m->format('Y-m');
            $net = 0.0;
            foreach ($active as $e) {
                $net += $starts($e) <= $ym ? $figures[$e->id][$ym]['net'] : 0;
            }
            $gone = $paidIn($ym);
            $months['labels'][]  = $m->format('M y');
            $months['salary'][]  = $net;
            $months['paid'][]    = $sum($byFor->get($ym, collect()));
            $months['out'][]     = $sum($gone);
            $months['count'][]   = $gone->count();
            $months['people'][]  = $active->filter(fn ($e) => $starts($e) <= $ym)->count();
            $months['present'][] = self::presentPct($marksBy->get($ym, collect()));
        }

        // ── What is due now: the month over, and older ones still open ──
        $rows  = StaffPayroll::payout($all, $prev);
        $older = StaffPayroll::olderDues($all, $prev);
        $left  = (float) $rows->sum('left');

        // ── The month running ──
        $soFar = 0.0;
        $full  = 0.0;
        foreach ($active as $e) {
            if ($starts($e) <= $now) {
                $soFar += StaffPayroll::soFar($figures[$e->id][$now]);
                $full  += $figures[$e->id][$now]['net'];
            }
        }

        // ── The days money went out ──
        $days = $payments->filter(fn ($p) => $p->payment_date && $p->payment_date->gte($from))
            ->groupBy(fn ($p) => $p->payment_date->format('Y-m-d'))->sortKeys();

        // ── Where the salary goes, and what is cut from it (the month over) ──
        $heads = ['earnings' => [], 'deductions' => []];
        foreach ($rows as $r) {
            foreach ($heads as $kind => $_) {
                foreach ($r['f'][$kind] as $x) {
                    $label = preg_replace('/^Loss of Pay.*/', 'Loss of Pay', $x['label']);
                    $heads[$kind][$label] = ($heads[$kind][$label] ?? 0) + $x['amount'];
                }
            }
        }

        // ── Attendance of the running month, day by day ──
        $daily = ['labels' => [], 'present' => [], 'half_day' => [], 'absent' => [], 'leave' => []];
        $thisM = $marksBy->get($now, collect())->groupBy(fn ($r) => (int) Carbon::parse($r->date)->format('j'));
        for ($d = 1; $d <= now()->day; $d++) {
            $n = $thisM->get($d, collect())->countBy('status');
            $daily['labels'][] = $d;
            foreach (['present', 'half_day', 'absent', 'leave'] as $s) {
                $daily[$s][] = (int) ($n[$s] ?? 0);
            }
        }
        $today = $thisM->get(now()->day, collect())->countBy('status');

        $modes = ['bank_transfer' => 'Bank Transfer', 'online' => 'UPI / Online', 'cash' => 'Cash', 'cheque' => 'Cheque'];

        return [
            'prev'      => $prev,
            'prevLabel' => Carbon::parse($prev . '-01')->format('F Y'),
            'due'       => StaffPayroll::dueDate($prev),
            'nextDue'   => StaffPayroll::dueDate($now),
            'people'    => ['all' => $all->count(), 'active' => $active->count(), 'left' => $all->count() - $active->count(),
                'new' => $active->filter(fn ($e) => $starts($e) === $now)->count()],
            'bill'      => (float) $active->sum('salary'),
            'highest'   => (float) $active->max('salary'),
            'lowest'    => (float) $active->min('salary'),
            'average'   => $active->count() ? (float) $active->avg('salary') : 0.0,
            'types'     => $active->groupBy('type')->map(fn ($g) => ['n' => $g->count(), 'salary' => (float) $g->sum('salary')])->sortByDesc('salary')->all(),
            'top'       => $active->sortByDesc('salary')->take(8)->values(),
            'months'    => $months,
            'net'       => (float) $rows->sum(fn ($r) => $r['f']['net']),
            'netPaid'   => (float) $rows->sum('paid'),
            'left'      => $left,
            'toPay'     => $rows->where('left', '>', 0)->sortByDesc('left')->values(),
            'older'     => $older,
            'olderSum'  => (float) array_sum($older),
            'dueNow'    => $left + (float) array_sum($older),
            'settled'   => $rows->where('left', '<=', 0)->count(),
            'rows'      => $rows->count(),
            'soFar'     => $soFar,
            'full'      => $full,
            'thisMonth' => $paidIn($now),
            'lastMonth' => $paidIn($prev),
            'recent'    => $payments->take(10)->values(),
            'yearPaid'  => $sum($payments->filter(fn ($p) => $p->payment_date?->gte(AcademicYear::start()))),
            'modes'     => $payments->groupBy('payment_mode')->map(fn ($g, $k) => ['label' => $modes[$k] ?? ucfirst((string) $k), 'value' => $sum($g)])->sortByDesc('value')->values()->all(),
            'heads'     => array_map(fn ($h) => collect($h)->sortDesc()->all(), $heads),
            'today'     => ['present' => (int) ($today['present'] ?? 0), 'half' => (int) ($today['half_day'] ?? 0), 'absent' => (int) ($today['absent'] ?? 0), 'leave' => (int) ($today['leave'] ?? 0)],
            'charts'    => [
                'months' => $months,
                'days'   => [
                    'labels' => $days->keys()->map(fn ($d) => Carbon::parse($d)->format('j M'))->all(),
                    'full'   => $days->keys()->map(fn ($d) => Carbon::parse($d)->format('l, d M Y'))->all(),
                    'data'   => $days->map($sum)->values()->all(),
                    'names'  => $days->map(fn ($g) => $g->take(6)->map(fn ($p) => ($p->employee?->name ?? 'Staff') . ' · ₹' . number_format((float) $p->amount, 0))->values()->all())->values()->all(),
                ],
                'daily'  => $daily,
            ],
        ];
    }

    /** Present days of the days marked, holidays left out; a half day counts half; nothing marked is no figure. */
    private static function presentPct(Collection $marks): ?float
    {
        $n    = $marks->countBy('status');
        $work = ($n['present'] ?? 0) + ($n['half_day'] ?? 0) + ($n['absent'] ?? 0) + ($n['leave'] ?? 0);

        return $work > 0 ? round((($n['present'] ?? 0) + 0.5 * ($n['half_day'] ?? 0)) / $work * 100, 1) : null;
    }
}
