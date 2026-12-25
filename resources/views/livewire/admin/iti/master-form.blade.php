<div class="fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden">
    <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closeMaster"></div>
    <div class="absolute top-0 right-0 bottom-0 w-full max-w-2xl bg-white shadow-2xl flex flex-col">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
            <h2 class="text-lg font-semibold text-gray-900">{{ $masterId ? 'Edit ITI' : 'Add ITI' }}</h2>
            <button type="button" wire:click="closeMaster" aria-label="Close" class="{{ $close }}"><x-icon name="x-mark" class="w-5 h-5" /></button>
        </div>
        <div class="flex-1 overflow-y-auto px-6 py-6 space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div class="sm:col-span-2">
                    <label for="iti-m-name" class="{{ $label }}">ITI Name <span class="text-red-500">*</span></label>
                    <input id="iti-m-name" type="text" wire:model="itiName" maxlength="255" class="{{ $field }}">
                    @error('itiName')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="iti-m-code" class="{{ $label }}">ITI Code</label>
                    <input id="iti-m-code" type="text" wire:model="itiCode" maxlength="60" class="{{ $field }}">
                    @error('itiCode')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>
            </div>
            @php
                $shown = $removeLogo ? null : $existingLogo;
                if ($logo) { try { $shown = $logo->temporaryUrl(); } catch (\Throwable) { $shown = null; } }
            @endphp
            <div>
                <label class="{{ $label }}">Logo</label>
                <div class="flex items-center gap-3">
                    @if ($shown)<img src="{{ $shown }}" alt="" class="w-14 h-14 object-contain border border-gray-200 rounded-lg flex-shrink-0">@endif
                    <input type="file" wire:model="logo" accept="image/*" class="flex-1 min-w-0 text-sm">
                    @if ($shown)<button type="button" wire:click="clearLogo" class="text-xs text-red-500 hover:underline">Remove</button>@endif
                </div>
                <p wire:loading wire:target="logo" class="text-xs text-blue-600 mt-1">Uploading…</p>
                @error('logo')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                <p class="text-[11px] text-gray-400 mt-1">The name, code and logo are printed on the fee receipts.</p>
            </div>

            <div class="border-t border-gray-100 pt-4 space-y-3">
                <h3 class="text-sm font-semibold text-gray-900">Trades and Fees</h3>
                @error('tradeRows')<p class="text-xs text-red-500">{{ $message }}</p>@enderror
                @foreach ($tradeRows as $i => $row)
                    <div wire:key="iti-trade-row-{{ $i }}-{{ $row['id'] ?? 'new' }}" class="grid grid-cols-2 sm:grid-cols-[1.5fr_1fr_1fr_1fr_auto] gap-2 items-start border border-gray-200 rounded-lg p-3">
                        <div>
                            <label class="{{ $label }}">Trade</label>
                            <input type="text" wire:model="tradeRows.{{ $i }}.name" maxlength="120" list="iti-usual-trades" class="{{ $field }}">
                            @error("tradeRows.$i.name")<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="{{ $label }}">Year</label>
                            <select wire:model.live="tradeRows.{{ $i }}.years" class="{{ $field }}"><option value="1">1 year</option><option value="2">2 years</option></select>
                            @error("tradeRows.$i.years")<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="{{ $label }}">1st Year Fee</label>
                            <input type="number" min="0" step="0.01" wire:model="tradeRows.{{ $i }}.fee1" class="{{ $field }}">
                            @error("tradeRows.$i.fee1")<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="{{ $label }}">2nd Year Fee</label>
                            <input type="number" min="0" step="0.01" wire:model="tradeRows.{{ $i }}.fee2" @disabled(($row['years'] ?? '2') === '1') class="{{ $field }} disabled:bg-gray-100">
                            @error("tradeRows.$i.fee2")<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                        </div>
                        <button type="button" wire:click="removeTrade({{ $i }})" title="Remove trade" class="sm:mt-6 p-1.5 text-red-600 hover:bg-red-50 rounded-lg justify-self-start"><x-icon name="trash" class="w-4 h-4" /></button>
                    </div>
                @endforeach
                <datalist id="iti-usual-trades">@foreach (\App\Models\Admin\Iti\ItiTrade::USUAL as $t)<option value="{{ $t }}"></option>@endforeach</datalist>
                <button type="button" wire:click="addTrade" class="text-sm font-medium text-blue-600 hover:text-blue-800">+ Add Trade</button>
                @if ($masterId)
                    <p class="text-xs text-gray-500">A changed fee applies to the students studying in that year now. Those who have moved to the next year or completed keep the fee they had.</p>
                @endif
            </div>
        </div>
        <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-end gap-2 flex-shrink-0">
            <button type="button" wire:click="closeMaster" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">Cancel</button>
            <button type="button" wire:click="saveMaster" wire:loading.attr="disabled" wire:target="saveMaster,logo"
                class="px-5 py-2 bg-gray-900 hover:bg-gray-800 text-white text-sm font-medium rounded-md disabled:opacity-60">Save</button>
        </div>
    </div>
</div>
