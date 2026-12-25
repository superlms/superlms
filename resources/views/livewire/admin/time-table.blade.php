{{-- With a week on screen, on md+ the page is the window's height and the
     week's rows share what is left under the header (user's ask of
     2026-11-27: no blank space under the timetable), never under 42px. --}}
<div class="tt-page min-h-screen bg-gray-50 {{ $week ? 'tt-fill' : '' }}">
    <style>
        [x-cloak]{display:none !important;}

        /* The timetable on screen (redesigned 2026-12-25, user's ask): clean white cards that
           always fit the window. Everything a card says stays together in it — the text grows
           with the card, so on a big monitor the subject and the teacher are never at two ends
           of the screen. Simple = a card a period; Weekly and Teacher View = one sheet.
           On md+ the page is the window's height and, flex all the way down, the cards (or the
           sheet's rows) share what is left under the header. All in this style (no utility
           classes), so it never waits on the site's stylesheet. */
        .tt-weekcard { --tl: #0f766e; --ln: #e8eeec; --mu: #697a74; --in: #0c2620; --sf: #eef7f5; color: var(--in); display: flex; flex-direction: column; min-width: 0; }
        .tt-weekcard svg { fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
        @media (min-width: 768px) {
            .tt-page.tt-fill { height: 100vh; height: 100dvh; min-height: 30rem; display: flex; flex-direction: column; }
            .tt-fill > .tt-head { flex: none; }
            .tt-fill > .tt-body { flex: 1 1 0; min-height: 0; display: flex; flex-direction: column; }
            .tt-fill > .tt-body > .tt-weekcard { flex: 1 1 0; min-height: 0; }
            .tt-fill :is(.tt-show, .tt-ed) { flex: 1 1 0; min-height: 0; display: flex; flex-direction: column; }
            .tt-fill .tt-work { flex: 1 1 0; min-height: 0; }
            .tt-fill :is(.tt-box, .tt-cardbox) { flex: 1 1 0; min-height: 0; }
            .tt-fill .tt-box { display: flex; flex-direction: column; overflow-y: auto; }
            .tt-fill .tt-box > .tt-grid { flex: 1 0 auto; }
            .tt-fill .tt-cardbox { display: grid; overflow-y: auto; }
        }

        /* Title and actions */
        .tt-bar { flex: none; display: flex; flex-wrap: wrap; align-items: center; gap: 8px 14px; margin-bottom: 12px; }
        .tt-title { margin-right: auto; min-width: 0; display: flex; align-items: center; gap: 11px; }
        .tt-title h3, .tt-bar .tt-title h3 { font-size: 18px; font-weight: 700; line-height: 24px; letter-spacing: -.01em; }
        .tt-title p { font-size: 13px; line-height: 18px; color: var(--mu); }
        .tt-ed .tt-title { display: block; }
        .tt-do { display: flex; align-items: center; gap: 6px; }
        .tt-ic { width: 36px; height: 36px; border-radius: 50%; display: grid; place-items: center; color: #52655e; transition: background-color .15s, color .15s; }
        .tt-ic svg { width: 18px; height: 18px; }
        .tt-ic:hover { background: #e6f1ee; color: var(--tl); }
        .tt-ic.is-del:hover { background: #fdecec; color: #dc2626; }
        .tt-btn { border: 1px solid #d9e2df; background: #fff; border-radius: 999px; padding: 7px 17px; font-size: 13.5px; font-weight: 500; line-height: 20px; white-space: nowrap; transition: background-color .15s, opacity .15s; }
        .tt-btn:hover { background: #f4f8f7; }
        .tt-btn.is-main { background: var(--tl); border-color: var(--tl); color: #fff; font-weight: 600; }
        .tt-btn.is-main:hover { background: #0b5f59; }
        .tt-btn.is-main:disabled { opacity: .4; cursor: not-allowed; }
        .tt-btn.is-soft { background: var(--sf); border-color: transparent; color: var(--tl); }
        .tt-weekcard button:focus-visible, .tt-weekcard a:focus-visible { outline: 2px solid var(--tl); outline-offset: 2px; }

        /* Simple: a card a period. --n cards a row (a morning of four is one row), the rows sharing the height. */
        .tt-cardbox { container-type: inline-size; min-width: 0; }
        .tt-fill .tt-cardbox { container-type: size; }
        .tt-cards { display: grid; gap: 12px; grid-template-columns: repeat(2, minmax(0, 1fr)); padding: 2px; }
        .tt-card { container-type: size; min-height: 148px; min-width: 0; display: block; text-align: left; background: #fff; border: 1px solid var(--ln); border-radius: 20px; transition: border-color .18s, box-shadow .18s; }
        .tt-card-in { height: 100%; display: flex; flex-direction: column; justify-content: center; padding: 10px clamp(13px, 8cqmin, 40px); }
        .tt-card-top { display: flex; align-items: center; gap: clamp(9px, 5cqmin, 18px); min-width: 0; }
        .tt-tile { width: 32px; height: 32px; flex: none; border-radius: 30%; display: grid; place-items: center; color: var(--c, #7c8794); background: #f1f5f4; background: color-mix(in srgb, var(--c, #7c8794) 13%, #fff); transition: background-color .2s, color .2s; }
        .tt-tile svg { width: 58%; height: 58%; }
        .tt-tile.is-none { background: var(--sf); color: var(--tl); }
        .tt-card .tt-tile { width: clamp(36px, 23cqmin, 88px); height: clamp(36px, 23cqmin, 88px); }
        .tt-when { min-width: 0; font-size: clamp(12.5px, 6.6cqmin, 21px); line-height: 1.35; color: var(--mu); font-variant-numeric: tabular-nums; }
        .tt-when b, .tt-when span { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .tt-when b { font-weight: 500; color: #2b433b; }
        .tt-name { display: block; margin-top: clamp(7px, 7.5cqmin, 34px); font-size: clamp(16px, 10.5cqmin, 38px); font-weight: 600; line-height: 1.5; letter-spacing: -.015em; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .tt-by { display: flex; align-items: center; gap: 8px; margin-top: clamp(4px, 3cqmin, 14px); min-height: 1.4em; font-size: clamp(13px, 7cqmin, 23px); line-height: 1.4; color: var(--mu); min-width: 0; }
        .tt-by > span:last-child { min-width: 0; }
        .tt-by > span:last-child, .tt-by p { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .tt-card .tt-avi { width: clamp(24px, 13cqmin, 46px); height: clamp(24px, 13cqmin, 46px); font-size: clamp(9.5px, 4.6cqmin, 16px); }
        .tt-days { font-size: 12px; line-height: 16px; color: #95a39e; }
        .tt-break { grid-column: 1 / -1; display: flex; align-items: center; gap: 14px; color: var(--mu); font-size: 13px; line-height: 18px; }
        .tt-break::before, .tt-break::after { content: ''; flex: 1; border-top: 1px dashed #d3deda; }
        @container (min-width: 600px) {
            .tt-cards { grid-template-columns: repeat(var(--n), minmax(0, 1fr)); grid-template-rows: var(--rows); min-height: 100%; }
            .tt-card { min-height: 0; }
        }
        button.tt-card:hover { border-color: #b4d6ce; }
        .tt-card.is-new { background: #fbfdfc; border-style: dashed; border-color: #cddad6; }
        .tt-card.is-new .tt-name { color: var(--tl); font-weight: 500; }
        .tt-card.is-on, button.tt-card.is-on:hover { border-color: var(--tl); border-style: solid; box-shadow: 0 0 0 1px var(--tl), 0 12px 24px -18px rgba(15,118,110,.7); }
        .tt-card.is-half .tt-by, .tt-cell.is-half .tt-who { color: #b45309; }

        /* The sheet: Period | Monday … Saturday, a row a period */
        .tt-sheet { background: #fff; border: 1px solid var(--ln); border-radius: 20px; overflow-x: auto; container-type: inline-size; min-width: 0; }
        .tt-grid { display: grid; grid-template-columns: var(--tt-cols); grid-template-rows: var(--tt-rows, none); }
        .tt-row { display: contents; }
        .tt-h { padding: 10px 12px; font-size: clamp(12.5px, .8cqi, 17px); line-height: 1.4; font-weight: 600; color: var(--mu); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .tt-h.is-today { color: var(--tl); background: var(--sf); }
        .tt-row > :first-child { padding-left: 18px; }
        .tt-time { display: flex; flex-direction: column; justify-content: center; min-height: 44px; padding: 3px 8px; border-top: 1px solid var(--ln); min-width: 0; }
        .tt-no { font-size: clamp(12.5px, .82cqi, 17px); font-weight: 600; line-height: 1.35; }
        .tt-tm { font-size: clamp(11.5px, .72cqi, 15px); line-height: 1.35; color: var(--mu); font-variant-numeric: tabular-nums; white-space: nowrap; }
        .tt-slot { display: flex; flex-direction: column; justify-content: center; gap: 3px; min-height: 44px; padding: 3px 12px; min-width: 0; border-top: 1px solid var(--ln); }
        .tt-slot.is-today { background: var(--sf); }
        .tt-c { min-width: 0; display: flex; align-items: center; gap: 10px; }
        .tt-txt { min-width: 0; }
        .tt-avi { width: 30px; height: 30px; flex: none; border-radius: 50%; object-fit: cover; background: #eaf3f1; }
        .tt-avi.is-ini { display: grid; place-items: center; font-size: 10.5px; font-weight: 600; color: var(--tl); }
        /* In the week a photo needs a wide screen; before that the two lines are enough. */
        .tt-slot .tt-avi { display: none; }
        @container (min-width: 1300px) { .tt-slot .tt-avi { display: grid; width: clamp(28px, 1.9cqi, 42px); height: clamp(28px, 1.9cqi, 42px); } .tt-slot img.tt-avi { display: block; } }
        .tt-sub, .tt-who, .tt-clash { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .tt-sub { font-size: clamp(13px, .92cqi, 20px); font-weight: 600; line-height: 1.45; }
        .tt-who { font-size: clamp(12px, .8cqi, 17px); line-height: 1.35; color: var(--mu); }
        .tt-clash { font-size: 11.5px; font-weight: 500; line-height: 1.35; color: #dc2626; }
        .tt-free { color: #a3b1ac; }
        .tt-slot .tt-free { font-size: 13px; }
        .tt-dot { display: inline-block; width: 8px; height: 8px; margin-right: 7px; border-radius: 3px; background: var(--c, #7c8794); }
        .tt-lunch-bar { grid-column: 1 / -1; padding: 4px; text-align: center; font-size: 12.5px; line-height: 18px; color: var(--mu); background: #f7faf9; border-top: 1px solid var(--ln); }

        /* Weekly, being filled in: each cell a button, soft and round, with no box until it is picked. */
        .tt-grid.is-edit .tt-slot { padding: 3px; }
        .tt-cell { flex: 1; min-width: 0; display: flex; flex-direction: column; justify-content: center; text-align: left; padding: 0 9px; border-radius: 11px; transition: background-color .15s, box-shadow .15s; }
        .tt-cell > span { display: block; max-width: 100%; }
        .tt-cell:hover { background: #f1f6f5; }
        .tt-cell.is-new { align-items: center; color: #a9bab5; }
        .tt-cell.is-new .tt-sub { font-size: 18px; font-weight: 400; line-height: 1; }
        .tt-cell.is-new .tt-who { display: none; }
        .tt-cell.is-new:hover { color: var(--tl); }
        .tt-cell.is-changed { background: #f3faf8; }
        .tt-cell.is-on, .tt-cell.is-on:hover { background: #fff; box-shadow: 0 0 0 2px var(--tl); color: var(--in); }

        /* The panel beside it */
        .tt-work { display: flex; gap: 16px; min-width: 0; }
        .tt-work > :is(.tt-cardbox, .tt-sheet) { flex: 1 1 0; }
        .tt-side { flex: none; width: clamp(310px, 25vw, 430px); display: flex; flex-direction: column; min-height: 0; background: #fff; border: 1px solid var(--ln); border-radius: 20px; padding: 16px; }
        .tt-side-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 10px; }
        .tt-side-head h4 { font-size: 16px; font-weight: 600; line-height: 22px; }
        .tt-side-head p { font-size: 13px; line-height: 18px; color: var(--mu); font-variant-numeric: tabular-nums; }
        .tt-x { display: none; width: 34px; height: 34px; border-radius: 50%; place-items: center; color: var(--mu); background: #f3f7f6; }
        .tt-x svg { width: 16px; height: 16px; }
        .tt-parts { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; margin: 12px 0 10px; }
        .tt-part { min-width: 0; text-align: left; border-radius: 13px; background: #f4f8f7; padding: 7px 12px 8px; transition: background-color .15s, box-shadow .15s; }
        .tt-part small { display: block; font-size: 12px; line-height: 16px; color: var(--mu); }
        .tt-part span { display: block; font-size: 14px; font-weight: 600; line-height: 21px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .tt-part span.is-none { font-weight: 400; color: #8c9b96; }
        .tt-part.is-on { background: #fff; box-shadow: 0 0 0 2px var(--tl); }
        .tt-find { display: flex; align-items: center; gap: 9px; padding: 0 13px; border-radius: 13px; background: #f4f8f7; color: var(--mu); }
        .tt-find svg { width: 17px; height: 17px; flex: none; }
        #main-scroll .tt-find input { flex: 1; min-width: 0; height: 40px; padding: 0; border: 0 !important; border-radius: 0 !important; background: transparent !important; box-shadow: none !important; outline: 0; font-size: 14.5px; color: var(--in); }
        .tt-list { flex: 1 1 0; min-height: 150px; overflow-y: auto; margin: 8px -6px 0; padding: 0 6px; scrollbar-width: thin; scrollbar-color: #d5dfdc transparent; }
        .tt-group { padding: 9px 8px 4px; font-size: 12.5px; line-height: 17px; color: var(--mu); }
        .tt-opt { width: 100%; display: flex; align-items: center; gap: 11px; padding: 6px 8px; border-radius: 12px; text-align: left; font-size: 14px; line-height: 20px; }
        .tt-opt.is-at, .tt-opt:not(:disabled):hover { background: #f1f6f5; }
        .tt-opt.is-on { color: var(--tl); font-weight: 600; }
        .tt-opt:disabled { cursor: not-allowed; color: #8c9b96; }
        .tt-opt:disabled .tt-avi { opacity: .55; }
        .tt-opt-name { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .tt-opt small { flex: none; max-width: 48%; font-size: 12px; font-weight: 400; color: var(--mu); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .tt-opt small.is-busy { color: #b45309; }
        .tt-tick { width: 17px; height: 17px; flex: none; }
        .tt-side-foot { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 8px; padding-top: 10px; }
        .tt-side-foot p { flex: 1 1 100%; font-size: 12.5px; line-height: 17px; color: var(--mu); }
        .tt-shade { display: none; }
        @media (max-width: 1023px) {
            .tt-work { display: flex; flex-direction: column; }
            .tt-x { display: grid; }
            .tt-shade { display: block; position: fixed; inset: 0; z-index: 60; background: rgba(12,38,32,.32); }
            .tt-side { position: fixed; left: 0; right: 0; bottom: 0; z-index: 61; width: auto; max-width: 560px; margin: 0 auto; height: min(78dvh, 620px); border-radius: 24px 24px 0 0; border: 0;
                padding-bottom: calc(14px + env(safe-area-inset-bottom)); transform: translateY(105%); visibility: hidden; transition: transform .26s cubic-bezier(.2,.8,.2,1), visibility 0s .26s; }
            .tt-side.is-open { transform: none; visibility: visible; transition: transform .26s cubic-bezier(.2,.8,.2,1); }
            #main-scroll .tt-find input { font-size: 16px; }
        }
        /* A tablet has the sidebar beside it: the sheet keeps to the right of it. */
        @media (min-width: 768px) and (max-width: 1023px) { .tt-side { left: auto; right: 16px; margin: 0; width: min(480px, 60vw); } }
        @media (max-width: 767px) { .tt-work > :is(.tt-cardbox, .tt-sheet) { flex: none; } .tt-lunch-bar { text-align: left; padding-left: 18px; } }
        @media (prefers-reduced-motion: reduce) { .tt-weekcard *, .tt-new * { transition: none !important; } }

        /* Create Timetable's box: the class, the section and the type, each a tap. */
        .tt-new { --tl: #0f766e; background: #fff; border-radius: 26px; box-shadow: 0 30px 70px -24px rgba(12,38,32,.45); width: 100%; max-width: 500px; max-height: 100%; overflow-y: auto; padding: 24px; color: #0c2620; }
        .tt-new h3 { font-size: 19px; font-weight: 700; line-height: 26px; letter-spacing: -.01em; }
        .tt-new fieldset { margin: 16px 0 0; padding: 0; border: 0; min-width: 0; }
        .tt-new legend { padding: 0; margin-bottom: 8px; font-size: 13px; font-weight: 500; line-height: 18px; color: #697a74; }
        .tt-chips { display: grid; grid-template-columns: repeat(auto-fill, minmax(98px, 1fr)); gap: 6px; max-height: 232px; overflow-y: auto; padding: 2px; margin: -2px; }
        .tt-chips label { position: relative; cursor: pointer; min-width: 0; }
        .tt-new input[type="radio"] { position: absolute; width: 1px; height: 1px; opacity: 0; pointer-events: none; }
        .tt-chips span { display: block; padding: 9px 8px; border-radius: 12px; background: #f4f8f7; text-align: center; font-size: 13.5px; font-weight: 500; line-height: 20px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; transition: background-color .15s, color .15s; }
        .tt-chips label:hover span { background: #e6f1ee; }
        .tt-chips input:checked + span { background: var(--tl); color: #fff; }
        .tt-new input:focus-visible + :is(span, svg) { outline: 2px solid var(--tl); outline-offset: 2px; }
        .tt-types { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .tt-type { position: relative; display: grid; grid-template-columns: auto minmax(0, 1fr); column-gap: 8px; row-gap: 2px; align-items: center; padding: 13px 15px; border: 1px solid #dfe7e4; border-radius: 16px; cursor: pointer; transition: border-color .15s, background-color .15s; }
        .tt-type:hover { border-color: #b4d6ce; }
        .tt-type-ic { width: 17px; height: 17px; color: #697a74; }
        .tt-type-t { font-size: 14.5px; font-weight: 600; line-height: 20px; }
        .tt-type-h { grid-column: 1 / -1; font-size: 13px; line-height: 17px; color: #697a74; }
        .tt-type:has(> input:checked) { border-color: var(--tl); background: #eef7f5; box-shadow: inset 0 0 0 1px var(--tl); }
        .tt-type:has(> input:checked) .tt-type-ic { color: var(--tl); }
        .tt-type-note { margin-top: 9px; font-size: 12.5px; line-height: 17px; color: #b45309; }
        .tt-new-foot { display: flex; justify-content: flex-end; gap: 8px; margin-top: 22px; }
        .tt-new .tt-btn.is-main { padding-inline: 24px; }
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

                 Since 2026-12-25 (user's ask): clean cards that fit the window
                 — Simple a card a period, Weekly and Teacher View one sheet.
                 Edit keeps this screen: timetable-editor, the same cards (or
                 sheet) with one panel beside them to pick the subject and
                 search the teacher in; saved together with Save.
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
                // The subject's own icon and colour (SubjectIcons), drawn in the tile's colour.
                $icon      = \App\Support\SubjectIcons::class;
                $glyph     = fn (?string $name) => $name === null ? '<path d="M5 12h14"/>' : str_replace('#ffffff', 'currentColor', $icon::glyph($name));
                // Simple's cards: as many a row as the longer half of the day (four at the
                // most, so 4 + 4 is two rows); every row takes its share of the height.
                $halves = [0];
                foreach ($week['rows'] as $r) {
                    if ($r['type'] === 'lunch') $halves[] = 0; else $halves[count($halves) - 1]++;
                }
                $longest = max($halves);
                $ttCols  = $longest <= 4 ? max(3, $longest) : (in_array($longest, [5, 6, 9], true) ? 3 : 4);
                if ($isSimple) {
                    $ttRows = collect($halves)->map(fn ($n) => $n ? implode(' ', array_fill(0, (int) ceil($n / $ttCols), 'minmax(116px, 1fr)')) : '')->filter()->implode(' auto ');
                    if ($halves[0] === 0 && count($halves) > 1) $ttRows = 'auto ' . $ttRows;
                } else {
                    // The heading row, then each period sharing the height left; the lunch break as tall as its line.
                    $ttRows = 'auto ' . collect($week['rows'])->map(fn ($r) => $r['type'] === 'lunch' ? 'auto' : 'minmax(44px, 1fr)')->implode(' ');
                }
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
            <div class="tt-weekcard" data-tt-week
                wire:key="tt-week-{{ $byTeacher ? 't' . $filterTeacher : 'c' . $filterClass . '-' . $filterSection . '-' . ($week['layout'] ?? 'weekly') }}">
                @if ($isEditing)
                    @include('livewire.admin._partials.timetable-editor')
                @else
                <div class="tt-show" wire:key="tt-show">
                {{-- The class · section (or the teacher) and the actions, on one line --}}
                <div class="tt-bar">
                    <div class="tt-title">
                        @if ($byTeacher)
                            @if ($week['teacher_image'])
                                <img src="{{ $week['teacher_image'] }}" alt="" class="tt-avi" style="width: 38px; height: 38px">
                            @else
                                <span class="tt-avi is-ini" style="width: 38px; height: 38px; font-size: 13px">{{ $initials($week['teacher']) }}</span>
                            @endif
                        @endif
                        <div class="min-w-0">
                            <h3 class="truncate">{{ $byTeacher ? $week['teacher'] : $week['standard'] . ' · ' . $week['section'] }}</h3>
                            <p class="truncate">
                                @if ($isSimple)
                                    {{ $week['count'] }} period{{ $week['count'] === 1 ? '' : 's' }} · Simple — the same every day, Monday to Saturday
                                @elseif ($byTeacher)
                                    {{ $week['lessons'] }} period{{ $week['lessons'] === 1 ? '' : 's' }} a week · {{ $daysLabel }}
                                @else
                                    {{ $week['count'] }} period{{ $week['count'] === 1 ? '' : 's' }} · {{ $daysLabel }}
                                @endif
                            </p>
                        </div>
                    </div>
                    <div class="tt-do">
                        @unless ($byTeacher)
                            <button type="button" wire:click="startEditing" title="Edit" aria-label="Edit" class="tt-ic">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 20h4L19 9l-4-4L4 16zM13 7l4 4"/></svg>
                            </button>
                        @endunless
                        <a href="{{ $ttPdfUrl }}" target="_blank" title="Download" aria-label="Download" class="tt-ic">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11m-5-5l5 5 5-5M4 20h16"/></svg>
                        </a>
                        <a href="{{ $ttCardPrintUrl }}" target="_blank" title="Print" aria-label="Print" class="tt-ic">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 9V4h10v5M7 17H4V9h16v8h-3M7 14h10v6H7z"/></svg>
                        </a>
                        @unless ($byTeacher)
                            <button type="button" wire:click="onDeleteSection({{ $week['standard_id'] }}, {{ $week['section_id'] }})" title="Delete entire section timetable" aria-label="Delete entire section timetable" class="tt-ic is-del">
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5"/></svg>
                            </button>
                        @endunless
                    </div>
                </div>

                @if ($isSimple)
                {{-- Simple: a card a period — what it has every day. --}}
                <div class="tt-cardbox">
                    <div class="tt-cards" role="list" aria-label="Simple timetable" style="--n: {{ $ttCols }}; --rows: {{ $ttRows }}">
                        @foreach ($week['rows'] as $r)
                            @if ($r['type'] === 'lunch')
                                <div class="tt-break" wire:key="tt-lunch"><span>Lunch break, {{ $hm($r['start']) }} – {{ $hm($r['end']) }}</span></div>
                            @else
                                @php
                                    $slotKey = $r['start'] . '|' . $r['end'];
                                    $cur     = $r['one'] ?? null;
                                    $at      = ['with' => [], 'clash' => []];
                                    foreach ($cur['days'] ?? [] as $d) {
                                        foreach (['with', 'clash'] as $kind) {
                                            foreach ($elsewhere[$d][$slotKey][$cur['teacher_id']][$kind] ?? [] as $label) $at[$kind][$label] = $label;
                                        }
                                    }
                                    $only = !$cur || $cur['every'] ? '' : collect($cur['days'])->map(fn ($d) => $daysOfWeek[$d] ?? $d)->implode(', ') . ' only';
                                @endphp
                                <div class="tt-card" role="listitem" wire:key="tt-card-{{ $r['start'] }}-{{ $r['end'] }}">
                                    <div class="tt-card-in">
                                        <div class="tt-card-top">
                                            <span class="tt-tile" @if ($cur) style="--c: {{ $icon::color($cur['subject']) }}" @endif>
                                                <svg viewBox="0 0 24 24" aria-hidden="true">{!! $glyph($cur['subject'] ?? null) !!}</svg>
                                            </span>
                                            <div class="tt-when" title="{{ $clock($r['start']) }} – {{ $clock($r['end']) }}"><b>{{ $r['no'] ? 'Period ' . $r['no'] : 'Period –' }}</b> <span>{{ $hm($r['start']) }} – {{ $hm($r['end']) }}</span></div>
                                        </div>
                                        @if ($cur)
                                            <p class="tt-name" title="{{ $cur['subject'] }}">{{ $cur['subject'] }}</p>
                                            <div class="tt-by">
                                                @if ($cur['image'])
                                                    <img class="tt-avi" src="{{ $cur['image'] }}" alt="" loading="lazy">
                                                @else
                                                    <span class="tt-avi is-ini" aria-hidden="true">{{ $initials($cur['teacher']) }}</span>
                                                @endif
                                                <span title="{{ $cur['teacher'] }}{{ $at['with'] ? ' — also takes Section ' . implode(', ', $at['with']) . ' of this class at this time' : '' }}">{{ $cur['teacher'] }}{{ $at['with'] ? ' · with ' . implode(', ', $at['with']) : '' }}</span>
                                            </div>
                                            @if ($at['clash'])
                                                <p class="tt-clash" title="{{ $cur['teacher'] }} is also in {{ implode(', ', $at['clash']) }} at this time">Also in {{ implode(', ', $at['clash']) }}</p>
                                            @endif
                                            @if ($only)
                                                <p class="tt-days" title="Not the same every day yet">{{ $only }}</p>
                                            @endif
                                        @else
                                            <p class="tt-name tt-free">Free</p>
                                            <div class="tt-by"></div>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        @endforeach
                    </div>
                </div>
                @else
                {{-- The sheet: Period | Monday … Saturday --}}
                <div class="tt-sheet tt-box">
                    <div class="tt-grid" role="table" aria-label="Weekly timetable"
                        style="--tt-cols: minmax(104px, .6fr) repeat({{ count($wkDays) }}, minmax(0, 1fr)); --tt-rows: {{ $ttRows }}; min-width: {{ 104 + count($wkDays) * 128 }}px">
                        <div class="tt-row" role="row">
                            <div class="tt-h" role="columnheader">Period</div>
                            @foreach ($wkDays as $d)
                                <div class="tt-h {{ $d === $today ? 'is-today' : '' }}" role="columnheader">{{ $daysOfWeekFull[$d] }}</div>
                            @endforeach
                        </div>
                        @foreach ($week['rows'] as $r)
                            @if ($r['type'] === 'lunch')
                                <div class="tt-lunch-bar" wire:key="tt-lunch">Lunch break, {{ $hm($r['start']) }} – {{ $hm($r['end']) }}</div>
                            @else
                                @php $slotKey = $r['start'] . '|' . $r['end']; @endphp
                                <div class="tt-row" role="row" wire:key="tt-row-{{ $r['start'] }}-{{ $r['end'] }}">
                                    <div class="tt-time" role="rowheader">
                                        <span class="tt-no">{{ $r['no'] ? 'Period ' . $r['no'] : 'Period –' }}</span>
                                        <span class="tt-tm" title="{{ $clock($r['start']) }} – {{ $clock($r['end']) }}">{{ $hm($r['start']) }} – {{ $hm($r['end']) }}</span>
                                    </div>
                                    @foreach ($wkDays as $d)
                                        <div class="tt-slot {{ $d === $today ? 'is-today' : '' }}" role="cell">
                                            @forelse ($r['cells'][$d] ?? [] as $c)
                                                @php
                                                    $at    = $byTeacher ? [] : ($elsewhere[$d][$slotKey][$c['teacher_id']] ?? []);
                                                    $clash = $byTeacher ? ($c['clash'] ? [$c['class']] : []) : array_values($at['clash'] ?? []);
                                                @endphp
                                                <div class="tt-c">
                                                    @unless ($byTeacher)
                                                        {{-- The teacher's photo (initials without one), on a wide screen. --}}
                                                        @if ($c['image'])
                                                            <img class="tt-avi" src="{{ $c['image'] }}" alt="" loading="lazy">
                                                        @else
                                                            <span class="tt-avi is-ini" aria-hidden="true">{{ $initials($c['teacher']) }}</span>
                                                        @endif
                                                    @endunless
                                                    <div class="tt-txt">
                                                        <p class="tt-sub" title="{{ $c['subject'] }}"><i class="tt-dot" style="--c: {{ $icon::color($c['subject']) }}"></i>{{ $c['subject'] }}</p>
                                                        @if ($byTeacher)
                                                            <p class="tt-who" title="{{ $c['class'] }}">{{ $c['class'] }}</p>
                                                        @else
                                                            <p class="tt-who" title="{{ $c['teacher'] }}{{ !empty($at['with']) ? ' — also takes Section ' . implode(', ', $at['with']) . ' of this class at this time' : '' }}">{{ $c['teacher'] }}{{ !empty($at['with']) ? ' · with ' . implode(', ', $at['with']) : '' }}</p>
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
            <div class="tt-new relative">
                <h3>New Timetable</h3>
                {{-- Each class a tap; a class with one section has it picked by itself (updatedPickClass). --}}
                <fieldset>
                    <legend>Class</legend>
                    <div class="tt-chips">
                        @foreach ($standards as $std)
                            <label wire:key="tt-pick-c-{{ $std->id }}" title="{{ $std->name }}"><input type="radio" name="tt-pick-class" value="{{ $std->id }}" wire:model.live="pickClass" @checked((string) $std->id === (string) $pickClass)><span>{{ $std->name }}</span></label>
                        @endforeach
                    </div>
                </fieldset>
                @if (count($pickSections) > 1)
                <fieldset wire:key="tt-pick-sections-{{ $pickClass }}">
                    <legend>Section</legend>
                    <div class="tt-chips">
                        @foreach ($pickSections as $sec)
                            <label wire:key="tt-pick-s-{{ $sec['id'] }}" title="{{ $sec['name'] }}"><input type="radio" name="tt-pick-section" value="{{ $sec['id'] }}" wire:model.live="pickSection" @checked((string) $sec['id'] === (string) $pickSection)><span>{{ $sec['name'] }}</span></label>
                        @endforeach
                    </div>
                </fieldset>
                @elseif ($pickClass && !count($pickSections))
                    <p class="tt-type-note">This class has no section yet. Add one under Classes first.</p>
                @endif
                {{-- Weekly or Simple (user's ask of 2026-12-17). --}}
                <fieldset data-tt-type>
                    <legend>Type</legend>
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
                <div class="tt-new-foot">
                    <button type="button" wire:click="closePick" class="tt-btn">Cancel</button>
                    <button type="button" wire:click="openPicked" @disabled(!$pickClass || !$pickSection) class="tt-btn is-main">Start</button>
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
