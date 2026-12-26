{{-- Payroll → Salary Account (2026-12-26): everyone first; one person's details
     and bank as two cards with their months under them; and a month's own
     screen, each part on a card of its own. --}}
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
<div class="pr space-y-4">
@if (!$salaryPerson || !$salaryAccount)
    @php $lastYm = now()->subMonthNoOverflow(); @endphp
    <div class="pr-grid">
        @forelse ($salaryPeople as $p)
            @php $row = $cardPay[$p->id] ?? null; @endphp
            <button type="button" class="pr-card pr-mon" wire:key="acc-{{ $p->id }}" wire:click="$set('salaryEmpId', '{{ $p->id }}')">
                <div class="flex items-center gap-3">
                    @include('livewire.super-admin.partials.payroll-face', ['of' => $p, 'size' => 'md'])
                    <div class="min-w-0"><h4 class="truncate">{{ $p->name }}</h4><small class="block truncate">{{ $payRole($p) }}</small></div>
                </div>
                <p class="big">{{ $money($p->salary) }}</p>
                <p class="line">a month @if ($p->is_active)· {{ $money($nowPay[$p->id] ?? 0) }} so far in {{ now()->format('M') }}@endif</p>
                <div class="mt-3">
                    @if (!$row)<span class="pr-tag">{{ $p->is_active ? 'Not on ' . $lastYm->format('M') . "'s payroll" : 'Left' }}</span>
                    @elseif ($row['left'] > 0)<span class="pr-tag {{ $row['status'] === 'overdue' ? 'bad' : 'warn' }}">{{ $lastYm->format('M') }}: {{ $money($row['left']) }} to pay</span>
                    @else<span class="pr-tag ok">{{ $lastYm->format('M') }} paid</span>@endif
                </div>
            </button>
        @empty
            <p class="pr-none">No employees found</p>
        @endforelse
    </div>
@elseif ($m)
    {{-- ─── A MONTH'S OWN SCREEN ─── --}}
    @php
        $over   = $m['paid'] - $m['payable'];
        $marked = $m['present'] + $m['absent'] + $m['half'] + $m['leave'] > 0;
        [$text, $tone] = $stand($m);
        $due    = \App\Support\StaffPayroll::dueDate($m['ym']);
        $modes  = \App\Livewire\SuperAdmin\Payroll::MODES;
    @endphp
    <div class="flex flex-wrap items-center gap-3">
        <button type="button" class="pr-ic" wire:click="closeSalaryMonth" title="All months" aria-label="All months"><x-icon name="arrow-left" /></button>
        <div class="min-w-0"><h2 class="text-lg font-bold leading-tight" style="color:#0c2620">{{ $m['label'] }}</h2><p class="text-[13px]" style="color:#6b7c76">{{ $salaryPerson->name }} · {{ $salaryPerson->code }}</p></div>
        <span class="pr-tag {{ $tone }}">{{ $text }}</span>
    </div>

    <div class="pr-kpis">
        <div class="pr-card pr-kpi"><p>Monthly salary</p><b>{{ $money($m['base']) }}</b><p>{{ $money($m['per_day']) }} a day</p></div>
        <div class="pr-card pr-kpi"><p>{{ $m['running'] ? 'Net pay as it stands' : 'Net pay' }}</p><b style="color:#0f766e">{{ $money($m['payable']) }}</b><p>{{ $m['running'] ? $money($m['so_far']) . ' earned so far' : 'after all deductions' }}</p></div>
        <div class="pr-card pr-kpi"><p>Paid</p><b>{{ $money($m['paid']) }}</b><p>{{ count($m['payments']) }} payment{{ count($m['payments']) === 1 ? '' : 's' }}</p></div>
        <div class="pr-card pr-kpi"><p>{{ $over > 0 ? 'Paid extra' : 'Balance' }}</p><b style="{{ $over > 0 ? 'color:#b45309' : ($over < 0 && !$m['running'] ? 'color:#dc2626' : '') }}">{{ $money(abs($over)) }}</b><p>pay by {{ $due->format('d M Y') }}</p></div>
    </div>
    @if ($over > 0)
        <p class="rounded-2xl px-4 py-3 text-sm" style="background:#fff8ec;color:#92400e">{{ $money($over) }} has been paid over this month's salary — {{ $money($m['paid']) }} paid against {{ $money($m['payable']) }}.</p>
    @endif

    <div class="pr-two items-start">
        <section class="pr-card">
            <div class="pr-h"><x-icon name="calendar-days" /><div><h3>Attendance</h3><small>{{ $marked ? $num($m['paid_days']) . ' of ' . $m['days'] . ' days paid' : 'Not marked — every day is paid' }}</small></div></div>
            <div class="pr-att"><div><b>{{ $m['present'] }}</b>Present</div><div><b>{{ $m['absent'] }}</b>Absent</div><div><b>{{ $m['half'] }}</b>Half day</div><div><b>{{ $m['leave'] }}</b>Leave</div></div>
            @if ($monthDays)
                <div class="pr-cal">
                    @foreach (['S', 'M', 'T', 'W', 'T', 'F', 'S'] as $d)<b>{{ $d }}</b>@endforeach
                    @for ($i = 0; $i < $monthDays['lead']; $i++)<span></span>@endfor
                    @foreach ($monthDays['days'] as $n => $x)<i class="{{ $x['status'] }}" title="{{ $x['status'] !== '' ? ucfirst(str_replace('_', ' ', $x['status'])) : 'Not marked' }}{{ $x['note'] !== '' ? ' · ' . $x['note'] : '' }}">{{ $n }}</i>@endforeach
                </div>
            @endif
            <p class="px-[18px] pb-4 text-[12.5px]" style="color:#6b7c76">
                {{ $m['paid_leave'] > 0 ? $m['paid_leave'] . ' absent counted as a paid leave' : 'Paid leave not used' }}@if ($m['cut_days'] > 0) · {{ $num($m['cut_days']) }} day{{ (float) $m['cut_days'] === 1.0 ? '' : 's' }} cut · {{ $money($m['deduction']) }}@endif
            </p>
        </section>

        <section class="pr-card">
            <div class="pr-h"><x-icon name="banknotes" /><div><h3>Salary Details</h3><small>{{ $m['cut'] > 0 ? 'Earnings, then what is cut' : 'Nothing cut' }}</small></div></div>
            <dl class="pr-dl">
                @foreach ($m['earnings'] as $x)<div><dt>{{ $x['label'] }}</dt><dd>{{ $money($x['amount']) }}</dd></div>@endforeach
                @if ($m['deductions'])<div><dt style="color:#0c2620;font-weight:600">Gross earnings</dt><dd>{{ $money($m['gross']) }}</dd></div>@endif
                @foreach ($m['deductions'] as $x)<div><dt>{{ $x['label'] }}</dt><dd class="cut">− {{ $money($x['amount']) }}</dd></div>@endforeach
                <div class="sum"><dt>Net pay</dt><dd>{{ $money($m['payable']) }}</dd></div>
            </dl>
        </section>

        <section class="pr-card">
            <div class="pr-h"><x-icon name="credit-card" /><div><h3>Payment</h3><small>{{ $m['payments'] ? 'Last paid on ' . end($m['payments'])['date'] : 'Pay by ' . $due->format('d M Y') }}</small></div></div>
            @if ($m['payments'])
                <dl class="pr-dl">
                    @foreach ($m['payments'] as $i => $pay)
                        <div wire:key="sal-pay-{{ $pay['id'] ?? $i }}">
                            <dt class="min-w-0" style="flex: 1 1 auto"><b style="color:#1d352d">{{ $pay['date'] }}</b><br><span class="text-[12px]">{{ implode(' · ', array_filter([$modes[$pay['mode']] ?? $pay['mode'], $pay['ref'], $pay['from'] ? 'by ' . $pay['from'] : null, $pay['remark']])) }}</span></dt>
                            <dd class="flex items-center gap-1" style="flex: none">{{ $money($pay['amount']) }}
                                <button type="button" class="pr-x" wire:click="editPayment({{ $pay['id'] }})" title="Edit" aria-label="Edit payment"><x-icon name="pencil-square" /></button></dd>
                        </div>
                    @endforeach
                    <div class="sum"><dt>Total paid</dt><dd>{{ $money($m['paid']) }}</dd></div>
                </dl>
            @else
                <p class="pr-none" style="padding: 18px">No payment in {{ $m['label'] }} yet.</p>
            @endif
        </section>

        <div class="space-y-4 min-w-0">
            <section class="pr-card">
                <div class="pr-h"><x-icon name="document-text" /><div><h3>Salary Slip</h3><small>{{ $m['running'] ? 'Ready once the month is over' : 'PS-' . str_replace('-', '', $m['ym']) . '-' . $salaryPerson->code }}</small></div></div>
                @unless ($m['running'])
                    <div class="px-[18px] pb-4 flex flex-wrap items-center gap-2">
                        <button type="button" class="pr-btn" wire:click="downloadSlip({{ $salaryPerson->id }}, '{{ $m['ym'] }}')"><x-icon name="arrow-down-tray" /> Download Slip</button>
                        @if ($m['stale'])<button type="button" class="pr-btn soft" wire:click="recalculateMonth({{ $salaryPerson->id }}, '{{ $m['ym'] }}')" title="Attendance changed after the slip was made">Recalculate</button>@endif
                    </div>
                @endunless
            </section>
            @include('livewire.super-admin.partials.payroll-bank', ['of' => $salaryPerson])
        </div>
    </div>
@else
    {{-- ─── ONE PERSON: details, bank, months ─── --}}
    <div class="pr-two">
        <section class="pr-card">
            <div class="flex items-center gap-3 px-[18px] pt-4 pb-3">
                @include('livewire.super-admin.partials.payroll-face', ['of' => $salaryPerson, 'size' => 'md'])
                <div class="min-w-0"><h3 class="text-base font-bold truncate" style="color:#0c2620">{{ $salaryPerson->name }}</h3><p class="text-[13px] truncate" style="color:#6b7c76">{{ $payRole($salaryPerson) }}</p></div>
            </div>
            <dl class="pr-dl">
                @foreach (['Monthly salary' => $money($salaryPerson->salary), 'Mobile' => $salaryPerson->mobile ?: '—', 'Email' => $salaryPerson->email ?: '—', 'Joining date' => $day($salaryPerson->joining_date), 'Employee ID' => $salaryPerson->code] as $label => $value)
                    <div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
            </dl>
        </section>
        @include('livewire.super-admin.partials.payroll-bank', ['of' => $salaryPerson])
    </div>

    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1 pt-2">
        <h3 class="text-base font-bold" style="color:#0c2620">Salary by month</h3>
        <p class="text-[13px] tabular-nums" style="color:#6b7c76">Salary <b style="color:#0c2620">{{ $money($salaryAccount['payable']) }}</b> · Paid <b style="color:#0f766e">{{ $money($salaryAccount['paid']) }}</b> · Balance <b style="color:{{ $salaryAccount['balance'] > 0 ? '#dc2626' : '#0c2620' }}">{{ $money($salaryAccount['balance']) }}</b></p>
    </div>
    <div class="pr-grid">
        @foreach ($salaryAccount['months'] as $mo)
            @php [$text, $tone] = $stand($mo); $pct = $mo['payable'] > 0 ? min(100, round($mo['paid'] / $mo['payable'] * 100)) : 0; @endphp
            <button type="button" class="pr-card pr-mon" wire:key="sal-month-{{ $mo['ym'] }}" wire:click="openSalaryMonth('{{ $mo['ym'] }}')" aria-label="Open {{ $mo['label'] }}">
                <header><div><h4>{{ $mo['label'] }}</h4><small>@if ($mo['present'] + $mo['absent'] + $mo['half'] + $mo['leave'] > 0)Present {{ $mo['present'] }} · Absent {{ $mo['absent'] }} · Half {{ $mo['half'] }}@if ($mo['leave'] > 0) · Leave {{ $mo['leave'] }}@endif @else Attendance not marked @endif</small></div><span class="pr-tag {{ $tone }}">{{ $text }}</span></header>
                <p class="big">{{ $money($mo['payable']) }}</p>
                <p class="line">{{ $mo['running'] ? $money($mo['so_far']) . ' earned so far' : ($mo['cut'] > 0 ? $money($mo['gross']) . ' less ' . $money($mo['cut']) . ' cut' : 'Full salary, nothing cut') }}</p>
                <div class="pr-bar"><i style="width: {{ $pct }}%"></i></div>
                <p class="line">{{ $money($mo['paid']) }} paid{{ $mo["payments"] ? " on " . end($mo["payments"])["date"] : ($mo["running"] ? "" : " · pay by " . \App\Support\StaffPayroll::dueDate($mo["ym"])->format("d M")) }}</p>
            </button>
        @endforeach
    </div>
@endif
</div>
