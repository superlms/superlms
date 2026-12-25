<div class="fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden">
    <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closeForm"></div>
    <div class="absolute top-0 right-0 bottom-0 w-full max-w-xl bg-white shadow-2xl flex flex-col">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
            <h2 class="text-lg font-semibold text-gray-900">{{ $editingId ? 'Edit ITI Student' : 'Add ITI Student' }}</h2>
            <button type="button" wire:click="closeForm" aria-label="Close" class="{{ $close }}"><x-icon name="x-mark" class="w-5 h-5" /></button>
        </div>

        <div class="flex-1 overflow-y-auto px-6 py-6 space-y-4">
            @if (!$hasMaster)
                <p class="text-sm text-amber-700 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2">
                    Add your ITI and its trades first:
                    <button type="button" wire:click="showTab('master')" class="font-semibold underline">Master Data</button>
                </p>
            @endif

            @php
                $shown = $removePhoto ? null : $existingPhoto;
                if ($photo) { try { $shown = $photo->temporaryUrl(); } catch (\Throwable) { $shown = null; } }
            @endphp
            <div>
                <label class="{{ $label }}">Photo</label>
                <div class="flex items-center gap-3">
                    @if ($shown)
                        <img src="{{ $shown }}" alt="" class="w-14 h-14 rounded-full object-cover border border-gray-200 flex-shrink-0">
                    @else
                        <span class="w-14 h-14 rounded-full bg-gray-100 text-gray-400 flex items-center justify-center flex-shrink-0"><x-icon name="user" class="w-6 h-6" /></span>
                    @endif
                    <input type="file" wire:model="photo" accept="image/*" class="flex-1 min-w-0 text-sm">
                    @if ($shown)<button type="button" wire:click="clearPhoto" class="text-xs text-red-500 hover:underline">Remove</button>@endif
                </div>
                <p wire:loading wire:target="photo" class="text-xs text-blue-600 mt-1">Uploading…</p>
                @error('photo')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @foreach ([
                    ['name', 'Full Name', 'text', true, 120],
                    ['mobile', 'Mobile', 'tel', true, 20],
                    ['fatherName', "Father's Name", 'text', true, 120],
                    ['motherName', "Mother's Name", 'text', true, 120],
                    ['dob', 'Date of Birth', 'date', false, null],
                    ['aadhaarNo', 'Aadhaar Number', 'text', false, 14],
                ] as [$prop, $title, $type, $must, $max])
                    <div>
                        <label for="iti-{{ $prop }}" class="{{ $label }}">{{ $title }} @if ($must)<span class="text-red-500">*</span>@endif</label>
                        <input id="iti-{{ $prop }}" type="{{ $type }}" wire:model="{{ $prop }}" @if ($max) maxlength="{{ $max }}" @endif @if ($prop === 'aadhaarNo') inputmode="numeric" @endif class="{{ $field }}">
                        @error($prop)<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                @foreach ([
                    ['gender', 'Gender', \App\Models\Admin\Iti\ItiStudent::GENDERS],
                    ['caste', 'Caste', \App\Models\Admin\Iti\ItiStudent::CASTES],
                    ['state', 'State', \App\Models\Admin\Iti\ItiStudent::STATES],
                ] as [$prop, $title, $options])
                    <div>
                        <label for="iti-{{ $prop }}" class="{{ $label }}">{{ $title }}</label>
                        <select id="iti-{{ $prop }}" wire:model="{{ $prop }}" class="{{ $field }}">
                            <option value="">Select {{ strtolower($title) }}</option>
                            @foreach ($options as $o)<option value="{{ $o }}">{{ $o }}</option>@endforeach
                        </select>
                        @error($prop)<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                    </div>
                @endforeach
                <div>
                    <label for="iti-district" class="{{ $label }}">District</label>
                    <input id="iti-district" type="text" wire:model="district" maxlength="80" class="{{ $field }}">
                    @error('district')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="border-t border-gray-100 pt-4 grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div class="sm:col-span-2">
                    <label for="iti-institute" class="{{ $label }}">ITI Name <span class="text-red-500">*</span></label>
                    <select id="iti-institute" wire:model.live="instituteId" class="{{ $field }}">
                        <option value="">Select ITI</option>
                        @foreach ($formItis as $iti)<option value="{{ $iti->id }}">{{ $iti->name }}{{ $iti->code ? ' (' . $iti->code . ')' : '' }}</option>@endforeach
                    </select>
                    @error('instituteId')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>
                @php $picked = $formTrades->firstWhere('id', (int) $tradeId); @endphp
                <div>
                    <label for="iti-trade" class="{{ $label }}">Trade <span class="text-red-500">*</span></label>
                    <select id="iti-trade" wire:model.live="tradeId" wire:key="iti-trades-{{ $instituteId }}" class="{{ $field }}">
                        <option value="">Select trade</option>
                        @foreach ($formTrades as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach
                    </select>
                    @error('tradeId')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="iti-year" class="{{ $label }}">Year <span class="text-red-500">*</span></label>
                    <select id="iti-year" wire:model.live="year" class="{{ $field }}">
                        @foreach ($years as $y => $name)
                            @if (!$picked || $y <= $picked->years)<option value="{{ $y }}">{{ $name }}</option>@endif
                        @endforeach
                    </select>
                    @error('year')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                    @if ($picked)<p class="text-[11px] text-gray-400 mt-1">Fee: {{ $inr($picked->feeOf((int) $year)) }}</p>@endif
                </div>
                @if ($moveToSecond)
                    <label class="sm:col-span-2 flex items-start gap-2 text-sm text-gray-700 bg-gray-50 border border-gray-200 rounded-lg px-3 py-2">
                        <input type="checkbox" wire:model="keepFirstYear" class="mt-0.5 rounded border-gray-300 text-blue-600">
                        <span>Keep the 1st year fee due as well. Untick if the student was put in the 1st year by mistake.</span>
                    </label>
                @endif
                <div>
                    <label for="iti-reg" class="{{ $label }}">Registration Number</label>
                    <input id="iti-reg" type="text" wire:model="registrationNo" maxlength="60" class="{{ $field }}">
                    @error('registrationNo')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="iti-pnr" class="{{ $label }}">PNR Number</label>
                    <input id="iti-pnr" type="text" wire:model="pnrNo" maxlength="60" class="{{ $field }}">
                    @error('pnrNo')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label for="iti-adm" class="{{ $label }}">Admission Date</label>
                    <input id="iti-adm" type="date" wire:model="admissionDate" class="{{ $field }}">
                    @error('admissionDate')<p class="text-xs text-red-500 mt-1">{{ $message }}</p>@enderror
                </div>
                @if ($editingId)
                    <div>
                        <label for="iti-status" class="{{ $label }}">Status</label>
                        <select id="iti-status" wire:model="status" class="{{ $field }}">
                            @foreach (\App\Models\Admin\Iti\ItiStudent::STATUSES as $k => $name)<option value="{{ $k }}">{{ $name }}</option>@endforeach
                        </select>
                    </div>
                @endif
            </div>
        </div>

        <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-end gap-2 flex-shrink-0">
            <button type="button" wire:click="closeForm" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">Cancel</button>
            <button type="button" wire:click="saveStudent" wire:loading.attr="disabled" wire:target="saveStudent,photo"
                class="px-5 py-2 bg-gray-900 hover:bg-gray-800 text-white text-sm font-medium rounded-md disabled:opacity-60">{{ $editingId ? 'Update Student' : 'Save Student' }}</button>
        </div>
    </div>
</div>
