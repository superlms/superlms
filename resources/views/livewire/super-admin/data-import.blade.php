{{-- Super Admin → Schools → a school → Other → Import → Students / Teachers (App\Livewire\SuperAdmin\DataImport):
     1. the school and its file, 2. every line checked and corrected on screen,
     3. on Import and a yes, added in the background with its progress shown. --}}
@php
    $title = 'Import ' . ucfirst($many);
    $box   = 'w-full min-w-0 px-3 py-1.5 border border-gray-300 rounded-md text-xs text-gray-700 bg-white focus:ring-1 focus:ring-blue-500 focus:border-blue-500';
    $card  = 'bg-white rounded-xl border border-gray-200 shadow-sm';
    $th    = 'px-3 py-2.5 text-left text-[11px] font-medium text-gray-500';
    $plain = 'inline-flex items-center justify-center gap-1.5 px-3 py-1.5 text-xs font-medium text-gray-700 bg-white border border-gray-200 rounded-md hover:bg-gray-50 whitespace-nowrap';
    $blue  = 'inline-flex items-center justify-center gap-1.5 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg shadow-sm transition-colors disabled:opacity-60 whitespace-nowrap';
@endphp
<div data-import-screen="{{ $screen }}" @if ($embedded) data-import-embedded @endif>
    {{-- ══════════ HEADER — on a school's Import page (Schools → Other → Import)
         the page has the header; only the check screen's buttons are here. ══════════ --}}
    @if (!$embedded)
        <div class="bg-white border-b border-gray-200 sticky top-0 z-40">
            <div class="px-4 sm:px-6 py-3">
                <div class="flex items-center justify-between gap-3 sm:min-h-9">
                    <div class="flex items-center gap-2 min-w-0">
                        <button type="button" wire:click="$parent.closeImport" title="Back to {{ ucfirst($many) }}" aria-label="Back to {{ ucfirst($many) }}"
                            class="w-8 h-8 flex items-center justify-center rounded-md text-gray-500 hover:text-gray-800 hover:bg-gray-100 flex-shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" /></svg>
                        </button>
                        <h1 class="text-lg sm:text-xl font-bold text-gray-900 truncate">{{ $title }}</h1>
                    </div>
                    @if ($screen === 'check')
                        @include('livewire.super-admin.partials.data-import-actions')
                    @endif
                </div>
            </div>
        </div>
    @elseif ($screen === 'check')
        <div class="px-4 sm:px-6 pt-4 flex items-center justify-end">
            @include('livewire.super-admin.partials.data-import-actions')
        </div>
    @endif

    {{-- ══════════ 1. THE FILE ══════════ --}}
    @if ($screen === 'file')
        <div class="p-4 sm:p-6 grid grid-cols-1 lg:grid-cols-5 gap-4 items-start">
            <div class="{{ $card }} p-5 sm:p-6 space-y-5 lg:col-span-3">
                @unless ($embedded)
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">School <span class="text-red-500">*</span></label>
                        <select wire:model.live="orgId" class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm @error('orgId') border-red-400 @enderror">
                            <option value="">Select School</option>
                            @foreach ($schools as $org)
                                <option value="{{ $org->id }}">{{ $org->name }}</option>
                            @endforeach
                        </select>
                        @error('orgId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                @endunless

                <div>
                    <div class="flex items-center justify-between gap-3 mb-1.5">
                        <label class="block text-sm font-medium text-gray-700">The school's list <span class="text-red-500">*</span></label>
                        <button type="button" wire:click="exportSample" class="text-xs font-medium text-teal-700 hover:text-teal-800 underline underline-offset-2">Download sample file</button>
                    </div>
                    @php $chosen = $file || $photos; @endphp
                    {{-- One file (Excel, CSV, PDF or a photo) goes up as $file; several photos one after
                         another as $photo, Livewire's S3 uploads taking one file at a time. --}}
                    <div x-data="{ left: 0 }" class="relative rounded-xl border-2 border-dashed px-4 py-8 text-center transition-colors {{ $chosen ? 'border-teal-300 bg-teal-50/60' : 'border-gray-300 hover:border-gray-400' }}">
                        <input type="file" multiple accept=".xlsx,.xls,.csv,.pdf,.jpg,.jpeg,.png,.webp,.heic,.heif,application/pdf,image/*" aria-label="Choose the list: Excel, PDF or photos"
                            class="absolute inset-0 w-full h-full opacity-0 cursor-pointer" x-bind:disabled="left > 0"
                            x-on:change="const files = [...$event.target.files]; $event.target.value = '';
                                left = files.length;
                                if (files.length === 1) {
                                    await new Promise((done) => $wire.upload('file', files[0], done, done));
                                    left = 0;
                                } else {
                                    for (const one of files) {
                                        await new Promise((done) => $wire.upload('photo', one, done, done));
                                        left--;
                                    }
                                }">
                        <svg class="w-8 h-8 mx-auto {{ $chosen ? 'text-teal-600' : 'text-gray-400' }}" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                        <p class="mt-2 text-sm font-medium text-gray-800 break-words">
                            @if ($photos) {{ count($photos) }} {{ count($photos) === 1 ? 'photo' : 'photos' }}
                            @elseif ($file) {{ $file->getClientOriginalName() }}
                            @else Choose a file or drop it here @endif
                        </p>
                        <p class="mt-0.5 text-xs text-gray-500" x-show="! left">{{ $chosen ? 'Click to choose another' : 'Excel or CSV, a PDF, or photos of the pages' }}</p>
                        <p class="mt-0.5 text-xs text-teal-700" x-show="left" x-cloak x-text="left > 1 ? 'Uploading… ' + left + ' left' : 'Uploading…'"></p>
                    </div>
                    @if ($photos)
                        <ul class="mt-2 flex flex-wrap gap-1.5">
                            @foreach ($photos as $i => $p)
                                <li wire:key="photo-{{ $i }}-{{ md5($p->getFilename()) }}" class="inline-flex items-center gap-1 pl-2.5 pr-1 py-0.5 rounded-full bg-gray-100 text-[11px] text-gray-700">
                                    <span class="max-w-[10rem] truncate">{{ $i + 1 }}. {{ $p->getClientOriginalName() }}</span>
                                    <button type="button" wire:click="removePhoto({{ $i }})" aria-label="Remove {{ $p->getClientOriginalName() }}" class="w-4 h-4 rounded-full flex items-center justify-center text-gray-500 hover:bg-gray-200 hover:text-gray-800">×</button>
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-1 text-[11px] text-gray-500">Read in this order, as page 1, 2, 3…</p>
                    @endif
                    @error('file')<p class="mt-1.5 text-xs text-red-500">{{ $message }}</p>@enderror
                    @error('photo')<p class="mt-1.5 text-xs text-red-500">{{ $message }}</p>@enderror
                </div>

                <button type="button" wire:click="read" wire:loading.attr="disabled" wire:target="read,file,photo" @disabled(!$chosen) class="{{ $blue }} w-full sm:w-auto">
                    <span wire:loading.remove wire:target="read">Read file</span>
                    <span wire:loading wire:target="read">Reading…</span>
                </button>
                <p class="text-xs text-gray-500">Nobody is added yet. You see every row first and correct what is needed.</p>
            </div>

            <div class="{{ $card }} p-5 sm:p-6 lg:col-span-2">
                <h2 class="text-sm font-semibold text-gray-900">What the file needs</h2>
                <p class="mt-1.5 text-xs text-gray-600 leading-relaxed">
                    {{ collect($fields)->where('required', true)->except('section')->pluck('label')->join(', ', ' and ') }}@if (isset($fields['section'])), and the Section where a class has more than one @endif.
                    A school's own list works too, its columns are matched for you.
                </p>
                <p class="mt-2 text-xs text-gray-600 leading-relaxed">
                    A PDF or photos of a printed or handwritten list are read by Super LMS AI, up to {{ \App\Support\Import\DocumentReader::MAX_PAGES }} pages. It copies what is written and marks with [?] what it cannot read clearly. Check the rows against the paper before you import.
                </p>
                @if ($many === 'students')
                    <p class="mt-2 text-xs text-gray-600 leading-relaxed">The school's classes and sections must be there already{{ $embedded ? ' (add any missing ones under Classes first)' : '' }}. Admission and roll numbers are made by SuperLMS. Photos and transport are not read from the file.</p>
                @else
                    <p class="mt-2 text-xs text-gray-600 leading-relaxed">Usernames are made by SuperLMS. Photos and class teachers are not read from the file.</p>
                @endif

                @if ($recent->isNotEmpty())
                    <h2 class="mt-5 pt-4 border-t border-gray-100 text-sm font-semibold text-gray-900">Recent files</h2>
                    <ul class="mt-1 divide-y divide-gray-100">
                        @foreach ($recent as $r)
                            <li class="py-2.5 flex items-center gap-3" wire:key="recent-{{ $r->id }}">
                                <button type="button" wire:click="open({{ $r->id }})" class="min-w-0 flex-1 text-left">
                                    <span class="block text-xs font-medium text-gray-800 truncate">{{ $r->file_name ?: 'File' }}</span>
                                    <span class="block text-[11px] text-gray-500 truncate">{{ $r->organization?->name }} · {{ $r->created_at->timezone('Asia/Kolkata')->format('d M, h:i A') }}</span>
                                </button>
                                @php
                                    [$said, $tone] = match (true) {
                                        $r->reading() && $r->option('read_error') => ['Not read', 'text-red-600'],
                                        $r->reading()        => ['Reading…', 'text-teal-700'],
                                        $r->status === 'draft' => ['Not finished', 'text-amber-700'],
                                        $r->working()        => ['Adding…', 'text-teal-700'],
                                        default              => ['Done', 'text-gray-500'],
                                    };
                                @endphp
                                <span class="text-[11px] font-medium whitespace-nowrap {{ $tone }}">{{ $said }}</span>
                            </li>
                        @endforeach
                    </ul>
                    <p class="mt-2 text-[11px] text-gray-400">Files are deleted after 7 days.</p>
                @endif
            </div>
        </div>
    @endif

    {{-- ══════════ 2. CHECKING ══════════ --}}
    @if ($screen === 'check')
        @php
            $toFix    = $counts['error'] + $counts['failed'];
            $unplaced = collect($groups)->filter(fn ($g) => $g['waiting'] && (!$g['standard'] || !$g['section']))->count();
            $pagesShown = count((array) $import->option('sheets')) > 1;
            $missing  = collect($fields)->filter(fn ($f, $key) => $f['required'] && !isset(($import->mapping ?? [])[$key]) && !in_array($key, ['class', 'section'], true));
        @endphp
        <div class="p-4 sm:p-6 space-y-4">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-500">
                <span class="font-semibold text-gray-800">{{ $import->organization?->name }}</span>
                <span class="break-all">{{ $import->file_name }}</span>
                @if ($import->option('source') === 'ai')
                    <span>Read by Super LMS AI: {{ collect((array) $import->option('read'))->map(fn ($p) => $p['label'] . ': ' . $p['rows'] . ' ' . \Illuminate\Support\Str::plural('row', $p['rows']))->join(', ') }}. Compare them with the paper.</span>
                @elseif ($import->option('source') === 'ask')
                    <span>Prepared by Super LMS AI from what was written to it. Check every row before you import.</span>
                @elseif (count((array) $import->option('sheets')) > 1)<span>{{ count($import->option('sheets')) }} sheets read</span>@endif
                @if ($import->option('left_out'))<span class="text-amber-700">Sheets without a list, not read: {{ implode(', ', $import->option('left_out')) }}</span>@endif
            </div>

            {{-- Columns: which is which. Open by itself when a needed one was not found. --}}
            <details class="{{ $card }}" @if ($missing->isNotEmpty()) open @endif wire:key="columns-{{ $import->id }}" wire:ignore.self>
                <summary class="px-4 sm:px-5 py-3 cursor-pointer select-none text-sm font-semibold text-gray-900">
                    Columns
                    <span class="ml-1 text-xs font-normal {{ $missing->isNotEmpty() ? 'text-red-600' : 'text-gray-500' }}">
                        {{ $missing->isNotEmpty() ? 'Not found: ' . $missing->pluck('label')->join(', ') : count($import->mapping ?? []) . ' matched' }}
                    </span>
                </summary>
                <div class="px-4 sm:px-5 pb-4 border-t border-gray-100 pt-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-3">
                        @foreach ($fields as $key => $field)
                            @php $at = ($import->mapping ?? [])[$key] ?? null; @endphp
                            <div wire:key="col-{{ $key }}-{{ $at ?? 'x' }}">
                                <label class="block text-[11px] font-medium text-gray-500 mb-1">{{ $field['label'] }} @if ($field['required'])<span class="text-red-500">*</span>@endif</label>
                                <select class="{{ $box }} @if ($field['required'] && $at === null) border-red-400 @endif" aria-label="Column for {{ $field['label'] }}"
                                    wire:change="setColumn('{{ $key }}', $event.target.value)">
                                    <option value="">Not in the file</option>
                                    @foreach ($import->columns ?? [] as $i => $heading)
                                        <option value="{{ $i }}" @selected($at !== null && (int) $at === $i)>{{ $heading }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endforeach
                    </div>
                    @if ($unused)
                        <p class="mt-3 text-xs text-gray-500">Not imported: {{ implode(', ', $unused) }}</p>
                    @endif
                </div>
            </details>

            {{-- Classes: as the file writes them, and where each goes. --}}
            @if ($many === 'students')
                @if ($classes->isEmpty())
                    <div class="{{ $card }} px-4 sm:px-5 py-4 text-sm text-red-600">This school has no classes yet. Create its classes and sections first, then open this file again from Recent files.</div>
                @elseif ($groups)
                    <details class="{{ $card }}" @if ($unplaced) open @endif wire:key="classes-{{ $import->id }}" wire:ignore.self>
                        <summary class="px-4 sm:px-5 py-3 cursor-pointer select-none text-sm font-semibold text-gray-900">
                            Classes
                            <span class="ml-1 text-xs font-normal {{ $unplaced ? 'text-red-600' : 'text-gray-500' }}">{{ $unplaced ? $unplaced . ' to choose' : count($groups) . ' matched' }}</span>
                        </summary>
                        <div class="px-4 sm:px-5 pb-4 border-t border-gray-100 pt-4 grid grid-cols-1 xl:grid-cols-2 gap-x-8 gap-y-2.5">
                            @foreach ($groups as $g)
                                <div class="flex items-center gap-2" wire:key="group-{{ md5($g['key']) }}-{{ $g['standard'] ?? 0 }}-{{ $g['section'] ?? 0 }}">
                                    <span class="w-28 sm:w-40 flex-shrink-0 text-xs text-gray-800 truncate" title="{{ $g['said'] }}">{{ $g['said'] }} <span class="text-gray-400">({{ $g['count'] }})</span></span>
                                    <select class="{{ $box }} @if ($g['waiting'] && !$g['standard']) border-red-400 @endif" aria-label="Class for {{ $g['said'] }}" wire:change="setClass(@js($g['key']), $event.target.value)">
                                        <option value="">Select class</option>
                                        @foreach ($classes as $c)<option value="{{ $c['id'] }}" @selected($g['standard'] === $c['id'])>{{ $c['name'] }}</option>@endforeach
                                    </select>
                                    <select class="{{ $box }} @if ($g['waiting'] && !$g['section']) border-red-400 @endif" aria-label="Section for {{ $g['said'] }}" @disabled(!$g['standard']) wire:change="setClass(@js($g['key']), '{{ $g['standard'] }}', $event.target.value)">
                                        <option value="">Select section</option>
                                        @foreach ($classes[$g['standard']]['sections'] ?? [] as $s)<option value="{{ $s['id'] }}" @selected($g['section'] === $s['id'])>{{ $s['name'] }}</option>@endforeach
                                    </select>
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endif
            @endif

            {{-- The lines --}}
            <div class="{{ $card }} overflow-hidden">
                <div class="px-3 sm:px-4 py-3 flex flex-wrap items-center gap-2 border-b border-gray-100">
                    @foreach ([
                        ['all', 'All', array_sum($counts) - $counts['added']], ['error', 'To correct', $toFix], ['ready', 'Ready', $counts['ready']],
                        ['duplicate', 'Already there', $counts['duplicate']], ['skipped', 'Left out', $counts['skipped']],
                    ] as [$key, $label, $n])
                        <button type="button" wire:click="showTab('{{ $key }}')" aria-pressed="{{ $tab === $key ? 'true' : 'false' }}"
                            class="px-3 py-1.5 rounded-full border text-xs font-medium whitespace-nowrap {{ $tab === $key ? 'border-teal-600 bg-teal-50 text-teal-800' : 'border-gray-200 text-gray-600 hover:bg-gray-50' }}">
                            {{ $label }} <span class="tabular-nums {{ $key === 'error' && $n ? 'text-red-600 font-semibold' : '' }}">{{ number_format($n) }}</span>
                        </button>
                    @endforeach
                    <span class="text-xs text-gray-400 ml-auto" wire:loading.delay>Checking…</span>
                    @if ($toFix)
                        <button type="button" wire:click="exportLeftOut" class="{{ $plain }} sm:ml-auto">Download rows to correct</button>
                    @endif
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full min-w-[720px] text-[13px] text-gray-700">
                        <thead>
                            <tr class="bg-gray-50/80">
                                <th class="{{ $th }} w-16 pl-4">Row</th>
                                <th class="{{ $th }}">{{ ucfirst($one) }}</th>
                                <th class="{{ $th }}">{{ $many === 'students' ? 'Class' : 'Employee ID' }}</th>
                                <th class="{{ $th }}">Date of Birth</th>
                                <th class="{{ $th }}">Mobile</th>
                                <th class="{{ $th }} min-w-[11rem]">What to check</th>
                                <th class="{{ $th }}"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($rows as $row)
                                @php
                                    $data   = $row->data ?? [];
                                    $errors_ = $row->errors ?? [];
                                    $open   = $openRow === $row->id;
                                    $class  = $many === 'students' ? ($classes[$data['standard_id'] ?? 0] ?? null) : null;
                                    $sec    = $class ? collect($class['sections'])->firstWhere('id', $data['section_id'] ?? 0) : null;
                                    $quiet  = in_array($row->status, ['skipped', 'duplicate'], true);
                                @endphp
                                <tr wire:key="row-{{ $row->id }}" class="align-top {{ $quiet ? 'text-gray-400' : '' }}">
                                    <td class="pl-4 pr-2 py-3 tabular-nums text-gray-400" style="white-space: nowrap" title="{{ $row->sheet }}">{{ $row->row_no }}@if ($pagesShown)<span class="block text-[10px] text-gray-400">{{ $row->sheet }}</span>@endif</td>
                                    <td class="px-3 py-3 min-w-[7.5rem]" style="overflow-wrap: normal">
                                        <p class="font-medium {{ $quiet ? '' : 'text-gray-900' }} break-words">{{ $shown($row, 'name') ?: '—' }}</p>
                                        <p class="text-[11px] text-gray-400 break-words">{{ $shown($row, $many === 'students' ? 'father_name' : 'qualification') }}</p>
                                    </td>
                                    <td class="px-3 py-3 min-w-[6.5rem]" style="overflow-wrap: normal">{{ $many === 'students' ? ($class ? $class['name'] . ($sec ? ' - ' . $sec['name'] : '') : '—') : ($shown($row, 'employee_id') ?: '—') }}</td>
                                    <td class="px-3 py-3 tabular-nums" style="white-space: nowrap; overflow-wrap: normal">{{ $shown($row, 'dob') ?: '—' }}</td>
                                    <td class="px-3 py-3 tabular-nums" style="white-space: nowrap; overflow-wrap: normal">{{ $shown($row, 'mobile') ?: '—' }}</td>
                                    <td class="px-3 py-2.5">
                                        @if ($row->status === 'skipped')
                                            <span class="text-xs">Left out</span>
                                        @else
                                            @if (!$open)
                                                @foreach ($errors_ as $key => $wrong)
                                                    <div class="mb-1.5 last:mb-0" wire:key="fix-{{ $row->id }}-{{ $key }}">
                                                        <p class="text-xs text-red-600 mb-1">{{ $wrong }}</p>
                                                        @include('livewire.super-admin.partials.data-import-box', ['key' => $key])
                                                    </div>
                                                @endforeach
                                            @endif
                                            @foreach ($row->notes ?? [] as $note)
                                                <p class="text-xs {{ $row->status === 'failed' ? 'text-red-600' : ($row->status === 'duplicate' ? 'text-gray-500' : 'text-amber-700') }}">{{ $note }}</p>
                                            @endforeach
                                            @if (!$errors_ && !($row->notes ?? []))
                                                <span class="inline-flex items-center gap-1 text-xs text-emerald-700">
                                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.4" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>Ready
                                                </span>
                                            @endif
                                        @endif
                                    </td>
                                    <td class="px-3 py-3">
                                        {{-- One under the other on a smaller screen, side by side on a wide one. --}}
                                        <div class="flex flex-col xl:flex-row items-end xl:items-center justify-end gap-1.5 xl:gap-3">
                                            @if ($row->status !== 'skipped')
                                                <button type="button" wire:click="toggleRow({{ $row->id }})" style="white-space: nowrap" class="text-xs font-medium text-teal-700 hover:text-teal-900">{{ $open ? 'Close' : 'Edit' }}</button>
                                            @endif
                                            <button type="button" wire:click="toggleSkip({{ $row->id }})" style="white-space: nowrap" class="text-xs font-medium text-gray-500 hover:text-gray-800">{{ $row->skip ? 'Take back' : 'Leave out' }}</button>
                                        </div>
                                    </td>
                                </tr>
                                @if ($open && $row->status !== 'skipped')
                                    <tr wire:key="row-open-{{ $row->id }}" class="bg-gray-50/70">
                                        <td colspan="7" class="px-4 py-4">
                                            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                                                @foreach ($fields as $key => $field)
                                                    @continue($key === 'section')
                                                    <div wire:key="edit-{{ $row->id }}-{{ $key }}" class="{{ $key === 'class' ? 'col-span-2' : '' }}">
                                                        <label class="block text-[11px] font-medium text-gray-500 mb-1">{{ $key === 'class' ? 'Class and Section' : $field['label'] }} @if ($field['required'])<span class="text-red-500">*</span>@endif</label>
                                                        @include('livewire.super-admin.partials.data-import-box', ['key' => $key])
                                                        @foreach ($key === 'class' ? ['class', 'section'] : [$key] as $k)
                                                            @isset($errors_[$k])<p class="mt-1 text-[11px] text-red-600">{{ $errors_[$k] }}</p>@endisset
                                                        @endforeach
                                                    </div>
                                                @endforeach
                                            </div>
                                            <p class="mt-3 text-[11px] text-gray-400">Each box is saved as you leave it.</p>
                                        </td>
                                    </tr>
                                @endif
                            @empty
                                <tr><td colspan="7" class="px-6 py-12 text-center text-sm text-gray-500">No rows here</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @include('livewire.super-admin.partials.list-pagination', ['paginator' => $rows])
            </div>
        </div>
    @endif

    {{-- ══════════ A PDF OR PHOTOS, BEING READ ══════════ --}}
    @if ($screen === 'reading')
        <div class="p-4 sm:p-6" @if (!$readError) wire:poll.2s @endif>
            <div class="{{ $card }} p-5 sm:p-8 max-w-2xl mx-auto">
                <p class="text-xs text-gray-500 break-words">{{ $import->organization?->name }} · {{ $import->file_name }}</p>
                @if ($readError)
                    <h2 class="mt-1 text-lg font-bold text-gray-900">Reading stopped</h2>
                    <p class="mt-1 text-sm text-red-600">{{ $readError }}</p>
                    @if ($readDone)<p class="mt-1 text-xs text-gray-500">{{ $readDone }} {{ $pdf ? 'pages' : 'photos' }} read so far are kept.</p>@endif
                    <div class="mt-4 flex flex-wrap gap-2">
                        <button type="button" wire:click="readAgain" class="{{ $blue }}">Try again</button>
                        <button type="button" wire:click="discard({{ $import->id }})" class="{{ $plain }}">Remove file</button>
                    </div>
                @else
                    <h2 class="mt-1 text-lg font-bold text-gray-900">Reading the {{ $pdf ? 'PDF' : 'photos' }}…</h2>
                    @php $pct = $readTotal ? min(100, (int) floor($readDone * 100 / $readTotal)) : 0; @endphp
                    <div class="mt-4 h-2 rounded-full bg-gray-100 overflow-hidden" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100">
                        <div class="h-full bg-teal-600 rounded-full transition-all duration-500" style="width: {{ max($pct, 4) }}%"></div>
                    </div>
                    <p class="mt-2 text-sm text-gray-600 tabular-nums">
                        {{ ($pdf ? 'Page ' : 'Photo ') . min($readDone + 1, $readTotal ?: $readDone + 1) . ($readTotal ? ' of ' . $readTotal : '') }}
                    </p>
                    <p class="mt-3 text-xs text-gray-500">Super LMS AI reads about a page a minute. You can close this page; find it again under Recent files. Nobody is added until you check the rows and press Import.</p>
                    @if ($import->stalled())
                        <div class="mt-4 flex flex-wrap items-center gap-3 text-xs text-amber-800">
                            <span>This has not moved for a few minutes.</span>
                            <button type="button" wire:click="readAgain" class="{{ $plain }}">Continue</button>
                        </div>
                    @endif
                @endif
            </div>
        </div>
    @endif

    {{-- ══════════ 3. ADDING, AND WHAT CAME OF IT ══════════ --}}
    @if ($screen === 'adding')
        @php
            $going = $import->working();
            $left  = array_sum($counts) - $counts['added'];
            $pct   = $import->total ? min(100, (int) floor($import->done * 100 / $import->total)) : 0;
        @endphp
        <div class="p-4 sm:p-6" @if ($going || $import->welcoming()) wire:poll.2s @endif>
            <div class="{{ $card }} p-5 sm:p-8 max-w-2xl mx-auto">
                <p class="text-xs text-gray-500 break-words">{{ $import->organization?->name }} · {{ $import->file_name }}</p>

                @if ($going)
                    <h2 class="mt-1 text-lg font-bold text-gray-900">Adding {{ $many }}…</h2>
                    <div class="mt-4 h-2 rounded-full bg-gray-100 overflow-hidden" role="progressbar" aria-valuenow="{{ $pct }}" aria-valuemin="0" aria-valuemax="100">
                        <div class="h-full bg-teal-600 rounded-full transition-all duration-500" style="width: {{ $pct }}%"></div>
                    </div>
                    <p class="mt-2 text-sm text-gray-600 tabular-nums">{{ number_format($import->done) }} of {{ number_format($import->total) }}</p>
                    <p class="mt-3 text-xs text-gray-500">You can close this page, the work goes on. Find it again under Recent files.</p>
                @else
                    <h2 class="mt-1 text-lg font-bold text-gray-900">{{ number_format($counts['added']) }} {{ $counts['added'] === 1 ? $one : $many }} added</h2>
                    @if ($left)
                        <p class="mt-1 text-sm text-gray-600">{{ number_format($left) }} {{ $left === 1 ? 'row was' : 'rows were' }} not added.</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            @if (!$import->welcoming())<button type="button" wire:click="fixRest" class="{{ $plain }}">See and correct them</button>@endif
                            <button type="button" wire:click="exportLeftOut" class="{{ $plain }}">Download them</button>
                        </div>
                    @endif

                    @if ($counts['added'])
                        <div class="mt-6 pt-5 border-t border-gray-100">
                            <h3 class="text-sm font-semibold text-gray-900">Welcome messages</h3>
                            @if ($import->welcoming())
                                <p class="mt-1 text-sm text-gray-600 tabular-nums">Sending… {{ number_format($welcomed) }} of {{ number_format($counts['added']) }}</p>
                            @elseif ($unwelcomed)
                                <p class="mt-1 text-xs text-gray-600">{{ number_format($unwelcomed) }} {{ $unwelcomed === 1 ? $one . ' has' : $many . ' have' }} not been sent their login yet.</p>
                                <button type="button" wire:click="sendWelcomes"
                                    wire:confirm="Send {{ number_format($unwelcomed) }} welcome {{ $unwelcomed === 1 ? 'message' : 'messages' }} by {{ $channel }}? {{ $channel === 'SMS' ? 'They use the SMS messages of this school.' : 'They are free for the school, SuperLMS pays for them.' }}"
                                    class="{{ $blue }} mt-3">Send welcome messages</button>
                            @else
                                <p class="mt-1 text-xs text-gray-600">Sent to everyone added.</p>
                            @endif
                        </div>
                    @endif

                    <div class="mt-6 pt-5 border-t border-gray-100 flex flex-wrap gap-2">
                        <button type="button" wire:click="startOver" class="{{ $plain }}">Import another file</button>
                        @if ($embedded)
                            {{-- To the school's own Students / Teachers tab (Schools::openSchoolTab). --}}
                            <button type="button" wire:click="$dispatch('school-open-tab', { tab: '{{ $many }}' })" class="{{ $plain }}">Go to {{ ucfirst($many) }}</button>
                        @else
                            <button type="button" wire:click="$parent.closeImport" class="{{ $plain }}">Go to {{ ucfirst($many) }}</button>
                        @endif
                    </div>
                @endif

                @if ($import->stalled())
                    <div class="mt-4 flex flex-wrap items-center gap-3 text-xs text-amber-800">
                        <span>This has not moved for a few minutes.</span>
                        <button type="button" wire:click="resume" class="{{ $plain }}">Continue</button>
                    </div>
                @endif
            </div>
        </div>
    @endif

    {{-- ══════════ THE QUESTION BEFORE ADDING ══════════ --}}
    @if ($screen === 'check' && $asking)
        @teleport('body')
            <div class="fixed inset-0 z-[70] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="{{ $title }}" wire:key="import-ask">
                <div class="absolute inset-0 bg-black/30 backdrop-blur-[1.5px]" wire:click="$set('asking', false)"></div>
                <div class="lms-pop relative bg-white rounded-2xl shadow-2xl w-full max-w-md p-6 max-h-full overflow-y-auto">
                    <h3 class="text-lg font-bold text-gray-900">Add {{ number_format($counts['ready']) }} {{ $counts['ready'] === 1 ? $one : $many }}?</h3>
                    <p class="mt-1 text-sm text-gray-600">To <strong>{{ $import->organization?->name }}</strong>.@if ($toFix + $counts['duplicate'] + $counts['skipped']) {{ number_format($toFix + $counts['duplicate'] + $counts['skipped']) }} other {{ $toFix + $counts['duplicate'] + $counts['skipped'] === 1 ? 'row is' : 'rows are' }} left out.@endif</p>

                    <p class="mt-5 mb-1.5 text-xs font-medium text-gray-700">Can they log in straight away? <span class="text-red-500">*</span></p>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach (['1' => 'Yes, active', '0' => 'No, inactive'] as $value => $label)
                            <button type="button" wire:click="$set('active', '{{ $value }}')" aria-pressed="{{ $active === (string) $value ? 'true' : 'false' }}"
                                class="px-3 py-2 rounded-lg border text-sm font-semibold transition-colors {{ $active === (string) $value ? 'border-teal-600 bg-teal-50 text-teal-800' : 'border-gray-200 text-gray-600 hover:bg-gray-50' }}">{{ $label }}</button>
                        @endforeach
                    </div>
                    @error('active')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror

                    <p class="mt-4 mb-1.5 text-xs font-medium text-gray-700">Welcome message with their login</p>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach (['later' => 'Send later', 'now' => 'Send now'] as $value => $label)
                            <button type="button" wire:click="$set('welcome', '{{ $value }}')" aria-pressed="{{ $welcome === $value ? 'true' : 'false' }}"
                                class="px-3 py-2 rounded-lg border text-sm font-semibold transition-colors {{ $welcome === $value ? 'border-teal-600 bg-teal-50 text-teal-800' : 'border-gray-200 text-gray-600 hover:bg-gray-50' }}">{{ $label }}</button>
                        @endforeach
                    </div>
                    <p class="mt-1.5 text-xs text-gray-500">
                        @if ($welcome === 'now')
                            {{ number_format($counts['ready']) }} {{ $channel }} {{ $counts['ready'] === 1 ? 'message goes' : 'messages go' }} out. {{ $channel === 'SMS' ? 'They use the SMS messages of this school.' : 'They are free for the school, SuperLMS pays for them.' }}
                        @else
                            You can send it from this page within 7 days.
                        @endif
                    </p>

                    <div class="lms-pop-btns mt-6 flex gap-2 justify-end">
                        {{-- Outside the page (teleported), so the theme's teal pills are given here. --}}
                        <button type="button" wire:click="$set('asking', false)" class="px-5 py-2 rounded-full border border-gray-200 bg-white text-sm font-semibold text-gray-700 hover:border-teal-200 hover:text-teal-700">Cancel</button>
                        <button type="button" wire:click="start" wire:loading.attr="disabled" wire:target="start" class="px-5 py-2 rounded-full bg-teal-600 hover:bg-teal-700 text-white text-sm font-semibold shadow-sm transition-colors disabled:opacity-60">Yes, add them</button>
                    </div>
                </div>
            </div>
        @endteleport
    @endif
</div>
