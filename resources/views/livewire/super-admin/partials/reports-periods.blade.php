{{-- Reports: one figure month by month beside the chosen month's weeks and weekdays.

     $title, $of (the figure's key), $money, $d (ReportDetails), $selectedMonth, $monthLabel --}}
@php
    $say  = fn ($v) => $money ? \App\Support\DashboardChart::inrShort((float) $v) : number_format($v);
    $most = max(1, (float) max(array_column($d['weeks'], $of) ?: [0]));
    $here = array_search($selectedMonth, array_column($d['months'], 'key'), true);
    $days = array_map(fn ($r) => ['name' => $r['label'], 'value' => $r[$of]], $d['weekdays']);
    $busy = max(1, (float) max(array_column($days, 'value') ?: [0]));
@endphp
<div class="sa-card p-5 min-w-0">
    <h3 class="sa-card-title">{{ $title }} · Month by Month</h3>
    <p class="sa-card-sub">{{ $d['months'][0]['label'] ?? '' }} to {{ end($d['months'])['label'] ?? '' }}</p>
    @include('livewire.super-admin.partials.month-bars', [
        'values' => array_column($d['months'], $of), 'labels' => array_map(fn ($m) => substr($m['label'], 0, 3), $d['months']),
        'format' => $say, 'mark' => $here === false ? null : $here, 'empty' => 'Nothing in these months', 'height' => 150, 'max' => null, 'always' => true,
    ])
</div>
<div class="sa-card p-5 min-w-0">
    <h3 class="sa-card-title">{{ $title }} · Weeks and Weekdays</h3>
    <p class="sa-card-sub">{{ $monthLabel }}, by week and by day of the week</p>
    <div class="rp-when">
        @foreach ([[array_map(fn ($w) => ['name' => $w['label'], 'value' => $w[$of]], $d['weeks']), $most], [$days, $busy]] as [$lines, $top])
            <ul>
                @foreach ($lines as $line)
                    <li><span>{{ $line['name'] }}</span><i><b style="width: {{ $line['value'] > 0 ? max(3, min(100, round($line['value'] / $top * 100))) : 0 }}%"></b></i><strong>{{ $say($line['value']) }}</strong></li>
                @endforeach
            </ul>
        @endforeach
    </div>
</div>
