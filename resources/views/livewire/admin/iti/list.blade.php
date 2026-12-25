{{-- ITI → Students and Fees: the same students, with their details or their fee. --}}
<div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
    @if ($rows->count())
        <div class="overflow-x-auto">
            <table class="w-full">
                <thead class="bg-gray-50 border-b border-gray-200">
                    <tr>
                        <th class="{{ $th }} text-left w-12">S.No</th>
                        <th class="{{ $th }} text-left">Student</th>
                        @if ($tab === 'students')
                            <th class="{{ $th }} text-left">Mother</th>
                            <th class="{{ $th }} text-left">Mobile</th>
                        @endif
                        <th class="{{ $th }} text-left">Trade</th>
                        <th class="{{ $th }} text-left">Year</th>
                        @if ($tab === 'students')
                            <th class="{{ $th }} text-left">Reg. / PNR No.</th>
                        @else
                            <th class="{{ $th }} text-right">Total Fee</th>
                            <th class="{{ $th }} text-right">Paid</th>
                            <th class="{{ $th }} text-right">Balance</th>
                        @endif
                        <th class="{{ $th }} text-center">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($rows as $i => $s)
                        @php $balance = max(0, $s->fee_total - $s->fee_paid); @endphp
                        <tr class="hover:bg-gray-50/70 transition-colors" wire:key="iti-{{ $tab }}-{{ $s->id }}">
                            <td class="px-4 py-3 text-sm text-gray-500 font-medium">{{ $rows->firstItem() + $i }}</td>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-3">
                                    @if ($s->image)
                                        <img src="{{ $s->image }}" alt="" class="w-9 h-9 rounded-full object-cover flex-shrink-0">
                                    @else
                                        <span class="w-9 h-9 rounded-full bg-teal-50 text-teal-700 flex items-center justify-center text-sm font-semibold flex-shrink-0">{{ mb_strtoupper(mb_substr($s->name, 0, 1)) }}</span>
                                    @endif
                                    <div class="min-w-0">
                                        <p class="text-sm font-semibold text-gray-900 truncate max-w-[14rem]">{{ $s->name }}</p>
                                        <p class="text-xs text-gray-500 truncate max-w-[14rem]">Father: {{ $s->father_name }}</p>
                                    </div>
                                </div>
                            </td>
                            @if ($tab === 'students')
                                <td class="px-4 py-3 text-sm text-gray-700">{{ $s->mother_name }}</td>
                                <td class="px-4 py-3 text-sm text-gray-700 whitespace-nowrap">{{ $s->mobile ?: '—' }}</td>
                            @endif
                            <td class="px-4 py-3">
                                <p class="text-sm text-gray-800">{{ $s->trade?->name ?? '—' }}</p>
                                <p class="text-xs text-gray-400 truncate max-w-[12rem]">{{ $s->institute?->name }}</p>
                            </td>
                            <td class="px-4 py-3 text-sm text-gray-700 whitespace-nowrap">
                                {{ $years[$s->year] ?? $s->year }}
                                @if ($s->status === 'completed')<p class="text-xs text-gray-400">Completed</p>@endif
                            </td>
                            @if ($tab === 'students')
                                <td class="px-4 py-3 text-sm text-gray-700">
                                    {{ $s->registration_no ?: '—' }}
                                    @if ($s->pnr_no)<p class="text-xs text-gray-400">PNR {{ $s->pnr_no }}</p>@endif
                                </td>
                            @else
                                <td class="px-4 py-3 text-sm text-right tabular-nums text-gray-800">{{ $inr($s->fee_total) }}</td>
                                <td class="px-4 py-3 text-sm text-right tabular-nums text-emerald-600">{{ $inr($s->fee_paid) }}</td>
                                <td class="px-4 py-3 text-sm text-right tabular-nums font-semibold {{ $balance > 0 ? 'text-rose-600' : 'text-gray-400' }}">{{ $inr($balance) }}</td>
                            @endif
                            <td class="px-4 py-3">
                                <div class="flex items-center justify-center gap-1">
                                    @if ($tab === 'students')
                                        <button type="button" wire:click="view({{ $s->id }})" title="View" class="p-1.5 text-blue-600 hover:bg-blue-50 rounded-lg"><x-icon name="eye" class="w-4 h-4" /></button>
                                        <button type="button" wire:click="openEdit({{ $s->id }})" title="Edit" class="p-1.5 text-amber-600 hover:bg-amber-50 rounded-lg"><x-icon name="pencil-square" class="w-4 h-4" /></button>
                                        <button type="button" wire:click="confirmDelete({{ $s->id }})" title="Delete" class="p-1.5 text-red-600 hover:bg-red-50 rounded-lg"><x-icon name="trash" class="w-4 h-4" /></button>
                                    @else
                                        <button type="button" wire:click="openPay({{ $s->id }})"
                                            class="px-3 py-1.5 text-xs font-semibold rounded-md whitespace-nowrap {{ $balance > 0 ? 'bg-blue-600 hover:bg-blue-700 text-white' : 'border border-gray-200 text-gray-600 hover:bg-gray-50' }}">{{ $balance > 0 ? 'Add Fee' : 'Receipts' }}</button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @include('livewire.super-admin.partials.list-pagination', ['paginator' => $rows])
    @else
        <div class="p-12 text-center">
            @if ($anyStudents)
                <p class="text-sm text-gray-600 font-medium">No student matches these filters.</p>
            @elseif (!$hasMaster)
                <p class="text-sm text-gray-600 font-medium">First add your ITI, its trades and their fees.</p>
                <button type="button" wire:click="showTab('master')" class="mt-3 text-sm font-medium text-blue-600 hover:text-blue-800">Open Master Data →</button>
            @else
                <p class="text-sm text-gray-600 font-medium">No ITI students yet.</p>
                @if ($tab === 'students')
                    <button type="button" wire:click="openAdd" class="mt-3 text-sm font-medium text-blue-600 hover:text-blue-800">Add a student →</button>
                @endif
            @endif
        </div>
    @endif
</div>
