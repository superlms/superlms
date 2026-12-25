<div class="space-y-4">
    @forelse ($itis as $iti)
        <div wire:key="iti-master-{{ $iti->id }}" class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="px-5 py-4 flex items-center gap-3 border-b border-gray-100">
                @if ($iti->logo)
                    <img src="{{ $iti->logo }}" alt="" class="w-12 h-12 object-contain flex-shrink-0">
                @else
                    <span class="w-12 h-12 rounded-full bg-gray-100 text-gray-400 text-[10px] flex items-center justify-center flex-shrink-0">Logo</span>
                @endif
                <div class="min-w-0 flex-1">
                    <h2 class="text-base font-semibold text-gray-900 break-words">{{ $iti->name }}</h2>
                    <p class="text-xs text-gray-500">{{ $iti->code ? 'Code ' . $iti->code . ' · ' : '' }}{{ $iti->students_count }} {{ \Illuminate\Support\Str::plural('student', $iti->students_count) }}</p>
                </div>
                <button type="button" wire:click="openMaster({{ $iti->id }})" title="Edit" class="p-1.5 text-amber-600 hover:bg-amber-50 rounded-lg"><x-icon name="pencil-square" class="w-4 h-4" /></button>
                @if (!$iti->students_count)
                    <button type="button" wire:click="confirmDeleteIti({{ $iti->id }})" title="Delete" class="p-1.5 text-red-600 hover:bg-red-50 rounded-lg"><x-icon name="trash" class="w-4 h-4" /></button>
                @endif
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 border-b border-gray-200"><tr>
                        <th class="{{ $th }} text-left">Trade</th><th class="{{ $th }} text-left">Duration</th>
                        <th class="{{ $th }} text-right">1st Year Fee</th><th class="{{ $th }} text-right">2nd Year Fee</th>
                    </tr></thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach ($iti->trades as $t)
                            <tr>
                                <td class="px-4 py-3 text-gray-900 font-medium">{{ $t->name }}</td>
                                <td class="px-4 py-3 text-gray-600">{{ $t->years }} {{ \Illuminate\Support\Str::plural('year', $t->years) }}</td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ $inr($t->first_year_fee) }}</td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ $t->years === 2 ? $inr($t->second_year_fee) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @empty
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-12 text-center">
            <p class="text-sm text-gray-600 font-medium">Add your ITI: its name, code and logo, its trades and each year's fee.</p>
            <button type="button" wire:click="openMaster" class="mt-3 text-sm font-medium text-blue-600 hover:text-blue-800">Add ITI →</button>
        </div>
    @endforelse
</div>
