@php
    // The KPI cards are Home's (dash-kpi, 2026-12-25): the figure, its last 12 months, and its change.
    $series = $stats['series'];
    $trend  = fn (string $k) => \App\Support\DashboardChart::trend((float) end($series[$k]), (float) $series[$k][count($series[$k]) - 2]);
    $count  = $stats['total'] + $stats['completed'];
@endphp
<div class="space-y-5">
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5">
        @foreach ([
            ['Students', number_format($stats['total']), 'users', 'students', 'studying now'],
            ['1st Year', number_format($stats['years'][1]['students']), 'academic-cap', 'year1', $inr($stats['years'][1]['balance']) . ' of its fee is due'],
            ['2nd Year', number_format($stats['years'][2]['students']), 'academic-cap', 'year2', $inr($stats['years'][2]['balance']) . ' of its fee is due'],
            ['Completed', number_format($stats['completed']), 'check-badge', 'completed', 'of ' . number_format($count) . ' ' . \Illuminate\Support\Str::plural('student', $count)],
            ['Total Fee', $inr($stats['fee']), 'banknotes', 'fee', 'of all students'],
            ['Collected', $inr($stats['collected']), 'wallet', 'collected', $stats['rate'] . '% of the total'],
            ['Balance', $inr($stats['balance']), 'clock', 'balance', 'still to come in'],
            ['This Month', $inr($stats['thisMonth']), 'calendar-days', 'months', $inr($stats['today']) . ' today'],
        ] as [$name, $value, $icon, $key, $sub])
            @include('livewire.super-admin.partials.dash-kpi', [
                'label' => $name, 'value' => $value, 'icon' => $icon, 'color' => 'teal',
                'series' => $series[$key], 'trend' => $key === 'balance' ? null : $trend($key),
                // A rising balance is no good news: it shows no green arrow, only what it was.
                'flat' => $key !== 'balance', 'compare' => 'vs last month', 'sub' => $sub,
            ])
        @endforeach
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="sa-card p-5 lg:col-span-2 min-w-0">
            <h3 class="sa-card-title">Monthly Collection</h3>
            <p class="sa-card-sub mb-4">Last 12 months</p>
            @include('livewire.super-admin.partials.month-bars', ['values' => $stats['months']['values'], 'labels' => $stats['months']['labels'], 'format' => $inr, 'empty' => 'No fee collected yet', 'height' => 160])
        </div>
        <div class="sa-card p-5 min-w-0">
            <h3 class="sa-card-title">Students by Fee Paid</h3>
            <p class="sa-card-sub mb-5">All years together</p>
            @if (array_sum($stats['standing']))
                @include('livewire.super-admin.partials.dash-donut', [
                    'segments' => [
                        ['label' => 'Fully paid', 'value' => $stats['standing']['full'], 'color' => '#0d9488'],
                        ['label' => 'Partly paid', 'value' => $stats['standing']['part'], 'color' => '#f59e0b'],
                        ['label' => 'Nothing paid', 'value' => $stats['standing']['none'], 'color' => '#f43f5e'],
                    ],
                    'center' => $stats['rate'] . '%', 'centerLabel' => 'Collected', 'size' => 130, 'legend' => true, 'dark' => false, 'format' => fn ($v) => number_format($v),
                ])
            @else
                <p class="text-sm text-gray-400 py-8 text-center">No fee charged yet</p>
            @endif
        </div>
    </div>

    <div class="sa-card min-w-0 overflow-hidden">
        <div class="p-5 pb-3"><h3 class="sa-card-title">Fee by Year</h3></div>
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="border-y border-gray-100"><tr>
                    <th class="{{ $th }} text-left">Year</th><th class="{{ $th }} text-right">Students</th><th class="{{ $th }} text-right">Total Fee</th>
                    <th class="{{ $th }} text-right">Collected</th><th class="{{ $th }} text-right">Balance</th><th class="{{ $th }} text-right">Recovery</th>
                </tr></thead>
                <tbody class="divide-y divide-gray-100 tabular-nums">
                    @foreach ($stats['years'] as $y)
                        <tr>
                            <td class="px-4 py-3 font-medium text-gray-900">{{ $y['label'] }}</td><td class="px-4 py-3 text-right">{{ $y['students'] }}</td>
                            <td class="px-4 py-3 text-right">{{ $inr($y['fee']) }}</td><td class="px-4 py-3 text-right text-emerald-600">{{ $inr($y['collected']) }}</td>
                            <td class="px-4 py-3 text-right text-rose-600">{{ $inr($y['balance']) }}</td><td class="px-4 py-3 text-right">{{ $y['rate'] }}%</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <div class="sa-card p-5 min-w-0">
            <h3 class="sa-card-title mb-4">Students by Trade</h3>
            @include('livewire.super-admin.partials.an-bars', ['rows' => $stats['trades'], 'empty' => 'No students yet', 'unit' => null])
        </div>
        <div class="sa-card p-5 min-w-0">
            <h3 class="sa-card-title mb-3">Collection by Mode</h3>
            @forelse ($stats['modes'] as $m)
                <div class="flex justify-between gap-3 py-2 text-sm border-b border-gray-100 last:border-0">
                    <span class="text-gray-700">{{ $m->modeLabel() }} <span class="text-xs text-gray-400">· {{ $m->receipts }} {{ \Illuminate\Support\Str::plural('receipt', (int) $m->receipts) }}</span></span>
                    <span class="font-semibold tabular-nums text-gray-900">{{ $inr($m->total) }}</span>
                </div>
            @empty
                <p class="text-sm text-gray-400 py-8 text-center">No fee collected yet</p>
            @endforelse
        </div>
        <div class="sa-card p-5 min-w-0">
            <h3 class="sa-card-title mb-3">Latest Payments</h3>
            @forelse ($stats['latest'] as $p)
                <a href="{{ $receipt($p->id) }}" target="_blank" rel="noopener" data-no-download-loader class="flex justify-between gap-3 py-2 text-sm border-b border-gray-100 last:border-0 hover:bg-gray-50">
                    <span class="min-w-0"><span class="block text-gray-800 truncate">{{ $p->student?->name }}</span><span class="block text-xs text-gray-400">{{ $p->payment_date->format('d M Y') }} · {{ $years[$p->year] ?? '' }}</span></span>
                    <span class="font-semibold tabular-nums text-emerald-600">{{ $inr($p->amount) }}</span>
                </a>
            @empty
                <p class="text-sm text-gray-400 py-8 text-center">No fee collected yet</p>
            @endforelse
        </div>
        <div class="sa-card p-5 min-w-0">
            <h3 class="sa-card-title mb-3">Highest Balance</h3>
            @forelse ($stats['topDue'] as $s)
                <button type="button" wire:click="openPay({{ $s->id }})" class="w-full text-left flex justify-between gap-3 py-2 text-sm border-b border-gray-100 last:border-0 hover:bg-gray-50">
                    <span class="min-w-0"><span class="block text-gray-800 truncate">{{ $s->name }}</span><span class="block text-xs text-gray-400">{{ $s->trade?->name }} · {{ $years[$s->year] ?? '' }}</span></span>
                    <span class="font-semibold tabular-nums text-rose-600">{{ $inr($s->fee_total - $s->fee_paid) }}</span>
                </button>
            @empty
                <p class="text-sm text-gray-400 py-8 text-center">Nothing is due</p>
            @endforelse
        </div>
    </div>
</div>
