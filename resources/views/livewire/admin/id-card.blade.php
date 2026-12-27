<div class="min-h-screen bg-gray-50">

    {{-- ══════════════ HEADER (white, sticky) ══════════════ --}}
    <div class="bg-white border-b border-gray-200 sticky top-0 z-30">
        <div class="px-4 sm:px-6 py-3">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 class="text-lg sm:text-xl font-bold text-gray-900">ID Card</h1>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="hidden lg:flex items-center gap-4 text-sm text-gray-500 mr-3 divide-x divide-gray-200">
                        <span class="pr-4">Total {{ ucfirst($cardType) }}s: <strong class="text-gray-800">{{ $this->analytics['total'] }}</strong></span>
                        <span class="px-4">Issued: <strong class="text-emerald-600">{{ $this->analytics['issued'] }}</strong></span>
                        <span class="pl-4">Remaining: <strong class="text-amber-500">{{ $this->analytics['remaining'] }}</strong></span>
                    </div>
                    {{-- Export: the data with photos as a spreadsheet, columns picked and ordered --}}
                    <button wire:click="openExport" class="inline-flex items-center gap-1.5 px-3 sm:px-4 py-2 bg-white hover:bg-gray-50 text-gray-700 border border-gray-300 text-sm font-semibold rounded-lg shadow-sm transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" /></svg>
                        <span>Export</span>
                    </button>
                    <button wire:click="openGenerate" class="inline-flex items-center gap-1.5 px-3 sm:px-4 py-2 bg-violet-600 hover:bg-violet-700 text-white text-sm font-semibold rounded-lg shadow-sm transition">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" /></svg>
                        <span class="hidden sm:inline">Generate ID Cards</span><span class="sm:hidden">Generate</span>
                    </button>
                </div>
            </div>

            {{-- mobile analytics --}}
            <div class="flex lg:hidden items-center gap-3 sm:gap-4 text-xs text-gray-500 mt-3 flex-wrap">
                <span>Total: <strong class="text-gray-800">{{ $this->analytics['total'] }}</strong></span>
                <span>Issued: <strong class="text-emerald-600">{{ $this->analytics['issued'] }}</strong></span>
                <span>Remaining: <strong class="text-amber-500">{{ $this->analytics['remaining'] }}</strong></span>
            </div>
        </div>

        {{-- Tabs --}}
        <div class="border-t border-gray-200 px-4 sm:px-6">
            <nav class="flex gap-1">
                @foreach (['student' => 'Students', 'teacher' => 'Teachers', 'employee' => 'Employees'] as $t => $label)
                    <button wire:click="switchCardType('{{ $t }}')"
                        class="py-3.5 px-5 text-sm font-semibold border-b-2 transition-colors {{ $cardType === $t ? 'border-violet-500 text-violet-700' : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300' }}">
                        {{ $label }}
                    </button>
                @endforeach
            </nav>
        </div>

        {{-- Filter bar --}}
        <div class="border-t border-gray-200 bg-gray-50 px-4 sm:px-6 py-3">
            <div class="flex flex-wrap xl:flex-nowrap items-center gap-3">
                <div class="flex items-center gap-1.5 text-sm font-semibold text-gray-700 shrink-0">
                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" /></svg>
                    Filter by:
                </div>
                <input type="text" wire:model.live.debounce.300ms="search"
                    placeholder="Name, card no{{ $cardType === 'student' ? ', admission' : ($cardType === 'teacher' ? ', employee id' : ', mobile') }}…"
                    class="text-xs bg-white border border-gray-200 rounded-md px-3 py-1.5 text-gray-700 w-56 xl:w-auto xl:flex-[1_1_7rem] xl:min-w-0 xl:max-w-56 focus:ring-2 focus:ring-violet-500 focus:border-violet-500" />
                @if ($cardType === 'student')
                    <select wire:model.live="standardFilter" class="shrink-0 text-xs bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700">
                        <option value="">All Classes</option>
                        @foreach ($standards as $std)<option value="{{ $std->id }}">{{ $std->name }}</option>@endforeach
                    </select>
                    <select data-sole-section wire:model.live="sectionFilter" @disabled($sections->isEmpty()) class="shrink-0 text-xs bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700 disabled:opacity-50">
                        <option value="">All Sections</option>
                        @foreach ($sections as $sec)<option value="{{ $sec->id }}">{{ $sec->name }}</option>@endforeach
                    </select>
                @endif
                <select wire:model.live="statusFilter" @disabled($this->listingPeople()) class="shrink-0 text-xs bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700 disabled:opacity-50">
                    <option value="">All Status</option>
                    <option value="active">Active</option>
                    <option value="inactive">Inactive</option>
                </select>
                <select wire:model.live="issueFilter" class="shrink-0 text-xs bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700">
                    <option value="">Issued / Not Issued</option>
                    <option value="issued">Issued</option>
                    <option value="not_issued">Not Issued</option>
                </select>
                {{-- The list is 100 a page; there is no page-size choice. --}}
                @if ($search || $standardFilter || $sectionFilter || $statusFilter || $issueFilter)
                    <button wire:click="resetFilters" class="shrink-0 inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-red-600 bg-white border border-red-200 rounded-md hover:bg-red-50">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                        Clear
                    </button>
                @endif
                @unless ($this->awaitingClass())
                    <span class="ml-auto shrink-0 whitespace-nowrap text-xs text-gray-500">Total: <strong class="text-gray-700">{{ $cards->total() }}</strong> {{ $this->listingPeople() ? 'without card' : 'card(s)' }}</span>
                @endunless
            </div>
        </div>
    </div>

    {{-- ══════════════ TABLE ══════════════ --}}
    <div class="p-4 sm:p-6">
        @if ($this->awaitingClass())
            {{-- A whole school's students is not a useful list: pick a class first. --}}
            <div class="bg-white rounded-xl border border-gray-200 px-6 py-16 text-center">
                <div class="w-12 h-12 mx-auto mb-3 bg-violet-50 rounded-full flex items-center justify-center">
                    <svg class="w-6 h-6 text-violet-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 006 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 016 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 016-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0018 18a8.967 8.967 0 00-6 2.292m0-14.25v14.25" />
                    </svg>
                </div>
                <p class="text-sm font-semibold text-gray-800">Choose a class to see student ID cards</p>
                <p class="text-xs text-gray-400 mt-1">Pick a class, or Issued / Not Issued, from the filter above. Teachers and employees list straight away.</p>
            </div>
        @else
        <div class="bg-white rounded-xl border border-gray-200 overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full">
                    {{-- The columns follow the tab. Students: the card number, then the
                         class with the section small under it. Teachers: the username
                         under the name, then the mobile. Employees: mobile and email.
                         The card's status is the dot before the actions, as on Students. --}}
                    @php $columns = ['student' => 6, 'teacher' => 6, 'employee' => 7][$cardType] ?? 6; @endphp
                    <thead class="bg-gray-50 border-b border-gray-200">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider w-12">S.No</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ ucfirst($cardType) }}</th>
                            @if ($cardType !== 'student')
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Mobile</th>
                            @endif
                            @if ($cardType === 'employee')
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Email</th>
                            @endif
                            <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Card No.</th>
                            @if ($cardType === 'student')
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">Class</th>
                            @endif
                            <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wider">Expiry</th>
                            <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wider">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($cards as $i => $card)
                            @php
                                // The holder: the row itself when people are listed (Not
                                // issued), otherwise the person the card belongs to.
                                $issued = !$this->listingPeople();
                                if ($cardType === 'student') {
                                    $person = $issued ? $card->studentDetail : $card;
                                    $name   = $person?->full_name ?: ($person?->user?->name ?? '—');
                                    $img    = $person?->image ?? ($person?->user?->image ?? null);
                                    $ident  = $person?->admission_no;
                                } elseif ($cardType === 'teacher') {
                                    $person = $issued ? $card->teacherDetail : $card;
                                    $name   = $person?->user?->name ?? '—';
                                    $img    = $person?->user?->image;
                                    // What they sign in with; the employee id where there is none.
                                    $ident  = $person?->user?->username ?: $person?->employee_id;
                                    $mobile = $person?->phone;
                                } else {
                                    $person = $issued ? $card->adminEmployee : $card;
                                    $name   = $person?->name ?? '—';
                                    $img    = $person?->photo;
                                    $ident  = $person?->designation ?? ('EMP-' . ($person?->id ?? ''));
                                    $mobile = $person?->mobile;
                                    $email  = $person?->email;
                                }
                                $imgUrl = $img ? (\Illuminate\Support\Str::startsWith($img, ['http://','https://','data:']) ? $img : \Illuminate\Support\Facades\Storage::url($img)) : null;
                            @endphp
                            <tr wire:key="{{ $issued ? 'card' : 'person' }}-{{ $cardType }}-{{ $card->id }}" class="hover:bg-gray-50 transition-colors">
                                <td class="px-4 py-3 text-sm text-gray-500 tabular-nums">{{ $cards->firstItem() + $i }}</td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        @if ($imgUrl)
                                            <img src="{{ $imgUrl }}" class="w-9 h-9 rounded-full object-cover border border-gray-200">
                                        @else
                                            <div class="w-9 h-9 rounded-full bg-violet-100 flex items-center justify-center text-violet-600 text-xs font-bold">{{ strtoupper(substr($name, 0, 1)) }}</div>
                                        @endif
                                        <div class="min-w-0">
                                            <p class="font-semibold text-sm text-gray-900 truncate">{{ $name }}</p>
                                            <p class="text-xs text-gray-400 truncate">{{ $ident ?: '—' }}</p>
                                        </div>
                                    </div>
                                </td>
                                @if ($cardType !== 'student')
                                    <td class="px-4 py-3">
                                        <span class="text-sm text-gray-700">{{ $mobile ?: '—' }}</span>
                                    </td>
                                @endif
                                @if ($cardType === 'employee')
                                    <td class="px-4 py-3">
                                        <span class="text-sm text-gray-600 truncate block max-w-[200px]" title="{{ $email ?? '' }}">{{ $email ?: '—' }}</span>
                                    </td>
                                @endif
                                <td class="px-4 py-3 font-mono text-xs {{ $issued ? 'text-gray-600' : 'text-gray-400' }}">{{ $issued ? $card->card_number : '—' }}</td>
                                @if ($cardType === 'student')
                                    {{-- The class, and the section small under it. --}}
                                    <td class="px-4 py-3">
                                        <span class="text-sm text-gray-700 whitespace-nowrap">{{ $person?->standard?->name ?? '—' }}</span>
                                        @if ($person?->section)
                                            <span class="block text-xs text-gray-400">{{ $person->section->name }}</span>
                                        @endif
                                    </td>
                                @endif
                                @if ($issued)
                                    <td class="px-4 py-3 text-center text-sm text-gray-600">{{ $card->expiry_date?->format('d M Y') ?? '—' }}</td>
                                    {{-- Actions, in the Students list's style: the status dot, then
                                         View / Edit / Delete (Download / Print is on View). --}}
                                    <td class="px-4 py-3">
                                        <div class="flex items-center justify-center gap-1">
                                            <span class="w-2 h-2 rounded-full flex-shrink-0 mr-1 {{ $card->status === 'active' ? 'bg-green-500' : 'bg-red-500' }}"
                                                title="{{ $card->status === 'active' ? 'Active' : 'Inactive' }}"></span>
                                            <button wire:click="showCard({{ $card->id }})" class="p-1.5 text-blue-600 hover:bg-blue-50 rounded-lg transition-colors" title="View">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M15 12a3 3 0 11-6 0 3 3 0 016 0zM2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                </svg>
                                            </button>
                                            <button wire:click="editCard({{ $card->id }})" class="p-1.5 text-amber-600 hover:bg-amber-50 rounded-lg transition-colors" title="Edit">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                </svg>
                                            </button>
                                            <button wire:click="confirmDelete({{ $card->id }})" class="p-1.5 text-red-600 hover:bg-red-50 rounded-lg transition-colors" title="Delete">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                        d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                                </svg>
                                            </button>
                                        </div>
                                    </td>
                                @else
                                    {{-- Not issued: the person, with no card to show or act on. --}}
                                    <td class="px-4 py-3 text-center text-sm text-gray-400">—</td>
                                    <td class="px-4 py-3">
                                        <div class="flex items-center justify-center gap-1.5 text-xs text-gray-500 whitespace-nowrap">
                                            <span class="w-2 h-2 rounded-full flex-shrink-0 bg-amber-400"></span>
                                            Not issued
                                        </div>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $columns }}" class="px-4 py-16 text-center">
                                    <div class="w-12 h-12 mx-auto mb-3 bg-gray-100 rounded-full flex items-center justify-center">
                                        <svg class="w-6 h-6 text-gray-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 9h3.75M15 12h3.75M15 15h3.75M4.5 19.5h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5zm6-10.125a1.875 1.875 0 11-3.75 0 1.875 1.875 0 013.75 0z" /></svg>
                                    </div>
                                    <p class="text-sm font-semibold text-gray-800">{{ $this->listingPeople() ? 'Everyone here has an ID card' : 'No ID cards found' }}</p>
                                    <button wire:click="openGenerate" class="mt-2 text-xs text-violet-600 hover:underline">Generate ID cards</button>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($cards->hasPages())
                <div class="px-4 py-3 border-t border-gray-100">{{ $cards->links() }}</div>
            @endif
        </div>
        @endif
    </div>

    {{-- ══════════════ VIEW CARD SLIDE-IN ══════════════ --}}
    @if ($showViewModal && $viewCard)
        @php $c = app(\App\Services\IdCardService::class)->cardViewData($viewCard, $viewType); @endphp
        <div class="fixed inset-x-0 bottom-0 top-16 z-[9999] overflow-hidden">
            <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closeViewModal"></div>
            <div class="absolute top-0 right-0 bottom-0 w-full max-w-2xl bg-white shadow-2xl flex flex-col" wire:click.stop>

                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold text-gray-900">{{ ucfirst($viewType) }} ID Card</h2>
                        <p class="text-xs text-gray-500 mt-0.5">Card as it prints</p>
                    </div>
                    <button wire:click="closeViewModal" type="button"
                        class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100 flex-shrink-0">
                        <x-icon name="x-mark" class="h-5 w-5" />
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto bg-gray-50">
                    {{-- Front and back side by side, a little smaller than they print
                         (the print page keeps the card's own size). --}}
                    <style>
                        .idc-view .idc-wrap { zoom: .85; gap: 20px; }
                        @media (min-width: 640px) { .idc-view .idc-wrap { flex-wrap: nowrap; } }
                    </style>
                    <div class="idc-view px-6 py-6">
                        @include('admin.id-cards._card', ['c' => $c])
                    </div>
                </div>

                <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-between gap-2 flex-shrink-0">
                    <a href="{{ route('admin.id-card.print', ['organization' => auth()->user()->organization_id, 'type' => $viewType, 'id' => $viewCard->id]) }}" target="_blank"
                        class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">Download / Print</a>
                    <button wire:click="closeViewModal" type="button"
                        class="px-5 py-2 bg-gray-900 hover:bg-gray-800 text-white text-sm font-medium rounded-md">Close</button>
                </div>
            </div>
        </div>
    @endif

    {{-- ══════════════ GENERATE SLIDE-IN PANEL ══════════════ --}}
    @if ($showGenerateModal)
        <div class="fixed inset-x-0 bottom-0 top-16 z-[9999] overflow-hidden">
            <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closeGenerate"></div>
            <div class="absolute top-0 right-0 bottom-0 w-full max-w-md bg-white shadow-2xl flex flex-col" wire:click.stop>

                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold text-gray-900">Generate ID Cards</h2>
                        <p class="text-xs text-gray-500 mt-0.5">Issue a batch for everyone without an active card</p>
                    </div>
                    <button wire:click="closeGenerate" type="button"
                        class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100 flex-shrink-0">
                        <x-icon name="x-mark" class="h-5 w-5" />
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto">
                    <div class="px-6 py-6 space-y-5">
                        {{-- Step 1: type --}}
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Type <span class="text-red-500">*</span></label>
                            <div class="grid grid-cols-3 gap-2">
                                @foreach (['student' => 'Students', 'teacher' => 'Teachers', 'employee' => 'Employees'] as $t => $label)
                                    <button type="button" wire:click="$set('genType', '{{ $t }}')"
                                        class="px-2 py-2.5 text-sm font-medium rounded-md border {{ $genType === $t ? 'border-blue-500 bg-blue-50 text-blue-700' : 'border-gray-300 text-gray-600 hover:bg-gray-50' }}">
                                        {{ $label }}
                                    </button>
                                @endforeach
                            </div>
                            @error('genType')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>

                        {{-- Step 2 (student only): classes --}}
                        @if ($genType === 'student')
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Classes <span class="text-gray-400 font-normal">(leave empty for all)</span></label>
                                <div class="border border-gray-300 rounded-md max-h-56 overflow-y-auto divide-y divide-gray-100">
                                    @forelse ($standards as $std)
                                        <label class="flex items-center gap-2.5 px-3 py-2.5 cursor-pointer hover:bg-gray-50">
                                            <input type="checkbox" wire:model="genStandardIds" value="{{ $std->id }}"
                                                class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                                            <span class="text-sm text-gray-700">{{ $std->name }}</span>
                                        </label>
                                    @empty
                                        <p class="px-3 py-3 text-sm text-gray-400">No classes found.</p>
                                    @endforelse
                                </div>
                                <p class="mt-1.5 text-xs text-gray-500">Selected: {{ count(array_filter($genStandardIds)) ?: 'All classes' }}</p>
                            </div>
                        @else
                            <p class="text-xs text-gray-500">Cards will be generated for <strong class="text-gray-700 font-medium">all {{ $genType }}s</strong> who don't have an active card.</p>
                        @endif

                        {{-- Expiry --}}
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Card Expiry Date <span class="text-red-500">*</span></label>
                            <input type="date" wire:model="genExpiryDate" min="{{ now()->addDay()->format('Y-m-d') }}"
                                class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                            @error('genExpiryDate')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>

                        <p class="text-xs text-gray-500">After the first batch is issued, any newly-added {{ $genType }}s automatically get a card every midnight using this expiry date.</p>
                    </div>
                </div>

                <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-end gap-2 flex-shrink-0">
                    <button wire:click="closeGenerate" type="button" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">Cancel</button>
                    <button wire:click="generateCards" type="button" wire:loading.attr="disabled" wire:target="generateCards"
                        class="px-5 py-2 bg-gray-900 hover:bg-gray-800 text-white text-sm font-medium rounded-md flex items-center gap-1.5 disabled:opacity-60">
                        <span wire:loading.remove wire:target="generateCards">Generate Cards</span>
                        <span wire:loading wire:target="generateCards">Generating...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- ══════════════ EXPORT SLIDE-IN PANEL ══════════════
         The data an ID-card printer needs, as a spreadsheet with each photo in
         its cell: whose (students, teachers, management & staff), which of
         them, and the columns — first to last, as the school puts them (drag
         a column, or ↑ ↓). The order is kept for the next export. The file is
         built by App\Http\Controllers\Admin\IdCardExportController. --}}
    @if ($showExportPanel)
        @php
            $exportLabels = ['student' => 'Students', 'teacher' => 'Teachers', 'employee' => 'Management & Staff'];
            $colLetter    = fn ($i) => \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
            $whoWord      = ['student' => 'student', 'teacher' => 'teacher', 'employee' => 'person'][$exportType] ?? 'person';
            $picked       = $exportType !== '';
            $ready        = $picked && $exportStatus !== '' && $exportPhotos !== '';
            $noPhotos     = $exportPhotos === 'without';
            // Why Download waits, step by step.
            $downloadHint = match (true) {
                !$picked             => 'Pick whose data first',
                $exportStatus === '' => 'Pick Active or Inactive first',
                $exportPhotos === '' => 'Pick with or without photos first',
                !$exportShown        => 'Reset to get the columns back',
                default              => 'Nobody to export',
            };
        @endphp
        {{-- As the Mark Attendance panels: plain header, quiet toolbars, a line
             on the order, the columns as a flat list of rows, and the file and
             the actions in the footer. A step at a time: whose data, then
             Active or Inactive, then with or without photos; only then come
             that kind's filters, its columns and Download. --}}
        <div class="fixed inset-x-0 bottom-0 top-16 z-[9999] overflow-hidden">
            <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closeExport"></div>
            <div class="absolute top-0 right-0 bottom-0 w-full max-w-3xl bg-white shadow-2xl flex flex-col" wire:click.stop>

                {{-- Header --}}
                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold text-gray-900">Export Data</h2>
                        <p class="text-xs text-gray-500 mt-0.5">For the ID-card printer — Excel with or without photos, in the columns and order you choose</p>
                    </div>
                    <button wire:click="closeExport" type="button"
                        class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100 flex-shrink-0">
                        <x-icon name="x-mark" class="h-5 w-5" />
                    </button>
                </div>

                {{-- 1. Whose data --}}
                <div class="px-6 py-3 border-b border-gray-100 flex flex-wrap items-center gap-3 flex-shrink-0">
                    <span class="text-xs font-medium text-gray-600">1 · Whose data</span>
                    <div class="inline-flex items-center rounded-md border border-gray-200 overflow-hidden text-xs">
                        @foreach ($exportLabels as $t => $label)
                            <button type="button" wire:click="$set('exportType', '{{ $t }}')" wire:key="xt-{{ $t }}"
                                class="px-3 py-1.5 {{ $loop->first ? '' : 'border-l border-gray-200' }} {{ $exportType === $t ? 'bg-violet-50 text-violet-700 font-medium' : 'text-gray-600 hover:bg-gray-50' }}">{{ $label }}</button>
                        @endforeach
                    </div>
                </div>

                @if ($picked)
                    {{-- 2. Active or inactive: as the Students, Teachers and Employees pages mark them. --}}
                    <div class="px-6 py-3 border-b border-gray-100 flex flex-wrap items-center gap-3 flex-shrink-0">
                        <span class="text-xs font-medium text-gray-600">2 · Active or Inactive</span>
                        <div class="inline-flex items-center rounded-md border border-gray-200 overflow-hidden text-xs" role="group" aria-label="Active or inactive">
                            @foreach (['active' => 'Active', 'inactive' => 'Inactive', 'both' => 'Both'] as $st => $stLabel)
                                <button type="button" wire:click="$set('exportStatus', '{{ $st }}')" wire:key="xst-{{ $st }}"
                                    title="{{ $st === 'both' ? 'Active and inactive together' : $stLabel . ' ' . \Illuminate\Support\Str::plural($whoWord) . ' only' }}"
                                    class="px-3 py-1.5 {{ $loop->first ? '' : 'border-l border-gray-200' }} {{ $exportStatus === $st ? 'bg-violet-50 text-violet-700 font-medium' : 'text-gray-600 hover:bg-gray-50' }}">{{ $stLabel }}</button>
                            @endforeach
                        </div>
                    </div>

                    {{-- 3. With or without the photos --}}
                    @if ($exportStatus !== '')
                        <div class="px-6 py-3 border-b border-gray-100 flex flex-wrap items-center gap-3 flex-shrink-0">
                            <span class="text-xs font-medium text-gray-600">3 · Photo</span>
                            <div class="inline-flex items-center rounded-md border border-gray-200 overflow-hidden text-xs" role="group" aria-label="With or without photos">
                                @foreach (['with' => ['With Photo', 'Only those who have a photo — each photo in its cell (or as files, in the .zip)'], 'without' => ['Without Photo', 'Only those who have no photo — the data alone, made in a moment']] as $ph => [$phLabel, $phDesc])
                                    <button type="button" wire:click="$set('exportPhotos', '{{ $ph }}')" wire:key="xph-{{ $ph }}" title="{{ $phDesc }}"
                                        class="px-3 py-1.5 {{ $loop->first ? '' : 'border-l border-gray-200' }} {{ $exportPhotos === $ph ? 'bg-violet-50 text-violet-700 font-medium' : 'text-gray-600 hover:bg-gray-50' }}">{{ $phLabel }}</button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endif

                @if (!$ready)
                    <div class="flex-1 flex items-center justify-center px-6">
                        <p class="text-sm text-gray-400 text-center">
                            @if (!$picked) Pick whose data to export — Active or Inactive, and with or without photos, come next.
                            @elseif ($exportStatus === '') Pick Active or Inactive — with or without photos comes next.
                            @else Pick with or without photos — the filters and columns come next.
                            @endif
                        </p>
                    </div>
                @else
                    {{-- 4. Which of them: the kind's own filters, and how many --}}
                    <div class="px-6 py-3 border-b border-gray-100 flex flex-wrap items-center gap-2 flex-shrink-0">
                        <span class="text-xs font-medium text-gray-600 mr-1">4 · Filter</span>
                        @if ($exportType === 'student')
                            {{-- Classes: tick one, several, or none for the whole school. --}}
                            @php
                                $pickedClasses = $standards->whereIn('id', array_map('intval', $exportStandards));
                                $classLabel = match (true) {
                                    $pickedClasses->isEmpty()    => 'All Classes',
                                    $pickedClasses->count() <= 3 => $pickedClasses->pluck('name')->implode(', '),
                                    default                      => $pickedClasses->count() . ' classes',
                                };
                            @endphp
                            {{-- .capture: the panel stops clicks from going up (wire:click.stop), so "outside" listens on the way down. --}}
                            <div class="relative" x-data="{ open: false }" x-on:click.outside.capture="open = false" x-on:keydown.escape="open = false">
                                <button type="button" x-on:click="open = !open" title="{{ $pickedClasses->pluck('name')->implode(', ') ?: 'All Classes' }}"
                                    class="relative text-sm text-left bg-white border border-gray-300 rounded-md pl-3 pr-8 py-1.5 min-w-[9rem] max-w-[15rem] truncate focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                    {{ $classLabel }}
                                    <svg class="w-4 h-4 text-gray-400 absolute right-2 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                </button>
                                <div x-show="open" style="display: none"
                                    class="absolute left-0 top-full mt-1 z-20 w-60 bg-white border border-gray-200 rounded-md shadow-lg">
                                    <div class="flex items-center justify-between px-3 py-2 border-b border-gray-100 text-xs">
                                        <span class="text-gray-500">Tick one or more classes</span>
                                        <button type="button" wire:click="clearExportStandards" class="font-medium text-gray-500 hover:text-gray-800">All</button>
                                    </div>
                                    <div class="max-h-64 overflow-y-auto py-1">
                                        @foreach ($standards as $std)
                                            <label wire:key="xs-{{ $std->id }}" class="flex items-center gap-2 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50 cursor-pointer">
                                                <input type="checkbox" value="{{ $std->id }}" wire:model.live="exportStandards"
                                                    class="rounded border-gray-300 text-violet-600 focus:ring-violet-500">
                                                <span class="truncate">{{ $std->name }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    <div class="px-3 py-2 border-t border-gray-100 text-right">
                                        <button type="button" x-on:click="open = false" class="text-xs font-medium text-violet-700 hover:text-violet-900">Done</button>
                                    </div>
                                </div>
                            </div>
                            <select data-sole-section="keep-all" wire:model.live="exportSection" @disabled(count($exportStandards) !== 1)
                                title="{{ count($exportStandards) === 1 ? 'A section of this class' : 'Pick one class for its sections' }}"
                                class="text-sm border border-gray-300 rounded-md px-3 py-1.5 focus:ring-1 focus:ring-gray-400 focus:border-gray-400 disabled:opacity-50">
                                <option value="">All Sections</option>
                                @foreach ($exportSections as $sec)<option value="{{ $sec->id }}">{{ $sec->name }}</option>@endforeach
                            </select>
                            {{-- Students: once a class is picked, tick the ones to export; none ticked = all of them. --}}
                            @if ($exportStandards)
                                @php
                                    $studentName  = fn ($s) => $s->full_name ?: ($s->user->name ?? '—');
                                    $tickedFirst  = count($exportStudents) === 1 ? $exportStudentList->firstWhere('id', (int) $exportStudents[0]) : null;
                                    $studentLabel = $exportStudents ? ($tickedFirst ? $studentName($tickedFirst) : count($exportStudents) . ' students') : 'All Students';
                                @endphp
                                <div class="relative" wire:key="x-students" x-data="{ open: false, q: '' }" x-on:click.outside.capture="open = false" x-on:keydown.escape="open = false">
                                    <button type="button" x-on:click="open = !open" title="Pick which students to export"
                                        class="relative text-sm text-left bg-white border border-gray-300 rounded-md pl-3 pr-8 py-1.5 min-w-[9rem] max-w-[15rem] truncate focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                        {{ $studentLabel }}
                                        <svg class="w-4 h-4 text-gray-400 absolute right-2 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                    </button>
                                    <div x-show="open" style="display: none; width: 20rem; max-width: calc(100vw - 3rem)"
                                        class="absolute left-0 top-full mt-1 z-20 bg-white border border-gray-200 rounded-md shadow-lg">
                                        <div class="flex items-center justify-between px-3 py-2 border-b border-gray-100 text-xs">
                                            <span class="text-gray-500">{{ $exportStudents ? count($exportStudents) . ' of ' . $exportStudentList->count() . ' ticked' : 'All ' . $exportStudentList->count() . ' — tick to pick some' }}</span>
                                            <button type="button" wire:click="clearExportStudents" class="font-medium text-gray-500 hover:text-gray-800">All</button>
                                        </div>
                                        <div class="px-3 py-2 border-b border-gray-100">
                                            <input type="text" x-model="q" placeholder="Search name or admission no…" aria-label="Search students"
                                                class="w-full text-sm border border-gray-300 rounded-md px-3 py-1.5 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                                        </div>
                                        {{-- A tick is kept at once; the server hears of a run of ticks together. (.live on each
                                             box lost ticks made quickly one after another.) --}}
                                        <div class="max-h-64 overflow-y-auto py-1" x-on:change.debounce.400ms="$wire.$refresh()">
                                            @forelse ($exportStudentList as $stu)
                                                <label wire:key="xstu-{{ $stu->id }}" data-find="{{ mb_strtolower($studentName($stu) . ' ' . $stu->admission_no) }}"
                                                    x-show="$el.dataset.find.includes(q.trim().toLowerCase())"
                                                    class="flex items-center gap-2 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50 cursor-pointer">
                                                    <input type="checkbox" value="{{ $stu->id }}" wire:model="exportStudents"
                                                        class="rounded border-gray-300 text-violet-600 focus:ring-violet-500 flex-shrink-0">
                                                    <span class="flex-1 min-w-0 truncate">{{ $studentName($stu) }}</span>
                                                    <span class="text-[11px] text-gray-400 flex-shrink-0">{{ collect([\App\Support\IdCardExport::classWithSection($stu->standard->name ?? '', $stu->section->name ?? ''), $stu->admission_no])->filter()->implode(' · ') }}</span>
                                                </label>
                                            @empty
                                                <p class="px-3 py-3 text-sm text-gray-400">No students for these filters.</p>
                                            @endforelse
                                        </div>
                                        <div class="px-3 py-2 border-t border-gray-100 text-right">
                                            <button type="button" x-on:click="open = false" class="text-xs font-medium text-violet-700 hover:text-violet-900">Done</button>
                                        </div>
                                    </div>
                                </div>
                            @endif
                        @endif
                        <select wire:model.live="exportWhich"
                            class="text-sm border border-gray-300 rounded-md px-3 py-1.5 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                            <option value="all">With or without an ID card</option>
                            <option value="issued">With an ID card issued</option>
                            <option value="not_issued">Without an ID card yet</option>
                        </select>
                        <span class="ml-auto text-xs text-gray-400 tabular-nums">
                            <strong class="font-medium text-gray-700">{{ $exportCount }}</strong> {{ \Illuminate\Support\Str::plural($whoWord, $exportCount) }}
                            · {{ count($exportShown) }} {{ \Illuminate\Support\Str::plural('column', count($exportShown)) }}
                        </span>
                    </div>

                    {{-- 5. The columns: one quiet line on the order --}}
                    <div class="px-6 py-2 text-xs text-gray-500 border-b border-gray-100 flex items-center justify-between gap-3 flex-shrink-0">
                        <span><span class="font-medium text-gray-600">5 · Columns</span> — first to last; drag a row, or use ↑ ↓. Kept for the next export.@if ($noPhotos && in_array('photo', $exportColumns, true)) Without photos, the Photo column is left out.@endif</span>
                        <button type="button" wire:click="resetExportColumns" class="font-medium text-gray-500 hover:text-gray-800 flex-shrink-0">Reset</button>
                    </div>

                    {{-- Rows --}}
                    <div class="flex-1 overflow-y-auto">
                        <ol class="divide-y divide-gray-100" x-data="{ drag: null, over: null }">
                            @forelse ($exportShown as $i => $key)
                                <li wire:key="xc-{{ $exportType }}-{{ $key }}"
                                    draggable="true"
                                    x-on:dragstart="drag = '{{ $key }}'; $event.dataTransfer.effectAllowed = 'move'"
                                    x-on:dragend="drag = null; over = null"
                                    x-on:dragover.prevent="over = {{ $i }}"
                                    x-on:dragleave="over === {{ $i }} && (over = null)"
                                    x-on:drop.prevent="if (drag && drag !== '{{ $key }}') { $wire.dropExportColumn(drag, {{ $i }}) } drag = null; over = null"
                                    :class="{ 'bg-violet-50': over === {{ $i }} && drag !== '{{ $key }}' }"
                                    class="flex items-center gap-3 px-6 py-2.5 cursor-move">
                                    <span class="w-4 text-[11px] text-gray-300 tabular-nums flex-shrink-0" title="Column {{ $colLetter($i) }}">{{ $colLetter($i) }}</span>
                                    <svg class="w-4 h-4 text-gray-300 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path d="M7 4a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zm0 6a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zm-1.5 7.5a1.5 1.5 0 100-3 1.5 1.5 0 000 3zM16 4a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0zm-1.5 7.5a1.5 1.5 0 100-3 1.5 1.5 0 000 3zM16 16a1.5 1.5 0 11-3 0 1.5 1.5 0 013 0z"/></svg>
                                    <p class="flex-1 min-w-0 text-sm text-gray-800 truncate">
                                        {{ $exportFields[$key] ?? $key }}
                                        @if ($key === 'photo')<span class="text-[11px] text-gray-400">· the picture, in its cell</span>@endif
                                        @if ($key === 'photo_no')<span class="text-[11px] text-gray-400">· {{ $exportType === 'student' ? 'the admission number' : 'the employee ID' }}, to match each photo</span>@endif
                                        @if ($key === 'class' && $exportType === 'student')<span class="text-[11px] text-gray-400">· with the section's letter, "10 (A)"</span>@endif
                                    </p>
                                    <div class="inline-flex items-center rounded-md border border-gray-200 overflow-hidden text-[11px] flex-shrink-0">
                                        <button type="button" wire:click="moveExportColumn('{{ $key }}', -1)" @disabled($i === 0) title="Earlier"
                                            class="px-2 py-1.5 text-gray-500 hover:bg-gray-50 disabled:opacity-30">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7"/></svg>
                                        </button>
                                        <button type="button" wire:click="moveExportColumn('{{ $key }}', 1)" @disabled($i === count($exportShown) - 1) title="Later"
                                            class="px-2 py-1.5 text-gray-500 hover:bg-gray-50 border-l border-gray-200 disabled:opacity-30">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                                        </button>
                                        <button type="button" wire:click="removeExportColumn('{{ $key }}')" title="Leave out"
                                            class="px-2 py-1.5 text-gray-300 hover:text-red-600 hover:bg-red-50 border-l border-gray-200">&times;</button>
                                    </div>
                                </li>
                            @empty
                                <li class="py-16 text-center text-sm text-gray-400">No columns left — Reset brings the card's columns back.</li>
                            @endforelse
                        </ol>
                    </div>
                @endif

                {{-- Footer: the file, then Close and Download.
                     Download starts the file, then steps it along a few seconds
                     at a time — photos, then the sheet — showing how far it has
                     got, and fetches it once ready (IdCardExportController). One
                     long request for a whole school's photos ran into the
                     gateway's 60 s and came back as a 504. The download card at
                     the foot of the page stays up while it is made, even if the
                     panel is closed. --}}
                <div class="flex-shrink-0 border-t border-gray-200"
                    x-data="{
                        busy: false, failed: false, done: 0, total: 0, stage: '',
                        get pct() { return this.stage === 'photos' && this.total ? Math.round(this.done * 100 / this.total) : (this.stage === 'sheet' || this.stage === 'ready' ? 100 : 4); },
                        get line() {
                            if (this.stage === 'photos') return 'Fetching photos ' + this.done + ' / ' + this.total;
                            if (this.stage === 'sheet') return 'Writing the sheet…';
                            if (this.stage === 'ready') return 'Downloading…';
                            return 'Starting…';
                        },
                        async run(url, students) {
                            if (this.busy) return;
                            Object.assign(this, { busy: true, failed: false, done: 0, total: 0, stage: 'start' });
                            const card = window.lmsDownload ? window.lmsDownload.start('ID card export') : null;
                            const wait = (ms) => new Promise((ok) => setTimeout(ok, ms));
                            const post = (u, body) => fetch(u, { method: 'POST', credentials: 'same-origin', body: body ? JSON.stringify(body) : undefined, headers: {
                                'Accept': 'application/json', ...(body ? { 'Content-Type': 'application/json' } : {}), 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': @js(csrf_token()),
                            } }).then((r) => { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); });
                            try {
                                // The students ticked go in the body: hundreds of ids are too long for a link.
                                const job = await post(url, students && students.length ? { students: Array.from(students) } : null);
                                let s = { done: 0, total: job.total, stage: job.total ? 'photos' : 'sheet', ready: false };
                                let misses = 0;
                                while (!s.ready) {
                                    Object.assign(this, { done: s.done, total: s.total, stage: s.stage });
                                    try {
                                        s = await post(job.step_url);
                                        misses = 0;
                                        if (s.busy) await wait(1500);
                                    } catch (e) {
                                        if (++misses > 3) throw e;
                                        await wait(2000 * misses);
                                    }
                                }
                                this.stage = 'ready';
                                if (window.lmsDownload) window.lmsDownload.open(job.file_url); else window.location.href = job.file_url;
                                if (card) window.lmsDownload.stop(card);
                            } catch (e) {
                                this.failed = true;
                                if (card) window.lmsDownload.fail(card, 'The ID card export could not be made. Please try again.');
                            }
                            this.busy = false;
                        },
                    }">
                <div x-show="busy" style="display: none" class="h-1 bg-gray-100">
                    <div class="h-full bg-violet-500 transition-all duration-500" x-bind:style="'width:' + pct + '%'"></div>
                </div>
                <div class="px-6 py-3.5 flex flex-wrap items-center justify-between gap-2">
                    {{-- Without photos the zip has nothing to carry: the plain Excel only. --}}
                    <div class="inline-flex items-center rounded-md border border-gray-200 overflow-hidden text-xs">
                        @foreach ($noPhotos
                            ? ['xlsx' => ['Excel (.xlsx)', 'The data alone, without photos']]
                            : ['xlsx' => ['Excel (.xlsx)', 'Photos inside the sheet, one in each row'], 'zip' => ['Excel + photos (.zip)', 'The sheet, and every photo as a file named as the "Photo File Name" column says']] as $f => [$fLabel, $fDesc])
                            <button type="button" wire:click="$set('exportFormat', '{{ $f }}')" wire:key="xf-{{ $f }}" title="{{ $fDesc }}"
                                class="px-2.5 py-1.5 {{ $loop->first ? '' : 'border-l border-gray-200' }} {{ $exportFormat === $f ? 'bg-violet-50 text-violet-700 font-medium' : 'text-gray-600 hover:bg-gray-50' }}">{{ $fLabel }}</button>
                        @endforeach
                    </div>
                    <div class="flex items-center gap-2">
                        <span x-show="busy" style="display: none" class="text-xs text-gray-500 tabular-nums" x-text="line"></span>
                        <span x-show="failed && !busy" style="display: none" class="text-xs text-red-600">Could not make the file — try again.</span>
                        <button wire:click="closeExport" type="button" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">Close</button>
                        @if ($ready && $exportShown && $exportCount > 0)
                            <button type="button" x-on:click="run(@js($exportStartUrl), $wire.exportStudents)" x-bind:disabled="busy"
                                class="px-5 py-2 bg-gray-900 hover:bg-gray-800 disabled:bg-gray-700 disabled:cursor-wait text-white text-sm font-medium rounded-md inline-flex items-center gap-1.5">
                                <svg x-show="!busy" class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" /></svg>
                                <span x-show="busy" style="display: none" class="w-4 h-4 rounded-full border-2 border-white/30 border-t-white animate-spin"></span>
                                <span x-text="busy ? 'Preparing…' : 'Download'">Download</span>
                            </button>
                        @else
                            <span class="px-5 py-2 bg-gray-300 text-white text-sm font-medium rounded-md cursor-not-allowed"
                                title="{{ $downloadHint }}">Download</span>
                        @endif
                    </div>
                </div>
                </div>
            </div>
        </div>
    @endif


    {{-- ══════════════ EDIT SLIDE-IN PANEL ══════════════ --}}
    @if ($showEditModal)
        <div class="fixed inset-x-0 bottom-0 top-16 z-[9999] overflow-hidden">
            <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closeEditModal"></div>
            <div class="absolute top-0 right-0 bottom-0 w-full max-w-md bg-white shadow-2xl flex flex-col" wire:click.stop>

                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold text-gray-900">Edit ID Card</h2>
                        <p class="text-xs text-gray-500 mt-0.5">{{ ucfirst($cardType) }} card — expiry and status</p>
                    </div>
                    <button wire:click="closeEditModal" type="button"
                        class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100 flex-shrink-0">
                        <x-icon name="x-mark" class="h-5 w-5" />
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto">
                    <div class="px-6 py-6 space-y-5">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Expiry Date <span class="text-red-500">*</span></label>
                                <input type="date" wire:model="editExpiryDate"
                                    class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                                @error('editExpiryDate')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Status <span class="text-red-500">*</span></label>
                                <select wire:model="editStatus"
                                    class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                                    <option value="active">Active</option>
                                    <option value="inactive">Inactive</option>
                                </select>
                                @error('editStatus')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                        </div>
                    </div>
                </div>

                <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-end gap-2 flex-shrink-0">
                    <button wire:click="closeEditModal" type="button" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">Cancel</button>
                    <button wire:click="saveEdit" type="button" wire:loading.attr="disabled" wire:target="saveEdit"
                        class="px-5 py-2 bg-gray-900 hover:bg-gray-800 text-white text-sm font-medium rounded-md flex items-center gap-1.5 disabled:opacity-60">
                        <span wire:loading.remove wire:target="saveEdit">Update</span>
                        <span wire:loading wire:target="saveEdit">Saving...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- ══════════════ DELETE MODAL ══════════════ --}}
    @if ($showDeleteModal)
        <div class="lms-cover fixed inset-x-0 bottom-0 top-16 z-[10000] flex items-center justify-center px-4" style="background:rgba(0,0,0,0.45);backdrop-filter:blur(4px);">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-sm p-6 text-center" wire:click.stop>
                <div class="mx-auto flex items-center justify-center h-14 w-14 rounded-full bg-red-100 mb-4">
                    <x-icon name="exclamation-triangle" class="h-7 w-7 text-red-500" />
                </div>
                <h3 class="text-base font-bold text-gray-800 mb-1">Delete ID Card?</h3>
                <p class="text-sm text-gray-500 mb-5">This action cannot be undone.</p>
                <div class="flex justify-center gap-3">
                    <button wire:click="closeDeleteModal" class="px-4 py-2 text-sm border border-gray-300 text-gray-600 rounded-lg hover:bg-gray-50 transition">Cancel</button>
                    <button wire:click="deleteCard" class="px-4 py-2 text-sm bg-red-600 text-white rounded-lg hover:bg-red-700 font-semibold shadow transition">Delete</button>
                </div>
            </div>
        </div>
    @endif
</div>
