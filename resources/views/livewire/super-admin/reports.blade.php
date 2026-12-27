{{-- Super Admin → Reports in Analytics' look (user's ask, 2026-11-19): the
     Home skin and header (the month and Export on it), a chip for each part
     under it, and far fewer cards — the 21 small figure cards (today, the
     month, all time) became four headline cards and two tables: Today
     against yesterday, and the month against the same days before and all
     time. The charts and lists sit on their chip's section. Every section is
     drawn hidden and x-show opens the picked one (#hash keeps it), as on
     Analytics, so a re-render keeps it open. --}}
@php
    $rpTabs = [
        'overview'      => ['Overview', 'squares-2x2'],
        'fees'          => ['Fees', 'wallet'],
        'revenue'       => ['Revenue', 'banknotes'],
        'registrations' => ['Registrations', 'user-plus'],
        'support'       => ['Support & Enquiries', 'lifebuoy'],
        'days'          => ['Day by Day', 'calendar-days'],
    ];
@endphp
<div class="sa-skin sa-home min-h-screen" data-no-empty-art
    x-data="{
        tabs: {{ \Illuminate\Support\Js::from(array_keys($rpTabs)) }},
        tab: 'overview',
        init() { const h = location.hash.slice(1); if (this.tabs.includes(h)) this.tab = h; },
        go(t) { this.tab = t; history.replaceState(null, '', '#' + t); this.$nextTick(() => window.dispatchEvent(new Event('resize'))); },
    }">
    @include('livewire.super-admin.partials.dash-styles')
    @include('livewire.super-admin.partials.home-skin')

    <style>
        /* Reports' own bits, on top of Home's skin. */
        .rp-chip {
            display: inline-flex; align-items: center; gap: .3rem; height: 1.375rem; padding: 0 .55rem;
            border-radius: 9999px; white-space: nowrap; font-size: .6875rem; font-weight: 600; line-height: 1; font-variant-numeric: tabular-nums;
        }
        .rp-chip.rp-teal { background: #effaf7; color: #0f766e; }
        .rp-chip.rp-gray { background: #f3f5f4; color: #5f716b; }
        /* A figure that opens its records. */
        .rp-open { position: relative; display: inline-block; white-space: nowrap; padding: 2px 6px; margin: -2px -6px; border-radius: 8px; font-weight: 600; color: var(--sk-ink); font-variant-numeric: tabular-nums; transition: background .2s, color .2s; }
        .rp-open:hover { background: #effaf7; color: #0f766e; }
        .rp-open svg { position: absolute; left: calc(100% - 5px); top: 50%; width: 11px; height: 11px; margin-top: -5.5px; opacity: 0; transition: opacity .2s; }
        .rp-open:hover svg { opacity: 1; }
        .rp-name { display: flex; align-items: center; gap: 10px; }
        .rp-ic { width: 28px; height: 28px; border-radius: 9px; display: grid; place-items: center; flex: none; background: #effaf7; color: #0d9488; }
        .rp-ic svg { width: 15px; height: 15px; }
        .an-cmp th + th, .an-cmp td + td { padding-left: 8px; }
        .an-cmp td.rp-dim { color: #8b9893; }
        /* The best days, under the month's table. */
        .rp-best { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 18px; margin-top: 18px; padding-top: 16px; border-top: 1px solid #f0f3f2; }
        .rp-best p { margin: 0; }
        .rp-best .l { font-size: 12px; color: #6b7c76; }
        .rp-best .v { font-size: 15px; font-weight: 600; color: var(--sk-ink); margin-top: 3px; font-variant-numeric: tabular-nums; }
        .rp-best .s { font-size: 11.5px; color: #95a39e; margin-top: 1px; }
        @media (max-width: 767px) { .rp-best { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        /* A section: its chart the full width, its two cards side by side under it. */
        .rp-split { display: grid; gap: 20px; grid-template-columns: minmax(0, 1fr); }
        @media (min-width: 1024px) {
            .rp-split { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); }
            .rp-split > .rp-tall { grid-column: 1 / -1; }
        }
        .rp-tall .rp-chart { height: 18rem; position: relative; }
        /* A section's figures in one card. */
        .rp-figs { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px 18px; margin-top: 18px; }
        @media (min-width: 768px) { .rp-figs { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        .rp-figs dt { font-size: 12.5px; color: #6b7c76; }
        .rp-figs dd { display: flex; flex-wrap: wrap; align-items: center; gap: 2px 8px; margin-top: 4px; font-size: 19px; font-weight: 600; letter-spacing: -.02em; color: var(--sk-ink); font-variant-numeric: tabular-nums; }
        .rp-figs dd .an-delta { letter-spacing: 0; }
        .rp-figs p { margin-top: 2px; font-size: 11.5px; color: #95a39e; }
        /* The weeks beside the weekdays: name, bar, figure. */
        .rp-when { display: grid; gap: 20px 28px; margin-top: 18px; }
        @media (min-width: 480px) { .rp-when { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); } }
        .rp-when li { display: grid; grid-template-columns: 74px minmax(0, 1fr) auto; align-items: center; gap: 10px; height: 27px; font-size: 13px; color: #44544f; }
        .rp-when ul + ul li { grid-template-columns: 34px minmax(0, 1fr) auto; }
        .rp-when li i { height: 6px; border-radius: 99px; background: #f0f3f2; overflow: hidden; } .rp-when li b { display: block; height: 100%; border-radius: 99px; background: #0d9488; }
        .rp-when li strong { min-width: 46px; text-align: right; font-weight: 600; color: var(--sk-ink); font-variant-numeric: tabular-nums; }
        /* Lists: every head over its own column. */
        .rp-table thead th.num, .rp-table tfoot td.num { text-align: right; }
        .rp-table td { white-space: nowrap; }
        .rp-table tfoot td { padding: 12px; border-top: 1px solid #e3e8e6; font-weight: 600; color: var(--sk-ink); } .rp-table tfoot td:first-child { padding-left: 20px; } .rp-table tfoot td:last-child { padding-right: 20px; }
        .rp-table .rp-cut { display: inline-block; max-width: 300px; overflow: hidden; text-overflow: ellipsis; vertical-align: bottom; }
        .rp-table td:first-child { font-weight: 500; color: var(--sk-ink); }
        .rp-table .on { background: #f5fcfa; color: #0f766e; } .rp-table th.on button { color: #0f766e; }
        .rp-table th button { font: inherit; letter-spacing: inherit; text-transform: inherit; color: inherit; } .rp-table th button:hover { color: #0f766e; }
    </style>

    @php
        // key => [label, money?, icon]. Credit is off the Super Admin, so off here too.
        $metricMeta = [
            'revenue'   => ['Platform Revenue', true,  'banknotes'],
            'fees'      => ['Fees Collected',   true,  'wallet'],
            'students'  => ['New Students',     false, 'users'],
            'schools'   => ['New Schools',      false, 'building-office-2'],
            'teachers'  => ['New Teachers',     false, 'academic-cap'],
            'support'   => ['Support Tickets',  false, 'lifebuoy'],
            'enquiries' => ['Enquiries',        false, 'chat-bubble-left-right'],
        ];
        $fmt   = fn($v, $money) => $money ? '₹' . number_format((float) $v) : number_format((int) $v);
        $short = fn($v) => \App\Support\DashboardChart::inrShort((float) $v);
        $show  = fn($v, $money) => $money ? $short($v) : number_format((int) $v);
        $monthLabel = $monthOptions[$selectedMonth] ?? $selectedMonth;
        $isCurrent  = $selectedMonth === now()->format('Y-m');
        $b = $breakdowns;
        $d = $details;
        $versus = \Illuminate\Support\Str::after($compareLabel, 'vs ');
        $count  = fn($v) => number_format($v);
        // Schools with something in the month, the most of $by first.
        $schoolsBy = function (array $by, bool $all = false) use ($d) {
            $list = array_filter($d['schools'], fn($s) => $all || array_filter(array_intersect_key($s, array_flip($by))));
            usort($list, fn($x, $y) => array_map(fn($k) => $y[$k], $by) <=> array_map(fn($k) => $x[$k], $by));
            return array_slice($list, 0, 12);
        };
        $dash = fn($v, $say) => $v ? $say($v) : '—';

        // Today against yesterday: [pill text, up|down|flat].
        $vsYesterday = function (string $k, bool $money) use ($today, $yesterday, $fmt) {
            $d = (float) ($today[$k] ?? 0) - (float) ($yesterday[$k] ?? 0);
            if ($d == 0) {
                return ['Same', 'flat'];
            }
            return [($d > 0 ? '+' : '−') . $fmt(abs($d), $money), $d > 0 ? 'up' : 'down'];
        };
        // The month against the days before: [pill text, up|down|flat].
        $vsBefore = function ($now, $before): array {
            $now = (float) $now; $before = (float) $before;
            if ($before <= 0) {
                return $now > 0 ? ['New', 'up'] : ['—', 'flat'];
            }
            $pct = (int) round(($now - $before) / $before * 100);
            return [($pct > 0 ? '+' : '') . $pct . '%', $pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'flat')];
        };

        // What each headline card says at its foot.
        $kpiSub = [
            'revenue'  => number_format($b['counts']['receipts'] ?? 0) . ' receipts' . (!empty($monthStats['bestRevenue']) ? ' · best ' . $monthStats['bestRevenue']['label'] : ''),
            'fees'     => number_format($b['counts']['payments'] ?? 0) . ' payments · ' . $short($monthStats['avgFees'] ?? 0) . ' a day',
            'students' => ($monthStats['avgStudents'] ?? 0) . ' a day · ' . count($b['studentsBySchool'] ?? []) . (count($b['studentsBySchool'] ?? []) >= 6 ? '+' : '') . ' schools',
            'schools'  => number_format($snapshot['schools'] ?? 0) . ' schools in all',
        ];

        // The charts' figures (days to come are left empty, so lines stop at today).
        $upToToday = fn($m) => array_map(fn($r) => $r['isFuture'] ? null : $r[$m], $rows);
        $reportCharts = [
            'labels'   => array_map(fn($r) => (int) substr($r['date'], 8), $rows),
            'dates'    => array_column($rows, 'date'),
            'titles'   => array_map(fn($r) => $r['label'] . ' · ' . $r['sub'], $rows),
            'fees'     => $upToToday('fees'),
            'revenue'  => $upToToday('revenue'),
            'students' => $upToToday('students'),
            'teachers' => $upToToday('teachers'),
            'support'  => $upToToday('support'),
            'enquiries' => $upToToday('enquiries'),
        ];

        $palette  = ['#0d9488', '#111827', '#5eead4', '#38bdf8', '#f59e0b', '#10b981', '#cbd5e1'];
        $withTone = fn(array $list) => array_map(fn($s, $i) => $s + ['color' => $palette[$i % count($palette)]], $list, array_keys($list));
        $arrow = '<svg fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>';
    @endphp

    {{-- The charts' figures: refreshed by every re-render, read again after it. --}}
    <div class="hidden" data-sa-charts="reports" data-payload="{{ json_encode($reportCharts) }}"></div>

    {{-- ══════════════════════════════ HEADER ══════════════════════════════ --}}
    <div class="sk-head">
        <div class="sk-title">
            <h1>Reports</h1>
        </div>
        <div class="sk-right" wire:loading.class="opacity-60" wire:target="setMonth">
            <select wire:change="setMonth($event.target.value)" aria-label="Report month" class="sk-select">
                @foreach ($monthOptions as $key => $label)
                    <option value="{{ $key }}" @selected($key === $selectedMonth)>{{ $label }}</option>
                @endforeach
            </select>
            <button type="button" wire:click="exportCsv" class="sk-cta" title="Download {{ $monthLabel }} as a CSV">
                <x-icon name="arrow-down-tray" class="w-4 h-4" /> Export
            </button>
        </div>
    </div>

    <nav class="an-chips" aria-label="Report sections">
        @foreach ($rpTabs as $key => [$label, $icon])
            <button type="button" class="an-chip" :class="tab === '{{ $key }}' && 'on'" x-on:click="go('{{ $key }}')" :aria-pressed="tab === '{{ $key }}'">
                <x-icon name="{{ $icon }}" /> {{ $label }}
            </button>
        @endforeach
    </nav>

    <div class="p-4 sm:p-6 pt-4 sm:pt-5">

        {{-- ═══════════════════════════ OVERVIEW ═══════════════════════════ --}}
        <section class="space-y-5" data-rp="overview" x-show="tab === 'overview'" style="display: none">
            {{-- The four headline figures of the month, each with its days as a sparkline. --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5">
                @foreach (['revenue', 'fees', 'students', 'schools'] as $k)
                    @php [$label, $isMoney, $icon] = $metricMeta[$k]; $total = $totals[$k] ?? 0; @endphp
                    @include('livewire.super-admin.partials.dash-kpi', [
                        'label'   => $label,
                        'value'   => $show($total, $isMoney),
                        'icon'    => $icon,
                        'color'   => 'teal',
                        'series'  => array_map(fn($r) => (float) $r[$k], array_values(array_filter($rows, fn($r) => !$r['isFuture']))),
                        'trend'   => \App\Support\DashboardChart::trend((float) $total, (float) ($prevTotals[$k] ?? 0)),
                        'compare' => $compareLabel,
                        'sub'     => $kpiSub[$k],
                        'click'   => $total > 0 ? "openMonthDetail('{$k}')" : null,
                        'href'    => null,
                    ])
                @endforeach
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-5 gap-5">
                {{-- Today against yesterday, every figure in one table. --}}
                <div class="sa-card p-5 min-w-0 xl:col-span-2" data-rp-today>
                    <div class="flex items-start justify-between gap-3 mb-2">
                        <div class="min-w-0">
                            <h2 class="sa-card-title">Today</h2>
                            <p class="sa-card-sub">{{ $today['label'] ?? now()->format('l, d M Y') }} · against yesterday</p>
                        </div>
                        <span class="rp-ic"><x-icon name="sun" /></span>
                    </div>
                    <table class="an-cmp">
                        <thead><tr><th>Figure</th><th>Today</th><th>Yesterday</th><th>Change</th></tr></thead>
                        <tbody>
                            @foreach ($metricMeta as $k => [$label, $isMoney, $icon])
                                @php $val = $today[$k] ?? 0; [$chg, $dir] = $vsYesterday($k, $isMoney); @endphp
                                <tr>
                                    <td><span class="rp-name"><span class="rp-ic"><x-icon name="{{ $icon }}" /></span>{{ $label }}</span></td>
                                    <td>
                                        @if ($val > 0)
                                            <button type="button" class="rp-open" wire:click="openDetail('{{ $today['date'] }}', '{{ $k }}')" title="Who / what made it">{{ $fmt($val, $isMoney) }}{!! $arrow !!}</button>
                                        @else
                                            <span class="font-semibold">{{ $fmt($val, $isMoney) }}</span>
                                        @endif
                                    </td>
                                    <td class="rp-dim">{{ $fmt($yesterday[$k] ?? 0, $isMoney) }}</td>
                                    <td><span class="an-delta {{ $dir }}">{{ $chg }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- The month: every figure against the same days before, and all time. --}}
                <div class="sa-card p-5 min-w-0 xl:col-span-3" data-rp-month>
                    <div class="flex items-start justify-between gap-3 mb-2">
                        <div class="min-w-0">
                            <h2 class="sa-card-title">{{ $monthLabel }} in Figures</h2>
                            <p class="sa-card-sub">Against {{ \Illuminate\Support\Str::after($compareLabel, 'vs ') }} and since SuperLMS began · click a figure for its records</p>
                        </div>
                        <span class="rp-ic"><x-icon name="chart-bar" /></span>
                    </div>
                    <table class="an-cmp">
                        <thead><tr><th>Figure</th><th>{{ $monthLabel }}</th><th>{{ \Illuminate\Support\Str::after($compareLabel, 'vs ') }}</th><th>Change</th><th>All time</th></tr></thead>
                        <tbody>
                            @foreach ($metricMeta as $k => [$label, $isMoney, $icon])
                                @php $total = $totals[$k] ?? 0; [$chg, $dir] = $vsBefore($total, $prevTotals[$k] ?? 0); @endphp
                                <tr>
                                    <td><span class="rp-name"><span class="rp-ic"><x-icon name="{{ $icon }}" /></span>{{ $label }}</span></td>
                                    <td>
                                        @if ($total > 0)
                                            <button type="button" class="rp-open" wire:click="openMonthDetail('{{ $k }}')" title="{{ $label }} in {{ $monthLabel }}">{{ $show($total, $isMoney) }}{!! $arrow !!}</button>
                                        @else
                                            <span class="font-semibold">{{ $show($total, $isMoney) }}</span>
                                        @endif
                                    </td>
                                    <td class="rp-dim">{{ $show($prevTotals[$k] ?? 0, $isMoney) }}</td>
                                    <td><span class="an-delta {{ $dir }}">{{ $chg }}</span></td>
                                    <td title="{{ $fmt($snapshot[$k] ?? 0, $isMoney) }}">{{ $show($snapshot[$k] ?? 0, $isMoney) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    {{-- The month at a glance: how many days had something, and its best days. --}}
                    @php
                        $gone   = (int) ($monthStats['daysGone'] ?? 0);
                        $active = (int) ($monthStats['activeDays'] ?? 0);
                    @endphp
                    <div class="rp-best" aria-label="Month at a Glance">
                        <div>
                            <p class="l">Days with activity</p>
                            <p class="v">{{ $active }} <span class="text-gray-400 font-normal text-xs">of {{ $gone }}</span></p>
                            <div class="an-meter mt-2"><i style="width: {{ $gone > 0 ? round($active / $gone * 100) : 0 }}%; background: #0d9488"></i></div>
                        </div>
                        @foreach ([
                            ['Best fee day',     $monthStats['bestFees'] ?? null,    fn($v) => $short($v)],
                            ['Best revenue day', $monthStats['bestRevenue'] ?? null, fn($v) => $short($v)],
                            ['Most sign-ups',    $monthStats['busiest'] ?? null,     fn($v) => number_format($v) . ' new'],
                        ] as [$label, $day, $say])
                            <div class="min-w-0">
                                <p class="l">{{ $label }}</p>
                                <p class="v">{{ $day ? $say($day['value']) : '—' }}</p>
                                <p class="s truncate">{{ $day ? $day['label'] : 'Nothing yet' }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- Six months of every figure side by side; a month's name opens it. --}}
            <div class="sa-card min-w-0 overflow-hidden" data-rp-months>
                <div class="px-5 pt-5 pb-4">
                    <h2 class="sa-card-title">Month by Month</h2>
                    <p class="sa-card-sub">Every figure side by side · click a month to open it</p>
                </div>
                <div class="overflow-x-auto border-t border-gray-100">
                    <table class="sk-table rp-table" style="min-width: 760px">
                        <thead><tr><th>Figure</th> @foreach ($d['months'] as $m)<th class="num {{ $m['key'] === $selectedMonth ? 'on' : '' }}"><button type="button" wire:click="setMonth('{{ $m['key'] }}')">{{ $m['label'] }}</button></th> @endforeach</tr></thead>
                        <tbody>
                            @foreach ($metricMeta as $k => [$label, $isMoney, $icon])
                                <tr><td><span class="rp-name"><span class="rp-ic"><x-icon name="{{ $icon }}" /></span>{{ $label }}</span></td> @foreach ($d['months'] as $m)<td class="num {{ $m['key'] === $selectedMonth ? 'on' : '' }}" title="{{ $fmt($m[$k], $isMoney) }}">{{ $dash($m[$k], fn($v) => $show($v, $isMoney)) }}</td> @endforeach</tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- The month's weeks, and what they come to. --}}
            <div class="sa-card min-w-0 overflow-hidden" data-rp-weeks>
                <div class="px-5 pt-5 pb-4">
                    <h2 class="sa-card-title">Week by Week</h2>
                    <p class="sa-card-sub">{{ $monthLabel }}, seven days at a time</p>
                </div>
                <div class="overflow-x-auto border-t border-gray-100">
                    <table class="sk-table rp-table" style="min-width: 760px">
                        <thead><tr><th>Days</th> @foreach (['Revenue', 'Fees', 'Students', 'Schools', 'Teachers', 'Tickets', 'Enquiries'] as $head)<th class="num">{{ $head }}</th> @endforeach</tr></thead>
                        <tbody>
                            @foreach ($d['weeks'] as $w)
                                <tr><td>{{ $w['label'] }}</td> @foreach ($metricMeta as $k => [, $isMoney])<td class="num">{{ $dash($w[$k], fn($v) => $fmt($v, $isMoney)) }}</td> @endforeach</tr>
                            @endforeach
                        </tbody>
                        <tfoot><tr><td>Total</td> @foreach ($metricMeta as $k => [, $isMoney])<td class="num">{{ $fmt($totals[$k] ?? 0, $isMoney) }}</td> @endforeach</tr></tfoot>
                    </table>
                </div>
            </div>

            @include('livewire.super-admin.partials.reports-table', [
                'title' => 'School by School', 'sub' => 'What each school did in ' . $monthLabel, 'more' => route('super-admin.schools'), 'min' => 860,
                'empty' => 'No school has anything in ' . $monthLabel,
                'heads' => [['School', ''], ['Fees collected', 'num'], ['Payments', 'num'], ['Paid SuperLMS', 'num'], ['New students', 'num'], ['New teachers', 'num'], ['Tickets', 'num']],
                'lines' => array_map(fn($s) => [$s['name'], $dash($s['fees'], fn($v) => $fmt($v, true)), $dash($s['payments'], $count), $dash($s['revenue'], fn($v) => $fmt($v, true)), $dash($s['students'], $count), $dash($s['teachers'], $count), $dash($s['support'], $count)],
                    $schoolsBy(['fees', 'revenue', 'students', 'teachers', 'support'])),
            ])
        </section>

        {{-- ═══════════════════════════ FEES ═══════════════════════════ --}}
        <section data-rp="fees" x-show="tab === 'fees'" style="display: none">
            <div class="rp-split">
                <div class="min-w-0 rp-tall">
                    @include('livewire.super-admin.partials.reports-figures', [
                        'title' => 'Fees in Short', 'sub' => $monthLabel . ' against ' . $versus,
                        'figs' => [
                            ['Collected', $d['fees']['now']['amount'], $d['fees']['before']['amount'], fn($v) => $short($v)],
                            ['Payments', $d['fees']['now']['count'], $d['fees']['before']['count'], $count],
                            ['Average payment', $d['fees']['now']['average'], $d['fees']['before']['average'], fn($v) => $fmt($v, true)],
                            ['Biggest payment', $d['fees']['now']['biggest'], $d['fees']['before']['biggest'], fn($v) => $fmt($v, true)],
                            ['Students who paid', $d['fees']['now']['students'], $d['fees']['before']['students'], $count],
                            ['Schools collecting', $d['fees']['now']['schools'], $d['fees']['before']['schools'], $count],
                            ['Late fee charged', $d['fees']['now']['late'], $d['fees']['before']['late'], fn($v) => $short($v)],
                            ['Given off', $d['fees']['now']['waived'], $d['fees']['before']['waived'], fn($v) => $short($v)],
                        ],
                    ])
                </div>

                <div class="sa-card p-5 min-w-0 rp-tall">
                    <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
                        <div>
                            <h3 class="sa-card-title">Fees Collected · Day by Day</h3>
                            <p class="sa-card-sub">What the schools collected from students, {{ $monthLabel }} · click a day for its payments</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="sa-chip"><span class="sa-dot" style="background:#0d9488"></span>{{ $short($totals['fees'] ?? 0) }} this month</span>
                            @php [$chg, $dir] = $vsBefore($totals['fees'] ?? 0, $prevTotals['fees'] ?? 0); @endphp
                            <span class="an-delta {{ $dir }}">{{ $chg }} {{ $compareLabel }}</span>
                        </div>
                    </div>
                    <div class="rp-chart" wire:ignore wire:key="chart-reportFeesChart">
                        <canvas id="reportFeesChart"></canvas>
                    </div>
                </div>

                <div class="sa-card p-5 min-w-0">
                    <div class="mb-5">
                        <h3 class="sa-card-title">Fees by Payment Mode</h3>
                        <p class="sa-card-sub">{{ number_format($b['counts']['payments'] ?? 0) }} payments in {{ $monthLabel }}</p>
                    </div>
                    @if (count($b['feesByMode'] ?? []))
                        @include('livewire.super-admin.partials.dash-donut', [
                            'segments' => $withTone($b['feesByMode']), 'center' => $short($totals['fees'] ?? 0), 'centerLabel' => 'Collected',
                            'size' => 150, 'legend' => true, 'format' => fn($v) => $short($v),
                        ])
                    @else
                        <p class="py-16 text-center text-sm text-gray-400">No fees collected in {{ $monthLabel }}</p>
                    @endif
                </div>

                @include('livewire.super-admin.partials.reports-top-list', [
                    'title' => 'Top Schools by Fees Collected', 'sub' => 'From their students in ' . $monthLabel,
                    'list' => $b['feesBySchool'] ?? [], 'money' => true, 'unit' => 'payment', 'color' => '#0d9488',
                    'empty' => 'No fees collected in ' . $monthLabel, 'more' => null,
                ])

                @include('livewire.super-admin.partials.reports-periods', ['title' => 'Fees', 'of' => 'fees', 'money' => true])

                @include('livewire.super-admin.partials.reports-top-list', [
                    'title' => 'Fees by Type', 'sub' => 'What the money was for', 'list' => $d['fees']['types'], 'money' => true, 'unit' => 'payment', 'color' => '#0d9488',
                    'empty' => 'No fees collected in ' . $monthLabel, 'more' => null,
                ])

                @include('livewire.super-admin.partials.reports-top-list', [
                    'title' => 'Fees by Class', 'sub' => 'The same class of all schools together', 'list' => $d['fees']['classes'], 'money' => true, 'unit' => 'payment', 'color' => '#0d9488',
                    'empty' => 'No fees collected in ' . $monthLabel, 'more' => null,
                ])

                @include('livewire.super-admin.partials.reports-table', [
                    'title' => 'Latest Payments', 'sub' => 'The last ones of ' . $monthLabel, 'more' => null, 'min' => 900, 'empty' => 'No fees collected in ' . $monthLabel,
                    'heads' => [['Student', ''], ['School', ''], ['Class', ''], ['Mode', ''], ['Receipt no.', ''], ['Date', ''], ['Amount', 'num']],
                    'lines' => array_map(fn($p) => [$p['who'], $p['school'], $p['class'], $p['mode'], $p['no'], $p['date'], $fmt($p['amount'], true)], $d['fees']['latest']),
                ])
            </div>
        </section>

        {{-- ═══════════════════════════ REVENUE ═══════════════════════════ --}}
        <section data-rp="revenue" x-show="tab === 'revenue'" style="display: none">
            <div class="rp-split">
                <div class="min-w-0 rp-tall">
                    @include('livewire.super-admin.partials.reports-figures', [
                        'title' => 'Revenue in Short', 'sub' => $monthLabel . ' against ' . $versus,
                        'figs' => [
                            ['Received', $d['revenue']['now']['amount'], $d['revenue']['before']['amount'], fn($v) => $short($v)],
                            ['Receipts', $d['revenue']['now']['count'], $d['revenue']['before']['count'], $count],
                            ['Average receipt', $d['revenue']['now']['average'], $d['revenue']['before']['average'], fn($v) => $fmt($v, true)],
                            ['Biggest receipt', $d['revenue']['now']['biggest'], $d['revenue']['before']['biggest'], fn($v) => $fmt($v, true)],
                            ['Schools that paid', $d['revenue']['now']['schools'], $d['revenue']['before']['schools'], $count],
                            ['A day', ($totals['revenue'] ?? 0) / max(1, $monthStats['daysGone'] ?? 1), null, fn($v) => $fmt($v, true), 'on average'],
                            ['Best day', $monthStats['bestRevenue']['value'] ?? 0, null, fn($v) => $v ? $fmt($v, true) : '—', $monthStats['bestRevenue']['label'] ?? 'Nothing yet'],
                            ['All time', $snapshot['revenue'] ?? 0, null, fn($v) => $short($v), 'since SuperLMS began'],
                        ],
                    ])
                </div>

                <div class="sa-card p-5 min-w-0 rp-tall">
                    <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
                        <div>
                            <h3 class="sa-card-title">Platform Revenue · Day by Day</h3>
                            <p class="sa-card-sub">What the schools paid SuperLMS, every receipt on its day · click a day for its receipts</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="sa-chip" style="background:#fffbeb;color:#b45309"><span class="sa-dot" style="background:#f59e0b"></span>{{ $short($totals['revenue'] ?? 0) }} this month</span>
                            @php [$chg, $dir] = $vsBefore($totals['revenue'] ?? 0, $prevTotals['revenue'] ?? 0); @endphp
                            <span class="an-delta {{ $dir }}">{{ $chg }} {{ $compareLabel }}</span>
                        </div>
                    </div>
                    <div class="rp-chart" wire:ignore wire:key="chart-reportRevenueChart">
                        <canvas id="reportRevenueChart"></canvas>
                    </div>
                </div>

                <div class="sa-card p-5 min-w-0">
                    <div class="mb-5">
                        <h3 class="sa-card-title">Revenue by Payment Mode</h3>
                        <p class="sa-card-sub">{{ number_format($b['counts']['receipts'] ?? 0) }} receipts in {{ $monthLabel }}</p>
                    </div>
                    @if (count($b['revenueByMode'] ?? []))
                        @include('livewire.super-admin.partials.dash-donut', [
                            'segments' => $withTone($b['revenueByMode']), 'center' => $short($totals['revenue'] ?? 0), 'centerLabel' => 'Received',
                            'size' => 150, 'legend' => true, 'format' => fn($v) => $short($v),
                        ])
                    @else
                        <p class="py-16 text-center text-sm text-gray-400">No platform revenue in {{ $monthLabel }}</p>
                    @endif
                </div>

                @include('livewire.super-admin.partials.reports-top-list', [
                    'title' => 'Revenue by School', 'sub' => 'Who paid SuperLMS in ' . $monthLabel,
                    'list' => $b['revenueBySchool'] ?? [], 'money' => true, 'unit' => 'receipt', 'color' => '#f59e0b',
                    'empty' => 'No platform revenue in ' . $monthLabel, 'more' => route('super-admin.fees'),
                ])

                @include('livewire.super-admin.partials.reports-periods', ['title' => 'Revenue', 'of' => 'revenue', 'money' => true])

                @include('livewire.super-admin.partials.reports-top-list', [
                    'title' => 'Revenue by Plan', 'sub' => 'How the schools are charged', 'list' => $d['revenue']['plans'], 'money' => true, 'unit' => 'receipt', 'color' => '#f59e0b',
                    'empty' => 'No platform revenue in ' . $monthLabel, 'more' => null,
                ])

                <div class="sa-card p-5 min-w-0">
                    <h3 class="sa-card-title">Where It Stands</h3>
                    <p class="sa-card-sub mb-2">Schools by whether they have paid SuperLMS</p>
                    @php
                        $everPaid = count(array_filter($d['schools'], fn($s) => $s['paidAll'] > 0));
                        $paidNow  = count(array_filter($d['schools'], fn($s) => $s['revenue'] > 0));
                    @endphp
                    <table class="an-cmp">
                        <thead><tr><th>Schools</th><th>Number</th></tr></thead>
                        <tbody>
                            @foreach ([['Paid in ' . $monthLabel, $paidNow], ['Paid before, not in ' . $monthLabel, $everPaid - $paidNow], ['Never paid', count($d['schools']) - $everPaid], ['All schools', count($d['schools'])]] as [$label, $n])
                                <tr><td>{{ $label }}</td><td class="font-semibold">{{ number_format($n) }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @include('livewire.super-admin.partials.reports-table', [
                    'title' => 'What Each School Has Paid', 'sub' => 'In ' . $monthLabel . ' and since it joined', 'more' => route('super-admin.fees'), 'min' => 760, 'empty' => 'No schools yet',
                    'heads' => [['School', ''], ['In the month', 'num'], ['Receipts', 'num'], ['Paid so far', 'num'], ['Last paid', 'num']],
                    'lines' => array_map(fn($s) => [$s['name'], $dash($s['revenue'], fn($v) => $fmt($v, true)), $dash($s['receipts'], $count), $dash($s['paidAll'], fn($v) => $fmt($v, true)), $s['lastPaid'] ?? 'Never'], $schoolsBy(['paidAll', 'revenue'], true)),
                ])

                @include('livewire.super-admin.partials.reports-table', [
                    'title' => 'Latest Receipts', 'sub' => 'The last ones of ' . $monthLabel, 'more' => null, 'min' => 860, 'empty' => 'No platform revenue in ' . $monthLabel,
                    'heads' => [['School', ''], ['For', ''], ['Mode', ''], ['Receipt no.', ''], ['Date', ''], ['Amount', 'num']],
                    'lines' => array_map(fn($r) => [$r['who'], $r['for'], $r['mode'], $r['no'], $r['date'], $fmt($r['amount'], true)], $d['revenue']['latest']),
                ])
            </div>
        </section>

        {{-- ═══════════════════════════ REGISTRATIONS ═══════════════════════════ --}}
        <section data-rp="registrations" x-show="tab === 'registrations'" style="display: none">
            <div class="rp-split">
                <div class="min-w-0 rp-tall">
                    @include('livewire.super-admin.partials.reports-figures', [
                        'title' => 'Registrations in Short', 'sub' => $monthLabel . ' against ' . $versus,
                        'figs' => [
                            ['New students', $d['registrations']['now']['students'], $d['registrations']['before']['students'], $count],
                            ['Boys', $d['registrations']['now']['boys'], $d['registrations']['before']['boys'], $count],
                            ['Girls', $d['registrations']['now']['girls'], $d['registrations']['before']['girls'], $count],
                            ['New teachers', $d['registrations']['now']['teachers'], $d['registrations']['before']['teachers'], $count],
                            ['New sub-admins', $d['registrations']['now']['staff'], $d['registrations']['before']['staff'], $count],
                            ['New drivers', $d['registrations']['now']['drivers'], $d['registrations']['before']['drivers'], $count],
                            ['New schools', $d['registrations']['now']['schools'], $d['registrations']['before']['schools'], $count],
                            ['Most in a day', $monthStats['busiest']['value'] ?? 0, null, $count, $monthStats['busiest']['label'] ?? 'Nothing yet'],
                        ],
                    ])
                </div>

                <div class="sa-card p-5 min-w-0 rp-tall">
                    <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
                        <div>
                            <h3 class="sa-card-title">Registrations · Day by Day</h3>
                            <p class="sa-card-sub">Students and teachers added, {{ $monthLabel }} · click a bar for who joined</p>
                        </div>
                        <div class="flex items-center gap-3 text-xs text-gray-500">
                            <span class="flex items-center gap-1.5"><span class="sa-dot" style="background:#0d9488"></span>Students · {{ number_format($totals['students'] ?? 0) }}</span>
                            <span class="flex items-center gap-1.5"><span class="sa-dot" style="background:#111827"></span>Teachers · {{ number_format($totals['teachers'] ?? 0) }}</span>
                        </div>
                    </div>
                    <div class="rp-chart" wire:ignore wire:key="chart-reportRegChart">
                        <canvas id="reportRegChart"></canvas>
                    </div>
                </div>

                @include('livewire.super-admin.partials.reports-top-list', [
                    'title' => 'New Students by School', 'sub' => 'Where the ' . number_format($totals['students'] ?? 0) . ' new students joined',
                    'list' => $b['studentsBySchool'] ?? [], 'money' => false, 'unit' => null, 'color' => '#0d9488',
                    'empty' => 'No new students in ' . $monthLabel, 'more' => route('super-admin.students'),
                ])

                <div class="sa-card p-5 min-w-0">
                    <div class="mb-2">
                        <h3 class="sa-card-title">Who Joined</h3>
                        <p class="sa-card-sub">{{ $monthLabel }} against {{ \Illuminate\Support\Str::after($compareLabel, 'vs ') }}</p>
                    </div>
                    <table class="an-cmp">
                        <thead><tr><th>Figure</th><th>Now</th><th>Before</th><th>Change</th></tr></thead>
                        <tbody>
                            @foreach (['students', 'teachers', 'schools'] as $k)
                                @php [$chg, $dir] = $vsBefore($totals[$k] ?? 0, $prevTotals[$k] ?? 0); @endphp
                                <tr>
                                    <td>{{ $metricMeta[$k][0] }}</td>
                                    <td class="font-semibold">{{ number_format($totals[$k] ?? 0) }}</td>
                                    <td class="rp-dim">{{ number_format($prevTotals[$k] ?? 0) }}</td>
                                    <td><span class="an-delta {{ $dir }}">{{ $chg }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @include('livewire.super-admin.partials.reports-periods', ['title' => 'Students', 'of' => 'students', 'money' => false])

                <div class="sa-card p-5 min-w-0">
                    <div class="mb-5">
                        <h3 class="sa-card-title">Boys and Girls</h3>
                        <p class="sa-card-sub">Among the new students of {{ $monthLabel }}</p>
                    </div>
                    @php $r = $d['registrations']['now']; $unsaid = max(0, $r['students'] - $r['boys'] - $r['girls']); @endphp
                    @if ($r['students'] > 0)
                        @include('livewire.super-admin.partials.dash-donut', [
                            'segments' => array_merge([['label' => 'Boys', 'value' => $r['boys'], 'color' => '#0d9488'], ['label' => 'Girls', 'value' => $r['girls'], 'color' => '#5eead4']],
                                $unsaid ? [['label' => 'Not given', 'value' => $unsaid, 'color' => '#cbd5e1']] : []),
                            'center' => number_format($r['students']), 'centerLabel' => 'Students', 'size' => 150, 'legend' => true, 'format' => $count,
                        ])
                    @else
                        <p class="py-16 text-center text-sm text-gray-400">No new students in {{ $monthLabel }}</p>
                    @endif
                </div>

                @include('livewire.super-admin.partials.reports-top-list', [
                    'title' => 'New Students by Class', 'sub' => 'The same class of all schools together', 'list' => $d['registrations']['classes'], 'money' => false, 'unit' => null, 'color' => '#0d9488',
                    'empty' => 'No new students in ' . $monthLabel, 'more' => null,
                ])

                @include('livewire.super-admin.partials.reports-table', [
                    'title' => 'Schools and Their People', 'sub' => 'Who joined in ' . $monthLabel . ' and how many there are now', 'more' => route('super-admin.schools'), 'min' => 760, 'empty' => 'No schools yet',
                    'heads' => [['School', ''], ['New students', 'num'], ['New teachers', 'num'], ['All students', 'num'], ['All teachers', 'num']],
                    'lines' => array_map(fn($s) => [$s['name'], $dash($s['students'], $count), $dash($s['teachers'], $count), $count($s['studentsAll']), $count($s['teachersAll'])], $schoolsBy(['students', 'teachers', 'studentsAll'], true)),
                ])

                @include('livewire.super-admin.partials.reports-table', [
                    'title' => 'Latest to Join', 'sub' => 'The last students and teachers of ' . $monthLabel, 'more' => null, 'min' => 640, 'empty' => 'Nobody joined in ' . $monthLabel,
                    'heads' => [['Name', ''], ['Who', ''], ['School', ''], ['Joined', 'num']],
                    'lines' => array_map(fn($u) => [$u['who'], ['tag' => $u['type'], 'tone' => $u['type'] === 'Teacher' ? '' : 'teal'], $u['school'], $u['date']], $d['registrations']['latest']),
                ])
            </div>
        </section>

        {{-- ═══════════════════════════ SUPPORT & ENQUIRIES ═══════════════════════════ --}}
        <section data-rp="support" x-show="tab === 'support'" style="display: none">
            <div class="rp-split">
                <div class="min-w-0 rp-tall">
                    @include('livewire.super-admin.partials.reports-figures', [
                        'title' => 'Support and Enquiries in Short', 'sub' => $monthLabel . ' against ' . $versus,
                        'figs' => [
                            ['Tickets', $d['support']['now']['tickets'], $d['support']['before']['tickets'], $count],
                            ['Replied', $d['support']['now']['replied'], $d['support']['before']['replied'], $count],
                            ['Schools that wrote', $d['support']['now']['schools'], $d['support']['before']['schools'], $count],
                            ['Waiting for a reply', $d['support']['open'], null, $count, 'of every month'],
                            ['Demo requests', $d['support']['now']['demos'], $d['support']['before']['demos'], $count],
                            ['Demos booked', $d['support']['now']['booked'], $d['support']['before']['booked'], $count],
                            ['Messages', $d['support']['now']['contacts'], $d['support']['before']['contacts'], $count],
                            ['Longest wait', $d['support']['waiting'][0]['days'] ?? 0, null, fn($v) => $v . ' ' . \Illuminate\Support\Str::plural('day', $v), $d['support']['waiting'][0]['school'] ?? 'Nothing waiting'],
                        ],
                    ])
                </div>

                <div class="sa-card p-5 min-w-0 rp-tall">
                    <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
                        <div>
                            <h3 class="sa-card-title">Support & Enquiries · Day by Day</h3>
                            <p class="sa-card-sub">{{ $monthLabel }} · click a bar for who wrote</p>
                        </div>
                        <div class="flex items-center gap-3 text-xs text-gray-500">
                            <span class="flex items-center gap-1.5"><span class="sa-dot" style="background:#0d9488"></span>Enquiries · {{ number_format($totals['enquiries'] ?? 0) }}</span>
                            <span class="flex items-center gap-1.5"><span class="sa-dot" style="background:#111827"></span>Tickets · {{ number_format($totals['support'] ?? 0) }}</span>
                        </div>
                    </div>
                    <div class="rp-chart" wire:ignore wire:key="chart-reportSupportChart">
                        <canvas id="reportSupportChart"></canvas>
                    </div>
                </div>

                @php $sup = $b['support'] ?? ['total' => 0, 'replied' => 0, 'pending' => 0, 'topics' => []]; @endphp
                <div class="sa-card p-5 min-w-0 flex flex-col">
                    <div class="flex items-start gap-3 mb-4">
                        <span class="rp-ic" style="background:#fff1f2;color:#e11d48"><x-icon name="lifebuoy" /></span>
                        <div class="flex-1 min-w-0">
                            <h3 class="sa-card-title">Support Tickets</h3>
                            <p class="sa-card-sub">{{ $sup['total'] }} raised by schools in {{ $monthLabel }}</p>
                        </div>
                        <a href="{{ route('super-admin.support') }}" class="text-xs font-semibold text-teal-700 hover:text-teal-900 whitespace-nowrap">Open →</a>
                    </div>
                    @if ($sup['total'] > 0)
                        <div class="flex items-center gap-5">
                            @include('livewire.super-admin.partials.dash-donut', [
                                'segments' => [
                                    ['label' => 'Replied', 'value' => $sup['replied'], 'color' => '#0d9488'],
                                    ['label' => 'Pending', 'value' => $sup['pending'], 'color' => '#f43f5e'],
                                ],
                                'center' => round($sup['replied'] / $sup['total'] * 100) . '%', 'centerLabel' => 'Replied', 'size' => 112, 'legend' => false,
                            ])
                            <dl class="flex-1 min-w-0 space-y-2.5 text-sm">
                                <div class="flex items-center justify-between gap-2"><dt class="flex items-center gap-2 text-gray-500"><span class="sa-dot" style="background:#0d9488"></span>Replied</dt><dd class="font-semibold tabular-nums">{{ $sup['replied'] }}</dd></div>
                                <div class="flex items-center justify-between gap-2"><dt class="flex items-center gap-2 text-gray-500"><span class="sa-dot" style="background:#f43f5e"></span>Pending</dt><dd class="font-semibold tabular-nums {{ $sup['pending'] > 0 ? 'text-rose-600' : '' }}">{{ $sup['pending'] }}</dd></div>
                                <div class="flex items-center justify-between gap-2 pt-2.5 border-t border-gray-100"><dt class="text-gray-500">All time</dt><dd class="font-semibold tabular-nums">{{ number_format($snapshot['support'] ?? 0) }}</dd></div>
                            </dl>
                        </div>
                        @if (count($sup['topics']))
                            <p class="text-[11px] font-medium text-gray-400 uppercase tracking-wide mt-5 mb-2">Most asked about</p>
                            <div class="flex flex-wrap gap-1.5">
                                @foreach ($sup['topics'] as $topic)
                                    <span class="rp-chip rp-gray max-w-full" title="{{ $topic['label'] }}"><span class="truncate max-w-[12rem]">{{ $topic['label'] }}</span><span class="text-gray-400">{{ $topic['count'] }}</span></span>
                                @endforeach
                            </div>
                        @endif
                    @else
                        <p class="py-10 text-center text-sm text-gray-400">No tickets in {{ $monthLabel }}</p>
                    @endif
                </div>

                @php
                    $enq = $b['enquiries'] ?? ['demo' => 0, 'contact' => 0];
                    $enqTotal = $enq['demo'] + $enq['contact'];
                    $demoPct = $enqTotal > 0 ? round($enq['demo'] / $enqTotal * 100) : 0;
                @endphp
                <div class="sa-card p-5 min-w-0 flex flex-col">
                    <div class="flex items-start gap-3 mb-4">
                        <span class="rp-ic" style="background:#f0f9ff;color:#0284c7"><x-icon name="chat-bubble-left-right" /></span>
                        <div class="flex-1 min-w-0">
                            <h3 class="sa-card-title">Website Enquiries</h3>
                            <p class="sa-card-sub">{{ $enqTotal }} from superlms.in in {{ $monthLabel }}</p>
                        </div>
                        <a href="{{ route('super-admin.enquiries') }}" class="text-xs font-semibold text-teal-700 hover:text-teal-900 whitespace-nowrap">Open →</a>
                    </div>
                    <dl class="space-y-2.5 text-sm">
                        <div class="flex items-center justify-between gap-2"><dt class="flex items-center gap-2 text-gray-500"><span class="sa-dot" style="background:#0d9488"></span>Demo requests</dt><dd class="font-semibold tabular-nums">{{ number_format($enq['demo']) }}</dd></div>
                        <div class="flex items-center justify-between gap-2"><dt class="flex items-center gap-2 text-gray-500"><span class="sa-dot" style="background:#38bdf8"></span>Contact messages</dt><dd class="font-semibold tabular-nums">{{ number_format($enq['contact']) }}</dd></div>
                    </dl>
                    <div class="an-meter mt-4">
                        @if ($enqTotal > 0)
                            <i style="width: {{ $demoPct }}%; background:#0d9488"></i><i style="width: {{ 100 - $demoPct }}%; background:#38bdf8"></i>
                        @endif
                    </div>
                    <div class="mt-auto pt-4 flex items-center justify-between gap-2 text-sm border-t border-gray-100" style="margin-top: 1.25rem">
                        <span class="text-gray-500">All time</span>
                        <span class="font-semibold text-gray-900 tabular-nums">{{ number_format($snapshot['enquiries'] ?? 0) }}</span>
                    </div>
                </div>

                @include('livewire.super-admin.partials.reports-periods', ['title' => 'Enquiries', 'of' => 'enquiries', 'money' => false])

                @include('livewire.super-admin.partials.reports-top-list', [
                    'title' => 'Demo Requests by Status', 'sub' => 'Where the demos of ' . $monthLabel . ' stand', 'list' => $d['support']['statuses'], 'money' => false, 'unit' => null, 'color' => '#0d9488',
                    'empty' => 'No demo requests in ' . $monthLabel, 'more' => null,
                ])

                @include('livewire.super-admin.partials.reports-top-list', [
                    'title' => 'Demo Requests by City', 'sub' => 'Where the schools are', 'list' => $d['support']['cities'], 'money' => false, 'unit' => null, 'color' => '#0d9488',
                    'empty' => 'No demo requests in ' . $monthLabel, 'more' => null,
                ])

                @include('livewire.super-admin.partials.reports-top-list', [
                    'title' => 'Demo Requests by School Size', 'sub' => 'Students they said they have', 'list' => $d['support']['sizes'], 'money' => false, 'unit' => null, 'color' => '#0d9488',
                    'empty' => 'No demo requests in ' . $monthLabel, 'more' => null,
                ])

                @include('livewire.super-admin.partials.reports-top-list', [
                    'title' => 'Messages by Subject', 'sub' => 'What people wrote about', 'list' => $d['support']['subjects'], 'money' => false, 'unit' => null, 'color' => '#0d9488',
                    'empty' => 'No messages in ' . $monthLabel, 'more' => null,
                ])

                @include('livewire.super-admin.partials.reports-table', [
                    'title' => 'Tickets Waiting for a Reply', 'sub' => 'Of every month, the longest wait first', 'more' => route('super-admin.support'), 'min' => 760, 'empty' => 'No ticket is waiting',
                    'heads' => [['School', ''], ['Topic', ''], ['What they asked', ''], ['Came on', 'num'], ['Waiting', 'num']],
                    'lines' => array_map(fn($t) => [$t['school'], $t['topic'], $t['text'] ?: '—', $t['date'], ['tag' => $t['days'] === 0 ? 'Today' : $t['days'] . ' ' . \Illuminate\Support\Str::plural('day', $t['days']), 'tone' => $t['days'] > 2 ? 'rose' : 'amber']], $d['support']['waiting']),
                ])

                @include('livewire.super-admin.partials.reports-table', [
                    'title' => 'Latest Enquiries', 'sub' => 'The last ones of ' . $monthLabel . ' from superlms.in', 'more' => route('super-admin.enquiries'), 'min' => 860, 'empty' => 'No enquiries in ' . $monthLabel,
                    'heads' => [['Name', ''], ['Kind', ''], ['School or subject', ''], ['Phone', ''], ['Status', ''], ['Came on', 'num']],
                    'lines' => array_map(fn($e) => [$e['who'], ['tag' => $e['type'], 'tone' => $e['type'] === 'Demo' ? 'teal' : 'blue'], $e['about'], $e['phone'], $e['state'] ?? '—', $e['at']], $d['support']['latest']),
                ])
            </div>
        </section>

        {{-- ═══════════════════════════ DAY BY DAY ════════════════════════════ --}}
        <section data-rp="days" x-show="tab === 'days'" style="display: none">
        <div class="sa-card min-w-0 overflow-hidden">
            <div class="px-5 pt-5 pb-4 flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h3 class="sa-card-title">Day by Day</h3>
                    <p class="sa-card-sub">{{ count($rows) }} days of {{ $monthLabel }} · click any number for who or what made it</p>
                </div>
                {{-- Month filter: April 2026 → this month. --}}
                <div class="flex items-center gap-2" wire:loading.class="opacity-60" wire:target="setMonth">
                    <select wire:change="setMonth($event.target.value)" aria-label="Day by day month" class="sk-select">
                        @foreach ($monthOptions as $key => $label)
                            <option value="{{ $key }}" @selected($key === $selectedMonth)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <button type="button" wire:click="exportCsv" title="Download this month as a CSV" class="sk-pill">
                        <x-icon name="arrow-down-tray" class="w-4 h-4" /> CSV
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto border-t border-gray-100">
                <table class="w-full text-sm min-w-[900px]">
                    <thead class="text-gray-400 text-[11px] uppercase tracking-wide">
                        <tr class="border-b border-gray-100 bg-gray-50/60">
                            <th class="text-left font-medium px-5 py-2.5 whitespace-nowrap">Date</th>
                            <th class="text-center font-medium px-3 py-2.5">Students</th>
                            <th class="text-center font-medium px-3 py-2.5">Teachers</th>
                            <th class="text-center font-medium px-3 py-2.5">Schools</th>
                            <th class="text-right font-medium px-3 py-2.5 min-w-[140px]">Revenue</th>
                            <th class="text-right font-medium px-3 py-2.5 min-w-[150px]">Fees Collected</th>
                            <th class="text-center font-medium px-3 py-2.5">Support</th>
                            <th class="text-center font-medium px-5 py-2.5">Enquiries</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($rows as $row)
                            @php
                                $revPct = min(100, ($row['revenue'] / ($peaks['revenue'] ?? 1)) * 100);
                                $feePct = min(100, ($row['fees'] / ($peaks['fees'] ?? 1)) * 100);
                                $weekend = in_array($row['sub'], ['Sat', 'Sun'], true);
                            @endphp
                            <tr wire:key="day-{{ $row['date'] }}" class="{{ $row['isToday'] ? 'bg-teal-50/60' : 'hover:bg-gray-50/70' }} {{ $row['isFuture'] ? 'opacity-40' : '' }}">
                                <td class="px-5 py-2.5 whitespace-nowrap">
                                    <span class="font-medium text-gray-800 tabular-nums">{{ $row['label'] }}</span>
                                    <span class="text-xs ml-1 {{ $weekend ? 'text-rose-400' : 'text-gray-400' }}">{{ $row['sub'] }}</span>
                                    @if ($row['isToday'])
                                        <span class="rp-chip rp-teal ml-1.5">Today</span>
                                    @endif
                                </td>
                                @foreach (['students', 'teachers', 'schools'] as $m)
                                    <td class="text-center px-3 py-2.5 tabular-nums">
                                        @if ($row[$m] > 0)
                                            <button wire:click="openDetail('{{ $row['date'] }}', '{{ $m }}')" class="rp-open">{{ $row[$m] }}</button>
                                        @else
                                            <span class="text-gray-300">—</span>
                                        @endif
                                    </td>
                                @endforeach
                                @foreach ([['revenue', $revPct, '#f59e0b'], ['fees', $feePct, '#0d9488']] as [$m, $pct, $barColor])
                                    <td class="px-3 py-2.5">
                                        <div class="flex items-center justify-end gap-2">
                                            <div class="hidden sm:block flex-1 h-1.5 bg-gray-100 rounded-full overflow-hidden max-w-[64px]">
                                                <div class="h-full rounded-full" style="width: {{ $pct }}%; background: {{ $barColor }}"></div>
                                            </div>
                                            @if ($row[$m] > 0)
                                                <button wire:click="openDetail('{{ $row['date'] }}', '{{ $m }}')" class="rp-open">₹{{ number_format($row[$m]) }}</button>
                                            @else
                                                <span class="text-gray-300 whitespace-nowrap">—</span>
                                            @endif
                                        </div>
                                    </td>
                                @endforeach
                                @foreach (['support', 'enquiries'] as $m)
                                    <td class="text-center {{ $m === 'enquiries' ? 'px-5' : 'px-3' }} py-2.5 tabular-nums">
                                        @if ($row[$m] > 0)
                                            <button wire:click="openDetail('{{ $row['date'] }}', '{{ $m }}')" class="rp-open">{{ $row[$m] }}</button>
                                        @else
                                            <span class="text-gray-300">—</span>
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-gray-400 py-10">No data.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        <tr class="bg-gray-50/80 border-t border-gray-200 font-semibold text-gray-900 tabular-nums">
                            <td class="px-5 py-3">Total</td>
                            <td class="text-center px-3 py-3">{{ number_format($totals['students'] ?? 0) }}</td>
                            <td class="text-center px-3 py-3">{{ number_format($totals['teachers'] ?? 0) }}</td>
                            <td class="text-center px-3 py-3">{{ number_format($totals['schools'] ?? 0) }}</td>
                            <td class="text-right px-3 py-3">₹{{ number_format($totals['revenue'] ?? 0) }}</td>
                            <td class="text-right px-3 py-3">₹{{ number_format($totals['fees'] ?? 0) }}</td>
                            <td class="text-center px-3 py-3">{{ number_format($totals['support'] ?? 0) }}</td>
                            <td class="text-center px-5 py-3">{{ number_format($totals['enquiries'] ?? 0) }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
        </section>
    </div>

    {{-- ══════════════ DAY + METRIC DETAIL DRAWER ══════════════ --}}
    @if ($detailOpen)
        @php
            $detailSum = array_sum(array_map(fn($r) => (float) ($r['amount'] ?? 0), $detailRows));
            $hasMoney  = count(array_filter($detailRows, fn($r) => isset($r['amount']))) > 0;
        @endphp
        <div class="fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden" x-data @keydown.escape.window="$wire.closeDetail()">
            <div class="absolute inset-0 bg-black/30 backdrop-blur-[1.5px]" wire:click="closeDetail"></div>
            <div class="absolute top-0 right-0 bottom-0 w-full max-w-lg bg-white shadow-2xl flex flex-col sm:rounded-l-2xl"
                x-transition:enter="transition ease-out duration-300"
                x-transition:enter-start="translate-x-full opacity-0"
                x-transition:enter-end="translate-x-0 opacity-100">

                <div class="flex items-start justify-between gap-3 px-6 py-4 border-b border-gray-100 flex-shrink-0">
                    <div class="min-w-0">
                        <h2 class="text-base font-semibold text-gray-900 truncate">{{ $detailLabel }}</h2>
                        <div class="mt-1.5 flex flex-wrap items-center gap-1.5">
                            <span class="rp-chip rp-teal">{{ count($detailRows) }} record{{ count($detailRows) === 1 ? '' : 's' }}</span>
                            @if ($hasMoney)
                                <span class="rp-chip rp-teal">₹{{ number_format($detailSum) }} in all</span>
                            @endif
                        </div>
                    </div>
                    <button wire:click="closeDetail"
                        class="w-8 h-8 flex items-center justify-center rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100 flex-shrink-0">
                        <x-icon name="x-mark" class="w-5 h-5" />
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto divide-y divide-gray-100">
                    @forelse ($detailRows as $row)
                        <div class="px-6 py-3 flex items-start justify-between gap-3">
                            <div class="flex items-start gap-3 min-w-0">
                                <span class="w-8 h-8 rounded-full bg-teal-50 text-teal-700 flex items-center justify-center text-xs font-semibold flex-shrink-0">{{ strtoupper(mb_substr($row['title'] ?? '—', 0, 1)) }}</span>
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-gray-800 truncate">{{ $row['title'] ?? '—' }}</p>
                                    @if (!empty($row['subtitle']))
                                        <p class="text-xs text-gray-500 truncate">{{ $row['subtitle'] }}</p>
                                    @endif
                                    @if (!empty($row['meta']))
                                        <p class="text-xs text-gray-400 truncate mt-0.5">{{ $row['meta'] }}</p>
                                    @endif
                                </div>
                            </div>
                            <div class="text-right flex-shrink-0">
                                @if (isset($row['amount']))
                                    <p class="text-sm font-semibold text-gray-900 tabular-nums">₹{{ number_format($row['amount'], 0) }}</p>
                                @endif
                                @if (!empty($row['time']))
                                    <p class="text-xs text-gray-400 mt-0.5">{{ $row['time'] }}</p>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-gray-400 text-center py-10">No records found.</p>
                    @endforelse
                </div>
            </div>
        </div>
    @endif

    {{-- The four charts, kept drawn through every re-render (see partials.dash-charts-js).
         A bar or point opens that day's detail. --}}
    @include('livewire.super-admin.partials.dash-charts-js')
    <script>
        (function () {
            const TEAL = '#0d9488', INK = '#111827', AMBER = '#f59e0b';
            const short = v => v >= 1e7 ? (v / 1e7).toFixed(1) + 'Cr' : v >= 1e5 ? (v / 1e5).toFixed(1) + 'L' : v >= 1e3 ? (v / 1e3).toFixed(0) + 'k' : v;
            const inr = v => '₹' + Number(v || 0).toLocaleString('en-IN');
            const axis = { color: '#9ca3af', font: { size: 11 } };
            const tooltip = { backgroundColor: INK, padding: 10, cornerRadius: 8 };
            const x = { grid: { display: false }, border: { display: false }, ticks: Object.assign({ maxRotation: 0, autoSkip: true, maxTicksLimit: 16 }, axis) };
            const yMoney = { beginAtZero: true, border: { display: false }, grid: { color: 'rgba(17,24,39,0.05)' }, ticks: Object.assign({ maxTicksLimit: 5, callback: v => '₹' + short(v) }, axis) };
            const yCount = { beginAtZero: true, border: { display: false }, grid: { color: 'rgba(17,24,39,0.05)' }, ticks: Object.assign({ precision: 0, maxTicksLimit: 5 }, axis) };

            // A click on a day opens that day's records for the metric.
            const opener = (p, metric) => (evt, els, chart) => {
                if (!els.length) return;
                const i = els[0].index;
                const v = chart.data.datasets[els[0].datasetIndex].data[i];
                const host = chart.canvas.closest('[wire\\:id]');
                if (!v || !host || !window.Livewire) return;
                const m = typeof metric === 'function' ? metric(els[0].datasetIndex) : metric;
                window.Livewire.find(host.getAttribute('wire:id')).call('openDetail', p.dates[i], m);
            };
            const titles = p => ({ title: items => p.titles[items[0].dataIndex] });

            saCharts.define('reports', {
                reportFeesChart: p => ({
                    type: 'line',
                    data: {
                        labels: p.labels || [],
                        datasets: [{
                            label: 'Fees collected', data: p.fees || [],
                            borderColor: TEAL, borderWidth: 2.5, tension: 0.4, fill: true, spanGaps: false,
                            backgroundColor: c => {
                                const a = c.chart.chartArea;
                                if (!a) return 'rgba(13,148,136,0.12)';
                                const g = c.chart.ctx.createLinearGradient(0, a.top, 0, a.bottom);
                                g.addColorStop(0, 'rgba(13,148,136,0.28)');
                                g.addColorStop(1, 'rgba(13,148,136,0)');
                                return g;
                            },
                            pointRadius: 0, pointHoverRadius: 5, pointHitRadius: 12,
                            pointBackgroundColor: '#fff', pointBorderColor: TEAL, pointBorderWidth: 2.5,
                        }]
                    },
                    options: {
                        responsive: true, maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        onClick: opener(p, 'fees'),
                        plugins: { legend: { display: false }, tooltip: Object.assign({}, tooltip, { displayColors: false, callbacks: Object.assign(titles(p), { label: c => inr(c.parsed.y) }) }) },
                        scales: { x: x, y: yMoney }
                    }
                }),
                reportRevenueChart: p => ({
                    type: 'bar',
                    data: {
                        labels: p.labels || [],
                        datasets: [{ label: 'Platform revenue', data: p.revenue || [], backgroundColor: AMBER, hoverBackgroundColor: '#d97706', borderRadius: 6, borderSkipped: false, maxBarThickness: 16 }]
                    },
                    options: {
                        responsive: true, maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        onClick: opener(p, 'revenue'),
                        plugins: { legend: { display: false }, tooltip: Object.assign({}, tooltip, { displayColors: false, callbacks: Object.assign(titles(p), { label: c => inr(c.parsed.y) }) }) },
                        scales: { x: x, y: yMoney }
                    }
                }),
                reportRegChart: p => ({
                    type: 'bar',
                    data: {
                        labels: p.labels || [],
                        datasets: [
                            { label: 'Students', data: p.students || [], backgroundColor: TEAL, borderRadius: 6, borderSkipped: false, barPercentage: 0.7, categoryPercentage: 0.6, maxBarThickness: 12 },
                            { label: 'Teachers', data: p.teachers || [], backgroundColor: INK, borderRadius: 6, borderSkipped: false, barPercentage: 0.7, categoryPercentage: 0.6, maxBarThickness: 12 }
                        ]
                    },
                    options: {
                        responsive: true, maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        onClick: (evt, els, chart) => {
                            const hit = chart.getElementsAtEventForMode(evt, 'nearest', { intersect: true }, true);
                            opener(p, i => i === 0 ? 'students' : 'teachers')(evt, hit, chart);
                        },
                        plugins: { legend: { display: false }, tooltip: Object.assign({}, tooltip, { callbacks: titles(p) }) },
                        scales: { x: x, y: yCount }
                    }
                }),
                reportSupportChart: p => ({
                    type: 'bar',
                    data: {
                        labels: p.labels || [],
                        datasets: [
                            { label: 'Enquiries', data: p.enquiries || [], backgroundColor: TEAL, borderRadius: 6, borderSkipped: false, barPercentage: 0.7, categoryPercentage: 0.6, maxBarThickness: 12 },
                            { label: 'Tickets', data: p.support || [], backgroundColor: INK, borderRadius: 6, borderSkipped: false, barPercentage: 0.7, categoryPercentage: 0.6, maxBarThickness: 12 }
                        ]
                    },
                    options: {
                        responsive: true, maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        onClick: (evt, els, chart) => {
                            const hit = chart.getElementsAtEventForMode(evt, 'nearest', { intersect: true }, true);
                            opener(p, i => i === 0 ? 'enquiries' : 'support')(evt, hit, chart);
                        },
                        plugins: { legend: { display: false }, tooltip: Object.assign({}, tooltip, { callbacks: titles(p) }) },
                        scales: { x: x, y: yCount }
                    }
                }),
            });
        })();
    </script>
</div>
