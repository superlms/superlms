{{-- The employee form's pay part (App\Livewire\SuperAdmin\Concerns\RunsPayout): the
     salary's break-up and monthly deductions for the slip, PAN and UAN. All optional. --}}
@php $pfBox = 'w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-blue-500 focus:border-blue-500 bg-white'; @endphp
<div class="border-t border-gray-200 pt-5 space-y-4">
    <div>
        <h4 class="text-[15px] font-semibold text-gray-900">Salary Break-up</h4>
        <p class="text-xs text-gray-500 mt-1">Optional. Allowances are part of the salary above; what is left shows as Basic. Deductions are cut every month.</p>
    </div>
    <div class="grid grid-cols-2 gap-4">
        @foreach (['empHra' => 'HRA (₹)', 'empConveyance' => 'Conveyance (₹)', 'empSpecial' => 'Special Allowance (₹)', 'empPf' => 'PF deduction (₹)', 'empPt' => 'Professional Tax (₹)', 'empTds' => 'TDS (₹)'] as $field => $text)
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">{{ $text }}</label>
                <input type="number" min="0" wire:model.defer="{{ $field }}" placeholder="0" class="{{ $pfBox }}">
                @error($field)<p class="text-xs text-rose-500 mt-1">{{ $message }}</p>@enderror
            </div>
        @endforeach
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">PAN</label>
            <input type="text" maxlength="10" wire:model.defer="empPan" placeholder="PAN number" class="{{ $pfBox }}">
            @error('empPan')<p class="text-xs text-rose-500 mt-1">{{ $message }}</p>@enderror
        </div>
        <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">UAN</label>
            <input type="text" maxlength="12" wire:model.defer="empUan" placeholder="PF account (UAN)" class="{{ $pfBox }}">
            @error('empUan')<p class="text-xs text-rose-500 mt-1">{{ $message }}</p>@enderror
        </div>
    </div>
</div>
{{-- The machine number is given by itself and shown on the View panel (2026-12-27). --}}
@error('empBiometricNo')<p class="text-xs text-rose-500">{{ $message }}</p>@enderror
