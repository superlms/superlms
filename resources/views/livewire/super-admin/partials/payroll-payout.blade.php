{{-- Payroll → Payout in Home's look (2026-12-27): the month's figures as cards,
     the months before it as a chart and where everyone stands, then a row for
     each person with Pay, the month's extras and the salary slip. The month,
     status, type and name are picked in the header's filters; it opens on this
     month, everyone. Sums: App\Support\StaffPayroll. --}}
@include('livewire.super-admin.partials.dash-styles')
@include('livewire.super-admin.partials.home-skin')
@include('livewire.super-admin.partials.payroll-styles')
@php
    $inr    = fn ($v) => '₹' . number_format((float) $v, 0);
    $short  = fn ($v) => \App\Support\DashboardChart::inrShort((float) $v);
    $sum    = $payoutSum;
    $t      = $payoutTrend;
    $label  = \Carbon\Carbon::parse($payoutMonth . '-01')->format('F Y');
    $chips  = ['paid' => ['Paid', 'ok', '#0d9488'], 'going' => ['On its way', 'warn', '#38bdf8'], 'part' => ['Part paid', 'warn', '#f59e0b'], 'due' => ['To pay', 'warn', '#fbbf24'],
               'overdue' => ['Overdue', 'bad', '#ef4444'], 'running' => ['Month running', '', '#99e0d3'], 'nil' => ['Nothing due', '', '#cbd5e1']];
    $gap    = (int) now()->startOfDay()->diffInDays($sum['due'], false);
    $when   = $gap < 0 ? abs($gap) . (abs($gap) === 1 ? ' day' : ' days') . ' late' : ($gap === 0 ? 'today' : 'in ' . $gap . ($gap === 1 ? ' day' : ' days'));
    $pct    = $sum['net'] > 0 ? min(100, round($sum['paid'] / $sum['net'] * 100)) : 0;
    $kpi    = ['color' => 'teal', 'trend' => null, 'flat' => false];
    $parts  = collect($chips)->map(fn ($c, $k) => ['label' => $c[0], 'value' => (int) ($sum['states'][$k] ?? 0), 'color' => $c[2]])->where('value', '>', 0)->values()->all();
@endphp
<div class="pr sa-skin sa-home space-y-5" style="background: transparent" data-no-empty-art>
    <div data-sa-charts="payout" data-payload="{{ json_encode($t) }}" class="hidden"></div>

    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5">
        @include('livewire.super-admin.partials.dash-kpi', $kpi + ['label' => 'Net Salary', 'value' => $short($sum['net']), 'icon' => 'banknotes', 'series' => $t['net'], 'sub' => 'Earnings ' . $inr($sum['gross']) . ' · deductions ' . $inr($sum['cut'])])
        @include('livewire.super-admin.partials.dash-kpi', $kpi + ['label' => 'Paid', 'value' => $short($sum['paid']), 'icon' => 'check-circle', 'series' => $t['paid'], 'sub' => $pct . '% of the net salary'])
        @include('livewire.super-admin.partials.dash-kpi', $kpi + ['label' => 'Left to Pay', 'value' => $short($sum['left']), 'icon' => 'clock', 'series' => $t['left'], 'sub' => $sum['left'] > 0 ? 'Pay by ' . $sum['due']->format('d M Y') . ' · ' . $when : 'All settled'])
        @include('livewire.super-admin.partials.dash-kpi', $kpi + ['label' => 'People Settled', 'value' => $sum['done'] . ' / ' . $sum['people'], 'icon' => 'users', 'series' => $t['settled'], 'sub' => ($sum['people'] - $sum['done']) . ' still to be settled'])
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
        <div class="sa-card p-5 xl:col-span-2 min-w-0">
            <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
                <div><h3 class="sa-card-title">Salary and Payments</h3><p class="sa-card-sub">Each month's net salary beside what was paid for it</p></div>
                <div class="flex items-center gap-3 text-xs text-gray-500"><span class="flex items-center gap-1.5"><span class="sa-dot" style="background:#99e0d3"></span>Salary</span><span class="flex items-center gap-1.5"><span class="sa-dot" style="background:#0d9488"></span>Paid</span></div>
            </div>
            <div class="h-56 relative" wire:ignore wire:key="chart-poMonths"><canvas id="poMonths"></canvas></div>
        </div>
        <div class="sa-card p-5 min-w-0">
            <h3 class="sa-card-title">Where Everyone Stands</h3><p class="sa-card-sub mb-5">{{ $label }}</p>
            @if ($parts)
                @include('livewire.super-admin.partials.dash-donut', ['segments' => $parts, 'center' => (string) $sum['people'], 'centerLabel' => $sum['people'] === 1 ? 'person' : 'people', 'size' => 140, 'legend' => true, 'format' => fn ($v) => (string) (int) $v])
            @else<p class="py-8 text-center text-sm text-gray-400">Nobody on the payroll</p>@endif
        </div>
    </div>

    @if ($olderDues)
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1.5 px-5 py-3 rounded-2xl text-[13.5px]" style="background:#fff8ec;color:#92400e">
            <span>Still unpaid from earlier:</span>
            @foreach ($olderDues as $ym => $amount)
                <button type="button" class="font-semibold underline underline-offset-2" wire:click="openPayoutMonth('{{ $ym }}', 'due')">{{ \Carbon\Carbon::parse($ym . '-01')->format('M Y') }} {{ $inr($amount) }}</button>
            @endforeach
        </div>
    @endif

    <section class="sa-card min-w-0 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 px-5 pt-5 pb-3">
            <div><h3 class="sa-card-title">Employees · {{ $label }}</h3><p class="sa-card-sub">{{ $payoutRows->count() }} of {{ $sum['people'] }} shown</p></div>
            @if ($sum['left'] > 0)
                <button type="button" wire:click="bankSheet" class="pr-link" title="Names, account numbers, IFSC and amounts still to pay (Excel)"><x-icon name="arrow-down-tray" /> Bank sheet</button>
            @endif
        </div>
        @if ($payoutRows->isEmpty())
            <p class="pr-none">{{ $sum['people'] ? 'Nobody matches' : 'Nobody on the payroll for ' . $label }}</p>
        @else
            <div class="pr-list still">
                <table style="min-width: 980px">
                    <thead><tr><th>Employee</th><th>Monthly salary</th><th>Paid days</th><th class="n">Earnings</th><th class="n">Deductions</th><th class="n">Net pay</th><th class="n">Paid</th><th>Status</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($payoutRows as $r)
                            @php $e = $r['emp']; $f = $r['f']; [$text, $tone] = $chips[$r['going'] > 0 ? 'going' : $r['status']]; @endphp
                            <tr wire:key="po-{{ $payoutMonth }}-{{ $e->id }}">
                                <td><div class="flex items-center gap-3 min-w-0">
                                    @include('livewire.super-admin.partials.payroll-face', ['of' => $e, 'size' => 'sm'])
                                    <div class="min-w-0"><b>{{ $e->name }}</b><small>{{ $e->code }} · {{ $e->designation ?: $typeName($e->type) }}</small></div>
                                </div></td>
                                <td><b>{{ $inr($f['base']) }}</b></td>
                                <td>{{ \App\Support\StaffPayroll::days($f['paid_days']) }} / {{ $f['days'] }}
                                    @if ($f['stale'])
                                        <small>Attendance changed · <button type="button" wire:click="recalculate({{ $e->id }})" class="font-semibold hover:underline" style="color:#0f766e">Recalculate</button></small>
                                    @elseif ($f['present'] + $f['absent'] + $f['half'] + $f['leave'] > 0)
                                        <small>P {{ $f['present'] }} · A {{ $f['absent'] }}@if ($f['half']) · ½ {{ $f['half'] }}@endif</small>
                                    @endif
                                </td>
                                <td class="n">{{ $inr($f['gross']) }}</td>
                                <td class="n">{{ $f['cut'] > 0 ? $inr($f['cut']) : '—' }}</td>
                                <td class="n"><b>{{ $inr($f['net']) }}</b></td>
                                <td class="n">{{ $r['paid'] > 0 ? $inr($r['paid']) : '—' }}
                                    @if ($r['paid'] > 0 && $r['left'] > 0)<small>{{ $inr($r['left']) }} left</small>@elseif ($r['extra'] > 0)<small style="color:#b45309">{{ $inr($r['extra']) }} extra</small>@elseif ($r['last'])<small>{{ \Carbon\Carbon::parse($r['last'])->format('d M Y') }}</small>@endif
                                </td>
                                <td><span class="pr-tag {{ $tone }}">{{ $text }}</span></td>
                                <td><div class="acts">
                                    @if ($r['left'] > 0 && $r['going'] <= 0)
                                        @if ($rzpOn && $sum['over'])
                                            <button type="button" wire:click="openRazorpay({{ $e->id }})" class="pr-btn" style="height: 34px">Pay</button>
                                            <button type="button" wire:click="openPayout({{ $e->id }})" class="pr-ic" title="Record a payment made outside Razorpay" aria-label="Record a payment made outside Razorpay"><x-icon name="pencil-square" /></button>
                                        @else
                                            <button type="button" wire:click="openPayout({{ $e->id }})" class="pr-btn" style="height: 34px">Pay</button>
                                        @endif
                                    @endif
                                    <button type="button" wire:click="openExtras({{ $e->id }})" class="pr-ic" title="Bonus, advance and other extras" aria-label="Bonus, advance and other extras"><x-icon name="plus" /></button>
                                    @if ($sum['over'])<button type="button" wire:click="downloadSlip({{ $e->id }}, '{{ $payoutMonth }}')" class="pr-ic" title="Salary slip" aria-label="Salary slip"><x-icon name="arrow-down-tray" /></button>@endif
                                </div></td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot><tr style="border-top: 1px solid #e6ecea">
                        <td colspan="3"><b>Total · {{ $payoutRows->count() }} {{ $payoutRows->count() === 1 ? 'employee' : 'employees' }}</b></td>
                        <td class="n"><b>{{ $inr($payoutRows->sum(fn ($r) => $r['f']['gross'])) }}</b></td>
                        <td class="n"><b>{{ $inr($payoutRows->sum(fn ($r) => $r['f']['cut'])) }}</b></td>
                        <td class="n"><b>{{ $inr($payoutRows->sum(fn ($r) => $r['f']['net'])) }}</b></td>
                        <td class="n"><b>{{ $inr($payoutRows->sum('paid')) }}</b></td>
                        <td colspan="2"></td>
                    </tr></tfoot>
                </table>
            </div>
        @endif
    </section>
</div>
