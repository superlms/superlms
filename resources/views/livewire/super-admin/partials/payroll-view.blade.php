{{-- Payroll → an employee's View: who they are, their bank, the salary's split
     (saved here, printed on the slip), and Edit / Delete at the foot. --}}
@include('livewire.super-admin.partials.payroll-styles')
@php
    $e     = $selectedEmployee;
    $basic = 'Math.max(0, ' . (float) $e->salary . ' - ' . collect(['hra', 'conveyance', 'special_allowance'])->map(fn ($c) => "n(\$wire.split.$c)")->implode(' - ') . " - own('earning'))";
    $cards = [
        ['Employee Details', [
            'Employee ID' => $e->code, 'Mobile' => $e->mobile, 'Email' => $e->email,
            'Joining Date' => $e->joining_date ? \Carbon\Carbon::parse($e->joining_date)->format('d M Y') : null,
            'PAN' => $e->pan, 'UAN' => $e->uan, 'Machine No.' => $e->biometric_no, 'Address' => $e->address,
        ]],
        ['Bank Details', [
            'Bank' => $e->bank_name, 'Account Holder' => $e->bank_holder_name, 'Account No.' => $e->bank_account_no, 'IFSC' => $e->bank_ifsc, 'Branch' => $e->bank_branch,
        ]],
    ];
@endphp
<div class="pr fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden" x-data @keydown.escape.window="$wire.closeEmpDetailModal()" wire:key="emp-view-{{ $e->id }}">
    <div class="absolute inset-0 bg-black/[0.06] backdrop-blur-[1.5px]" wire:click="closeEmpDetailModal"></div>
    <div class="absolute top-0 right-0 bottom-0 w-full max-w-xl bg-white shadow-2xl flex flex-col">
        <div class="flex items-center gap-3 px-5 py-4 bg-white border-b border-gray-200 flex-shrink-0">
            @include('livewire.super-admin.partials.payroll-face', ['of' => $e, 'size' => 'md'])
            <div class="min-w-0 flex-1">
                <h2 class="text-lg font-semibold text-gray-900 truncate">{{ $e->name }}</h2>
                <p class="text-sm text-gray-500 truncate">{{ $payRole($e) }}</p>
            </div>
            <button type="button" wire:click="closeEmpDetailModal" aria-label="Close" class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100 flex-shrink-0"><x-icon name="x-mark" class="w-5 h-5" /></button>
        </div>

        <div class="flex-1 overflow-y-auto overflow-x-hidden">
            @foreach ($cards as [$title, $lines])
                <section class="pr-part">
                    <h3>{{ $title }}</h3>
                    <dl class="pr-dl">@foreach ($lines as $label => $value)<div><dt>{{ $label }}</dt><dd>{{ $value ?: '—' }}</dd></div>@endforeach</dl>
                </section>
            @endforeach
            <section class="pr-part" x-data="{ n: v => parseFloat(v) || 0, own(k) { return ($wire.splitMore || []).filter(x => x.kind === k).reduce((s, x) => s + this.n(x.amount), 0) }, inr: v => '₹' + Math.round(v).toLocaleString('en-IN') }">
                <h3>Salary Split</h3>
                <p class="text-[13px]" style="color:#6b7c76">₹{{ number_format($e->salary, 0) }} a month · printed on the salary slip</p>
                <div class="pt-4 space-y-4">
                    @foreach (['earning' => ['Earnings', 'Add earning'], 'deduction' => ['Cut every month', 'Add deduction']] as $kind => [$head, $add])
                        <div class="space-y-2">
                            <p class="text-[13px] font-semibold" style="color:#0c2620">{{ $head }}</p>
                            @if ($kind === 'earning')
                                <div class="pr-row text-[13.5px]"><span>Basic Salary <span style="color:#7b8b85">(what is left)</span></span><b class="px-3" style="color:#0f766e" x-text="inr({{ $basic }})"></b><span></span></div>
                            @endif
                            @foreach (\App\Livewire\SuperAdmin\Payroll::SPLIT as $col => [$name, $k])
                                @if ($k === $kind)
                                    <label class="pr-row text-[13.5px]"><span>{{ $name }}</span><input type="number" min="0" wire:model="split.{{ $col }}" placeholder="0" class="pr-in"><span></span></label>
                                    @error('split.' . $col)<p class="text-xs text-red-500">{{ $message }}</p>@enderror
                                @endif
                            @endforeach
                            @foreach ($splitMore as $i => $x)
                                @if ($x['kind'] === $kind)
                                    <div class="pr-row" wire:key="split-{{ $i }}-{{ count($splitMore) }}">
                                        <input type="text" maxlength="60" wire:model="splitMore.{{ $i }}.label" placeholder="{{ $kind === 'earning' ? 'e.g. Medical Allowance' : 'e.g. ESI' }}" aria-label="Name" class="pr-in">
                                        <input type="number" min="1" wire:model="splitMore.{{ $i }}.amount" placeholder="₹" aria-label="Amount" class="pr-in">
                                        <button type="button" class="pr-x" wire:click="removeSplitHead({{ $i }})" title="Remove" aria-label="Remove"><x-icon name="x-mark" /></button>
                                    </div>
                                    @foreach (['label', 'amount'] as $f)@error("splitMore.$i.$f")<p class="text-xs text-red-500">{{ $message }}</p>@enderror @endforeach
                                @endif
                            @endforeach
                            <button type="button" wire:click="addSplitHead('{{ $kind }}')" class="text-[13px] font-semibold hover:underline" style="color:#0f766e">+ {{ $add }}</button>
                        </div>
                    @endforeach
                    @error('split')<p class="text-sm text-red-500">{{ $message }}</p>@enderror
                    <button type="button" class="pr-btn w-full" wire:click="saveSplit" wire:loading.attr="disabled" wire:target="saveSplit">Save Split</button>
                </div>
            </section>

            <section class="pr-part flex flex-wrap gap-x-6 gap-y-2">
                <button type="button" wire:click="openRaise({{ $e->id }})" class="text-[13px] font-semibold hover:underline" style="color:#0f766e">Increase / decrease salary</button>
                <button type="button" wire:click="toggleEmployee({{ $e->id }})" class="text-[13px] font-semibold hover:underline" style="color:#6b7c76">{{ $e->is_active ? 'Left the company? Take them off the payouts' : 'Working again? Put them back on the payouts' }}</button>
            </section>
        </div>

        <div class="px-5 py-3.5 bg-white border-t border-gray-200 flex items-center justify-end gap-6 flex-shrink-0">
            <button type="button" class="pr-link" wire:click="openEmpModal({{ $e->id }})"><x-icon name="pencil-square" /> Edit</button>
            <button type="button" class="pr-link del" wire:click="confirmDeleteEmployee({{ $e->id }})"><x-icon name="trash" /> Delete</button>
        </div>
    </div>
</div>
