{{-- School Admin → More → ITI (App\Livewire\Admin\Iti): Analytics, Students,
     Fees and Master Data, as chips under the header in Fee's look. --}}
<div class="min-h-screen bg-gray-50">
    @include('livewire.super-admin.partials.home-skin')
    @include('livewire.super-admin.partials.dash-styles')
    <style>
        /* The header is the page's own colour; its title and filter rows are white, the chips sit between them (as on Fee). */
        .iti-head { background-color: inherit; }
        .iti-head > .iti-chips.sa-skin { background: transparent; }
        .iti-chips { padding: 14px 24px; }
        .iti-chips .an-chip { cursor: pointer; }
        @media (max-width: 639px) { .iti-chips { padding: 12px 14px; } }
    </style>
    @php
        $inr    = fn ($v) => '₹' . number_format((float) $v, fmod((float) $v, 1) ? 2 : 0);
        $label  = 'block text-xs font-semibold text-gray-600 mb-1';
        $field  = 'w-full text-sm bg-white border border-gray-200 rounded-lg px-3 py-2 text-gray-800 focus:outline-none focus:ring-2 focus:ring-blue-500 focus:border-blue-500';
        $filter = 'text-xs bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700';
        $th     = 'px-4 py-3 text-xs font-semibold text-gray-500 uppercase tracking-wider';
        $close  = 'w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100 flex-shrink-0';
        $orgId  = auth()->user()->organization_id;
        $years  = \App\Models\Admin\Iti\ItiStudent::YEARS;
        $receipt = fn ($id) => route('admin.iti.receipt', ['organization' => $orgId, 'id' => $id]);
    @endphp

    {{-- ══════════ HEADER ══════════ --}}
    <div class="iti-head sticky top-0 z-30">
        <div class="bg-white border-b border-gray-200 px-4 sm:px-6 py-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
            <h1 class="text-lg sm:text-xl font-bold text-gray-900">ITI</h1>
            <div class="flex flex-wrap items-center gap-2">
                @if (in_array($tab, ['students', 'fees'], true))
                    <div class="hidden sm:flex items-center gap-4 text-sm text-gray-500 mr-2 divide-x divide-gray-200">
                        <span class="pr-4">Studying: <strong class="text-gray-800">{{ array_sum($counts) }}</strong></span>
                        <span class="px-4">1st Year: <strong class="text-gray-800">{{ $counts[1] ?? 0 }}</strong></span>
                        <span class="pl-4">2nd Year: <strong class="text-gray-800">{{ $counts[2] ?? 0 }}</strong></span>
                    </div>
                @endif
                @if (in_array($tab, ['students', 'master'], true))
                    <button type="button" wire:click="{{ $tab === 'students' ? 'openAdd' : 'openMaster' }}"
                        class="inline-flex items-center gap-1.5 px-3 sm:px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg shadow-sm transition-colors">
                        <x-icon name="plus" class="w-4 h-4" />
                        {{ $tab === 'students' ? 'Add Student' : 'Add ITI' }}
                    </button>
                @endif
            </div>
        </div>

        <nav class="sa-skin an-chips iti-chips" aria-label="ITI sections">
            @foreach (\App\Livewire\Admin\Iti::TABS as $key => [$title, $icon])
                <button type="button" wire:key="iti-chip-{{ $key }}" wire:click="showTab('{{ $key }}')"
                    class="an-chip {{ $tab === $key ? 'on' : '' }}" aria-pressed="{{ $tab === $key ? 'true' : 'false' }}">
                    <x-icon name="{{ $icon }}" /> {{ $title }}
                </button>
            @endforeach
        </nav>

        @if (in_array($tab, ['students', 'fees'], true))
            <div class="border-t border-b border-gray-200 bg-gray-50 px-4 sm:px-6 py-3">
                <div class="flex flex-wrap items-center gap-3">
                    <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search name, father, mobile, reg. / PNR no."
                        class="{{ $filter }} w-64 max-w-full">
                    <select wire:model.live="filterYear" class="{{ $filter }}">
                        <option value="">All Years</option>
                        @foreach ($years as $y => $name)<option value="{{ $y }}">{{ $name }}</option>@endforeach
                    </select>
                    <select wire:model.live="filterTrade" class="{{ $filter }}">
                        <option value="">All Trades</option>
                        @foreach ($tradeNames as $name)<option value="{{ $name }}">{{ $name }}</option>@endforeach
                    </select>
                    @if ($tab === 'students')
                        <select wire:model.live="filterStatus" class="{{ $filter }}">
                            <option value="">All Students</option>
                            @foreach (\App\Models\Admin\Iti\ItiStudent::STATUSES as $k => $name)<option value="{{ $k }}">{{ $name }}</option>@endforeach
                        </select>
                    @else
                        <select wire:model.live="filterFee" class="{{ $filter }}">
                            <option value="">Any Fee Status</option>
                            <option value="due">Balance due</option>
                            <option value="none">Nothing paid</option>
                            <option value="paid">Fully paid</option>
                        </select>
                    @endif
                    @if ($search . $filterYear . $filterTrade . $filterStatus . $filterFee !== '')
                        <button type="button" wire:click="clearFilters"
                            class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-red-600 bg-white border border-red-200 rounded-md hover:bg-red-50">
                            <x-icon name="x-mark" class="w-3 h-3" /> Clear
                        </button>
                    @endif
                </div>
            </div>
        @endif
    </div>

    <div class="p-4 sm:p-6" wire:key="iti-tab-{{ $tab }}">
        @if ($tab === 'analytics')
            @include('livewire.admin.iti.analytics')
        @elseif ($tab === 'master')
            @include('livewire.admin.iti.master')
        @else
            @include('livewire.admin.iti.list')
        @endif
    </div>

    @includeWhen($formOpen, 'livewire.admin.iti.student-form')
    @includeWhen($masterOpen, 'livewire.admin.iti.master-form')
    @includeWhen((bool) $viewed, 'livewire.admin.iti.student-view')
    @includeWhen((bool) $paying, 'livewire.admin.iti.pay')

    {{-- ══════════ DELETE CONFIRMS ══════════ --}}
    @foreach ([
        [$deletingId, 'Delete Student', 'This student will be deleted. This cannot be undone.', 'deleteStudent', 'cancelDelete'],
        [$deletingItiId, 'Delete ITI', 'This ITI and its trades will be deleted. This cannot be undone.', 'deleteIti', 'cancelDeleteIti'],
        [$deletingPaymentId, 'Delete Payment', 'This payment and its receipt will be deleted, and the amount will be due again. This cannot be undone.', 'deletePayment', 'cancelDeletePayment'],
    ] as [$openFor, $heading, $text, $yes, $no])
        @if ($openFor !== null)
            <div wire:key="iti-{{ $yes }}" class="lms-cover fixed inset-0 flex items-center justify-center bg-black/40 backdrop-blur-sm z-[9999] px-4">
                <div class="bg-white rounded-2xl shadow-xl w-full max-w-sm overflow-hidden">
                    <div class="px-5 py-4 border-b border-gray-100 bg-red-50 flex items-center gap-3">
                        <div class="w-9 h-9 bg-red-100 rounded-full flex items-center justify-center flex-shrink-0"><x-icon name="trash" class="w-5 h-5 text-red-600" /></div>
                        <h3 class="text-sm font-bold text-gray-900">{{ $heading }}</h3>
                    </div>
                    <div class="p-5"><p class="text-sm text-gray-600">{{ $text }}</p></div>
                    <div class="px-5 pb-5 flex items-center gap-2">
                        <button type="button" wire:click="{{ $yes }}" wire:loading.attr="disabled" wire:target="{{ $yes }}"
                            class="flex-1 py-2 bg-red-600 hover:bg-red-700 text-white text-sm font-semibold rounded-lg transition-colors disabled:opacity-60">Yes, Delete</button>
                        <button type="button" wire:click="{{ $no }}" class="flex-1 py-2 bg-gray-100 hover:bg-gray-200 text-gray-600 text-sm font-medium rounded-lg transition-colors">Cancel</button>
                    </div>
                </div>
            </div>
        @endif
    @endforeach
</div>
