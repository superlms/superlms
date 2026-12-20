{{-- With a week on screen, on md+ the page is the window's height and the
     week's rows share what is left under the header (user's ask of
     2026-11-27: no blank space under the timetable), never under 42px. --}}
<div class="tt-page min-h-screen bg-gray-50 {{ $week ? 'tt-fill' : '' }}">
    <style>
        [x-cloak]{display:none !important;}

        /* The week (2026-11-26): Period | Monday … Saturday, a row a period.
           Since 2026-11-27 (user's asks) plain: white cells, small text, none
           of it bold, no colours; in Class View the teacher's photo (initials
           without one) with the subject and the teacher's name beside it,
           centred on it. The rows grow to fill the window (--tt-rows). */
        .tt-grid { display: grid; grid-template-columns: var(--tt-cols); grid-template-rows: var(--tt-rows, none); background: #fff; }
        /* With a week on screen (md+): the page is the window's height and,
           flex all the way down, the card, its scroll box and the grid take
           up what is left under the header — so the rows (--tt-rows) share
           it and nothing is left blank. All in this style (no utility
           classes), so it never waits on the site's stylesheet. */
        @media (min-width: 768px) {
            .tt-page.tt-fill { height: 100vh; height: 100dvh; min-height: 30rem; display: flex; flex-direction: column; }
            .tt-fill > .tt-head { flex: none; }
            .tt-fill > .tt-body { flex: 1 1 0; min-height: 0; display: flex; flex-direction: column; }
            .tt-fill > .tt-body > .tt-weekcard { flex: 1 1 0; min-height: 0; }
            .tt-fill .tt-box { flex: 1 1 0; min-height: 0; overflow-y: auto; display: flex; flex-direction: column; }
            .tt-fill .tt-box > .tt-grid { flex: 1 0 auto; }
        }
        /* Save: dull while there is nothing new to save (2026-12-20). */
        .tt-save:disabled { opacity: .45; cursor: not-allowed; box-shadow: none !important; transform: none !important; }
        .tt-row { display: contents; }
        .tt-h { padding: 7px 10px; font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: #95a39e;
            background: #fff; border-bottom: 1px solid #eef1f0; white-space: nowrap; }
        .tt-h + .tt-h { border-left: 1px solid #f0f3f2; }
        .tt-h.is-today { color: #0f766e; }
        .tt-time { display: flex; flex-direction: column; justify-content: center; min-height: 42px; padding: 3px 10px; border-bottom: 1px solid #f0f3f2; min-width: 0; }
        .tt-no { font-size: 11px; font-weight: 500; line-height: 14px; color: #95a39e; }
        .tt-tm { font-size: 12px; font-weight: 400; line-height: 16px; color: #2b433b; font-variant-numeric: tabular-nums; white-space: nowrap; }
        .tt-slot { display: flex; flex-direction: column; justify-content: center; gap: 3px; min-height: 42px; padding: 3px 10px; min-width: 0;
            background: #fff; border-bottom: 1px solid #f0f3f2; border-left: 1px solid #f0f3f2; }
        .tt-c { min-width: 0; }
        .tt-c.has-av { display: flex; align-items: center; gap: 8px; }
        .tt-txt { min-width: 0; }
        .tt-avi { width: 28px; height: 28px; flex: none; border-radius: 999px; object-fit: cover; background: #f1f4f3; box-shadow: 0 0 0 1px rgba(12,38,32,.08); }
        .tt-avi.is-ini { display: grid; place-items: center; font-size: 10px; font-weight: 500; color: #5f716b; letter-spacing: -.02em; }
        .tt-sub, .tt-who, .tt-clash { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .tt-sub { font-size: 12px; font-weight: 400; line-height: 16px; color: #0c2620; }
        .tt-who { font-size: 11px; font-weight: 400; line-height: 15px; color: #6b7c76; }
        .tt-with { color: #95a39e; }
        .tt-clash { font-size: 10.5px; font-weight: 500; line-height: 14px; color: #dc2626; }
        .tt-free { font-size: 12px; color: #c3ccc9; }
        .tt-lunch .tt-time, .tt-lunch-bar { min-height: 0; padding-top: 3px; padding-bottom: 3px; }
        .tt-lunch-bar { grid-column: 2 / -1; display: flex; align-items: center; justify-content: center; font-size: 10.5px; font-weight: 600;
            letter-spacing: .1em; text-transform: uppercase; color: #95a39e; border-bottom: 1px solid #f0f3f2; border-left: 1px solid #f0f3f2; }
        .tt-grid > .tt-row:last-child > * { border-bottom: 0; }
        /* Editing: the subject and the teacher each a dropdown that reads as
           the text, with its arrow after it; what was changed reads teal. */
        #main-scroll select.tt-pick { display: block; width: calc(100% + 6px); max-width: none; margin: 0 -6px 0 -4px; padding: 0 18px 0 4px;
            -webkit-appearance: none; appearance: none; border: 0 !important; border-radius: 5px !important; box-shadow: none !important; outline: 0;
            background: transparent url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 20 20' fill='none' stroke='%235f716b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M5 8l5 5 5-5'/%3E%3C/svg%3E") no-repeat right 3px center / 12px;
            cursor: pointer; text-overflow: ellipsis; white-space: nowrap; overflow: hidden; }
        #main-scroll select.tt-pick:hover, #main-scroll select.tt-pick:focus { background-color: #f3f6f5; }
        .tt-slot:has(> select.tt-pick) { gap: 2px; }
        #main-scroll select.tt-pick.is-sub { height: 17px; font-size: 12px; font-weight: 400; line-height: 17px; color: #0c2620; }
        #main-scroll select.tt-pick.is-who { height: 16px; font-size: 11px; font-weight: 400; line-height: 16px; color: #6b7c76; }
        #main-scroll select.tt-pick:has(option:checked[value=""]) { color: #aab5b1; }
        #main-scroll select.tt-pick.is-changed { color: #0f766e; }
        #main-scroll select.tt-pick option { color: #0c2620; font-weight: 400; }

        /* Simple (2026-12-17): the periods alone — Period | Subject | Teacher,
           the same every day. Wider cells, so the text a size up; a dropdown
           no wider than its words need. */
        .tt-simple .tt-sub { font-size: 13px; line-height: 18px; }
        .tt-days { font-size: 10.5px; line-height: 14px; color: #95a39e; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        #main-scroll .tt-simple select.tt-pick { width: 100%; max-width: 340px; margin: 0 0 0 -4px; height: 20px; font-size: 13px; line-height: 20px; }
        #main-scroll .tt-simple select.tt-pick.is-who { color: #0c2620; }
        #main-scroll .tt-simple select.tt-pick.is-changed { color: #0f766e; }

        /* Create Timetable's box: Weekly or Simple, two cards in a frame whose
           name sits in its border like the boxes above it. */
        .tt-typeset { margin: 0; padding: 10px 10px 10px; border: 1px solid #d6dedb; border-radius: 14px; min-width: 0; }
        .tt-typeset > legend { margin-left: .5rem; padding: 0 .375rem; font-size: .75rem; font-weight: 600; line-height: 1.2; color: #6b7280; }
        .tt-types { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
        .tt-type { position: relative; display: grid; grid-template-columns: auto minmax(0, 1fr); column-gap: 7px; row-gap: 3px; align-items: center;
            padding: 9px 11px; border: 1px solid #e3e9e7; border-radius: 10px; background: #fff; cursor: pointer; transition: border-color .15s, background-color .15s; }
        .tt-type:hover { border-color: #b8c9c3; }
        .tt-type > input { position: absolute; width: 1px; height: 1px; opacity: 0; pointer-events: none; }
        .tt-type-ic { width: 16px; height: 16px; color: #6b7c76; }
        .tt-type-t { font-size: 13.5px; font-weight: 600; line-height: 18px; color: #0c2620; }
        .tt-type-h { grid-column: 1 / -1; font-size: 11.5px; line-height: 15px; color: #6b7c76; }
        .tt-type:has(> input:checked) { border-color: #0f766e; background: #effaf7; box-shadow: inset 0 0 0 1px #0f766e; }
        .tt-type:has(> input:checked) :is(.tt-type-t, .tt-type-ic) { color: #0f766e; }
        .tt-type:has(> input:focus-visible) { outline: 2px solid #b1e6db; outline-offset: 2px; }
        .tt-type-note { margin-top: 8px; font-size: 11.5px; line-height: 16px; color: #b45309; }
    </style>

    {{-- ══════════════════════════════════════════════════
         HEADER + TABS + FILTER BAR (exams-style)
    ══════════════════════════════════════════════════ --}}
    <div class="tt-head bg-white border-b border-gray-200 sticky top-0 z-30">
        <div class="px-4 sm:px-6 py-3">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 class="text-lg sm:text-xl font-bold text-gray-900">Timetable</h1>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="hidden lg:flex items-center gap-4 text-sm text-gray-500 mr-3 divide-x divide-gray-200">
                        <span class="pr-4">Total Classes: <strong class="text-blue-600">{{ $totalClasses }}</strong></span>
                        <span class="px-4">Total Sections: <strong class="text-gray-800">{{ $totalSections }}</strong></span>
                        <span class="px-4">Timetable Created: <strong class="text-emerald-600">{{ $timetableCreated }}</strong></span>
                        <span class="pl-4">Remaining: <strong class="text-amber-600">{{ $remainingSections }}</strong></span>
                    </div>
                    @if ($viewMode === 'periods')
                        {{-- On the Periods tab the button adds the school's periods (or, once added, changes them). --}}
                        <button wire:click="openPeriodPanel"
                            class="inline-flex items-center gap-1.5 px-3 sm:px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg shadow-sm transition-colors">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="{{ empty($periods) ? 'M12 4v16m8-8H4' : 'M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z' }}" />
                            </svg>
                            <span class="hidden sm:inline">{{ empty($periods) ? 'Add Periods' : 'Edit Periods' }}</span>
                            <span class="sm:hidden">{{ empty($periods) ? 'Add' : 'Edit' }}</span>
                        </button>
                    @else
                        <button wire:click="startCreate"
                            class="inline-flex items-center gap-1.5 px-3 sm:px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg shadow-sm transition-colors">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                            </svg>
                            <span class="hidden sm:inline">Create Timetable</span>
                            <span class="sm:hidden">New</span>
                        </button>
                    @endif
                </div>
            </div>

            <div class="flex lg:hidden items-center gap-3 text-xs text-gray-500 mt-3 flex-wrap">
                <span>Classes: <strong class="text-blue-600">{{ $totalClasses }}</strong></span>
                <span>Sections: <strong class="text-gray-800">{{ $totalSections }}</strong></span>
                <span>Created: <strong class="text-emerald-600">{{ $timetableCreated }}</strong></span>
                <span>Remaining: <strong class="text-amber-600">{{ $remainingSections }}</strong></span>
            </div>
        </div>

        {{-- Tabs --}}
        <div class="border-t border-gray-200 px-4 sm:px-6">
            <div class="flex gap-1">
                <button wire:click="setViewMode('class')"
                    class="px-4 py-3 text-sm font-medium border-b-2 transition-colors {{ $viewMode === 'class' ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                    <span class="inline-flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 7h18M3 12h18M3 17h18" />
                        </svg>
                        Class View
                    </span>
                </button>
                <button wire:click="setViewMode('teacher')"
                    class="px-4 py-3 text-sm font-medium border-b-2 transition-colors {{ $viewMode === 'teacher' ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                    <span class="inline-flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5.121 17.804A13.937 13.937 0 0112 16c2.5 0 4.847.655 6.879 1.804M15 10a3 3 0 11-6 0 3 3 0 016 0zm6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        Teacher View
                    </span>
                </button>
                <button wire:click="setViewMode('periods')"
                    class="px-4 py-3 text-sm font-medium border-b-2 transition-colors {{ $viewMode === 'periods' ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                    <span class="inline-flex items-center gap-1.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        Periods
                    </span>
                </button>
            </div>
        </div>

        {{-- Filter bar (the Periods tab has nothing to filter) --}}
        @if ($viewMode !== 'periods')
        <div class="border-t border-gray-200 bg-gray-50 px-4 sm:px-6 py-3">
            <div class="flex flex-wrap items-center gap-3">
                <div class="flex items-center gap-1.5 text-sm font-semibold text-gray-700">
                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" />
                    </svg>
                    Filter by:
                </div>

                @if ($viewMode === 'class')
                    <select wire:model.live="filterClass"
                        class="text-xs bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 min-w-[140px]">
                        <option value="">Select Class</option>
                        @foreach ($standards as $std)
                            <option value="{{ $std->id }}">{{ $std->name }}</option>
                        @endforeach
                    </select>
                    <select data-sole-section wire:model.live="filterSection" @disabled(!$filterClass)
                        class="text-xs bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 disabled:opacity-50 disabled:cursor-not-allowed min-w-[140px]">
                        <option value="">Select Section</option>
                        @foreach ($filterSections as $sec)
                            <option value="{{ $sec['id'] }}">{{ $sec['name'] }}</option>
                        @endforeach
                    </select>
                @else
                    <select wire:model.live="filterTeacher"
                        class="text-xs bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 min-w-[200px]">
                        <option value="">Select a Teacher</option>
                        @foreach ($allTeachers as $t)
                            <option value="{{ $t->id }}">{{ $t->user?->name ?? '—' }}</option>
                        @endforeach
                    </select>
                @endif

                {{-- A Simple timetable is the same every day: no days to pick. --}}
                @if (!($viewMode === 'class' && $ttLayout === 'simple'))
                <div class="flex flex-wrap items-center gap-1.5 ml-1">
                    {{-- Weekly: Monday to Saturday side by side (no day picked). --}}
                    <button wire:click="showWeek" aria-pressed="{{ empty($filterDays) ? 'true' : 'false' }}"
                        class="inline-flex items-center gap-1 px-2 py-1 text-xs font-medium rounded-md border transition-colors {{ empty($filterDays) ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-600 border-gray-300 hover:bg-gray-50' }}">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                        Weekly
                    </button>
                    @foreach ($daysOfWeek as $dayNum => $dayName)
                        <button wire:click="toggleFilterDay({{ $dayNum }})"
                            class="px-2 py-1 text-xs font-medium rounded-md border transition-colors {{ in_array($dayNum, $filterDays) ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-600 border-gray-300 hover:bg-gray-50' }}">
                            {{ $dayName }}
                        </button>
                    @endforeach
                </div>
                @endif

                @if ($filterClass || $filterSection || $filterTeacher || !empty($filterDays))
                    <button wire:click="clearFilters"
                        class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-red-600 bg-white border border-red-200 rounded-md hover:bg-red-50">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                        Clear
                    </button>
                @endif
            </div>
        </div>
        @endif
    </div>

    <div class="tt-body px-4 sm:px-6 py-3 sm:py-4 space-y-4 sm:space-y-5">

        @if ($viewMode === 'periods')
            {{-- ══════════════════════════════════════════════════
                 PERIODS — the school's day, laid out as Mark Attendance is: a
                 plain header, one line of headings, a flat list of rows. Each
                 period with its serial, its time and how long it is; the lunch
                 break where it falls.
            ══════════════════════════════════════════════════ --}}
            @if (empty($periods))
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-12 text-center">
                    <div class="w-14 h-14 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-3">
                        <svg class="w-7 h-7 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <p class="text-sm text-gray-600 font-medium">No periods added yet.</p>
                    <p class="text-xs text-gray-400 mt-1">Add how many periods the day has, when each starts and ends, and the lunch break.</p>
                    <button wire:click="openPeriodPanel" class="mt-3 text-sm font-medium text-blue-600 hover:text-blue-800">Add periods →</button>
                </div>
            @else
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                    <div class="flex items-center justify-between gap-3 px-4 sm:px-6 py-3 border-b border-gray-100">
                        <div class="min-w-0">
                            <h3 class="text-sm font-semibold text-gray-900 truncate">Periods</h3>
                            <p class="text-xs text-gray-400 mt-0.5">
                                {{ count($periods) }} period{{ count($periods) === 1 ? '' : 's' }}@if ($lunch) · Lunch break {{ \Carbon\Carbon::parse($lunch['start'])->format('h:i A') }} – {{ \Carbon\Carbon::parse($lunch['end'])->format('h:i A') }}@endif
                            </p>
                        </div>
                        <button wire:click="openPeriodPanel" title="Edit"
                            class="p-1.5 text-amber-600 hover:bg-amber-50 rounded-lg transition-colors flex-shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                        </button>
                    </div>

                    <div class="flex items-center gap-3 px-4 sm:px-6 py-2 border-b border-gray-100 text-[11px] text-gray-400 uppercase tracking-wider">
                        <span class="w-5 flex-shrink-0">#</span>
                        <span class="flex-1 min-w-0">Period</span>
                        <span class="w-44 flex-shrink-0">Time</span>
                        <span class="w-16 flex-shrink-0 text-right">Duration</span>
                    </div>
                    <div class="divide-y divide-gray-100">
                        @foreach ($dayRows as $r)
                            <div wire:key="day-row-{{ $r['type'] }}-{{ $r['no'] ?? 'lunch' }}"
                                class="flex items-center gap-3 px-4 sm:px-6 py-2.5 {{ $r['type'] === 'lunch' ? 'bg-gray-50/60' : '' }}">
                                <span class="w-5 text-[11px] text-gray-300 tabular-nums flex-shrink-0">{{ $r['no'] ?? '' }}</span>
                                <span class="flex-1 min-w-0 text-sm truncate {{ $r['type'] === 'lunch' ? 'text-gray-500' : 'text-gray-800' }}">{{ $r['type'] === 'lunch' ? 'Lunch break' : 'Period ' . $r['no'] }}</span>
                                <span class="w-44 text-sm text-gray-600 tabular-nums flex-shrink-0">{{ \Carbon\Carbon::parse($r['start'])->format('h:i A') }} – {{ \Carbon\Carbon::parse($r['end'])->format('h:i A') }}</span>
                                <span class="w-16 text-xs text-gray-400 tabular-nums text-right flex-shrink-0">{{ $this->span($r['start'], $r['end']) }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

        {{-- ══════════════════════════════════════════════════
             EMPTY STATES (no selection yet)
        ══════════════════════════════════════════════════ --}}
        @elseif ($viewMode === 'class' && (!$filterClass || !$filterSection))
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-12 text-center">
                <div class="w-14 h-14 bg-blue-50 rounded-full flex items-center justify-center mx-auto mb-3">
                    <svg class="w-7 h-7 text-blue-500" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                </div>
                <p class="text-sm text-gray-600 font-medium">Select a class and section to view its timetable.</p>
            </div>
        @elseif ($viewMode === 'teacher' && !$filterTeacher)
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-12 text-center">
                <div class="w-14 h-14 bg-blue-50 rounded-full flex items-center justify-center mx-auto mb-3">
                    <svg class="w-7 h-7 text-blue-500" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                    </svg>
                </div>
                <p class="text-sm text-gray-600 font-medium">Select a teacher to view their schedule.</p>
            </div>
        @elseif (!$week)
            <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-12 text-center">
                <div class="w-14 h-14 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-3">
                    <svg class="w-7 h-7 text-gray-400" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                </div>
                <p class="text-sm text-gray-600 font-medium">No timetable entries yet.</p>
                <button wire:click="{{ $viewMode === 'class' ? 'startEditing' : 'startCreate' }}" class="mt-3 text-sm font-medium text-blue-600 hover:text-blue-800">Create one →</button>
            </div>
        @else

            {{-- ══════════════════════════════════════════════════
                 THE WEEK — one card (user's ask of 2026-11-26), in place of the
                 old list of periods: a column a day (Monday to Saturday, or the
                 days picked), a row a period of the school's day, the lunch
                 break across the week where it falls. Each cell (2026-11-27:
                 plain, white, no colours) holds the subject and the teacher as
                 text — in Teacher View the class instead, the teacher being in
                 the card's header. A teacher who takes another section of the
                 class at that time too: "with B" after the name. One who is in
                 another class then: that class in red under it (a clash).

                 Edit keeps this screen — no panel: each cell's subject and
                 teacher become dropdowns (the arrow after them); what is picked
                 is kept in the page and saved together with Save. A teacher in
                 another class at that time is listed as busy and cannot be
                 picked; one in another section of this class is listed "with".
            ══════════════════════════════════════════════════ --}}
            @php
                $byTeacher = $viewMode === 'teacher';
                $wkDays    = $week['days'];
                $today     = now()->dayOfWeekIso;
                $initials  = fn (string $n) => collect(preg_split('/\s+/', trim($n)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '?';
                $clock     = fn ($t) => \Carbon\Carbon::parse($t)->format('h:i A');
                $hm        = fn ($t) => \Carbon\Carbon::parse($t)->format('h:i');
                $isEditing = $editing && !$byTeacher;
                // Simple (2026-12-17): the periods alone, the same every day.
                $isSimple  = !$byTeacher && ($week['layout'] ?? 'weekly') === 'simple';
                $daysLabel = count($wkDays) === count($daysOfWeek) ? 'Monday to Saturday' : collect($wkDays)->map(fn ($d) => $daysOfWeek[$d])->implode(', ');
                $orgId     = auth()->user()->organization_id;
                $ttPdfUrl  = $byTeacher
                    ? route('admin.timetable.teacher.pdf', ['organization' => $orgId, 'teacher' => $filterTeacher])
                    : route('admin.timetable.pdf', ['organization' => $orgId, 'standard' => $week['standard_id'], 'section' => $week['section_id']]);
                $ttCardPrintUrl = $byTeacher
                    ? route('admin.timetable.print', array_filter(['organization' => $orgId, 'mode' => 'teacher', 'teacher' => $filterTeacher, 'days' => implode(',', $filterDays)]))
                    : route('admin.timetable.print', array_filter(['organization' => $orgId, 'mode' => 'class', 'standard' => $week['standard_id'], 'section' => $week['section_id'], 'days' => $isSimple ? '' : implode(',', $filterDays)]));
            @endphp
            {{-- Keyed by whose week it is (2026-12-20): another class, section or
                 type (Weekly / Simple) gets a fresh card. The same card used to be
                 kept and its dropdowns, already picked in, kept the last class's
                 subjects and teachers on the new one (Create Timetable right
                 after a save); the page's unsaved picks (edits) start empty too. --}}
            <div class="tt-weekcard bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden flex flex-col" data-tt-week
                wire:key="tt-week-{{ $byTeacher ? 't' . $filterTeacher : 'c' . $filterClass . '-' . $filterSection . '-' . ($week['layout'] ?? 'weekly') }}"
                x-data="{
                    edits: {}, busy: false,
                    get n() { return Object.keys(this.edits).length },
                    pick(key, field, el) {
                        const e = Object.assign({}, this.edits[key] || {});
                        if (el.value === el.dataset.was) delete e[field]; else e[field] = el.value;
                        if (Object.keys(e).length) this.edits[key] = e; else delete this.edits[key];
                        el.classList.toggle('is-changed', el.value !== el.dataset.was);
                    },
                    save() {
                        if (this.busy) return;
                        this.busy = true;
                        this.$wire.saveCells(this.edits).then(ok => { if (ok) this.edits = {} }).finally(() => this.busy = false);
                    },
                }">
                {{-- Card header: the class · section (or the teacher) and the actions, on one line --}}
                <div class="flex-none flex items-center justify-between gap-3 px-4 sm:px-5 py-2 min-h-[44px] border-b border-gray-100">
                    <div class="min-w-0 flex items-center gap-3">
                        @if ($byTeacher)
                            @if ($week['teacher_image'])
                                <img src="{{ $week['teacher_image'] }}" alt="" class="w-7 h-7 rounded-full object-cover border border-gray-200 flex-shrink-0">
                            @else
                                <span class="w-7 h-7 rounded-full bg-gray-100 text-gray-600 flex items-center justify-center text-[11px] font-bold flex-shrink-0">{{ $initials($week['teacher']) }}</span>
                            @endif
                        @endif
                        <div class="min-w-0 flex items-baseline gap-2">
                            <h3 class="text-sm font-semibold text-gray-900 truncate">{{ $byTeacher ? $week['teacher'] : $week['standard'] . ' · ' . $week['section'] }}</h3>
                            <p class="text-xs text-gray-400 truncate">
                                @if ($isEditing && empty($editSubjects))
                                    No subjects in this section yet — add them under Classes → Subjects, then pick them here
                                @elseif ($isSimple && $isEditing && $week['lessons'] === 0)
                                    New simple timetable — pick a subject and a teacher for each period, the same every day, then Save
                                @elseif ($isSimple && $isEditing)
                                    Simple — the same every day{{ $week['mixed'] ? '; Save makes each period the same on all six days' : '' }}. Pick from a period's arrow, then Save
                                @elseif ($isSimple)
                                    {{ $week['count'] }} period{{ $week['count'] === 1 ? '' : 's' }} · Simple — the same every day, Monday to Saturday
                                @elseif ($isEditing && $week['lessons'] === 0)
                                    New timetable — pick a subject and a teacher in each cell, then Save
                                @elseif ($isEditing)
                                    Editing — pick a subject or a teacher from a cell's arrow, then Save
                                @elseif ($byTeacher)
                                    {{ $week['lessons'] }} period{{ $week['lessons'] === 1 ? '' : 's' }} a week · {{ $daysLabel }}
                                @else
                                    {{ $week['count'] }} period{{ $week['count'] === 1 ? '' : 's' }} · {{ $daysLabel }}
                                @endif
                            </p>
                        </div>
                    </div>
                    @if ($isEditing)
                    <div class="flex items-center gap-2 flex-shrink-0">
                        <button type="button" wire:click="cancelEditing" x-on:click="edits = {}"
                            class="px-3 py-1 text-xs font-semibold text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">Cancel</button>
                        {{-- Dull while there is nothing new to save — on opening, and again
                             right after a save — until a cell is changed (2026-12-20). A
                             timetable opened in the other type has its switch to save. --}}
                        <button type="button" x-on:click="save()" class="tt-save px-4 py-1 text-xs font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-lg"
                            data-pending="{{ $layoutPending && $week['lessons'] > 0 ? '1' : '0' }}"
                            x-bind:disabled="busy || (!n && $el.dataset.pending !== '1')">
                            <span x-text="busy ? 'Saving…' : (n ? 'Save (' + n + ')' : 'Save')">Save</span>
                        </button>
                    </div>
                    @else
                    <div class="flex items-center gap-1 flex-shrink-0">
                        @unless ($byTeacher)
                            <button type="button" wire:click="startEditing" x-on:click="edits = {}" title="Edit"
                                class="p-1.5 text-amber-600 hover:bg-amber-50 rounded-lg transition-colors">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                </svg>
                            </button>
                        @endunless
                        <a href="{{ $ttPdfUrl }}" target="_blank" title="Download"
                            class="p-1.5 text-emerald-600 hover:bg-emerald-50 rounded-lg transition-colors">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5 5m0 0l5-5m-5 5V4" />
                            </svg>
                        </a>
                        <a href="{{ $ttCardPrintUrl }}" target="_blank" title="Print"
                            class="p-1.5 text-gray-500 hover:bg-gray-100 rounded-lg transition-colors">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z" />
                            </svg>
                        </a>
                        @unless ($byTeacher)
                            <button wire:click="onDeleteSection({{ $week['standard_id'] }}, {{ $week['section_id'] }})" title="Delete entire section timetable"
                                class="p-1.5 text-red-600 hover:bg-red-50 rounded-lg transition-colors">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                </svg>
                            </button>
                        @endunless
                    </div>
                    @endif
                </div>

                @if ($isSimple)
                {{-- Simple: Period | Subject | Teacher — what each period has every
                     day. Editing: the subject and the teacher each a dropdown, as in
                     the week; a teacher in another class at that time on any day is
                     busy and cannot be picked. --}}
                @php
                    $ttRows = 'auto ' . collect($week['rows'])->map(fn ($r) => $r['type'] === 'lunch' ? 'auto' : 'minmax(42px, 1fr)')->implode(' ');
                    // Where else a teacher is at a period, on the days given (all of them while editing).
                    $atOn = function (string $slotKey, int $teacherId, array $days) use ($elsewhere) {
                        $at = ['with' => [], 'clash' => []];
                        foreach ($days as $d) {
                            foreach (['with', 'clash'] as $kind) {
                                foreach ($elsewhere[$d][$slotKey][$teacherId][$kind] ?? [] as $label) $at[$kind][$label] = $label;
                            }
                        }
                        return $at;
                    };
                @endphp
                <div class="tt-box overflow-x-auto">
                    <div class="tt-grid tt-simple" role="table" aria-label="Simple timetable"
                        style="--tt-cols: 104px minmax(0, 1fr) minmax(0, 1fr); --tt-rows: {{ $ttRows }}; min-width: 504px">
                        <div class="tt-row" role="row">
                            <div class="tt-h" role="columnheader">Period</div>
                            <div class="tt-h" role="columnheader">Subject</div>
                            <div class="tt-h" role="columnheader">Teacher</div>
                        </div>
                        @foreach ($week['rows'] as $r)
                            @if ($r['type'] === 'lunch')
                                <div class="tt-row tt-lunch" role="row" wire:key="tt-lunch">
                                    <div class="tt-time" role="rowheader">
                                        <span class="tt-tm" title="{{ $clock($r['start']) }} – {{ $clock($r['end']) }}">{{ $hm($r['start']) }} – {{ $hm($r['end']) }}</span>
                                    </div>
                                    <div class="tt-lunch-bar" role="cell">Lunch break</div>
                                </div>
                            @else
                                @php
                                    $slotKey = $r['start'] . '|' . $r['end'];
                                    $cur     = $r['one'] ?? null;
                                @endphp
                                <div class="tt-row" role="row" wire:key="tt-srow-{{ $r['start'] }}-{{ $r['end'] }}">
                                    <div class="tt-time" role="rowheader">
                                        <span class="tt-no">{{ $r['no'] ? 'Period ' . $r['no'] : 'Period –' }}</span>
                                        <span class="tt-tm" title="{{ $clock($r['start']) }} – {{ $clock($r['end']) }}">{{ $hm($r['start']) }} – {{ $hm($r['end']) }}</span>
                                    </div>
                                    @if ($isEditing)
                                        @php
                                            $cellKey = '0|' . $slotKey;
                                            $where   = $r['no'] ? 'Period ' . $r['no'] : $r['start'] . ' – ' . $r['end'];
                                        @endphp
                                        <div class="tt-slot" role="cell" wire:key="tt-sedit-sub-{{ $cellKey }}">
                                            <select class="tt-pick is-sub" aria-label="Subject, {{ $where }}" data-was="{{ $cur['subject_id'] ?? '' }}"
                                                x-on:change="pick('{{ $cellKey }}', 'subject_id', $el)">
                                                <option value="">No subject</option>
                                                @foreach ($editSubjects as $s)
                                                    <option value="{{ $s['id'] }}" @selected($cur && $cur['subject_id'] === $s['id'])>{{ $s['name'] }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="tt-slot" role="cell" wire:key="tt-sedit-who-{{ $cellKey }}">
                                            <select class="tt-pick is-who" aria-label="Teacher, {{ $where }}" data-was="{{ $cur['teacher_id'] ?? '' }}"
                                                x-on:change="pick('{{ $cellKey }}', 'teacher_id', $el)">
                                                <option value="">No teacher</option>
                                                @foreach ($editTeachers as $t)
                                                    @php
                                                        $at    = $atOn($slotKey, $t['id'], $wkDays);
                                                        $mine  = $cur && $cur['teacher_id'] === $t['id'];
                                                        $label = $t['name'] . (!empty($at['clash']) ? ' — busy: ' . implode(', ', $at['clash'])
                                                            : (!empty($at['with']) ? ' — with Sec ' . implode(', ', $at['with']) : ''));
                                                    @endphp
                                                    <option value="{{ $t['id'] }}" @selected($mine) @disabled(!empty($at['clash']) && !$mine)>{{ $label }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    @elseif ($cur)
                                        @php
                                            $at    = $atOn($slotKey, $cur['teacher_id'], $cur['days']);
                                            $only  = $cur['every'] ? '' : collect($cur['days'])->map(fn ($d) => $daysOfWeek[$d] ?? $d)->implode(', ') . ' only';
                                        @endphp
                                        <div class="tt-slot" role="cell">
                                            <p class="tt-sub" title="{{ $cur['subject'] }}">{{ $cur['subject'] }}</p>
                                            @if ($only)
                                                <p class="tt-days" title="Not the same every day yet">{{ $only }}</p>
                                            @endif
                                        </div>
                                        <div class="tt-slot" role="cell">
                                            <div class="tt-c has-av">
                                                @if ($cur['image'])
                                                    <img class="tt-avi" src="{{ $cur['image'] }}" alt="" loading="lazy">
                                                @else
                                                    <span class="tt-avi is-ini" aria-hidden="true">{{ $initials($cur['teacher']) }}</span>
                                                @endif
                                                <div class="tt-txt">
                                                    <p class="tt-sub" title="{{ $cur['teacher'] }}{{ !empty($at['with']) ? ' — also takes Section ' . implode(', ', $at['with']) . ' of this class at this time' : '' }}">{{ $cur['teacher'] }}@if (!empty($at['with']))<span class="tt-with"> · with {{ implode(', ', $at['with']) }}</span>@endif</p>
                                                    @if (!empty($at['clash']))
                                                        <p class="tt-clash" title="{{ $cur['teacher'] }} is also in {{ implode(', ', $at['clash']) }} at this time">Also in {{ implode(', ', $at['clash']) }}</p>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>
                                    @else
                                        <div class="tt-slot" role="cell"><span class="tt-free">—</span></div>
                                        <div class="tt-slot" role="cell"><span class="tt-free">—</span></div>
                                    @endif
                                </div>
                            @endif
                        @endforeach
                    </div>
                </div>
                @else
                {{-- The grid: Period | Monday … Saturday --}}
                @php
                    // The heading row, then each period sharing the height left (at least
                    // 42px); the lunch break as tall as its line.
                    $ttRows = 'auto ' . collect($week['rows'])->map(fn ($r) => $r['type'] === 'lunch' ? 'auto' : 'minmax(42px, 1fr)')->implode(' ');
                @endphp
                <div class="tt-box overflow-x-auto">
                    <div class="tt-grid" role="table" aria-label="Weekly timetable"
                        style="--tt-cols: 104px repeat({{ count($wkDays) }}, minmax(0, 1fr)); --tt-rows: {{ $ttRows }}; min-width: {{ 104 + count($wkDays) * 132 }}px">
                        <div class="tt-row" role="row">
                            <div class="tt-h" role="columnheader">Period</div>
                            @foreach ($wkDays as $d)
                                <div class="tt-h {{ $d === $today ? 'is-today' : '' }}" role="columnheader">{{ $daysOfWeekFull[$d] }}</div>
                            @endforeach
                        </div>
                        @foreach ($week['rows'] as $r)
                            @if ($r['type'] === 'lunch')
                                <div class="tt-row tt-lunch" role="row" wire:key="tt-lunch">
                                    <div class="tt-time" role="rowheader">
                                        <span class="tt-tm" title="{{ $clock($r['start']) }} – {{ $clock($r['end']) }}">{{ $hm($r['start']) }} – {{ $hm($r['end']) }}</span>
                                    </div>
                                    <div class="tt-lunch-bar" role="cell">Lunch break</div>
                                </div>
                            @else
                                @php $slotKey = $r['start'] . '|' . $r['end']; @endphp
                                <div class="tt-row" role="row" wire:key="tt-row-{{ $r['start'] }}-{{ $r['end'] }}">
                                    <div class="tt-time" role="rowheader">
                                        <span class="tt-no">{{ $r['no'] ? 'Period ' . $r['no'] : 'Period –' }}</span>
                                        <span class="tt-tm" title="{{ $clock($r['start']) }} – {{ $clock($r['end']) }}">{{ $hm($r['start']) }} – {{ $hm($r['end']) }}</span>
                                    </div>
                                    @foreach ($wkDays as $d)
                                        @if ($isEditing)
                                            @php
                                                $cellKey = $d . '|' . $slotKey;
                                                $cur     = ($r['cells'][$d] ?? [])[0] ?? null;
                                                $where   = $daysOfWeek[$d] . ', ' . ($r['no'] ? 'Period ' . $r['no'] : $r['start'] . ' – ' . $r['end']);
                                            @endphp
                                            <div class="tt-slot" role="cell" wire:key="tt-edit-{{ $cellKey }}">
                                                <select class="tt-pick is-sub" aria-label="Subject, {{ $where }}" data-was="{{ $cur['subject_id'] ?? '' }}"
                                                    x-on:change="pick('{{ $cellKey }}', 'subject_id', $el)">
                                                    <option value="">No subject</option>
                                                    @foreach ($editSubjects as $s)
                                                        <option value="{{ $s['id'] }}" @selected($cur && $cur['subject_id'] === $s['id'])>{{ $s['name'] }}</option>
                                                    @endforeach
                                                </select>
                                                <select class="tt-pick is-who" aria-label="Teacher, {{ $where }}" data-was="{{ $cur['teacher_id'] ?? '' }}"
                                                    x-on:change="pick('{{ $cellKey }}', 'teacher_id', $el)">
                                                    <option value="">No teacher</option>
                                                    @foreach ($editTeachers as $t)
                                                        @php
                                                            $at    = $elsewhere[$d][$slotKey][$t['id']] ?? [];
                                                            $mine  = $cur && $cur['teacher_id'] === $t['id'];
                                                            $label = $t['name'] . (!empty($at['clash']) ? ' — busy: ' . implode(', ', $at['clash'])
                                                                : (!empty($at['with']) ? ' — with Sec ' . implode(', ', $at['with']) : ''));
                                                        @endphp
                                                        <option value="{{ $t['id'] }}" @selected($mine) @disabled(!empty($at['clash']) && !$mine)>{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </div>
                                        @else
                                            <div class="tt-slot" role="cell">
                                                @forelse ($r['cells'][$d] ?? [] as $c)
                                                    @php
                                                        $at    = $byTeacher ? [] : ($elsewhere[$d][$slotKey][$c['teacher_id']] ?? []);
                                                        $clash = $byTeacher ? ($c['clash'] ? [$c['class']] : []) : array_values($at['clash'] ?? []);
                                                    @endphp
                                                    <div class="tt-c {{ $byTeacher ? '' : 'has-av' }}">
                                                        @unless ($byTeacher)
                                                            {{-- The teacher's photo (initials without one); the two lines centred beside it. --}}
                                                            @if ($c['image'])
                                                                <img class="tt-avi" src="{{ $c['image'] }}" alt="" loading="lazy">
                                                            @else
                                                                <span class="tt-avi is-ini" aria-hidden="true">{{ $initials($c['teacher']) }}</span>
                                                            @endif
                                                        @endunless
                                                        <div class="tt-txt">
                                                            <p class="tt-sub" title="{{ $c['subject'] }}">{{ $c['subject'] }}</p>
                                                            @if ($byTeacher)
                                                                <p class="tt-who" title="{{ $c['class'] }}">{{ $c['class'] }}</p>
                                                            @else
                                                                <p class="tt-who" title="{{ $c['teacher'] }}{{ !empty($at['with']) ? ' — also takes Section ' . implode(', ', $at['with']) . ' of this class at this time' : '' }}">{{ $c['teacher'] }}@if (!empty($at['with']))<span class="tt-with"> · with {{ implode(', ', $at['with']) }}</span>@endif</p>
                                                            @endif
                                                            @if ($clash)
                                                                <p class="tt-clash" title="{{ $byTeacher ? 'Two classes at the same time' : $c['teacher'] . ' is also in ' . implode(', ', $clash) . ' at this time' }}">{{ $byTeacher ? 'Clash: two classes at once' : 'Also in ' . implode(', ', $clash) }}</p>
                                                            @endif
                                                        </div>
                                                    </div>
                                                @empty
                                                    <span class="tt-free">{{ $byTeacher ? 'Free' : '—' }}</span>
                                                @endforelse
                                            </div>
                                        @endif
                                    @endforeach
                                </div>
                            @endif
                        @endforeach
                    </div>
                </div>
                @endif
            </div>
        @endif
    </div>

    {{-- ══════════════════════════════════════════════════
         ADD / EDIT SLIDE-IN PANEL — laid out as Mark Attendance is: a plain
         header, one quiet toolbar (the class and its section), a flat list of
         rows, and the actions in the footer.

         A row is one of the school's periods (Timetable → Periods), shown by
         its serial alone — no time. Then the teacher who takes it in this
         section, the subject, and — when the class has more than one section —
         the sections: tick another and it gets the same teacher, subject and
         time. A period opens on the whole week; when the days picked are not
         the whole week, a line opens under it for the days left over: teacher,
         subject, sections.
    ══════════════════════════════════════════════════ --}}
    @if ($open)
        @php
            // A list that floats on the screen (position: fixed, placed at its
            // button) rather than inside the rows' scroll box, so a lower row's
            // list is seen whole; it opens upward when there is no room below.
            $menuJs = "{ open: false, pos: {}, place() { const r = this.\$refs.btn.getBoundingClientRect(); const h = this.\$refs.menu.offsetHeight || 230; const below = window.innerHeight - r.bottom; const up = below < h + 12 && r.top > below; this.pos = { left: Math.max(8, Math.min(r.left, window.innerWidth - 216)) + 'px', top: up ? 'auto' : (r.bottom + 4) + 'px', bottom: up ? (window.innerHeight - r.top + 4) + 'px' : 'auto' }; }, toggle() { this.place(); this.open = !this.open; if (this.open) this.\$nextTick(() => this.place()); } }";
            $box = 'text-xs bg-white border border-gray-200 rounded-md px-2 py-1.5 focus:ring-1 focus:ring-gray-400 focus:border-gray-400';
            $otherSections = $this->otherSections();
            $hasSections   = count($createSections) > 1;   // a class with one section has no Section box
            $thisSection   = collect($createSections)->firstWhere('id', (int) $createSectionId)['name'] ?? '';
            $ready         = $createStandardId && $createSectionId && !empty($sectionSubjects);
            $periodRowCount = collect($scheduleRows)->whereNotNull('period')->count();
            $lunchDrawn    = false;
        @endphp
        <div class="fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden">
            <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closePanel"></div>
            <div class="absolute top-0 right-0 bottom-0 w-full max-w-4xl bg-white shadow-2xl flex flex-col">

                {{-- Header --}}
                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold text-gray-900">{{ $isEdit ? 'Edit Timetable' : 'New Timetable' }}</h2>
                        <p class="text-xs text-gray-500 mt-0.5">One row a period: the teacher, the subject{{ $hasSections ? ', the sections' : '' }} and the days</p>
                    </div>
                    <button wire:click="closePanel" type="button"
                        class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100 flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                {{-- Toolbar: the class and its section --}}
                <div class="px-6 py-3 border-b border-gray-100 flex flex-wrap items-center gap-2 flex-shrink-0">
                    <select wire:model.live="createStandardId" @disabled($isEdit)
                        class="text-sm border border-gray-300 rounded-md px-3 py-1.5 focus:ring-1 focus:ring-gray-400 focus:border-gray-400 disabled:bg-gray-50 disabled:text-gray-500">
                        <option value="">Select Class</option>
                        @foreach ($standards as $std)
                            <option value="{{ $std->id }}">{{ $std->name }}</option>
                        @endforeach
                    </select>
                    <select data-sole-section wire:model.live="createSectionId" @disabled($isEdit || !$createStandardId)
                        class="text-sm border border-gray-300 rounded-md px-3 py-1.5 focus:ring-1 focus:ring-gray-400 focus:border-gray-400 disabled:bg-gray-50 disabled:text-gray-500">
                        <option value="">Select Section</option>
                        @foreach ($createSections as $sec)
                            <option value="{{ $sec['id'] }}">{{ $sec['name'] }}</option>
                        @endforeach
                    </select>
                    @if ($ready && $periodRowCount)
                        <span class="ml-auto text-xs text-gray-400 tabular-nums">{{ $periodRowCount }} period{{ $periodRowCount === 1 ? '' : 's' }}</span>
                    @endif
                </div>

                @if ($ready && !empty($scheduleRows))
                    {{-- One quiet line explaining the rows --}}
                    <p class="px-6 py-2 text-xs text-gray-500 border-b border-gray-100 flex-shrink-0">
                        A period opens on the whole week. Untick a day and a line opens under it for the teacher who takes the days left.@if ($hasSections) Tick another section and it gets the same teacher, subject and time.@endif
                    </p>
                @endif

                {{-- Rows --}}
                <div class="flex-1 overflow-auto">
                    @if (!$createStandardId || !$createSectionId)
                        <p class="py-16 text-center text-sm text-gray-400">Select a class and section.</p>
                    @elseif (empty($sectionSubjects))
                        <div class="py-16 text-center">
                            <p class="text-sm text-gray-500">No subjects mapped to this section.</p>
                            <p class="text-xs text-gray-400 mt-1">Add subjects to the section first to schedule them here.</p>
                        </div>
                    @else
                        @if (empty($periods))
                            {{-- The periods come first: without them there is no row to fill. --}}
                            <div class="{{ empty($scheduleRows) ? 'py-16' : 'py-4 border-b border-gray-100' }} text-center">
                                <p class="text-sm text-gray-500">The school's periods are not added yet.</p>
                                <p class="text-xs text-gray-400 mt-1">Add how many periods there are and their times on the Periods tab; they then come here one row each.</p>
                                <button type="button" wire:click="goAddPeriods" class="mt-3 text-sm font-medium text-blue-600 hover:text-blue-800">Add periods →</button>
                            </div>
                        @endif

                        @if (!empty($scheduleRows))
                            <div class="min-w-[38rem]">
                                <div class="flex items-center gap-2 px-6 py-2 border-b border-gray-100 text-[11px] text-gray-400 uppercase tracking-wider">
                                    <span class="w-12 flex-shrink-0">Period</span>
                                    <span class="flex-1 min-w-0">Teacher</span>
                                    <span class="flex-1 min-w-0">Subject</span>
                                    @if ($hasSections)
                                        <span class="w-36 flex-shrink-0">Section</span>
                                    @endif
                                    <span class="w-40 flex-shrink-0">Days</span>
                                    <span class="w-7 flex-shrink-0"></span>
                                </div>

                                <div class="divide-y divide-gray-100">
                                    @foreach ($scheduleRows as $i => $row)
                                        @php
                                            $shareConflict = $this->getShareConflict($i);
                                            // The lunch break, as one quiet line between the periods it falls between.
                                            $drawLunch = !$lunchDrawn && $lunch && $row['period'] && $i > 0 && $row['start_time'] >= $lunch['start'];
                                            if ($drawLunch) $lunchDrawn = true;
                                        @endphp
                                        @if ($drawLunch)
                                            <div wire:key="row-lunch" class="flex items-center gap-2 px-6 py-1.5 bg-gray-50/60 text-[11px] text-gray-400">
                                                <span class="w-12 flex-shrink-0"></span>
                                                <span>Lunch break</span>
                                            </div>
                                        @endif
                                        <div wire:key="row-{{ $i }}" class="px-6 py-2.5 space-y-1.5">
                                            @if (!$row['period'])
                                                {{-- A time the section has a class at that is not one of the periods:
                                                     kept, shown by its time, and it can be taken off. --}}
                                                <p class="text-[11px] text-gray-400">{{ $row['start_time'] }} – {{ $row['end_time'] }} · not one of the school's periods</p>
                                            @endif

                                            @foreach ($row['parts'] as $p => $part)
                                                @php
                                                    $availableDays = $this->availableDaysForPart($i, $p);
                                                    $selectedDays  = collect($part['days'] ?? [])->map(fn ($d) => (int) $d)->sort()->values();
                                                    $conflict      = $this->getPartConflict($i, $p);
                                                    $partSections  = collect($part['sections'] ?? [])->map(fn ($id) => (int) $id);
                                                    $sectionLabel  = \App\Support\SectionNames::joined(collect([$thisSection])->merge(collect($otherSections)->whereIn('id', $partSections->all())->pluck('name')));
                                                    $daysLabel     = $selectedDays->isEmpty()
                                                        ? 'Select days'
                                                        : ($selectedDays->count() === count($daysOfWeek) ? 'All days' : $selectedDays->map(fn ($d) => $daysOfWeek[$d] ?? $d)->implode(', '));
                                                @endphp
                                                <div wire:key="row-{{ $i }}-part-{{ $p }}">
                                                    <div class="flex items-start gap-2">
                                                        {{-- 1. The period, by its serial alone --}}
                                                        <span class="w-12 pt-1.5 text-sm text-gray-800 tabular-nums flex-shrink-0">{{ $p === 0 ? ($row['period'] ?: '–') : '' }}</span>

                                                        {{-- 2. Teacher --}}
                                                        <select wire:model.live="scheduleRows.{{ $i }}.parts.{{ $p }}.teacher_id" title="Teacher"
                                                            class="flex-1 min-w-0 text-xs bg-white border rounded-md px-2 py-1.5 focus:ring-1 focus:ring-gray-400 focus:border-gray-400 {{ $conflict ? 'border-red-300 text-red-700' : 'border-gray-200' }}">
                                                            <option value="">Select teacher</option>
                                                            @foreach ($allTeachers as $t)
                                                                <option value="{{ $t->id }}">{{ $t->user?->name ?? '—' }}</option>
                                                            @endforeach
                                                        </select>

                                                        {{-- 3. Subject --}}
                                                        <select wire:model.live="scheduleRows.{{ $i }}.parts.{{ $p }}.subject_id" title="Subject"
                                                            class="flex-1 min-w-0 {{ $box }}">
                                                            <option value="">Select subject</option>
                                                            @foreach ($sectionSubjects as $s)
                                                                <option value="{{ $s['id'] }}">{{ $s['name'] }}</option>
                                                            @endforeach
                                                        </select>

                                                        {{-- 4. Sections — only when the class has more than one. This
                                                             section is always in; each other one ticked gets the same
                                                             teacher, subject and time. --}}
                                                        @if ($hasSections)
                                                            <div class="w-36 flex-shrink-0" x-data="{{ $menuJs }}" @click.outside="open = false"
                                                                @scroll.window.capture="open && place()" @resize.window="open && place()">
                                                                <button type="button" x-ref="btn" @click="toggle()" title="Sections"
                                                                    class="w-full flex items-center justify-between gap-1 text-left hover:bg-gray-50 {{ $box }}">
                                                                    <span class="truncate text-gray-800">{{ $sectionLabel }}</span>
                                                                    <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
                                                                </button>
                                                                <div x-ref="menu" x-show="open" x-cloak :style="pos"
                                                                    class="fixed z-20 w-52 bg-white border border-gray-200 rounded-md shadow-lg py-1">
                                                                    <label class="flex items-center gap-2 px-3 py-1.5 text-xs text-gray-400">
                                                                        <input type="checkbox" checked disabled class="rounded border-gray-300 text-gray-400 w-3.5 h-3.5">
                                                                        {{ $thisSection }}
                                                                    </label>
                                                                    @foreach ($otherSections as $sec)
                                                                        <label class="flex items-center gap-2 px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50 cursor-pointer">
                                                                            <input type="checkbox" value="{{ $sec['id'] }}"
                                                                                wire:model.live="scheduleRows.{{ $i }}.parts.{{ $p }}.sections"
                                                                                class="rounded border-gray-300 text-gray-800 focus:ring-gray-400 w-3.5 h-3.5">
                                                                            {{ $sec['name'] }}
                                                                        </label>
                                                                    @endforeach
                                                                    <p class="px-3 py-1 text-[10px] text-gray-400 border-t border-gray-100 mt-1">Same teacher, subject and time in each one ticked</p>
                                                                </div>
                                                            </div>
                                                        @endif

                                                        {{-- 5. Days: the whole week unless some are unticked; a line under
                                                             this one then takes the days left. --}}
                                                        <div class="w-40 flex-shrink-0" x-data="{{ $menuJs }}" @click.outside="open = false"
                                                            @scroll.window.capture="open && place()" @resize.window="open && place()">
                                                            <button type="button" x-ref="btn" @click="toggle()" title="Days"
                                                                class="w-full flex items-center justify-between gap-1 text-left hover:bg-gray-50 {{ $box }}">
                                                                <span class="truncate {{ $selectedDays->isEmpty() ? 'text-gray-400' : 'text-gray-800' }}">{{ $daysLabel }}</span>
                                                                <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
                                                            </button>
                                                            <div x-ref="menu" x-show="open" x-cloak :style="pos"
                                                                class="fixed z-20 w-44 bg-white border border-gray-200 rounded-md shadow-lg py-1">
                                                                @foreach ($daysOfWeek as $dayNum => $dayName)
                                                                    @if (in_array($dayNum, $availableDays, true))
                                                                        <label class="flex items-center gap-2 px-3 py-1.5 text-xs text-gray-700 hover:bg-gray-50 cursor-pointer">
                                                                            <input type="checkbox" value="{{ $dayNum }}"
                                                                                wire:model.live="scheduleRows.{{ $i }}.parts.{{ $p }}.days"
                                                                                class="rounded border-gray-300 text-gray-800 focus:ring-gray-400 w-3.5 h-3.5">
                                                                            {{ $daysOfWeekFull[$dayNum] ?? $dayName }}
                                                                        </label>
                                                                    @endif
                                                                @endforeach
                                                                @php $hiddenCount = count($daysOfWeek) - count($availableDays); @endphp
                                                                @if ($hiddenCount > 0)
                                                                    <p class="px-3 py-1 text-[10px] text-gray-400 border-t border-gray-100 mt-1">
                                                                        {{ $hiddenCount }} day{{ $hiddenCount === 1 ? '' : 's' }} {{ $p ? 'with the teacher above' : 'taken at this time' }}
                                                                    </p>
                                                                @endif
                                                            </div>
                                                        </div>

                                                        {{-- A time that is not a period can be taken off the timetable --}}
                                                        <span class="w-7 flex-shrink-0">
                                                            @if (!$row['period'] && $p === 0)
                                                                <button type="button" wire:click="removeRow({{ $i }})" title="Remove from the timetable"
                                                                    class="p-1.5 text-gray-300 hover:text-red-600 hover:bg-red-50 rounded-md">
                                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                                                                </button>
                                                            @endif
                                                        </span>
                                                    </div>
                                                    @if ($conflict)
                                                        <p class="mt-1 pl-14 text-[11px] text-red-600">{{ $conflict }}</p>
                                                    @endif
                                                </div>
                                            @endforeach

                                            @if ($shareConflict)
                                                <p class="pl-14 text-[11px] text-red-600">{{ $shareConflict }}</p>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    @endif
                </div>

                {{-- Footer --}}
                <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-end gap-2 flex-shrink-0">
                    <button type="button" wire:click="closePanel" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">Cancel</button>
                    <button type="button" wire:click="onSaveTimetable" wire:loading.attr="disabled" wire:target="onSaveTimetable"
                        class="px-5 py-2 bg-gray-900 hover:bg-gray-800 text-white text-sm font-medium rounded-md flex items-center gap-1.5 disabled:opacity-60">
                        <span wire:loading.remove wire:target="onSaveTimetable">{{ $isEdit ? 'Update Timetable' : 'Create Timetable' }}</span>
                        <span wire:loading wire:target="onSaveTimetable">Saving...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- ══════════════════════════════════════════════════
         PERIODS SLIDE-IN PANEL — the school's day, laid out as Mark Attendance
         is. How many periods there are; a row for each with its start and its
         end, typed as 24-hour (the colon puts itself in); and the lunch break,
         from when to when.
    ══════════════════════════════════════════════════ --}}
    @if ($showPeriodPanel)
        @php
            $periodErrors = $this->periodErrors();
            $timeBox = 'w-[3.75rem] text-center tabular-nums text-sm bg-white border rounded-md px-2 py-1.5 focus:ring-1 focus:ring-gray-400 focus:border-gray-400';
            $timeMask = "let d = \$el.value.replace(/\\D/g, '').slice(0, 4); \$el.value = d.length > 2 ? d.slice(0, 2) + ':' + d.slice(2) : d";
        @endphp
        <div class="fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden">
            <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closePeriodPanel"></div>
            <div class="absolute top-0 right-0 bottom-0 w-full max-w-xl bg-white shadow-2xl flex flex-col">

                {{-- Header --}}
                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold text-gray-900">{{ empty($periods) ? 'Add Periods' : 'Edit Periods' }}</h2>
                        <p class="text-xs text-gray-500 mt-0.5">The school's day: its periods and the lunch break</p>
                    </div>
                    <button wire:click="closePeriodPanel" type="button"
                        class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100 flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                {{-- Toolbar: how many periods --}}
                <div class="px-6 py-3 border-b border-gray-100 flex flex-wrap items-center gap-3 flex-shrink-0">
                    <label for="tt-period-count" class="text-sm text-gray-700">Number of periods</label>
                    <input id="tt-period-count" type="text" inputmode="numeric" maxlength="2" placeholder="8"
                        wire:model.live.debounce.400ms="periodCount"
                        x-data x-on:input="$el.value = $el.value.replace(/\D/g, '').slice(0, 2)"
                        class="w-16 text-center tabular-nums text-sm border border-gray-300 rounded-md px-3 py-1.5 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                    <span class="ml-auto text-xs text-gray-400">Up to {{ \App\Livewire\Admin\TimeTable::MAX_PERIODS }}</span>
                </div>

                {{-- One quiet line explaining the times --}}
                <p class="px-6 py-2 text-xs text-gray-500 border-b border-gray-100 flex-shrink-0">
                    Type the times as 24-hour, e.g. 09:00 and 13:30. A period starts where the one before it ends unless you type another time.
                </p>

                {{-- Rows --}}
                <div class="flex-1 overflow-y-auto">
                    @if (empty($periodRows))
                        <p class="py-16 text-center text-sm text-gray-400">Enter how many periods there are.</p>
                    @else
                        <div class="flex items-center gap-3 px-6 py-2 border-b border-gray-100 text-[11px] text-gray-400 uppercase tracking-wider">
                            <span class="w-5 flex-shrink-0">#</span>
                            <span class="flex-1 min-w-0">Period</span>
                            <span class="w-[8.5rem] flex-shrink-0">Start – End</span>
                            <span class="w-14 flex-shrink-0 text-right">Duration</span>
                        </div>
                        <div class="divide-y divide-gray-100">
                            @foreach ($periodRows as $k => $pr)
                                @php $span = $this->span($pr['start'] ?? '', $pr['end'] ?? ''); @endphp
                                <div wire:key="period-row-{{ $k }}" class="px-6 py-2.5">
                                    <div class="flex items-center gap-3">
                                        <span class="w-5 text-[11px] text-gray-300 tabular-nums flex-shrink-0">{{ $k + 1 }}</span>
                                        <span class="flex-1 min-w-0 text-sm text-gray-800">Period {{ $k + 1 }}</span>
                                        <div class="w-[8.5rem] flex items-center gap-1 flex-shrink-0">
                                            @foreach (['start' => 'Start time', 'end' => 'End time'] as $timeKey => $timeLabel)
                                                <input type="text" inputmode="numeric" maxlength="5" placeholder="{{ $timeKey === 'start' ? '09:00' : '09:45' }}" title="{{ $timeLabel }} (24-hour)"
                                                    wire:model.blur="periodRows.{{ $k }}.{{ $timeKey }}" wire:key="period-row-{{ $k }}-{{ $timeKey }}"
                                                    x-data x-on:input="{{ $timeMask }}"
                                                    class="{{ $timeBox }} {{ isset($periodErrors[$k]) ? 'border-red-300' : 'border-gray-200' }}">
                                                @if ($loop->first)<span class="text-gray-300">–</span>@endif
                                            @endforeach
                                        </div>
                                        <span class="w-14 text-xs text-gray-400 tabular-nums text-right flex-shrink-0">{{ $span ?: '—' }}</span>
                                    </div>
                                    @isset($periodErrors[$k])
                                        <p class="mt-1 pl-8 text-[11px] text-red-600">{{ $periodErrors[$k] }}</p>
                                    @endisset
                                </div>
                            @endforeach

                            {{-- The lunch break, from when to when --}}
                            @php $lunchSpan = $this->span($lunchStart, $lunchEnd); @endphp
                            <div wire:key="period-row-lunch" class="px-6 py-2.5 bg-gray-50/60">
                                <div class="flex items-center gap-3">
                                    <span class="w-5 flex-shrink-0"></span>
                                    <span class="flex-1 min-w-0 text-sm text-gray-800">Lunch break</span>
                                    <div class="w-[8.5rem] flex items-center gap-1 flex-shrink-0">
                                        <input type="text" inputmode="numeric" maxlength="5" placeholder="12:00" title="Lunch break starts (24-hour)"
                                            wire:model.blur="lunchStart" wire:key="period-lunch-start"
                                            x-data x-on:input="{{ $timeMask }}"
                                            class="{{ $timeBox }} {{ isset($periodErrors['lunch']) ? 'border-red-300' : 'border-gray-200' }}">
                                        <span class="text-gray-300">–</span>
                                        <input type="text" inputmode="numeric" maxlength="5" placeholder="12:30" title="Lunch break ends (24-hour)"
                                            wire:model.blur="lunchEnd" wire:key="period-lunch-end"
                                            x-data x-on:input="{{ $timeMask }}"
                                            class="{{ $timeBox }} {{ isset($periodErrors['lunch']) ? 'border-red-300' : 'border-gray-200' }}">
                                    </div>
                                    <span class="w-14 text-xs text-gray-400 tabular-nums text-right flex-shrink-0">{{ $lunchSpan ?: '—' }}</span>
                                </div>
                                @isset($periodErrors['lunch'])
                                    <p class="mt-1 pl-8 text-[11px] text-red-600">{{ $periodErrors['lunch'] }}</p>
                                @endisset
                            </div>
                        </div>
                    @endif
                </div>

                {{-- Footer --}}
                <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-end gap-2 flex-shrink-0">
                    <button type="button" wire:click="closePeriodPanel" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">Cancel</button>
                    <button type="button" wire:click="savePeriods" wire:loading.attr="disabled" wire:target="savePeriods"
                        class="px-5 py-2 bg-gray-900 hover:bg-gray-800 text-white text-sm font-medium rounded-md flex items-center gap-1.5 disabled:opacity-60">
                        <span wire:loading.remove wire:target="savePeriods">Save Periods</span>
                        <span wire:loading wire:target="savePeriods">Saving...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- ══════════════════════════════════════════════════
         CREATE TIMETABLE — pick the class and the section; the week then opens
         on them, its cells ready to fill (no slide-in panel).
    ══════════════════════════════════════════════════ --}}
    @if ($showPick)
        <div class="fixed inset-0 z-[9999] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="New timetable"
            x-data x-on:keydown.escape.window="$wire.closePick()" data-tt-pick>
            <div class="absolute inset-0 bg-black/30 backdrop-blur-[1.5px]" wire:click="closePick"></div>
            <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-sm p-6">
                <h3 class="text-base font-semibold text-gray-900">New Timetable</h3>
                <p class="text-xs text-gray-500 mt-0.5">Pick the class, the section and the type — it opens to fill in.</p>
                <div class="mt-5 space-y-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Class</label>
                        <select wire:model.live="pickClass" class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm">
                            <option value="">Select Class</option>
                            @foreach ($standards as $std)
                                <option value="{{ $std->id }}">{{ $std->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div data-sole-section-wrap>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Section</label>
                        <select data-sole-section wire:model.live="pickSection" @disabled(!$pickClass) class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm">
                            <option value="">Select Section</option>
                            @foreach ($pickSections as $sec)
                                <option value="{{ $sec['id'] }}">{{ $sec['name'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    {{-- Weekly or Simple (user's ask of 2026-12-17). --}}
                    <fieldset class="tt-typeset" data-tt-type>
                        <legend>Timetable type</legend>
                        <div class="tt-types">
                            <label class="tt-type">
                                <input type="radio" name="tt-pick-layout" value="weekly" wire:model.live="pickLayout" @checked($pickLayout !== 'simple')>
                                <svg class="tt-type-ic" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>
                                <span class="tt-type-t">Weekly</span>
                                <span class="tt-type-h">Monday to Saturday, each day its own</span>
                            </label>
                            <label class="tt-type">
                                <input type="radio" name="tt-pick-layout" value="simple" wire:model.live="pickLayout" @checked($pickLayout === 'simple')>
                                <svg class="tt-type-ic" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" /></svg>
                                <span class="tt-type-t">Simple</span>
                                <span class="tt-type-h">Periods only — the same every day</span>
                            </label>
                        </div>
                        @if ($pickNote)
                            <p class="tt-type-note">{{ $pickNote }}</p>
                        @endif
                    </fieldset>
                </div>
                <div class="flex items-center justify-end gap-2 mt-6">
                    <button type="button" wire:click="closePick" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">Cancel</button>
                    <button type="button" wire:click="openPicked" @disabled(!$pickClass || !$pickSection)
                        class="px-5 py-2 text-sm font-semibold text-white bg-blue-600 hover:bg-blue-700 rounded-md disabled:opacity-50">Open</button>
                </div>
            </div>
        </div>
    @endif

    {{-- ══════════════════════════════════════════════════
         DELETE CONFIRM OVERLAY
    ══════════════════════════════════════════════════ --}}
    @if ($showDeleteConfirm)
        <div class="lms-cover fixed inset-x-0 bottom-0 top-16 z-[9999] flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/40 backdrop-blur-[1.5px]" wire:click="cancelDelete"></div>
            <div class="relative bg-white rounded-xl shadow-2xl w-full max-w-sm p-6">
                <div class="flex items-start gap-4">
                    <div class="w-10 h-10 bg-red-50 rounded-full flex items-center justify-center flex-shrink-0">
                        <svg class="w-5 h-5 text-red-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                        </svg>
                    </div>
                    <div class="flex-1">
                        <h3 class="text-base font-semibold text-gray-900 mb-1">Delete entire section timetable?</h3>
                        <p class="text-sm text-gray-500">All scheduled entries for this class &amp; section will be removed.</p>
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2 mt-5">
                    <button wire:click="cancelDelete" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">Cancel</button>
                    <button wire:click="confirmDelete" wire:loading.attr="disabled"
                        class="px-4 py-2 text-sm font-medium text-white bg-red-600 hover:bg-red-700 rounded-md disabled:opacity-60 flex items-center gap-1.5">
                        <span wire:loading.remove wire:target="confirmDelete">Delete</span>
                        <span wire:loading wire:target="confirmDelete">Deleting...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>
