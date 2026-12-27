{{-- Payroll → Analytics, in Home's look (2026-12-26): the staff, what they cost,
     what has to go out now, what went out and on which days, and attendance.
     Figures: App\Support\StaffPayrollAnalytics. The charts are defined at the
     foot of payroll.blade (a script added by a re-render does not run). --}}
@include('livewire.super-admin.partials.dash-styles')
@include('livewire.super-admin.partials.home-skin')
@include('livewire.super-admin.partials.payroll-styles')
@php
    $s     = $stats;
    $inr   = fn ($v) => '₹' . number_format((float) $v, 0);
    $short = fn ($v) => \App\Support\DashboardChart::inrShort((float) $v);
    $ring  = ['#0d9488', '#111827', '#5eead4', '#38bdf8', '#f59e0b', '#10b981', '#cbd5e1'];
    $parts = fn ($rows) => collect($rows)->values()->map(fn ($r, $i) => $r + ['color' => $ring[$i % count($ring)]])->all();
    $mo    = $s['months'];
    $thisSum = (float) $s['thisMonth']->sum('amount');
    $lastSum = (float) $s['lastMonth']->sum('amount');
    $pct   = $s['net'] > 0 ? min(100, round($s['netPaid'] / $s['net'] * 100)) : 0;
    $gap   = (int) now()->startOfDay()->diffInDays($s['due'], false);
    $when  = $gap < 0 ? abs($gap) . (abs($gap) === 1 ? ' day' : ' days') . ' late' : ($gap === 0 ? 'today' : 'in ' . $gap . ($gap === 1 ? ' day' : ' days'));
    $modeName = fn ($k) => \App\Livewire\SuperAdmin\Payroll::MODES[$k] ?? ucfirst((string) $k);
@endphp
<div class="sa-skin sa-home space-y-5" style="background: transparent" data-no-empty-art>
    <div data-sa-charts="payroll" data-payload="{{ json_encode($s['charts']) }}" class="hidden"></div>

    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5">
        @include('livewire.super-admin.partials.dash-kpi', ['label' => 'Employees', 'value' => number_format($s['people']['active']), 'icon' => 'users', 'color' => 'teal', 'series' => $mo['people'], 'trend' => null, 'flat' => false,
            'sub' => $s['people']['new'] . ' joined this month · ' . $s['people']['left'] . ' left'])
        @include('livewire.super-admin.partials.dash-kpi', ['label' => 'Monthly Salary', 'value' => $short($s['bill']), 'icon' => 'banknotes', 'color' => 'teal', 'series' => $mo['salary'], 'trend' => null, 'flat' => false,
            'sub' => $inr($s['bill'] * 12) . ' a year'])
        @include('livewire.super-admin.partials.dash-kpi', ['label' => 'To Pay This Month', 'value' => $short($s['dueNow']), 'icon' => 'clock', 'color' => 'teal', 'series' => $mo['salary'], 'trend' => null, 'flat' => false,
            'sub' => $s['dueNow'] > 0 ? $s['prevLabel'] . ' ' . $inr($s['left']) . ($s['olderSum'] > 0 ? ' · older ' . $inr($s['olderSum']) : '') : 'Everyone is paid'])
        @include('livewire.super-admin.partials.dash-kpi', ['label' => 'Paid This Month', 'value' => $short($thisSum), 'icon' => 'check-circle', 'color' => 'teal', 'series' => $mo['out'], 'trend' => \App\Support\DashboardChart::trend($thisSum, $lastSum),
            'sub' => $s['thisMonth']->count() . ' payments · last month ' . $s['lastMonth']->count() . ' (' . $inr($lastSum) . ')'])
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
        <div class="sa-card p-5 xl:col-span-2 min-w-0 flex flex-col">
            <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
                <div><h3 class="sa-card-title">Salary and Payments</h3><p class="sa-card-sub">Each month's net salary beside what was paid for it · last 12 months</p></div>
                <div class="flex items-center gap-3 text-xs text-gray-500"><span class="flex items-center gap-1.5"><span class="sa-dot" style="background:#99e0d3"></span>Salary</span><span class="flex items-center gap-1.5"><span class="sa-dot" style="background:#0d9488"></span>Paid</span></div>
            </div>
            <div class="relative flex-1" style="min-height: 240px" wire:ignore wire:key="chart-prMonths"><div class="absolute inset-0"><canvas id="prMonths"></canvas></div></div>
        </div>
        <div class="sa-card p-5 min-w-0 flex flex-col">
            <h3 class="sa-card-title">{{ $s['prevLabel'] }} Payroll</h3>
            <p class="sa-card-sub">Pay by {{ $s['due']->format('d M Y') }}@if ($s['left'] > 0) · <span style="{{ $gap < 0 ? 'color:#dc2626' : '' }}">{{ $when }}</span>@endif</p>
            <p class="mt-5 text-[32px] leading-none font-semibold text-gray-900 tabular-nums">{{ $pct }}%</p>
            <div class="mt-3 h-2 rounded-full bg-gray-100"><div class="h-2 rounded-full" style="width: {{ $pct }}%; background: #0d9488"></div></div>
            <dl class="mt-auto pt-4 divide-y divide-gray-100 text-sm">
                @foreach ([['Net salary', $inr($s['net'])], ['Paid', $inr($s['netPaid'])], ['Left to pay', $inr($s['left'])], ['People settled', $s['settled'] . ' / ' . $s['rows']]] as [$l, $v])
                    <div class="flex justify-between gap-2 py-2.5"><dt class="text-gray-500">{{ $l }}</dt><dd class="font-semibold text-gray-900 tabular-nums">{{ $v }}</dd></div>
                @endforeach
            </dl>
            <button type="button" wire:click="openPayoutMonth('{{ $s['prev'] }}', 'due')" class="pr-btn mt-3">Open Payout</button>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
        <div class="sa-card p-5 xl:col-span-2 min-w-0 flex flex-col">
            <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
                <div><h3 class="sa-card-title">When Salaries Were Paid</h3><p class="sa-card-sub">Each day money went out · last 12 months</p></div>
                <span class="sa-chip">{{ $inr($s['yearPaid']) }} this session</span>
            </div>
            <div class="relative flex-1" style="min-height: 160px">
                <div class="absolute inset-0" wire:ignore wire:key="chart-prDays"><canvas id="prDays"></canvas></div>
                @unless ($s['charts']['days']['data'])<p class="absolute inset-0 flex items-center justify-center text-sm text-gray-400 pointer-events-none">No salary paid in the last 12 months</p>@endunless
            </div>
        </div>
        <div class="sa-card p-5 min-w-0">
            <h3 class="sa-card-title">{{ now()->format('F') }} So Far</h3>
            <p class="sa-card-sub">Salary earned by today, on the attendance marked</p>
            <p class="mt-4 text-[26px] leading-none font-semibold text-gray-900 tabular-nums">{{ $inr($s['soFar']) }}</p>
            <p class="mt-2 text-xs text-gray-400">of {{ $inr($s['full']) }} net for the full month, pay by {{ $s['nextDue']->format('d M Y') }}</p>
            <div class="mt-3 h-2 rounded-full bg-gray-100"><div class="h-2 rounded-full" style="width: {{ $s['full'] > 0 ? min(100, round($s['soFar'] / $s['full'] * 100)) : 0 }}%; background: #0d9488"></div></div>
            <dl class="mt-2.5 divide-y divide-gray-100 text-sm">
                @foreach ([['Average salary', $s['average']], ['Highest', $s['highest']], ['Lowest', $s['lowest']]] as [$l, $v])
                    <div class="flex justify-between gap-2 py-1.5"><dt class="text-gray-500">{{ $l }}</dt><dd class="font-semibold text-gray-900 tabular-nums">{{ $inr($v) }}</dd></div>
                @endforeach
            </dl>
        </div>
    </div>

    {{-- Payments of this month and the last, with their dates; who is still to be paid --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <div class="sa-card min-w-0 flex flex-col overflow-hidden">
            <div class="px-5 pt-5 pb-3"><h3 class="sa-card-title">To Be Paid</h3><p class="sa-card-sub">{{ $s['prevLabel'] }} · {{ $inr($s['left']) }}</p></div>
            <ul class="sa-scroll max-h-72 px-5 pb-4 divide-y divide-gray-100">
                @forelse ($s['toPay'] as $r)
                    <li class="flex items-center gap-3 py-2.5">@include('livewire.super-admin.partials.payroll-face', ['of' => $r['emp'], 'size' => 'sm'])
                        <span class="flex-1 min-w-0"><span class="block text-sm font-medium text-gray-800 truncate">{{ $r['emp']->name }}</span><span class="block text-xs text-gray-400 truncate">{{ $r['paid'] > 0 ? $inr($r['paid']) . ' paid of ' . $inr($r['f']['net']) : $payRole($r['emp']) }}</span></span>
                        <span class="text-sm font-semibold text-gray-900 tabular-nums">{{ $inr($r['left']) }}</span></li>
                @empty
                    <li class="py-10 text-center text-sm text-gray-400">Everyone is paid</li>
                @endforelse
                @foreach ($s['older'] as $ym => $amount)
                    <li class="flex justify-between gap-3 py-2.5 text-sm"><button type="button" wire:click="openPayoutMonth('{{ $ym }}', 'due')" class="font-medium hover:underline" style="color:#b45309">{{ \Carbon\Carbon::parse($ym . '-01')->format('F Y') }}, still open</button><span class="font-semibold tabular-nums" style="color:#b45309">{{ $inr($amount) }}</span></li>
                @endforeach
            </ul>
        </div>
        @foreach ([[now()->format('F Y'), $s['thisMonth']], [now()->subMonthNoOverflow()->format('F Y'), $s['lastMonth']]] as [$label, $list])
            <div class="sa-card min-w-0 flex flex-col overflow-hidden">
                <div class="px-5 pt-5 pb-3"><h3 class="sa-card-title">Paid in {{ $label }}</h3><p class="sa-card-sub">{{ $list->count() }} {{ $list->count() === 1 ? 'payment' : 'payments' }} · {{ $inr($list->sum('amount')) }}</p></div>
                <ul class="sa-scroll max-h-72 px-5 pb-4 divide-y divide-gray-100">
                    @forelse ($list as $p)
                        <li class="flex items-center gap-3 py-2.5">
                            <span class="w-10 flex-none text-center rounded-lg py-1" style="background:#effaf7;color:#0f766e"><span class="block text-[15px] font-bold leading-none">{{ $p->payment_date->format('d') }}</span><span class="block text-[10.5px]">{{ $p->payment_date->format('M') }}</span></span>
                            <span class="flex-1 min-w-0"><span class="block text-sm font-medium text-gray-800 truncate">{{ $p->employee?->name ?? 'Staff' }}</span><span class="block text-xs text-gray-400 truncate">{{ \Carbon\Carbon::parse($p->month . '-01')->format('M Y') }} salary · {{ $modeName($p->payment_mode) }}</span></span>
                            <span class="text-sm font-semibold tabular-nums" style="color:#0f766e">{{ $inr($p->amount) }}</span></li>
                    @empty
                        <li class="py-10 text-center text-sm text-gray-400">No payment in {{ $label }}</li>
                    @endforelse
                </ul>
            </div>
        @endforeach
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
        <div class="sa-card p-5 xl:col-span-2 min-w-0">
            <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
                <div><h3 class="sa-card-title">Attendance in {{ now()->format('F') }}</h3><p class="sa-card-sub">Today: {{ $s['today']['present'] }} present · {{ $s['today']['half'] }} half day · {{ $s['today']['absent'] }} absent</p></div>
                <div class="flex flex-wrap items-center gap-3 text-xs text-gray-500">@foreach ([['Present', '#0d9488'], ['Half day', '#f59e0b'], ['Absent', '#f87171'], ['Leave', '#38bdf8']] as [$l, $c])<span class="flex items-center gap-1.5"><span class="sa-dot" style="background:{{ $c }}"></span>{{ $l }}</span>@endforeach</div>
            </div>
            <div class="h-56 relative" wire:ignore wire:key="chart-prDaily"><canvas id="prDaily"></canvas></div>
        </div>
        <div class="sa-card p-5 min-w-0">
            <h3 class="sa-card-title">Attendance by Month</h3><p class="sa-card-sub mb-4">Days present of the days marked</p>
            <div class="h-56 relative" wire:ignore wire:key="chart-prPresent"><canvas id="prPresent"></canvas></div>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
        <div class="sa-card p-5 min-w-0">
            <h3 class="sa-card-title">Salary by Type</h3><p class="sa-card-sub mb-5">Where the monthly salary goes</p>
            @if ($s['types'])
                @include('livewire.super-admin.partials.dash-donut', ['segments' => $parts(collect($s['types'])->map(fn ($t, $k) => ['label' => $typeName($k) . ' (' . $t['n'] . ')', 'value' => $t['salary']])), 'center' => $short($s['bill']), 'centerLabel' => 'a month', 'size' => 140, 'legend' => true, 'format' => $short])
            @else<p class="py-8 text-center text-sm text-gray-400">No employees yet</p>@endif
        </div>
        <div class="sa-card p-5 min-w-0">
            <h3 class="sa-card-title">Paid Through</h3><p class="sa-card-sub mb-5">All salary paid so far</p>
            @if ($s['modes'])
                @include('livewire.super-admin.partials.dash-donut', ['segments' => $parts($s['modes']), 'center' => $short(collect($s['modes'])->sum('value')), 'centerLabel' => 'Paid', 'size' => 140, 'legend' => true, 'format' => $short])
            @else<p class="py-8 text-center text-sm text-gray-400">No payment yet</p>@endif
        </div>
        <div class="sa-card p-5 min-w-0 md:col-span-2 xl:col-span-1">
            <h3 class="sa-card-title">Earnings and Deductions</h3><p class="sa-card-sub">{{ $s['prevLabel'] }}</p>
            <dl class="mt-3 divide-y divide-gray-100 text-sm">
                @foreach ($s['heads']['earnings'] as $l => $v)<div class="flex justify-between gap-3 py-2"><dt class="text-gray-500">{{ $l }}</dt><dd class="font-semibold text-gray-900 tabular-nums">{{ $inr($v) }}</dd></div>@endforeach
                @foreach ($s['heads']['deductions'] as $l => $v)<div class="flex justify-between gap-3 py-2"><dt class="text-gray-500">{{ $l }}</dt><dd class="font-semibold tabular-nums" style="color:#dc2626">− {{ $inr($v) }}</dd></div>@endforeach
                <div class="flex justify-between gap-3 py-2"><dt class="font-semibold text-gray-900">Net</dt><dd class="font-semibold tabular-nums" style="color:#0f766e">{{ $inr($s['net']) }}</dd></div>
            </dl>
        </div>
    </div>

    <div class="sa-card p-5 min-w-0">
        <div class="flex flex-wrap items-start justify-between gap-3 mb-2">
            <div><h3 class="sa-card-title">Highest Salaries</h3><p class="sa-card-sub">Each salary and its share of the monthly {{ $inr($s['bill']) }}</p></div>
            @if ($s['people']['active'] > $s['top']->count())<span class="sa-chip">Top {{ $s['top']->count() }} of {{ $s['people']['active'] }}</span>@endif
        </div>
        <div class="divide-y divide-gray-100">
            @forelse ($s['top'] as $e)
                @php $share = $s['bill'] > 0 ? round($e->salary / $s['bill'] * 100, 1) : 0; @endphp
                <button type="button" class="pr-top" wire:key="top-{{ $e->id }}" wire:click="viewEmployee({{ $e->id }})" aria-label="View {{ $e->name }}">
                    <span class="no">{{ $loop->iteration }}</span>
                    @include('livewire.super-admin.partials.payroll-face', ['of' => $e, 'size' => 'sm'])
                    <span class="who"><b>{{ $e->name }}</b><small>{{ $payRole($e) }}</small></span>
                    <span class="bar"><i style="width: {{ $s['highest'] > 0 ? round($e->salary / $s['highest'] * 100) : 0 }}%"></i></span>
                    <span class="pay"><b>{{ $inr($e->salary) }}</b><small>{{ $share }}%</small></span>
                </button>
            @empty
                <p class="py-8 text-center text-sm text-gray-400">No employees yet</p>
            @endforelse
        </div>
    </div>
</div>
@include('livewire.super-admin.partials.dash-charts-js')
