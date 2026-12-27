{{-- Payroll → Payments: one payment's details in a slide-in (the row's eye). --}}
@php $pv = $viewPaymentId ? $payments->firstWhere('id', $viewPaymentId) : null; @endphp
@if ($pv)
    <div class="pr fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden" style="margin: 0" x-data @keydown.escape.window="$wire.viewPayment(null)" wire:key="payment-view-{{ $pv->id }}">
        <div class="absolute inset-0 bg-black/[0.06] backdrop-blur-[1.5px]" wire:click="viewPayment(null)"></div>
        <div class="absolute top-0 right-0 bottom-0 w-full max-w-xl bg-white shadow-2xl flex flex-col">
            <div class="flex items-center gap-3 px-6 py-4 border-b border-gray-200 flex-shrink-0">
                @if ($pv->employee)@include('livewire.super-admin.partials.payroll-face', ['of' => $pv->employee, 'size' => 'sm'])@endif
                <div class="min-w-0 flex-1"><h2 class="text-lg font-semibold text-gray-900">Salary Payment</h2><p class="text-xs text-gray-500 mt-0.5 truncate">{{ $pv->employee?->name ?? 'Employee' }} · {{ \Carbon\Carbon::parse($pv->month . '-01')->format('F Y') }}</p></div>
                <button type="button" wire:click="viewPayment(null)" aria-label="Close" class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100"><x-icon name="x-mark" class="w-5 h-5" /></button>
            </div>
            <div class="flex-1 overflow-y-auto px-6 py-6">
                <div class="pb-5 mb-5 border-b border-gray-200">
                    <div class="flex items-center gap-3"><p class="text-[30px] leading-tight font-bold tabular-nums" style="color:#0c2620;letter-spacing:-.03em">₹{{ number_format((float) $pv->amount, 2) }}</p>
                        <span class="pr-tag {{ $pv->status === 'paid' ? 'ok' : 'warn' }}">{{ ucfirst($pv->status) }}</span></div>
                    <p class="mt-1 text-[13px]" style="color:#6b7c76">{{ \App\Support\NumberToWords::rupees((float) $pv->amount) }}</p>
                </div>
                <dl class="pr-says">
                    @foreach (['Salary of' => \Carbon\Carbon::parse($pv->month . '-01')->format('F Y'), 'Paid on' => $pv->payment_date?->format('d M Y'), 'Paid through' => \App\Livewire\SuperAdmin\Payroll::MODES[$pv->payment_mode] ?? $pv->payment_mode, 'Transaction no.' => $pv->transaction_id, 'Paid by' => $pv->paid_by, 'Receipt no.' => $pv->receipt_number, 'Remark' => $pv->remark,
                        'Bank' => $pv->employee?->bank_name, 'Account no.' => $pv->employee?->bank_account_no] as $label => $value)
                        <div><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>
                    @endforeach
                </dl>
            </div>
            @if ($pv->employee && $pv->month < now()->format('Y-m'))
                <div class="px-6 py-3.5 border-t border-gray-200 flex justify-end flex-shrink-0">
                    <button type="button" class="pr-btn" wire:click="downloadSlip({{ $pv->super_admin_employee_id }}, '{{ $pv->month }}')"><x-icon name="arrow-down-tray" /> Download Slip</button>
                </div>
            @endif
        </div>
    </div>
@endif
