{{-- Payroll → Salary Account: everyone first; one person's details, bank and
     salary split as three cards with their months in a list under them; and a
     month's own screen in Home's look, with the Razorpay transfer above its
     payments, bank and slip (2026-12-27). --}}
@include('livewire.super-admin.partials.dash-styles')
@include('livewire.super-admin.partials.home-skin')
@include('livewire.super-admin.partials.payroll-styles')
@php
    $money = fn ($v) => '₹' . number_format((float) $v, 0);
    $day   = fn ($d) => $d ? \Carbon\Carbon::parse($d)->format('d M Y') : '—';
    $num   = fn ($n) => \App\Support\StaffPayroll::days((float) $n);
    // How a month stands: its words and colour.
    $stand = function (array $m) {
        $left = $m['payable'] - $m['paid'];
        return match (true) {
            $m['running'] && $m['paid'] <= 0 => ['Running', ''],
            $left <= 0                       => [$left < 0 ? 'Paid extra' : 'Paid', $left < 0 ? 'warn' : 'ok'],
            $m['paid'] > 0                   => ['Part paid', 'warn'],
            now()->startOfDay()->gt(\App\Support\StaffPayroll::dueDate($m['ym'])) => ['Unpaid', 'bad'],
            default                          => ['To pay', 'warn'],
        };
    };
    $m = $salaryPerson && $salaryAccount && $salaryMonthView !== '' ? collect($salaryAccount['months'])->firstWhere('ym', $salaryMonthView) : null;
@endphp
<div class="pr sa-skin sa-home space-y-5" style="background: transparent" data-no-empty-art>
@if (!$salaryPerson || !$salaryAccount)
    @php $lastYm = now()->subMonthNoOverflow(); @endphp
    <div class="pr-grid" style="grid-template-columns: repeat(auto-fill, minmax(min(100%, 270px), 1fr)); gap: 18px">
        @forelse ($salaryPeople as $p)
            @php $row = $cardPay[$p->id] ?? null; @endphp
            <button type="button" class="pr-card pr-acc" wire:key="acc-{{ $p->id }}" wire:click="$set('salaryEmpId', '{{ $p->id }}')" aria-label="Open {{ $p->name }}'s salary account">
                <div class="flex items-center gap-3 min-w-0">
                    @include('livewire.super-admin.partials.payroll-face', ['of' => $p, 'size' => 'md'])
                    <div class="min-w-0"><h4 class="truncate">{{ $p->name }}</h4><p class="role truncate">{{ $payRole($p) }}</p></div>
                </div>
                <div class="figs">
                    <div><span>Monthly salary</span><b>{{ $money($p->salary) }}</b></div>
                    <div><span>{{ now()->format('M') }} so far</span><b style="color:#0f766e">{{ $p->is_active ? $money($nowPay[$p->id] ?? 0) : '—' }}</b></div>
                </div>
                <div class="foot">
                    @if (!$row)<span class="pr-tag">{{ $p->is_active ? 'Not on ' . $lastYm->format('M') . "'s payroll" : 'Left' }}</span>
                    @elseif ($row['going'] > 0)<span class="pr-tag warn">{{ $lastYm->format('M') }}: on its way</span>
                    @elseif ($row['left'] > 0)<span class="pr-tag {{ $row['status'] === 'overdue' ? 'bad' : 'warn' }}">{{ $lastYm->format('M') }}: {{ $money($row['left']) }} to pay</span>
                    @else<span class="pr-tag ok">{{ $lastYm->format('M') }} paid</span>@endif
                    <x-icon name="chevron-right" />
                </div>
            </button>
        @empty
            <p class="pr-none">No employees found</p>
        @endforelse
    </div>
@elseif ($m)
    {{-- ─── A MONTH'S OWN SCREEN ─── --}}
    @php
        $left   = max(0, round($m['payable'] - $m['paid'], 2));
        $over   = $m['paid'] - $m['payable'];
        $marked = $m['present'] + $m['absent'] + $m['half'] + $m['leave'] > 0;
        [$text, $tone] = $stand($m);
        $due    = \App\Support\StaffPayroll::dueDate($m['ym']);
        $modes  = \App\Livewire\SuperAdmin\Payroll::MODES;
        $going  = $monthPayouts->first(fn ($p) => $p->going() && !$p->is_test);
        $toPay  = !$m['running'] && $left > 0 && !$going;
        $byRzp  = $monthPayouts->pluck('salary_payment_id')->filter()->all();
        if ($going) { [$text, $tone] = ['On its way', 'warn']; }
        $kpis = [
            ['Monthly Salary', $money($m['base']), $money($m['per_day']) . ' a day', 'banknotes', ''],
            ['Net Pay', $money($m['payable']), $m['running'] ? $money($m['so_far']) . ' earned so far' : 'After all deductions', 'calculator', ''],
            ['Paid', $money($m['paid']), count($m['payments']) . (count($m['payments']) === 1 ? ' payment' : ' payments'), 'check-circle', ''],
            [$over > 0 ? 'Paid Extra' : 'Balance', $money(abs($over)), 'Pay by ' . $due->format('d M Y'), 'clock', $over > 0 ? '#b45309' : ($over < 0 && !$m['running'] ? '#dc2626' : '')],
        ];
    @endphp
    <div class="flex flex-wrap items-center gap-3">
        <button type="button" class="pr-ic" wire:click="closeSalaryMonth" title="All months" aria-label="All months"><x-icon name="arrow-left" /></button>
        @include('livewire.super-admin.partials.payroll-face', ['of' => $salaryPerson, 'size' => 'sm'])
        <div class="min-w-0"><h2 class="sk-display text-xl font-extrabold leading-tight">{{ $m['label'] }}</h2><p class="text-[13px]" style="color:#6b7c76">{{ $salaryPerson->name }} · {{ $salaryPerson->code }}</p></div>
        <span class="pr-tag {{ $tone }}">{{ $text }}</span>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5">
        @foreach ($kpis as [$label, $value, $sub, $icon, $ink])
            <div class="sa-card sa-kpi p-5 min-w-0">
                <div class="flex items-center justify-between gap-2"><p class="text-[13.5px] font-medium" style="color:#6b7c76">{{ $label }}</p><span class="w-9 h-9 grid place-items-center rounded-xl flex-none" style="background:#effaf7;color:#0d9488"><x-icon name="{{ $icon }}" class="w-[18px] h-[18px]" /></span></div>
                <p class="sa-kpi-value mt-3 tabular-nums" @if ($ink) style="color:{{ $ink }}" @endif>{{ $value }}</p>
                <p class="mt-2.5 text-[12.5px]" style="color:#6b7c76">{{ $sub }}</p>
            </div>
        @endforeach
    </div>
    @if ($over > 0)
        <p class="rounded-2xl px-4 py-3 text-sm" style="background:#fff8ec;color:#92400e">{{ $money($over) }} has been paid over this month's salary: {{ $money($m['paid']) }} paid against {{ $money($m['payable']) }}.</p>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <section class="sa-card min-w-0">
            <div class="px-5 pt-5 pb-4"><h3 class="sa-card-title">Attendance</h3><p class="sa-card-sub">{{ $marked ? $num($m['paid_days']) . ' of ' . $m['days'] . ' days paid' : 'Not marked, so every day is paid' }}</p></div>
            <div class="pr-stats">
                @foreach ([['Present', $m['present'], '#0d9488'], ['Absent', $m['absent'], '#ef4444'], ['Half day', $m['half'], '#f59e0b'], ['Leave', $m['leave'], '#3b82f6']] as [$label, $n, $dot])<div><span style="--dot: {{ $dot }}">{{ $label }}</span><b>{{ $n }}</b></div>@endforeach
            </div>
            @if ($monthDays)
                <div class="pr-month">
                    @foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $d)<b>{{ $d }}</b>@endforeach
                    @for ($i = 0; $i < $monthDays['lead']; $i++)<span></span>@endfor
                    @foreach ($monthDays['days'] as $n => $x)<i class="{{ $x['status'] }}" title="{{ $x['status'] !== '' ? ucfirst(str_replace('_', ' ', $x['status'])) : 'Not marked' }}{{ $x['note'] !== '' ? ' · ' . $x['note'] : '' }}">{{ $n }}</i>@endforeach
                </div>
            @endif
            <p class="px-5 pb-5 text-[12.5px]" style="color:#6b7c76">
                {{ $m['paid_leave'] > 0 ? $m['paid_leave'] . ' absent counted as a paid leave' : 'Paid leave not used' }}@if ($m['cut_days'] > 0) · {{ $num($m['cut_days']) }} day{{ (float) $m['cut_days'] === 1.0 ? '' : 's' }} cut · {{ $money($m['deduction']) }}@endif
            </p>
        </section>

        <section class="sa-card min-w-0">
            <div class="px-5 pt-5 pb-4"><h3 class="sa-card-title">Salary Details</h3><p class="sa-card-sub">{{ $m['cut'] > 0 ? 'Earnings, then what is cut' : 'Nothing cut' }}</p></div>
            <dl class="pr-dl" style="padding: 0 20px 18px">
                @foreach ($m['earnings'] as $x)<div><dt>{{ $x['label'] }}</dt><dd>{{ $money($x['amount']) }}</dd></div>@endforeach
                @if ($m['deductions'])<div><dt style="color:#0c2620;font-weight:600">Gross earnings</dt><dd>{{ $money($m['gross']) }}</dd></div>@endif
                @foreach ($m['deductions'] as $x)<div><dt>{{ $x['label'] }}</dt><dd class="cut">− {{ $money($x['amount']) }}</dd></div>@endforeach
                <div class="sum"><dt>Net pay</dt><dd>{{ $money($m['payable']) }}</dd></div>
            </dl>
        </section>
    </div>

    {{-- The transfer to the bank, above what was paid --}}
    @if ($toPay || $monthPayouts->isNotEmpty())
        <section class="sa-card min-w-0">
            <div class="p-5 flex flex-wrap items-center gap-x-6 gap-y-4">
                <div class="min-w-0 flex-1" style="flex-basis: 260px">
                    <h3 class="sa-card-title">Razorpay Payout @if ($rzpTest)<span class="pr-tag warn ml-1">Test keys</span>@endif</h3>
                    <p class="sa-card-sub">{{ $going ? $money($going->amount) . ' is on its way to the bank. It shows as paid once the bank confirms.' : ($toPay ? $money($left) . ' to ' . ($salaryPerson->bank_account_no ? ($salaryPerson->bank_name ?: 'account') . ' ••' . substr($salaryPerson->bank_account_no, -4) : 'the bank: no account saved yet') : 'Transfers of this month') }}</p>
                </div>
                @if ($toPay)
                    <ol class="pr-steps">@foreach (['Review', 'Email code', 'Mobile code', 'Bank transfer'] as $i => $step)<li><i>{{ $i + 1 }}</i>{{ $step }}</li>@endforeach</ol>
                    @if ($rzpOn)
                        <button type="button" class="pr-btn" wire:click="openRazorpay({{ $salaryPerson->id }}, '{{ $m['ym'] }}')"><x-icon name="paper-airplane" /> Pay {{ $money($left) }}</button>
                    @else
                        <button type="button" class="pr-btn soft" wire:click="openPaySettings"><x-icon name="link" /> Connect Razorpay</button>
                    @endif
                @endif
            </div>
            @if ($monthPayouts->isNotEmpty())
                <div class="pr-list still" style="border-top: 1px solid #eef2f0">
                    <table>
                        <thead><tr><th>Sent on</th><th>Amount</th><th>To</th><th>Bank reference (UTR)</th><th>Status</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($monthPayouts as $p)
                                @php [$pText, $pTone] = $p->stand(); $to = $p->beneficiary; @endphp
                                <tr wire:key="payout-{{ $p->id }}">
                                    <td>{{ $p->created_at->format('d M Y') }}<small>{{ $p->created_at->format('h:i A') }}{{ $p->requested_by ? ' · ' . $p->requested_by : '' }}</small></td>
                                    <td><b>{{ $money($p->amount) }}</b><small>{{ $p->mode }}{{ $p->is_test ? ' · test' : '' }}</small></td>
                                    <td>{{ $to['name'] ?? '—' }}<small>{{ trim(($to['bank'] ?? '') . ' ••' . substr($to['account'] ?? '', -4)) }}</small></td>
                                    <td>{{ $p->utr ?: '—' }}</td>
                                    <td style="max-width: 280px"><span class="pr-tag {{ $pTone }}">{{ $pText }}</span>@if ($p->error)<small class="mt-1">{{ $p->error }}</small>@endif</td>
                                    <td><div class="acts">
                                        @if ($p->going())
                                            <button type="button" class="pr-ic" wire:click="checkPayout({{ $p->id }})" wire:loading.attr="disabled" title="Check status" aria-label="Check status"><x-icon name="arrow-path" /></button>
                                            @if ($p->status === 'queued')<button type="button" class="pr-ic del" wire:click="cancelPayout({{ $p->id }})" wire:confirm="Cancel this transfer of {{ $money($p->amount) }}?" title="Cancel" aria-label="Cancel transfer"><x-icon name="x-mark" /></button>@endif
                                        @endif
                                    </div></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif

    <div class="pr-three">
        <section class="sa-card min-w-0">
            <div class="px-5 pt-5 pb-3"><h3 class="sa-card-title">Payments</h3><p class="sa-card-sub">{{ $m['payments'] ? 'Last paid on ' . end($m['payments'])['date'] : 'Pay by ' . $due->format('d M Y') }}</p></div>
            @if ($m['payments'])
                <dl class="pr-dl" style="padding: 0 20px 16px">
                    @foreach ($m['payments'] as $i => $pay)
                        <div wire:key="sal-pay-{{ $pay['id'] ?? $i }}">
                            <dt class="min-w-0" style="flex: 1 1 auto"><b style="color:#1d352d">{{ $pay['date'] }}</b><br><span class="text-[12px]" style="overflow-wrap: anywhere">{{ implode(' · ', array_filter([$modes[$pay['mode']] ?? $pay['mode'], $pay['ref'], $pay['from'] ? 'by ' . $pay['from'] : null, $pay['remark']])) }}</span></dt>
                            <dd class="flex items-center gap-1 self-start" style="flex: none">{{ $money($pay['amount']) }}
                                @unless (in_array($pay['id'], $byRzp))
                                    <button type="button" class="pr-x" wire:click="editPayment({{ $pay['id'] }})" title="Edit" aria-label="Edit payment"><x-icon name="pencil-square" /></button>
                                    <button type="button" class="pr-x" wire:click="deletePayment({{ $pay['id'] }})" wire:confirm="Delete this payment of {{ $money($pay['amount']) }}? It also leaves the Ledger." title="Delete" aria-label="Delete payment"><x-icon name="trash" /></button>
                                @endunless</dd>
                        </div>
                    @endforeach
                    <div class="sum"><dt>Total paid</dt><dd>{{ $money($m['paid']) }}</dd></div>
                </dl>
            @else
                <p class="px-5 pb-6 pt-3 text-[13.5px]" style="color:#6b7c76">No payment in {{ $m['label'] }} yet.</p>
            @endif
        </section>

        <section class="sa-card min-w-0">
            <div class="px-5 pt-5 pb-3"><h3 class="sa-card-title">Bank Details</h3><p class="sa-card-sub">Where the salary goes</p></div>
            <dl class="pr-dl" style="padding: 0 20px 16px">
                @foreach (['Bank' => $salaryPerson->bank_name, 'Account holder' => $salaryPerson->bank_holder_name, 'Account no.' => $salaryPerson->bank_account_no, 'IFSC' => $salaryPerson->bank_ifsc, 'Branch' => $salaryPerson->bank_branch] as $label => $value)
                    <div><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>
                @endforeach
            </dl>
        </section>

        {{-- Not paid yet: this card pays it. Paid: it is the slip. --}}
        @if ($toPay)
            <section class="sa-card min-w-0" style="background: linear-gradient(160deg, #e9f8f4, #fff 62%); border-color: #c5e9e0">
                <div class="px-5 pt-5"><h3 class="sa-card-title">Pay Salary</h3><p class="sa-card-sub">{{ $m['paid'] > 0 ? $money($m['paid']) . ' of ' . $money($m['payable']) . ' paid' : 'Not paid yet' }} · pay by {{ $due->format('d M Y') }}</p>
                    <p class="mt-4 text-[32px] leading-none font-extrabold tabular-nums" style="color:#0c2620">{{ $money($left) }}</p></div>
                <div class="px-5 pb-5 pt-5 mt-auto space-y-2.5">
                    <button type="button" class="pr-btn w-full" style="height: 42px" wire:click="openRazorpay({{ $salaryPerson->id }}, '{{ $m['ym'] }}')"><x-icon name="paper-airplane" /> Pay Salary</button>
                    <button type="button" class="pr-btn soft w-full" wire:click="openPayout({{ $salaryPerson->id }}, '{{ $m['ym'] }}')">Already paid? Record it</button>
                    <button type="button" class="block mx-auto pt-1 text-[13px] font-semibold hover:underline" style="color:#0f766e" wire:click="downloadSlip({{ $salaryPerson->id }}, '{{ $m['ym'] }}')">Download Slip</button>
                </div>
            </section>
        @else
            <section class="sa-card min-w-0">
                <div class="px-5 pt-5"><h3 class="sa-card-title">Salary Slip</h3><p class="sa-card-sub">{{ $m['running'] ? 'Ready once the month is over' : 'PS-' . str_replace('-', '', $m['ym']) . '-' . $salaryPerson->code }}</p>
                    <p class="mt-4 text-[32px] leading-none font-extrabold tabular-nums" style="color:#0c2620">{{ $money($m['running'] ? $m['so_far'] : ($going ? $going->amount : $m['paid'])) }}</p>
                    <p class="mt-2 text-[12.5px]" style="color:#6b7c76">{{ $m['running'] ? 'Earned so far' : ($going ? 'On its way to the bank' : 'Paid for ' . $m['label']) }}</p></div>
                @unless ($m['running'])
                    <div class="px-5 pb-5 pt-5 mt-auto space-y-2.5">
                        <button type="button" class="pr-btn w-full" style="height: 42px" wire:click="downloadSlip({{ $salaryPerson->id }}, '{{ $m['ym'] }}')"><x-icon name="arrow-down-tray" /> Download Slip</button>
                    </div>
                @endunless
            </section>
        @endif
    </div>
    @if ($m['stale'] && !$m['running'])
        <p class="text-[13px]" style="color:#6b7c76">Attendance changed after this month's figures were kept. <button type="button" class="font-semibold hover:underline" style="color:#0f766e" wire:click="recalculateMonth({{ $salaryPerson->id }}, '{{ $m['ym'] }}')">Recalculate</button></p>
    @endif
@else
    {{-- ─── ONE PERSON: details, bank and split, then the months ─── --}}
    @php
        $heads = collect(\App\Livewire\SuperAdmin\Payroll::SPLIT)->map(fn ($x, $col) => ['label' => $x[0], 'kind' => $x[1], 'amount' => (float) $salaryPerson->$col])->values()
            ->concat(\App\Support\StaffPayroll::ownHeads($salaryPerson))->filter(fn ($x) => (float) $x['amount'] > 0);
        $basic = (float) $salaryPerson->salary - $heads->where('kind', 'earning')->sum('amount');
        $cuts  = $heads->where('kind', 'deduction');
        $lines = [
            ['Employee Details', 'identification', ['Employee ID' => $salaryPerson->code, 'Mobile' => $salaryPerson->mobile, 'Email' => $salaryPerson->email, 'Joining date' => $salaryPerson->joining_date ? $day($salaryPerson->joining_date) : null, 'PAN' => $salaryPerson->pan]],
            ['Bank Details', 'building-library', ['Bank' => $salaryPerson->bank_name, 'Account holder' => $salaryPerson->bank_holder_name, 'Account no.' => $salaryPerson->bank_account_no, 'IFSC' => $salaryPerson->bank_ifsc, 'Branch' => $salaryPerson->bank_branch]],
        ];
    @endphp
    <div class="flex flex-wrap items-center gap-3">
        <button type="button" class="pr-ic" wire:click="$set('salaryEmpId', '')" title="Everyone" aria-label="Everyone"><x-icon name="arrow-left" /></button>
        @include('livewire.super-admin.partials.payroll-face', ['of' => $salaryPerson, 'size' => 'md'])
        <div class="min-w-0"><h2 class="sk-display text-xl font-extrabold leading-tight truncate">{{ $salaryPerson->name }}</h2><p class="text-[13px] truncate" style="color:#6b7c76">{{ $payRole($salaryPerson) }}</p></div>
    </div>

    <div class="pr-three">
        @foreach ($lines as [$title, $icon, $rows])
            <section class="sa-card min-w-0">
                <div class="pr-h"><x-icon name="{{ $icon }}" /><div><h3 class="sa-card-title">{{ $title }}</h3></div></div>
                <dl class="pr-dl">@foreach ($rows as $label => $value)<div><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>@endforeach</dl>
            </section>
        @endforeach
        <section class="sa-card min-w-0">
            <div class="pr-h"><x-icon name="banknotes" /><div><h3 class="sa-card-title">Salary Split</h3></div></div>
            <dl class="pr-dl">
                <div><dt>Basic Salary</dt><dd>{{ $money($basic) }}</dd></div>
                @foreach ($heads->where('kind', 'earning') as $x)<div><dt>{{ $x['label'] }}</dt><dd>{{ $money($x['amount']) }}</dd></div>@endforeach
                <div class="sum"><dt>Monthly salary</dt><dd>{{ $money($salaryPerson->salary) }}</dd></div>
                @foreach ($cuts as $x)<div><dt>{{ $x['label'] }}</dt><dd class="cut">− {{ $money($x['amount']) }}</dd></div>@endforeach
                @if ($cuts->isNotEmpty())<div class="sum"><dt>After deductions</dt><dd>{{ $money(max(0, (float) $salaryPerson->salary - $cuts->sum('amount'))) }}</dd></div>@endif
            </dl>
            <button type="button" class="self-start px-[18px] pb-4 mt-auto text-[13px] font-semibold hover:underline" style="color:#0f766e" wire:click="viewEmployee({{ $salaryPerson->id }})">Change the split</button>
        </section>
    </div>

    <section class="sa-card min-w-0 overflow-hidden">
        <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 px-5 pt-5 pb-3">
            <h3 class="sa-card-title">Salary by month</h3>
            <p class="text-[13px] tabular-nums" style="color:#6b7c76">Salary <b style="color:#0c2620">{{ $money($salaryAccount['payable']) }}</b> · Paid <b style="color:#0f766e">{{ $money($salaryAccount['paid']) }}</b> · Balance <b style="color:{{ $salaryAccount['balance'] > 0 ? '#dc2626' : '#0c2620' }}">{{ $money($salaryAccount['balance']) }}</b></p>
        </div>
        <div class="pr-list">
            <table>
                <thead><tr><th>Month</th><th>Attendance</th><th class="n">Earnings</th><th class="n">Deductions</th><th class="n">Net pay</th><th class="n">Paid</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @foreach ($salaryAccount['months'] as $mo)
                        @php [$text, $tone] = $stand($mo); @endphp
                        <tr wire:key="sal-month-{{ $mo['ym'] }}" wire:click="openSalaryMonth('{{ $mo['ym'] }}')">
                            <td><b>{{ $mo['label'] }}</b></td>
                            <td>@if ($mo['present'] + $mo['absent'] + $mo['half'] + $mo['leave'] > 0)Present {{ $mo['present'] }} · Absent {{ $mo['absent'] }} · Half {{ $mo['half'] }}@if ($mo['leave'] > 0) · Leave {{ $mo['leave'] }}@endif @else<span class="no">Not marked</span>@endif</td>
                            <td class="n">{{ $money($mo['gross']) }}</td>
                            <td class="n">{{ $mo['cut'] > 0 ? $money($mo['cut']) : '—' }}</td>
                            <td class="n"><b>{{ $money($mo['payable']) }}</b>@if ($mo['running'])<small>{{ $money($mo['so_far']) }} so far</small>@endif</td>
                            <td class="n">{{ $mo['paid'] > 0 ? $money($mo['paid']) : '—' }}@if ($mo['payments'])<small>{{ end($mo['payments'])['date'] }}</small>@endif</td>
                            <td><span class="pr-tag {{ $tone }}">{{ $text }}</span></td>
                            <td><div class="acts"><button type="button" class="pr-ic" title="Open" aria-label="Open {{ $mo['label'] }}"><x-icon name="chevron-right" /></button></div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endif
</div>
