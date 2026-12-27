{{-- Ledger → Export, both Ledgers: the period the statement PDF should cover.
     Alpine state (showExport, expMode, expFrom, expTo, expDay, exporting,
     canExport(), download()) is the page's own. `lms-cover` only while open:
     the top bar and the sidebar dim with the page. --}}
<div x-cloak x-show="showExport" :class="showExport && 'lms-cover'"
    @click.self="exporting || (showExport = false)"
    @keydown.escape.window="exporting || (showExport = false)"
    class="fixed inset-0 flex items-center justify-center bg-black/30 backdrop-blur-sm z-[9999] px-4">
    <div class="lms-pop bg-white rounded-2xl shadow-xl p-6 max-w-sm w-full" role="dialog" aria-modal="true" aria-labelledby="lg-exp-title">
        <h3 id="lg-exp-title" class="text-base font-semibold text-gray-900">Export Statement</h3>

        {{-- All time first, and the one the pop-up opens on. --}}
        <div class="flex items-center gap-1 p-1 mt-4 bg-gray-100 rounded-full">
            @foreach (['all' => 'All time', 'day' => 'Single day', 'range' => 'Date range'] as $m => $label)
                <button type="button" @click="expMode = '{{ $m }}'" :aria-pressed="expMode === '{{ $m }}'" class="flex-1 px-1.5 sm:px-3 py-1.5 text-[13px] whitespace-nowrap font-medium rounded-full"
                    :class="expMode === '{{ $m }}' ? 'bg-white text-teal-700 shadow-sm' : 'text-gray-500 hover:text-gray-700'">{{ $label }}</button>
            @endforeach
        </div>

        {{-- One height for all three, so the card does not jump. --}}
        <div class="mt-4 flex items-center" style="min-height: 50px">
            <p x-show="expMode === 'all'" class="text-sm text-gray-500">Every transaction ever recorded.</p>
            <div x-show="expMode === 'day'" class="w-full">
                <label class="block text-xs font-medium text-gray-600 mb-1.5">Date</label>
                <input type="date" x-model="expDay" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm">
            </div>
            <div x-show="expMode === 'range'" class="w-full grid grid-cols-2 gap-3">
                <div class="min-w-0">
                    <label class="block text-xs font-medium text-gray-600 mb-1.5">From</label>
                    <input type="date" x-model="expFrom" :max="expTo" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm">
                </div>
                <div class="min-w-0">
                    <label class="block text-xs font-medium text-gray-600 mb-1.5">To</label>
                    <input type="date" x-model="expTo" :min="expFrom" class="w-full px-3 py-2 border border-gray-300 rounded-md text-sm">
                </div>
            </div>
        </div>

        <div class="lms-pop-btns mt-5 flex items-center gap-2">
            <button type="button" @click="showExport = false" :disabled="exporting" class="flex-1 py-2 bg-gray-100 hover:bg-gray-200 text-gray-600 text-sm font-medium rounded-lg disabled:opacity-50">Cancel</button>
            <button type="button" @click="download()" :disabled="! canExport() || exporting" class="flex-1 py-2 bg-gray-900 hover:bg-gray-800 text-white text-sm font-medium rounded-lg disabled:opacity-50"
                x-text="exporting ? 'Preparing…' : 'Download PDF'">Download PDF</button>
        </div>
    </div>
</div>
