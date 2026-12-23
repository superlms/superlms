{{-- The top of a Super Admin list's header in the Fees look (Students,
     Teachers): the title on the left; on the right its figures in one line,
     split by faint rules, and the page's blue button. On a phone or tablet
     (up to 1279px: with the sidebar open an iPad on its side has 790px left)
     the figures move under the title.

     $title; $stats = [[label, figure, colour class, note|null], …];
     $addLabel and $addAction (the button's words and its wire:click);
     $addIcon (optional): the button's icon path, a plus by default.
     $importAction (optional): the wire:click of an Import button beside it. --}}
<div class="px-4 sm:px-6 py-3">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 sm:min-h-9">
        <div>
            <h1 class="text-lg sm:text-xl font-bold text-gray-900">{{ $title }}</h1>
        </div>
        <div class="flex items-center {{ isset($importAction) ? 'gap-2 xl:gap-4' : 'gap-4' }}">
            <div class="hidden xl:flex items-center gap-4 text-sm text-gray-500 divide-x divide-gray-200" data-list-stats>
                @foreach ($stats as [$label, $figure, $tone, $note])
                    <span class="{{ $loop->first ? 'pr-4' : ($loop->last ? 'pl-4' : 'px-4') }} whitespace-nowrap">{{ $label }}: <strong class="{{ $tone }}">{{ $figure }}</strong>@if ($note) <span class="text-xs text-gray-400">({{ $note }})</span>@endif</span>
                @endforeach
            </div>
            <button wire:click="{{ $addAction }}"
                class="inline-flex items-center gap-1.5 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg shadow-sm transition-colors flex-shrink-0">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $addIcon ?? 'M12 4v16m8-8H4' }}" /></svg>
                <span>{{ $addLabel }}</span>
            </button>
            @isset($importAction)
                <button wire:click="{{ $importAction }}" title="Add many at once from an Excel file, a PDF or photos"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 bg-white hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-full border border-gray-200 transition-colors flex-shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 16V4m0 0l-4 4m4-4l4 4M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2" /></svg>
                    <span>Import</span>
                </button>
            @endisset
        </div>
    </div>

    {{-- Mobile/Tablet stats --}}
    <div class="flex xl:hidden items-center gap-3 sm:gap-4 text-xs text-gray-500 mt-3 flex-wrap">
        @foreach ($stats as [$label, $figure, $tone, $note])
            <span class="whitespace-nowrap">{{ $label }}: <strong class="{{ $tone }}">{{ $figure }}</strong>@if ($note) <span class="text-gray-400">({{ $note }})</span>@endif</span>
        @endforeach
    </div>
</div>
