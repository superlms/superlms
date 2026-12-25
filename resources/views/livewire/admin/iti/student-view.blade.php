<div class="fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden">
    <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closeView"></div>
    <div class="absolute top-0 right-0 bottom-0 w-full max-w-xl bg-white shadow-2xl flex flex-col">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
            <div class="flex items-center gap-3 min-w-0">
                @if ($viewed->image)<img src="{{ $viewed->image }}" alt="" class="w-11 h-11 rounded-full object-cover flex-shrink-0">@endif
                <div class="min-w-0">
                    <h2 class="text-lg font-semibold text-gray-900 truncate">{{ $viewed->name }}</h2>
                    <p class="text-xs text-gray-500">{{ $viewed->trade?->name }} · {{ $years[$viewed->year] ?? '' }}</p>
                </div>
            </div>
            <button type="button" wire:click="closeView" aria-label="Close" class="{{ $close }}"><x-icon name="x-mark" class="w-5 h-5" /></button>
        </div>
        <div class="flex-1 overflow-y-auto px-6 py-6 space-y-5">
            <div class="rounded-xl border border-gray-200 divide-y divide-gray-100">
                @foreach ([
                    'ITI'             => trim($viewed->institute?->name . ($viewed->institute?->code ? ' (' . $viewed->institute->code . ')' : '')),
                    'Status'          => \App\Models\Admin\Iti\ItiStudent::STATUSES[$viewed->status] ?? $viewed->status,
                    'Father'          => $viewed->father_name,
                    'Mother'          => $viewed->mother_name,
                    'Mobile'          => $viewed->mobile,
                    'Date of Birth'   => $viewed->dob?->format('d M Y'),
                    'Aadhaar'         => $viewed->aadhaar_no ? trim(chunk_split($viewed->aadhaar_no, 4, ' ')) : null,
                    'Gender'          => $viewed->gender,
                    'Caste'           => $viewed->caste,
                    'District, State' => implode(', ', array_filter([$viewed->district, $viewed->state])),
                    'Registration No' => $viewed->registration_no,
                    'PNR No'          => $viewed->pnr_no,
                    'Admission Date'  => $viewed->admission_date?->format('d M Y'),
                ] as $k => $v)
                    <div class="px-4 py-3 grid grid-cols-3 gap-3">
                        <p class="text-[11px] text-gray-400 uppercase tracking-wider pt-0.5">{{ $k }}</p>
                        <p class="col-span-2 text-sm text-gray-800 break-words">{{ $v ?: '—' }}</p>
                    </div>
                @endforeach
            </div>
            @include('livewire.admin.iti.fee-standing', ['ledger' => $viewLedger, 'person' => $viewed])
        </div>
        <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-between flex-shrink-0">
            <button type="button" wire:click="openEdit({{ $viewed->id }})" class="px-4 py-2 text-sm font-medium text-amber-600 hover:bg-amber-50 rounded-md">Edit</button>
            <button type="button" wire:click="openPay({{ $viewed->id }})" class="px-5 py-2 text-sm font-medium text-white bg-gray-900 hover:bg-gray-800 rounded-md">Add Fee</button>
        </div>
    </div>
</div>
