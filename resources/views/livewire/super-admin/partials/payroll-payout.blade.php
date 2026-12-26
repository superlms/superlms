{{-- Payroll → Payout (2026-12-26): one month at a time — what is to be paid,
     what has been, what is left and by when — then a row for everyone: their
     days, earnings, deductions, net pay and where it stands, with Pay, the
     month's extras and the salary slip. Sums: App\Support\StaffPayroll. --}}
@php
    $inr    = fn ($v) => '₹' . number_format((float) $v, 0);
    $sum    = $payoutSum;
    $label  = \Carbon\Carbon::parse($payoutMonth . '-01')->format('F Y');
    $atEnd  = $payoutMonth >= now()->format('Y-m');
    $chips  = ['paid' => ['Paid', 'po-ok'], 'nil' => ['Nothing due', 'po-mute'], 'running' => ['Month running', 'po-mute'],
               'part' => ['Part paid', 'po-warn'], 'due' => ['To pay', 'po-warn'], 'overdue' => ['Overdue', 'po-bad']];
    $pct    = $sum['net'] > 0 ? min(100, round($sum['paid'] / $sum['net'] * 100)) : 0;
    $older  = collect($olderDues);
@endphp
<style>
    .po { font-family: 'Geist', 'Segoe UI', system-ui, sans-serif; color: #2b433b; }
    .po-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
    .po-month { display: inline-flex; align-items: center; background: #fff; border: 1px solid #e9eeec; border-radius: 999px; padding: 3px; }
    .po-month b { min-width: 132px; text-align: center; font-size: 14px; font-weight: 700; color: #0c2620; }
    .po-month button { width: 32px; height: 32px; border-radius: 999px; display: grid; place-items: center; color: #0f766e; }
    .po-month button:hover:not(:disabled) { background: #e8f6f2; } .po-month button:disabled { opacity: .3; }
    .po-seg { display: inline-flex; background: #fff; border: 1px solid #e9eeec; border-radius: 999px; padding: 3px; }
    .po-seg button { height: 32px; padding: 0 14px; border-radius: 999px; font-size: 13px; font-weight: 500; color: #6b7c76; }
    .po-seg button.on { background: #e8f6f2; color: #0f766e; font-weight: 600; }
    .po-find { height: 38px !important; border-radius: 999px !important; border: 1px solid #e9eeec !important; background: #fff; padding: 0 16px !important; font-size: 13px !important; }
    .po-kpis { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
    @media (min-width: 1024px) { .po-kpis { grid-template-columns: 1.5fr 1fr 1fr 1fr; } }
    .po-kpi { background: #fff; border: 1px solid #e9eeec; border-radius: 16px; padding: 14px 16px; min-width: 0; }
    .po-kpi p { font-size: 12px; color: #6b7c76; } .po-kpi strong { display: block; margin: 3px 0 2px; font-size: 22px; line-height: 1.2; font-weight: 700; letter-spacing: -.02em; color: #0c2620; font-variant-numeric: tabular-nums; }
    .po-prog { height: 6px; margin-top: 8px; border-radius: 999px; background: #eef1f0; overflow: hidden; } .po-prog i { display: block; height: 100%; border-radius: 999px; background: #0d9488; }
    .po-old { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding: 10px 16px; border-radius: 14px; background: #fff8ec; border: 1px solid #fbe6c2; font-size: 13px; color: #92400e; }
    .po-old button { font-weight: 600; text-decoration: underline; text-underline-offset: 2px; }
    .po-list { background: #fff; border: 1px solid #e9eeec; border-radius: 16px; overflow-x: auto; }
    .po-list table { width: 100%; min-width: 960px; border-collapse: collapse; }
    .po-list th { padding: 11px 12px; font-size: 11.5px; font-weight: 600; color: #8b9893; text-align: left; border-bottom: 1px solid #eef1f0; white-space: nowrap; }
    .po-list td { padding: 11px 12px; font-size: 13px; border-bottom: 1px solid #f3f6f5; vertical-align: middle; font-variant-numeric: tabular-nums; }
    .po-list tbody tr:last-child td { border-bottom: 0; } .po-list tbody tr:hover { background: #fafcfb; }
    .po-list .n { text-align: right; white-space: nowrap; } .po-list small { display: block; font-size: 11.5px; color: #8b9893; }
    .po-list tfoot td { border-top: 1px solid #eef1f0; border-bottom: 0; font-weight: 700; color: #0c2620; }
    .po-chip { display: inline-flex; align-items: center; height: 24px; padding: 0 10px; border-radius: 999px; font-size: 11.5px; font-weight: 600; white-space: nowrap; }
    .po-ok { background: #e6f7ef; color: #047857; } .po-warn { background: #fff4e0; color: #b45309; } .po-bad { background: #fdecec; color: #dc2626; } .po-mute { background: #f1f4f3; color: #6b7c76; }
    .po-acts { display: flex; align-items: center; justify-content: flex-end; gap: 6px; }
    .po-pay { height: 30px; padding: 0 14px; border-radius: 999px; background: #0d9488; color: #fff; font-size: 12.5px; font-weight: 600; } .po-pay:hover { background: #0f766e; }
</style>
@include('livewire.admin._partials.class-card-styles')

<div class="po space-y-4">
    <div class="po-bar">
        <div class="po-month">
            <button type="button" wire:click="shiftPayoutMonth(-1)" aria-label="Month before"><x-icon name="chevron-left" class="w-4 h-4" /></button>
            <b>{{ $label }}</b>
            <button type="button" wire:click="shiftPayoutMonth(1)" @disabled($atEnd) aria-label="Month after"><x-icon name="chevron-right" class="w-4 h-4" /></button>
        </div>
        <div class="po-seg">
            @foreach (['' => 'Everyone', 'due' => 'To pay', 'paid' => 'Paid'] as $key => $text)
                <button type="button" wire:click="$set('payoutStatus', '{{ $key }}')" class="{{ $payoutStatus === $key ? 'on' : '' }}">{{ $text }}</button>
            @endforeach
        </div>
        <select wire:model.live="payoutType" class="po-find" style="padding-right: 34px !important" aria-label="Type">
            <option value="">All types</option>
            @foreach ($typeOptions as $val => $text)<option value="{{ $val }}">{{ $text }}</option>@endforeach
        </select>
        <input type="text" wire:model.live.debounce.300ms="payoutSearch" placeholder="Search employee..." class="po-find flex-1 min-w-[9rem] max-w-xs">
        @if ($sum['left'] > 0)
            <button type="button" wire:click="bankSheet" class="ml-auto text-sm font-semibold text-blue-600 hover:underline" title="Names, account numbers, IFSC and amounts still to pay (Excel)">Bank sheet</button>
        @endif
    </div>

    <div class="po-kpis">
        <div class="po-kpi">
            <p>Net salary · {{ $label }}</p>
            <strong>{{ $inr($sum['net']) }}</strong>
            <p>Earnings {{ $inr($sum['gross']) }} · deductions {{ $inr($sum['cut']) }}</p>
            <div class="po-prog"><i style="width: {{ $pct }}%"></i></div>
        </div>
        <div class="po-kpi"><p>Paid</p><strong style="color:#0f766e">{{ $inr($sum['paid']) }}</strong><p>{{ $sum['done'] }} of {{ $sum['people'] }} settled</p></div>
        <div class="po-kpi"><p>Left to pay</p><strong style="color:{{ $sum['left'] > 0 ? '#b45309' : '#0c2620' }}">{{ $inr($sum['left']) }}</strong><p>{{ $sum['people'] - $sum['done'] }} {{ $sum['people'] - $sum['done'] === 1 ? 'person' : 'people' }}</p></div>
        <div class="po-kpi">
            <p>Pay by</p><strong>{{ $sum['due']->format('d M Y') }}</strong>
            @php $gap = (int) now()->startOfDay()->diffInDays($sum['due'], false); @endphp
            <p>
                @if ($sum['left'] <= 0) All settled
                @elseif ($gap < 0) <span style="color:#dc2626">{{ abs($gap) }} {{ abs($gap) === 1 ? 'day' : 'days' }} late</span>
                @elseif ($gap === 0) Today
                @else In {{ $gap }} {{ $gap === 1 ? 'day' : 'days' }}
                @endif
            </p>
        </div>
    </div>

    @if ($older->isNotEmpty())
        <div class="po-old">
            <span>Still unpaid from earlier:</span>
            @foreach ($older as $ym => $amount)
                <button type="button" wire:click="openPayoutMonth('{{ $ym }}', 'due')">{{ \Carbon\Carbon::parse($ym . '-01')->format('M Y') }} {{ $inr($amount) }}</button>
            @endforeach
        </div>
    @endif

    @if ($payoutRows->isEmpty())
        <div class="bg-white rounded-xl border border-gray-200 px-4 py-16 text-center">
            <p class="text-sm font-medium text-gray-600">{{ $sum['people'] ? 'Nobody matches' : 'Nobody on the payroll for ' . $label }}</p>
        </div>
    @else
        <div class="po-list">
            <table>
                <thead><tr><th>Employee</th><th>Monthly salary</th><th>Paid days</th><th class="n">Earnings</th><th class="n">Deductions</th><th class="n">Net pay</th><th class="n">Paid</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @foreach ($payoutRows as $r)
                        @php $e = $r['emp']; $f = $r['f']; [$text, $tone] = $chips[$r['status']]; @endphp
                        <tr wire:key="po-{{ $payoutMonth }}-{{ $e->id }}">
                            <td>
                                <div class="flex items-center gap-2.5 min-w-0">
                                    @if ($e->photo)<img class="sc-face sm" style="cursor:default" src="{{ $e->photo }}" alt="">@else<span class="sc-face sm" aria-hidden="true">{{ mb_strtoupper(mb_substr($e->name, 0, 1)) }}</span>@endif
                                    <div class="min-w-0"><span class="font-semibold" style="color:#0c2620">{{ $e->name }}</span><small>{{ $e->code }} · {{ $e->designation ?: $typeName($e->type) }}</small></div>
                                </div>
                            </td>
                            <td><b style="color:#0c2620">{{ $inr($f['base']) }}</b>
                                <small><button type="button" wire:click="openRaise({{ $e->id }})" class="font-semibold hover:underline whitespace-nowrap" style="color:#0f766e">Increase / decrease</button></small></td>
                            <td>{{ \App\Support\StaffPayroll::days($f['paid_days']) }} / {{ $f['days'] }}
                                <small>
                                    @if ($f['stale'])
                                        Attendance changed · <button type="button" wire:click="recalculate({{ $e->id }})" class="text-blue-600 hover:underline">Recalculate</button>
                                    @elseif ($f['present'] + $f['absent'] + $f['half'] + $f['leave'] === 0)
                                        Attendance not marked
                                    @else
                                        P {{ $f['present'] }} · A {{ $f['absent'] }}@if ($f['half']) · ½ {{ $f['half'] }}@endif
                                    @endif
                                </small>
                            </td>
                            <td class="n">{{ $inr($f['gross']) }}</td>
                            <td class="n">{{ $f['cut'] > 0 ? $inr($f['cut']) : '—' }}</td>
                            <td class="n font-bold" style="color:#0c2620">{{ $inr($f['net']) }}</td>
                            <td class="n">{{ $r['paid'] > 0 ? $inr($r['paid']) : '—' }}
                                @if ($r['paid'] > 0 && $r['left'] > 0)<small>{{ $inr($r['left']) }} left</small>@elseif ($r['extra'] > 0)<small style="color:#b45309">{{ $inr($r['extra']) }} extra</small>@elseif ($r['last'])<small>{{ \Carbon\Carbon::parse($r['last'])->format('d M Y') }}</small>@endif
                            </td>
                            <td><span class="po-chip {{ $tone }}">{{ $text }}</span></td>
                            <td>
                                <div class="po-acts">
                                    @if ($r['left'] > 0)<button type="button" wire:click="openPayout({{ $e->id }})" class="po-pay">Pay</button>@endif
                                    <button type="button" wire:click="openExtras({{ $e->id }})" class="sc-btn" title="Bonus, advance and other extras" aria-label="Bonus, advance and other extras"><x-icon name="plus" /></button>
                                    @if ($sum['over'])<button type="button" wire:click="downloadSlip({{ $e->id }}, '{{ $payoutMonth }}')" class="sc-btn" title="Salary slip" aria-label="Salary slip"><x-icon name="arrow-down-tray" /></button>@endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr>
                    <td colspan="3">Total · {{ $payoutRows->count() }} {{ $payoutRows->count() === 1 ? 'employee' : 'employees' }}</td>
                    <td class="n">{{ $inr($payoutRows->sum(fn ($r) => $r['f']['gross'])) }}</td>
                    <td class="n">{{ $inr($payoutRows->sum(fn ($r) => $r['f']['cut'])) }}</td>
                    <td class="n">{{ $inr($payoutRows->sum(fn ($r) => $r['f']['net'])) }}</td>
                    <td class="n">{{ $inr($payoutRows->sum('paid')) }}</td>
                    <td colspan="2"></td>
                </tr></tfoot>
            </table>
        </div>
    @endif
</div>
