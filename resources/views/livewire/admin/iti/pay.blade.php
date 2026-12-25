<div class="fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden">
    <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closePay"></div>
    <div class="absolute top-0 right-0 bottom-0 w-full max-w-xl bg-white shadow-2xl flex flex-col">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
            <div class="min-w-0">
                <h2 class="text-lg font-semibold text-gray-900 truncate">{{ $paying->name }}</h2>
                <p class="text-xs text-gray-500">{{ $paying->trade?->name }} · {{ $years[$paying->year] ?? '' }} · Father: {{ $paying->father_name }}</p>
            </div>
            <button type="button" wire:click="closePay" aria-label="Close" class="{{ $close }}"><x-icon name="x-mark" class="w-5 h-5" /></button>
        </div>
        <div class="flex-1 overflow-y-auto px-6 py-6 space-y-5">
            @if ($last = $paying->payments->firstWhere('id', $lastPaymentId))
                <div class="flex items-center gap-3 bg-emerald-50 border border-emerald-200 rounded-lg px-4 py-3">
                    <p class="flex-1 text-sm text-emerald-800"><strong>{{ $inr($last->amount) }}</strong> received · {{ $last->receipt_number }}</p>
                    <a href="{{ $receipt($last->id) }}" target="_blank" rel="noopener" data-no-download-loader
                        class="px-3 py-1.5 text-xs font-semibold text-white bg-emerald-600 hover:bg-emerald-700 rounded-md whitespace-nowrap">Print Receipt</a>
                </div>
            @endif

            @if (collect($payLedger)->sum('balance') > 0)
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="iti-pay-year" class="{{ $label }}">Fee Of <span class="text-red-500">*</span></label>
                        <select id="iti-pay-year" wire:model.live="payYear" class="{{ $field }}">
                            @foreach ($payLedger as $y => $row)<option value="{{ $y }}">{{ $row['label'] }} ({{ $inr($row['balance']) }} due)</option>@endforeach
                        </select>
                        @error('payYear')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="iti-pay-amount" class="{{ $label }}">Amount (₹) <span class="text-red-500">*</span></label>
                        <input id="iti-pay-amount" type="number" min="1" step="0.01" wire:model="payAmount" class="{{ $field }}">
                        @error('payAmount')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="iti-pay-date" class="{{ $label }}">Date <span class="text-red-500">*</span></label>
                        <input id="iti-pay-date" type="date" wire:model="payDate" max="{{ now()->toDateString() }}" class="{{ $field }}">
                        @error('payDate')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="iti-pay-mode" class="{{ $label }}">Mode <span class="text-red-500">*</span></label>
                        <select id="iti-pay-mode" wire:model="payMode" class="{{ $field }}">
                            @foreach (\App\Models\Admin\Iti\ItiFeePayment::MODES as $k => $name)<option value="{{ $k }}">{{ $name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label for="iti-pay-by" class="{{ $label }}">Collected By <span class="text-red-500">*</span></label>
                        <input id="iti-pay-by" type="text" wire:model="payCollectedBy" maxlength="255" class="{{ $field }}">
                        @error('payCollectedBy')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label for="iti-pay-remark" class="{{ $label }}">Remark</label>
                        <input id="iti-pay-remark" type="text" wire:model="payRemark" maxlength="255" class="{{ $field }}">
                        @error('payRemark')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                    </div>
                </div>
            @else
                <p class="text-sm text-gray-600 bg-gray-50 border border-gray-200 rounded-lg px-4 py-3">Nothing is due from this student.</p>
            @endif

            @include('livewire.admin.iti.fee-standing', ['ledger' => $payLedger, 'person' => $paying])
        </div>
        <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-end gap-2 flex-shrink-0">
            <button type="button" wire:click="closePay" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">Close</button>
            @if (collect($payLedger)->sum('balance') > 0)
                <button type="button" wire:click="savePayment" wire:loading.attr="disabled" wire:target="savePayment"
                    class="px-5 py-2 bg-gray-900 hover:bg-gray-800 text-white text-sm font-medium rounded-md disabled:opacity-60">Save Fee</button>
            @endif
        </div>
    </div>
</div>
