{{-- Payroll → Attendance, one person: the school Attendance's month cards
     (admin/_partials/attendance-monthcards), so both read alike (2026-12-27).
     A day nobody marked reads as such; the weekly off is a holiday. --}}
@php
    $offs  = \App\Support\StaffBiometric::settings()['weekly_offs'];
    $pct   = fn (array $n) => $n['working'] > 0 ? round(($n['present'] + 0.5 * $n['half_day']) / $n['working'] * 100) : 0;
    $blank = ['working' => 0, 'present' => 0, 'absent' => 0, 'half_day' => 0, 'leave' => 0, 'holiday' => 0];
    $sum   = $blank;
    $cards = [];
    foreach ($attMonths as $ym => $m) {
        $n = $blank;
        foreach ($m['cells'] as $i => $d) {
            if (!$d['in_period']) {
                continue;
            }
            if (!$d['marked']) {
                $d['status'] = in_array(\Carbon\Carbon::parse($d['date'])->dayOfWeek, $offs, true) ? 'holiday' : 'not_marked';
                $m['cells'][$i]['status'] = $d['status'];
            }
            if (isset($n[$d['status']])) {
                $n[$d['status']]++;
            }
            if (in_array($d['status'], ['present', 'absent', 'half_day', 'leave'], true)) {
                $n['working']++;
            }
        }
        foreach ($n as $k => $v) {
            $sum[$k] += $v;
        }
        $cards[$ym] = ['counts' => $n, 'pct' => $pct($n)] + $m;
    }
    $names = ['Sundays', 'Mondays', 'Tuesdays', 'Wednesdays', 'Thursdays', 'Fridays', 'Saturdays'];
    $foot  = $offs ? implode(', ', array_map(fn ($d) => $names[$d], $offs)) . ' off' : 'No weekly off';
@endphp
@include('livewire.admin._partials.attendance-monthcards', [
    'cards' => ['counts' => $sum + ['percent' => $pct($sum)], 'months' => $cards],
    'title' => $attPeriodLabel, 'person' => $attEmp->name, 'leave' => true, 'foot' => $foot,
])
