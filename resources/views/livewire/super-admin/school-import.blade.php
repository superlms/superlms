{{-- Schools → a school → Other → Import (App\Livewire\SuperAdmin\SchoolImport): chips for
     Super LMS AI, Classes, Students and Teachers. Each chip's section is rendered hidden and
     shown by Alpine (morph-safe), so a chip opens at once and keeps what is on it. --}}
@php
    $card  = 'bg-white rounded-xl border border-gray-200 shadow-sm';
    $box   = 'w-full min-w-0 px-3 py-1.5 border border-gray-300 rounded-md text-xs text-gray-700 bg-white focus:ring-1 focus:ring-teal-500 focus:border-teal-500';
    $plain = 'inline-flex items-center justify-center gap-1.5 px-3 py-1.5 text-xs font-medium text-gray-700 bg-white border border-gray-200 rounded-md hover:bg-gray-50 whitespace-nowrap';
    $teal  = 'inline-flex items-center justify-center gap-1.5 px-4 py-2 bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold rounded-lg shadow-sm transition-colors disabled:opacity-60 whitespace-nowrap';
    $tone  = ['new' => 'text-emerald-700', 'more' => 'text-emerald-700', 'there' => 'text-gray-500', 'error' => 'text-red-600', 'skipped' => 'text-gray-400'];
    $sayAdd = trim(($toAdd['classes'] ? $toAdd['classes'] . ' ' . \Illuminate\Support\Str::plural('class', $toAdd['classes']) : '')
        . ($toAdd['classes'] && $toAdd['sections'] ? ' and ' : '')
        . ($toAdd['sections'] ? $toAdd['sections'] . ' ' . \Illuminate\Support\Str::plural('section', $toAdd['sections']) : ''));
@endphp
<div class="p-5 space-y-4" x-data="{ tab: $wire.entangle('tab') }" data-school-import>
    {{-- Chips --}}
    <div class="flex flex-wrap items-center gap-2" role="tablist" aria-label="Import">
        @foreach (\App\Livewire\SuperAdmin\SchoolImport::TABS as $key => $label)
            <button type="button" role="tab" x-on:click="tab = '{{ $key }}'" x-bind:aria-selected="tab === '{{ $key }}'" data-si-chip="{{ $key }}"
                x-bind:class="tab === '{{ $key }}' ? 'border-teal-600 bg-teal-50 text-teal-800' : 'border-gray-200 text-gray-600 hover:bg-gray-50'"
                class="px-3.5 py-1.5 rounded-full border text-xs font-medium whitespace-nowrap">
                {{ $label }}
            </button>
        @endforeach
        <span class="ml-auto text-xs text-gray-400">Nothing is added until you check it and say yes.</span>
    </div>

    {{-- ══════════ SUPER LMS AI ══════════ --}}
    <section data-si="ai" style="display:none" x-show="tab === 'ai'">
        <div class="grid grid-cols-1 lg:grid-cols-5 gap-4 items-start">
            <div class="{{ $card }} p-5 lg:col-span-3 space-y-3">
                <label for="si-ask" class="block text-sm font-medium text-gray-800">Tell Super LMS AI what to add to {{ $school?->name }}</label>
                <textarea id="si-ask" wire:model="ask" rows="5" maxlength="{{ \App\Support\Import\ImportAssistant::MAX_ASK }}"
                    placeholder="e.g. Classes Nursery, LKG, UKG and 1 to 12, each with sections A and B"
                    class="w-full px-3.5 py-2.5 border border-gray-300 rounded-lg text-sm text-gray-800 focus:ring-1 focus:ring-teal-500 focus:border-teal-500 @error('ask') border-red-400 @enderror"></textarea>
                @error('ask')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                @unless ($aiReady)
                    <p class="text-xs text-amber-700">Super LMS AI is not set up. Use Classes, Students or Teachers to add from a file.</p>
                @endunless
                <div class="flex flex-wrap items-center gap-3">
                    <button type="button" wire:click="prepare" wire:loading.attr="disabled" wire:target="prepare" @disabled(!$aiReady) class="{{ $teal }}">
                        <span wire:loading.remove wire:target="prepare">Prepare</span>
                        <span wire:loading wire:target="prepare">Preparing…</span>
                    </button>
                    <span class="text-xs text-gray-500">It makes the lists; you check them on the next screen.</span>
                </div>
            </div>

            <div class="{{ $card }} p-5 lg:col-span-2">
                <h2 class="text-sm font-semibold text-gray-900">What it can prepare</h2>
                <ul class="mt-2 space-y-2 text-xs text-gray-600 leading-relaxed">
                    @foreach ([
                        'Classes Nursery to 12, each with sections A and B',
                        'Add sections C and D to Class 6',
                        'Student Aarav Sharma, father Rakesh Sharma, Class 6 A, born 15/08/2014, boy, mobile 9876543210',
                        'Teacher Meera Sharma, EMP001, meera@example.com, 9876543210, born 05/03/1988, female, M.Sc. B.Ed., House 12 Jaipur 302001',
                    ] as $example)
                        <li>
                            <button type="button" x-on:click="$wire.ask = @js($example)" class="text-left text-teal-700 hover:text-teal-900 hover:underline underline-offset-2">“{{ $example }}”</button>
                        </li>
                    @endforeach
                </ul>
                <p class="mt-3 text-xs text-gray-500 leading-relaxed">
                    Classes and sections go to Classes, students to Students and teachers to Teachers, each to be checked,
                    corrected and added there. It never deletes or changes anything, and has nothing to do with fees,
                    payments, salaries, passwords or permissions. What you write is read by Super LMS AI.
                </p>
            </div>
        </div>

        @if ($prepared)
            <div class="{{ $card }} mt-4 p-5" data-si-prepared>
                <p class="text-xs text-gray-500 break-words">You wrote: “{{ $prepared['ask'] }}”</p>
                @if ($prepared['reply'] !== '')
                    <p class="mt-1.5 text-sm text-gray-800 break-words">{{ $prepared['reply'] }}</p>
                @endif
                <div class="mt-3 divide-y divide-gray-100 border-y border-gray-100">
                    @foreach (['classes' => ['class', 'classes'], 'students' => ['student', 'students'], 'teachers' => ['teacher', 'teachers']] as $kind => [$one, $many])
                        <div class="py-2.5 flex items-center gap-3">
                            <span class="text-sm text-gray-700 flex-1">
                                <span class="font-semibold tabular-nums">{{ number_format($prepared[$kind]) }}</span> {{ $prepared[$kind] === 1 ? $one : $many }}
                            </span>
                            @if ($prepared[$kind])
                                <button type="button" x-on:click="tab = '{{ $kind }}'" class="{{ $plain }}" data-si-go="{{ $kind }}">Check and add →</button>
                            @endif
                        </div>
                    @endforeach
                </div>
                <button type="button" wire:click="newQuestion" class="mt-3 text-xs font-medium text-gray-500 hover:text-gray-800">Ask something else</button>
            </div>
        @endif
    </section>

    {{-- ══════════ CLASSES ══════════ --}}
    <section data-si="classes" style="display:none" x-show="tab === 'classes'">
        <div class="grid grid-cols-1 lg:grid-cols-5 gap-4 items-start">
            <div class="{{ $card }} lg:col-span-3 overflow-hidden">
                @if (!$rows)
                    <div class="p-5 space-y-3">
                        <div class="flex items-center justify-between gap-3">
                            <label class="block text-sm font-medium text-gray-800">The school's classes</label>
                            <button type="button" wire:click="exportClassSample" class="text-xs font-medium text-teal-700 hover:text-teal-800 underline underline-offset-2">Download sample file</button>
                        </div>
                        <div class="relative rounded-xl border-2 border-dashed border-gray-300 hover:border-gray-400 px-4 py-8 text-center transition-colors">
                            <input type="file" wire:model="classFile" accept=".xlsx,.xls,.csv" aria-label="Choose the classes file: Excel or CSV"
                                class="absolute inset-0 w-full h-full opacity-0 cursor-pointer">
                            <svg class="w-8 h-8 mx-auto text-gray-400" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                            <p class="mt-2 text-sm font-medium text-gray-800" wire:loading.remove wire:target="classFile">Choose a file or drop it here</p>
                            <p class="mt-2 text-sm font-medium text-teal-700" wire:loading wire:target="classFile">Reading…</p>
                            <p class="mt-0.5 text-xs text-gray-500">Excel or CSV: a Class column, and a Sections column (A, B or A-C)</p>
                        </div>
                        @error('classFile')<p class="text-xs text-red-600">{{ $message }}</p>@enderror
                        <p class="text-xs text-gray-500">
                            Or <button type="button" wire:click="addClassRow" class="font-medium text-teal-700 hover:text-teal-900 underline underline-offset-2">type them in</button>,
                            or ask Super LMS AI.
                        </p>
                    </div>
                @else
                    <div class="px-4 py-3 flex flex-wrap items-center gap-2 border-b border-gray-100">
                        <span class="text-sm font-semibold text-gray-900">{{ count($rows) }} {{ \Illuminate\Support\Str::plural('row', count($rows)) }}</span>
                        @if ($classSource !== '')<span class="text-xs text-gray-500 break-all">{{ $classSource === 'Super LMS AI' ? 'Prepared by Super LMS AI' : $classSource }}</span>@endif
                        @if ($toFix)<span class="text-xs text-red-600 font-medium">{{ $toFix }} to correct</span>@endif
                        <span class="text-xs text-gray-400 ml-auto" wire:loading.delay>Checking…</span>
                        <button type="button" wire:click="clearClasses" wire:confirm="Clear this list? Nothing has been added from it." class="{{ $plain }}">Clear</button>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full min-w-[560px] text-[13px] text-gray-700">
                            <thead>
                                <tr class="bg-gray-50/80">
                                    <th class="px-3 py-2.5 pl-4 text-left text-[11px] font-medium text-gray-500 w-10">#</th>
                                    <th class="px-3 py-2.5 text-left text-[11px] font-medium text-gray-500">Class</th>
                                    <th class="px-3 py-2.5 text-left text-[11px] font-medium text-gray-500">Sections</th>
                                    <th class="px-3 py-2.5 text-left text-[11px] font-medium text-gray-500 min-w-[10rem]">What happens</th>
                                    <th class="px-3 py-2.5"><span class="sr-only">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($rows as $i => $row)
                                    @php $c = $checked[$i]; @endphp
                                    <tr wire:key="class-row-{{ $i }}" class="align-top {{ $row['skip'] ? 'text-gray-400' : '' }}" data-class-row="{{ $c['status'] }}">
                                        <td class="pl-4 pr-2 py-2.5 tabular-nums text-gray-400">{{ $i + 1 }}</td>
                                        <td class="px-3 py-2 min-w-[8rem]">
                                            <input type="text" wire:model.blur="classRows.{{ $i }}.name" maxlength="100" aria-label="Class of row {{ $i + 1 }}" @disabled($row['skip'])
                                                placeholder="e.g. Class 6" class="{{ $box }} @if ($c['status'] === 'error' && trim($row['name']) === '') border-red-400 @endif">
                                        </td>
                                        <td class="px-3 py-2 min-w-[8rem]">
                                            <input type="text" wire:model.blur="classRows.{{ $i }}.sections" aria-label="Sections of row {{ $i + 1 }}" @disabled($row['skip'])
                                                placeholder="A, B" class="{{ $box }}">
                                        </td>
                                        <td class="px-3 py-2.5 text-xs {{ $tone[$c['status']] ?? 'text-gray-500' }}">
                                            @if ($c['status'] === 'new')
                                                New class{{ $c['add'] ? ' with ' . (count($c['add']) === 1 ? 'section ' : 'sections ') . implode(', ', $c['add']) : '' }}
                                                @if ($c['note'])<span class="block text-amber-700">{{ $c['note'] }}</span>@endif
                                            @else
                                                {{ $c['note'] }}
                                            @endif
                                        </td>
                                        <td class="px-3 py-2.5">
                                            <div class="flex items-center justify-end gap-3">
                                                <button type="button" wire:click="toggleClassSkip({{ $i }})" style="white-space: nowrap" class="text-xs font-medium text-gray-500 hover:text-gray-800">{{ $row['skip'] ? 'Take back' : 'Leave out' }}</button>
                                                <button type="button" wire:click="removeClassRow({{ $i }})" title="Remove row {{ $i + 1 }}" aria-label="Remove row {{ $i + 1 }}" class="w-6 h-6 rounded-full flex items-center justify-center text-gray-400 hover:bg-gray-100 hover:text-gray-700">×</button>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div class="px-4 py-3 border-t border-gray-100 flex flex-wrap items-center gap-2">
                        @if (count($rows) < \App\Support\Import\ClassCreator::MAX_ROWS)
                            <button type="button" wire:click="addClassRow" class="{{ $plain }}">+ Add a class</button>
                        @endif
                        <button type="button" wire:click="addClasses" wire:loading.attr="disabled" wire:target="addClasses"
                            @disabled($sayAdd === '') wire:confirm="Add {{ $sayAdd }} to {{ $school?->name }}?"
                            class="{{ $teal }} ml-auto" data-si-add-classes>
                            {{ $sayAdd === '' ? 'Nothing to add' : 'Add ' . $sayAdd }}
                        </button>
                    </div>
                @endif
            </div>

            {{-- The school's classes now --}}
            <div class="{{ $card }} p-5 lg:col-span-2">
                <h2 class="text-sm font-semibold text-gray-900">In {{ $school?->name }} now</h2>
                @if ($existing->isEmpty())
                    <p class="mt-1.5 text-xs text-gray-500">No classes yet.</p>
                @else
                    <ul class="mt-1.5 divide-y divide-gray-100 max-h-[28rem] overflow-y-auto">
                        @foreach ($existing as $class)
                            <li class="py-2 flex items-start gap-3 text-xs" wire:key="has-{{ $class['id'] }}">
                                <span class="font-medium text-gray-800 min-w-0 flex-1 break-words">{{ $class['name'] }}</span>
                                <span class="text-gray-500 text-right break-words">{{ $class['sections'] ? implode(', ', array_column($class['sections'], 'name')) : 'No section' }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <p class="mt-3 text-[11px] text-gray-400">A class already here only gets the sections it does not have. Nothing is renamed or deleted.</p>
            </div>
        </div>
    </section>

    {{-- ══════════ STUDENTS · TEACHERS: the Import of each, for this school ══════════ --}}
    @foreach ([\App\Support\Import\ImportFields::STUDENTS, \App\Support\Import\ImportFields::TEACHERS] as $kind)
        <section data-si="{{ $kind }}" style="display:none" x-show="tab === '{{ $kind }}'" class="-mx-5 -mb-5">
            <livewire:super-admin.data-import :kind="$kind" :school="$orgId" :open="$open[$kind] ?? null"
                wire:key="si-{{ $kind }}-{{ $orgId }}-{{ $open[$kind] ?? 0 }}" />
        </section>
    @endforeach
</div>
