<div class="min-h-screen bg-gray-50">
    @include('livewire.super-admin.partials.dash-styles')
    {{-- Analytics' chips (.an-chip) for a school's Analytics / Students. --}}
    @include('livewire.super-admin.partials.home-skin')
    <style>
        .fee-sa-chips { background: transparent; }
        /* A school's page in the panel's teal (2026-11-26), not the old violet. */
        .sa-chip.teal { background: #effaf7; color: #0f766e; }
    </style>
    @php
        // "CLASS 5 (B) · Adm: 26SSIC120328" — the class, its section by the
        // last letter of the name, then the admission number.
        $studentWhere = function (array $row): string {
            $class   = trim((string) ($row['class'] ?? ''));
            $section = ($row['section'] ?? '—') !== '—' ? trim((string) $row['section']) : '';
            $letter  = $section !== '' ? mb_strtoupper(mb_substr($section, -1)) : '';
            $where   = $class !== '' ? $class . ($letter !== '' ? ' (' . $letter . ')' : '') : ($section !== '' ? 'Sec ' . $section : '');

            return ($where !== '' ? $where . ' · ' : '') . 'Adm: ' . ($row['admission_no'] ?? '—');
        };

        // A slide-in hidden the moment its "Yes, save" is pressed, whatever
        // else the page is still loading (wire:loading would wait for that).
        // Saved, it is gone for good; the answer shows it again only when
        // the amount was refused or the save failed.
        $hideOnSave = "{ saving: false, hideFor(method) {
            this.saving = true;
            const off = Livewire.hook('commit', ({ commit, respond }) => {
                if (!commit.calls.some(c => c.method === method)) return;
                off();
                respond(() => this.saving = false);
            });
        } }";
    @endphp

    {{-- ══════════ SKELETONS — a screen that takes longer than .5s to open
         (ListSkeleton::DELAY_MS; wire:loading's .delay.longer is 500ms) shows
         its skeleton until it arrives; a quicker one shows straight away. ══════════ --}}
    @if ($activeView === 'list')
        <div class="hidden" wire:loading.delay.longer.class.remove="hidden" wire:target="selectSchool">
            @include('livewire.super-admin.partials.screen-skeleton-dashboard')
        </div>
    @else
        <div class="hidden" wire:loading.delay.longer.class.remove="hidden" wire:target="backToList">
            @include('livewire.super-admin.partials.list-page-skeleton', \App\Support\ListSkeleton::page('super-admin.fees'))
        </div>
        <div class="hidden" wire:loading.delay.longer.class.remove="hidden" wire:target="openAddFeePanel,openUpdateFeePanel">
            @include('livewire.super-admin.partials.panel-skeleton', ['title' => 'Fee Structure', 'fields' => 6])
        </div>
        <div class="hidden" wire:loading.delay.longer.class.remove="hidden" wire:target="viewPayment">
            @include('livewire.super-admin.partials.panel-skeleton', ['title' => 'Payment', 'width' => 'max-w-xl', 'cols' => 1, 'fields' => 5])
        </div>
        <div class="hidden" wire:loading.delay.longer.class.remove="hidden" wire:target="openEditPayment">
            @include('livewire.super-admin.partials.panel-skeleton', ['title' => 'Edit Payment', 'fields' => 6])
        </div>
        <div class="hidden" wire:loading.delay.longer.class.remove="hidden" wire:target="openPayModal,openMarkPaidModal,openInstallmentPayModal,openMarkInstallmentPaidModal">
            @include('livewire.super-admin.partials.panel-skeleton', ['width' => 'max-w-md', 'cols' => 1, 'fields' => 4, 'z' => 'z-[60]'])
        </div>
    @endif
    <div class="hidden" wire:loading.delay.longer.class.remove="hidden" wire:target="openUpdatePanel,openUpdatePanelForCurrent">
        @include('livewire.super-admin.partials.panel-skeleton', ['title' => 'Update Fee', 'fields' => 6])
    </div>

    {{-- The list and a school's fee page: hidden while the other one's skeleton stands in. --}}
    <div wire:loading.delay.longer.class="hidden" wire:target="selectSchool,backToList">

    {{-- ══════════ LIST VIEW ══════════ --}}
    @if ($activeView === 'list')

        {{-- HEADER — simple inline analytics (Support/Enquiries style) --}}
        <div class="bg-white border-b border-gray-200 sticky top-0 z-50">
            <div class="px-4 sm:px-6 py-3">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 sm:min-h-9">
                    {{-- The session right after the page's name (user's ask of 2026-12-20). --}}
                    <div class="flex items-center gap-3">
                        <h1 class="text-lg sm:text-xl font-bold text-gray-900">Fees</h1>
                        @include('livewire.super-admin.partials.session-switch', ['shown' => $academicYear])
                    </div>
                    {{-- Close enough for the five figures and the button on one line at 1366; narrower, the figures wrap. --}}
                    <div class="flex items-center gap-3">
                        <div class="hidden xl:flex items-center gap-2 text-sm text-gray-500 divide-x divide-gray-200 min-[1360px]:whitespace-nowrap">
                            <span class="pr-2">Students: <strong class="text-gray-800">{{ number_format($totalStudentsAll) }}</strong></span>
                            <span class="px-2">To Collect: <strong class="text-blue-600">₹{{ number_format($totalFeeToCollect, 0) }}</strong></span>
                            <span class="px-2">Collected: <strong class="text-emerald-600">₹{{ number_format($totalFeeCollected, 0) }}</strong></span>
                            <span class="px-2">Remaining: <strong class="text-red-500">₹{{ number_format($totalFeeRemaining, 0) }}</strong></span>
                            <span class="pl-2">Avg/Student: <strong class="text-gray-800">₹{{ number_format($avgFeePerStudent, 0) }}</strong></span>
                        </div>
                        <button wire:click="openUpdatePanel"
                            class="inline-flex items-center gap-1.5 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg shadow-sm transition-colors flex-shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                            <span>Update Fee</span>
                        </button>
                    </div>
                </div>

                {{-- Mobile/Tablet stats --}}
                <div class="flex xl:hidden items-center gap-3 sm:gap-4 text-xs text-gray-500 mt-3 flex-wrap">
                    <span>Students: <strong class="text-gray-800">{{ number_format($totalStudentsAll) }}</strong></span>
                    <span>To Collect: <strong class="text-blue-600">₹{{ number_format($totalFeeToCollect, 0) }}</strong></span>
                    <span>Collected: <strong class="text-emerald-600">₹{{ number_format($totalFeeCollected, 0) }}</strong></span>
                    <span>Remaining: <strong class="text-red-500">₹{{ number_format($totalFeeRemaining, 0) }}</strong></span>
                    <span>Avg/Student: <strong class="text-gray-800">₹{{ number_format($avgFeePerStudent, 0) }}</strong></span>
                </div>
            </div>

            {{-- FILTER BAR — as on Students --}}
            @php
                $sel = 'text-xs min-w-0 max-w-[11rem] bg-white border border-gray-200 rounded-md px-2 py-1 text-gray-700 focus:ring-2 focus:ring-blue-500 focus:border-blue-500';
            @endphp
            <div class="border-t border-gray-200 bg-gray-50 px-4 sm:px-6 py-2" data-filter-bar>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex items-center gap-1 text-xs font-semibold text-gray-600">
                        <svg class="w-3.5 h-3.5 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" />
                        </svg>
                        Filter by:
                    </div>

                    <div class="relative flex-[1_1_8rem] min-w-0 max-w-52">
                        <svg class="w-3.5 h-3.5 text-gray-400 absolute left-2 top-1/2 -translate-y-1/2" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M17 11a6 6 0 11-12 0 6 6 0 0112 0z" /></svg>
                        <input wire:model.live.debounce.300ms="search" type="text" placeholder="Search schools by name or code..."
                            class="text-xs bg-white border border-gray-200 rounded-md pl-7 pr-2.5 py-1 text-gray-700 w-full focus:ring-2 focus:ring-blue-500 focus:border-blue-500">
                    </div>

                    <select wire:model.live="filterOrganization" class="{{ $sel }}">
                        <option value="">All Schools</option>
                        @foreach ($organizations as $org)
                            <option value="{{ $org->id }}">{{ $org->name }}</option>
                        @endforeach
                    </select>

                    <select wire:model.live="filterFeeType" class="{{ $sel }}">
                        <option value="">All Fee Types</option>
                        <option value="per_student">Per Student</option>
                        <option value="one_time">One Time</option>
                    </select>

                    <select wire:model.live="filterBoard" class="{{ $sel }}">
                        <option value="">All Boards</option>
                        @foreach ($boards as $board)
                            <option value="{{ $board }}">{{ $board }}</option>
                        @endforeach
                    </select>

                    @if ($search || $filterOrganization || $filterFeeType || $filterBoard)
                        <button wire:click="clearFilters"
                            class="inline-flex items-center gap-1 px-2 py-1 text-xs font-medium text-red-600 bg-white border border-red-200 rounded-md hover:bg-red-50">
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                            Clear
                        </button>
                    @endif
                </div>
            </div>
        </div>

        @php
            $filtered = $search || $filterOrganization || $filterFeeType || $filterBoard;
            // What reloads the list: while one of these takes longer than a
            // moment, skeleton rows stand in for the rows.
            $reloads  = 'search,filterOrganization,filterFeeType,filterBoard,gotoPage,nextPage,previousPage,clearFilters';
            $th = 'px-3 py-2.5 text-left text-[11px] font-medium text-gray-500 truncate';
            $td = 'px-3 py-3 truncate';
            // Each school's fee for the year, worked out once for the table
            // and the phone cards: the structure, what is to be collected,
            // what has been, and the share.
            $feeOf = $schools->getCollection()->mapWithKeys(function ($school) use ($academicYear) {
                $structure = \App\Models\SuperAdmin\SuperAdminFeeStructure::where('organization_id', $school->id)
                    ->where('academic_year', $academicYear)
                    ->whereIn('fee_type', ['one_time', 'per_student'])
                    ->active()
                    ->first();
                // A fee for active students only is counted on them.
                $kids = $structure?->forActiveOnly() ? $structure->studentCount() : (int) $school->total_students;

                if ($structure && $structure->fee_type === 'one_time') {
                    $expected = !empty($structure->period_amounts)
                        ? (float) array_sum($structure->period_amounts)
                        : (float) ($structure->total_amount ?? ($structure->amount * $school->total_students));
                } elseif ($structure) {
                    $expected = (float) $structure->amount * $kids;
                } else {
                    $expected = 0;
                }

                $collected = (float) \App\Models\SuperAdmin\SuperAdminFeePayment::forOrg($school->id)->forYear($academicYear)->sum('amount');

                return [$school->id => [$structure, $expected, $collected, $expected > 0 ? round($collected / $expected * 100) : 0, $kids]];
            });
        @endphp

        <div class="p-4 sm:p-6 space-y-4">

            {{-- ══════════ DESKTOP TABLE — the Students list's table: S.No, the school (its logo, the
                 code under the name), Board, Fee Type, Amount, Students, Collection; the school's status
                 is the dot beside the row's › button (Manage Fee / Set up Fee). ══════════ --}}
            <div class="hidden md:block rounded-xl border border-gray-200 bg-white shadow-sm">
                <div class="overflow-x-auto xl:overflow-visible rounded-xl">
                    <table class="w-full min-w-[960px] xl:min-w-0 table-fixed text-[13px] text-gray-700">
                        <thead>
                            <tr class="bg-gray-50/80">
                                <th class="pl-4 pr-2 py-2.5 w-14 text-left text-[11px] font-medium text-gray-500 rounded-tl-xl">S.No</th>
                                <th class="{{ $th }} w-[26%]">School</th>
                                <th class="{{ $th }}">Board</th>
                                <th class="{{ $th }} w-[110px]">Fee Type</th>
                                <th class="{{ $th }} w-[130px]">Amount</th>
                                <th class="{{ $th }} w-[80px]">Students</th>
                                <th class="{{ $th }} w-[22%]">Collection</th>
                                <th class="px-2 py-2.5 w-[76px] rounded-tr-xl"><span class="sr-only">Status and open</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 hidden" wire:loading.delay.longer.class.remove="hidden" wire:target="{{ $reloads }}">
                            @include('livewire.super-admin.partials.list-skeleton-rows', ['cols' => \App\Support\ListSkeleton::FEES, 'rows' => 10])
                        </tbody>
                        <tbody class="divide-y divide-gray-100" wire:loading.delay.longer.class="hidden" wire:target="{{ $reloads }}">
                            @forelse ($schools as $index => $school)
                                @php
                                    [$orgStructure, $orgExpected, $orgCollected, $orgPct, $orgKids] = $feeOf[$school->id];
                                    $board = \App\Support\BoardName::short($school->education_board);
                                @endphp
                                <tr wire:key="sa-fee-row-{{ $school->id }}" class="hover:bg-gray-50/70 transition-colors">
                                    <td class="pl-4 pr-2 py-3 text-gray-400 tabular-nums">{{ $schools->firstItem() + $index }}</td>

                                    <td class="{{ $td }}" title="{{ $school->name }}">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            @if ($school->logo)
                                                <img src="{{ $school->logo }}" loading="lazy" alt=""
                                                    class="w-8 h-8 rounded-full object-cover border border-gray-200 flex-shrink-0">
                                            @else
                                                <span class="w-8 h-8 rounded-full bg-gray-100 text-gray-600 text-[11px] font-semibold flex items-center justify-center flex-shrink-0">
                                                    {{ strtoupper(substr($school->name, 0, 1)) }}
                                                </span>
                                            @endif
                                            <div class="min-w-0">
                                                <p class="font-medium text-gray-900 truncate leading-tight">{{ $school->name }}</p>
                                                <p class="text-[11px] text-gray-400 truncate mt-0.5">Code: {{ $school->school_code ?? '—' }}</p>
                                            </div>
                                        </div>
                                    </td>

                                    <td class="{{ $td }}" style="overflow-wrap: normal" title="{{ $board }}">{{ $board ?: '—' }}</td>
                                    {{-- Fee Type as plain text: the plan as it was set (Monthly / One Time / Per Student). --}}
                                    <td class="{{ $td }} {{ $orgStructure ? '' : 'text-gray-400' }}">{{ \App\Support\SuperAdminFeeTotals::planName($orgStructure) }}</td>
                                    {{-- Amount on one line: the figure, then what it is for. --}}
                                    <td class="{{ $td }} tabular-nums">
                                        @if ($orgStructure?->fee_type === 'one_time')
                                            @php $rowAmt = !empty($orgStructure->period_amounts) ? array_sum($orgStructure->period_amounts) : (float) ($orgStructure->total_amount ?? $orgStructure->amount); @endphp
                                            <span class="font-semibold text-gray-800">₹{{ number_format((float) $rowAmt, 0) }}</span>
                                            <span class="text-xs text-gray-400">/ year</span>
                                        @elseif ($orgStructure?->fee_type === 'per_student')
                                            <span class="font-semibold text-gray-800">₹{{ number_format((float) $orgStructure->amount, 0) }}</span>
                                            <span class="text-xs text-gray-400">/ student</span>
                                        @else
                                            <span class="text-gray-400">—</span>
                                        @endif
                                    </td>
                                    <td class="{{ $td }} tabular-nums">
                                        {{ number_format($orgKids) }}
                                        @if ($orgStructure?->forActiveOnly())
                                            <p class="text-[11px] text-gray-400 truncate mt-0.5">active</p>
                                        @endif
                                    </td>
                                    <td class="px-3 py-3">
                                        @if ($orgExpected > 0)
                                            <div class="flex items-center justify-between text-xs mb-1 gap-2">
                                                <span class="text-gray-500 truncate tabular-nums">₹{{ number_format($orgCollected, 0) }} / ₹{{ number_format($orgExpected, 0) }}</span>
                                                <span class="font-semibold tabular-nums {{ $orgPct >= 100 ? 'text-emerald-600' : 'text-gray-600' }}">{{ $orgPct }}%</span>
                                            </div>
                                            <div class="h-1.5 bg-gray-100 rounded-full overflow-hidden">
                                                <div class="h-full rounded-full {{ $orgPct >= 100 ? 'bg-emerald-500' : 'bg-blue-500' }}" style="width: {{ min(100, $orgPct) }}%"></div>
                                            </div>
                                        @else
                                            <span class="text-xs text-gray-400">No fee structure set</span>
                                        @endif
                                    </td>

                                    <td class="px-2 py-3">
                                        @include('livewire.super-admin.partials.list-row-actions', [
                                            'active'  => (bool) $school->status,
                                            'buttons' => true,
                                            'actions' => [
                                                [$orgStructure ? 'Manage Fee' : 'Set up Fee', 'selectSchool(' . (int) $school->id . ')', 'arrow'],
                                            ],
                                        ])
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" class="px-6 py-14 text-center">
                                        <p class="text-gray-500 text-sm">No schools found</p>
                                        @if ($filtered)
                                            <button wire:click="clearFilters" class="mt-2 text-xs text-gray-900 underline underline-offset-2 font-medium">Clear filters</button>
                                        @endif
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @include('livewire.super-admin.partials.list-pagination', ['paginator' => $schools])
            </div>

            {{-- ══════════ MOBILE CARDS (skeleton cards while the list reloads) ══════════ --}}
            <div class="md:hidden space-y-3 hidden" wire:loading.delay.longer.class.remove="hidden" wire:target="{{ $reloads }}">
                @include('livewire.super-admin.partials.list-skeleton-cards', ['cards' => 4])
            </div>
            <div class="md:hidden space-y-3" wire:loading.delay.longer.class="hidden" wire:target="{{ $reloads }}">
                @forelse ($schools as $index => $school)
                    @php
                        [$orgStructure, $orgExpected, $orgCollected, $orgPct, $orgKids] = $feeOf[$school->id];
                        $mActive = (bool) $school->status;
                    @endphp
                    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden" wire:key="sa-fee-card-m-{{ $school->id }}">
                        <div class="flex items-center gap-3 p-4 border-b border-gray-100">
                            <span class="text-xs font-semibold text-gray-400 w-6 text-center tabular-nums flex-shrink-0">{{ $schools->firstItem() + $index }}</span>
                            @if ($school->logo)
                                <img src="{{ $school->logo }}" alt="" class="w-10 h-10 rounded-full object-cover border border-gray-200 flex-shrink-0">
                            @else
                                <div class="w-10 h-10 rounded-full bg-gray-100 flex items-center justify-center flex-shrink-0">
                                    <span class="text-sm font-semibold text-gray-600">{{ strtoupper(substr($school->name, 0, 1)) }}</span>
                                </div>
                            @endif
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-semibold text-gray-900 truncate">{{ $school->name }}</p>
                                <p class="text-xs text-gray-400 truncate">Code: {{ $school->school_code ?? '—' }}</p>
                            </div>
                            <span class="w-2 h-2 rounded-full flex-shrink-0 {{ $mActive ? 'bg-emerald-500' : 'bg-rose-500' }}"
                                title="{{ $mActive ? 'Active' : 'Inactive' }}" role="img" aria-label="{{ $mActive ? 'Active' : 'Inactive' }}"></span>
                        </div>
                        <div class="px-4 py-3 space-y-2">
                            <div class="grid grid-cols-2 gap-2 text-sm">
                                <div>
                                    <p class="text-xs text-gray-400">Fee Type</p>
                                    <p class="{{ $orgStructure ? 'text-gray-700' : 'text-gray-400' }}">{{ \App\Support\SuperAdminFeeTotals::planName($orgStructure) }}</p>
                                </div>
                                <div>
                                    <p class="text-xs text-gray-400">Students</p>
                                    <p class="text-gray-700 font-medium">{{ number_format($orgKids) }}{{ $orgStructure?->forActiveOnly() ? ' active' : '' }}</p>
                                </div>
                            </div>
                            @if ($orgExpected > 0)
                                <div>
                                    <div class="flex items-center justify-between text-xs mb-1">
                                        <span class="text-gray-500">₹{{ number_format($orgCollected, 0) }} / ₹{{ number_format($orgExpected, 0) }}</span>
                                        <span class="font-semibold {{ $orgPct >= 100 ? 'text-emerald-600' : 'text-gray-600' }}">{{ $orgPct }}%</span>
                                    </div>
                                    <div class="h-1.5 bg-gray-100 rounded-full overflow-hidden">
                                        <div class="h-full rounded-full {{ $orgPct >= 100 ? 'bg-emerald-500' : 'bg-blue-500' }}" style="width: {{ min(100, $orgPct) }}%"></div>
                                    </div>
                                </div>
                            @else
                                <p class="text-xs text-gray-400">No fee structure set</p>
                            @endif
                        </div>
                        <div class="border-t border-gray-100">
                            <button wire:click="selectSchool({{ $school->id }})" class="w-full inline-flex items-center justify-center gap-1 py-2.5 text-xs font-medium text-blue-600 hover:bg-blue-50">
                                {{ $orgStructure ? 'Manage Fee' : 'Set up Fee' }}
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                            </button>
                        </div>
                    </div>
                @empty
                    <div class="bg-white rounded-xl border border-gray-200 p-8 text-center">
                        <p class="text-gray-500 text-sm">No schools found</p>
                        @if ($filtered)
                            <button wire:click="clearFilters" class="mt-3 text-sm text-gray-900 underline underline-offset-2 font-medium">Clear filters</button>
                        @endif
                    </div>
                @endforelse

                @if ($schools->hasPages())
                    <div class="flex items-center justify-between bg-white rounded-xl border border-gray-200 px-4 py-3">
                        <p class="text-xs text-gray-500">{{ $schools->firstItem() }}–{{ $schools->lastItem() }} of {{ number_format($schools->total()) }}</p>
                        <div class="flex items-center gap-1.5">
                            @if (!$schools->onFirstPage())
                                <button wire:click="previousPage" class="h-8 px-3 text-xs text-gray-700 border border-gray-200 rounded-lg hover:bg-gray-50">Previous</button>
                            @endif
                            <span class="inline-flex items-center justify-center min-w-8 h-8 px-2 text-xs bg-gray-900 text-white rounded-lg">{{ $schools->currentPage() }}</span>
                            @if ($schools->hasMorePages())
                                <button wire:click="nextPage" class="h-8 px-3 text-xs text-gray-700 border border-gray-200 rounded-lg hover:bg-gray-50">Next</button>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        </div>
    @endif

    {{-- ══════════ SCHOOL DETAIL VIEW ══════════
         In the Super Admin Home's look (2026-11-09): KPI cards with their
         sparkline and change, the year's collection as a teal area chart
         beside a donut of who has paid, a dark Who Pays card (the school —
         marked paid here — or each student in the app), the fee and its
         progress, then Payments and the Students / Months list as Home's
         tables. Same figures, lists and actions as before. --}}
    @if ($activeView === 'school' && $selectedSchool)
        @php
            $inr        = fn ($v) => '₹' . number_format((float) $v, 0);
            $short      = fn ($v) => \App\Support\DashboardChart::inrShort((float) $v);
            $dStructure = $this->detailStructure();
            $dPeriods   = $this->detailPeriods($dStructure);
            $dCounts    = $this->detailCounts($dStructure, $dPeriods);
            $dPlan      = \App\Support\SuperAdminFeeTotals::planName($dStructure);
            $dUnit      = $dCounts['unit'];
            $dDue       = $dCounts['partial'] + $dCounts['pending'];
            $dPaidPct   = $dCounts['total'] > 0 ? round($dCounts['paid'] / $dCounts['total'] * 100) : 0;
            $dStats     = $schoolStats + ['total_students' => 0, 'total_to_collect' => 0, 'collected' => 0, 'remaining' => 0, 'avg_per_student' => 0, 'collection_pct' => 0, 'fy_monthly_chart' => [], 'fy_monthly_count' => []];
            $dCollect   = $this->collectFacts($dStructure);
            $byStudent  = $dCollect['mode'] === 'student';
            $dActive    = (bool) $dStructure?->forActiveOnly();
            $units      = fn (int $n) => number_format($n) . ' ' . $dUnit . ($n === 1 ? '' : 's');

            // April → March of the year shown; the months so far drive the
            // sparklines and this month's change.
            $fyStart  = (int) explode('-', $academicYear)[0];
            $fyLabels = $fyData = $fyCount = [];
            $nowIdx   = 11;
            for ($i = 0; $i < 12; $i++) {
                $m          = \Illuminate\Support\Carbon::create($fyStart, 4, 1)->addMonthsNoOverflow($i);
                $fyLabels[] = $m->format('M y');
                $fyData[]   = (float) ($dStats['fy_monthly_chart'][$m->year . '-' . $m->month] ?? 0);
                $fyCount[]  = (int) ($dStats['fy_monthly_count'][$m->year . '-' . $m->month] ?? 0);
                if ($m->isSameMonth(now())) {
                    $nowIdx = $i;
                }
            }
            if (now()->lt(\Illuminate\Support\Carbon::create($fyStart, 4, 1))) {
                $nowIdx = 0;
            }
            $fyTotal   = array_sum($fyData);
            $soFar     = array_slice($fyData, 0, $nowIdx + 1);
            $cumulated = [];
            foreach ($soFar as $v) {
                $cumulated[] = (end($cumulated) ?: 0) + $v;
            }
            $leftSeries = array_map(fn ($c) => max(0, (float) $dStats['total_to_collect'] - $c), $cumulated);
            $thisMonth  = $fyData[$nowIdx] ?? 0;
            $lastMonth  = $nowIdx > 0 ? ($fyData[$nowIdx - 1] ?? 0) : 0;
            $fyPeak     = $fyTotal > 0 ? array_search(max($fyData), $fyData, true) : -1;

            $pill = [
                'paid'    => ['Paid', 'bg-emerald-50 text-emerald-700', '#10b981'],
                'partial' => ['Part paid', 'bg-amber-50 text-amber-700', '#f59e0b'],
                'pending' => ['Pending', 'bg-rose-50 text-rose-600', '#f43f5e'],
            ];
            $modeName = fn ($m) => ['upi' => 'UPI'][$m] ?? ($m ? ucwords(str_replace('_', ' ', $m)) : '—');

            // The line stops at this month: the months still to come are not ₹0.
            $feeCharts = ['fee' => [
                'labels' => $fyLabels,
                'data'   => array_map(fn ($v, $i) => $i <= $nowIdx ? $v : null, $fyData, array_keys($fyData)),
                'peak'   => (int) $fyPeak,
            ]];
        @endphp

        {{-- The chart's figures: refreshed by every re-render, read again after it. --}}
        <div class="hidden" data-sa-charts="saFeeSchool" data-payload="{{ json_encode($feeCharts) }}"></div>

        {{-- ══════════════════════════════ HEADER ══════════════════════════════ --}}
        <div class="bg-white border-b border-gray-200 px-4 sm:px-6 py-3">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 sm:min-h-9">
                <div class="flex items-center gap-3 min-w-0">
                    <button wire:click="backToList"
                        class="flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg border border-gray-200 text-gray-500 hover:text-gray-800 hover:bg-gray-50 text-sm transition-colors flex-shrink-0">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                        </svg>
                        <span class="hidden sm:inline">Back</span>
                    </button>
                    @if ($selectedSchool->logo)
                        <img src="{{ $selectedSchool->logo }}" alt="" class="w-9 h-9 rounded-xl object-cover border border-gray-100 flex-shrink-0">
                    @else
                        <span class="w-9 h-9 rounded-xl bg-teal-50 text-teal-700 flex items-center justify-center text-sm font-semibold flex-shrink-0">{{ strtoupper(mb_substr($selectedSchool->name, 0, 1)) }}</span>
                    @endif
                    <div class="min-w-0 sm:flex sm:items-baseline sm:gap-2">
                        <h1 class="min-w-0 text-lg sm:text-xl font-bold text-gray-900 truncate">{{ $selectedSchool->name }}</h1>
                        {{-- Short of room, this line gives way before the school's name does. --}}
                        <p class="min-w-0 text-xs text-gray-400 mt-0.5 sm:mt-0 truncate" style="flex-shrink: 1000">
                            {{ $dStructure ? $dPlan . ($dStructure->fee_label ? ' · ' . $dStructure->fee_label : '') . ' · ' : '' }}{{ $academicYear }}
                        </p>
                    </div>
                    {{-- The session right after the page's name (user's ask of 2026-12-20). --}}
                    @include('livewire.super-admin.partials.session-switch', ['shown' => $academicYear])
                </div>

                <div class="flex items-center gap-2 flex-shrink-0">
                    @if ($currentFeeType)
                        {{-- Record / edit payments (the Update Fee panel) … --}}
                        <button wire:click="openUpdatePanelForCurrent"
                            class="inline-flex items-center gap-1.5 px-3 py-[7px] text-sm font-medium text-gray-700 bg-white border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" />
                            </svg>
                            Update Fee
                        </button>
                        {{-- … and the fee structure itself. --}}
                        <button wire:click="openUpdateFeePanel"
                            class="inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium text-white bg-violet-600 rounded-lg hover:bg-violet-700 transition-colors">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg>
                            Edit Fee
                        </button>
                    @else
                        <button wire:click="openAddFeePanel"
                            class="inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium text-white bg-violet-600 rounded-lg hover:bg-violet-700 transition-colors">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                            Add Fee
                        </button>
                    @endif
                </div>
            </div>
        </div>

        {{-- ═══════════════ CHIPS — as on Analytics (2026-11-26) ═══════════════
             A per-student school's page in two: Analytics (its figures, cards
             and payments) and Students (class by class, then who has paid,
             picked by class and status). --}}
        @php
            $hasStudentsTab = $dStructure?->fee_type === 'per_student';
            $onStudents     = $hasStudentsTab && $activeTab === 'students';
        @endphp
        @if ($hasStudentsTab)
            <nav class="sa-skin an-chips fee-sa-chips" aria-label="Fee sections">
                @foreach (['analytics' => ['Analytics', 'chart-bar'], 'students' => ['Students', 'user-group']] as $key => [$label, $icon])
                    @php $chipOn = ($onStudents ? 'students' : 'analytics') === $key; @endphp
                    <button type="button" wire:click="setTab('{{ $key }}')" class="an-chip {{ $chipOn ? 'on' : '' }}" aria-pressed="{{ $chipOn ? 'true' : 'false' }}">
                        <x-icon name="{{ $icon }}" /> {{ $label }}
                        @if ($key === 'students')
                            <span class="n">{{ number_format($dCounts['total']) }}</span>
                        @endif
                    </button>
                @endforeach
            </nav>
        @endif

        <div class="p-4 sm:p-6 {{ $hasStudentsTab ? 'pt-4 sm:pt-5' : '' }} space-y-5" wire:loading.delay.class="opacity-60 pointer-events-none" wire:target="setTab">

        @if (!$onStudents)
            {{-- ═══════════════ KPIs — figure, sparkline of the year so far, change ═══════════════ --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5">
                @include('livewire.super-admin.partials.dash-kpi', [
                    'label' => 'Collected', 'value' => $inr($dStats['collected']), 'icon' => 'banknotes', 'color' => 'teal',
                    'series' => $soFar, 'trend' => \App\Support\DashboardChart::trend((float) $thisMonth, (float) $lastMonth),
                    'sub' => $dStats['collection_pct'] . '% of ' . $inr($dStats['total_to_collect']) . ' · ' . $academicYear,
                ])
                @include('livewire.super-admin.partials.dash-kpi', [
                    'label' => 'To Collect', 'value' => $inr($dStats['total_to_collect']), 'icon' => 'currency-rupee', 'color' => 'teal',
                    'series' => $cumulated, 'trend' => null, 'flat' => false,
                    'sub' => $dStructure
                        ? ($dStructure->fee_type === 'per_student'
                            ? $inr($dStructure->amount) . ' × ' . number_format($dStats['total_students']) . ($dActive ? ' active' : '') . ' students'
                            : $dPlan . ' · ' . $academicYear)
                        : 'No fee set',
                ])
                @include('livewire.super-admin.partials.dash-kpi', [
                    'label' => 'Remaining', 'value' => $inr($dStats['remaining']), 'icon' => 'clock', 'color' => 'rose',
                    'series' => $leftSeries, 'trend' => null, 'flat' => false,
                    'sub' => $dCounts['total'] > 0 ? $units($dDue) . ' still due' : '—',
                ])
                @include('livewire.super-admin.partials.dash-kpi', [
                    'label' => $dUnit === 'student' ? 'Students Paid' : ($dUnit === 'month' ? 'Months Paid' : 'Fee Paid'),
                    'value' => number_format($dCounts['paid']) . ' / ' . number_format($dCounts['total']), 'icon' => 'user-group', 'color' => 'teal',
                    'series' => array_slice($fyCount, 0, $nowIdx + 1), 'trend' => null, 'flat' => false,
                    'sub' => number_format($dCounts['partial']) . ' part paid · ' . number_format($dCounts['pending']) . ' pending',
                ])
            </div>

            {{-- ═══════════════ Fee collection (area) + who has paid (donut) ═══════════════ --}}
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">
                <div class="sa-card p-5 xl:col-span-2 min-w-0">
                    <div class="flex flex-wrap items-start justify-between gap-3 mb-5">
                        <div>
                            <h3 class="sa-card-title">Fee Collection</h3>
                            <p class="sa-card-sub">Money received month by month · {{ $fyLabels[0] }} – {{ end($fyLabels) }}</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="sa-chip teal"><span class="sa-dot" style="background:#0d9488"></span>{{ $short($fyTotal) }} this year</span>
                            @if ($dStats['remaining'] > 0.5)
                                <span class="sa-chip" style="background:#fef2f2;color:#b91c1c">{{ $short($dStats['remaining']) }} pending</span>
                            @endif
                        </div>
                    </div>
                    <div class="h-64 relative" wire:ignore wire:key="chart-saFeeSchoolChart">
                        <canvas id="saFeeSchoolChart"></canvas>
                    </div>
                    <dl class="mt-5 pt-4 border-t border-gray-100 grid grid-cols-2 sm:grid-cols-4 gap-4 text-sm">
                        @foreach ([
                            ['Collected', $inr($dStats['collected']), 'text-gray-900'],
                            ['Remaining', $inr($dStats['remaining']), $dStats['remaining'] > 0.5 ? 'text-rose-600' : 'text-gray-900'],
                            ['This month', $inr($thisMonth), 'text-gray-900'],
                            ['Avg / student', $inr($dStats['avg_per_student']), 'text-gray-900'],
                        ] as [$label, $val, $tone])
                            <div class="min-w-0">
                                <dt class="text-xs text-gray-400">{{ $label }}</dt>
                                <dd class="mt-0.5 font-semibold tabular-nums truncate {{ $tone }}">{{ $val }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>

                <div class="sa-card p-5 min-w-0">
                    <div class="flex items-start justify-between gap-3 mb-5">
                        <div>
                            <h3 class="sa-card-title">{{ $dUnit === 'student' ? 'Students Paid' : ($dUnit === 'month' ? 'Months Paid' : 'Fee Paid') }}</h3>
                            <p class="sa-card-sub">{{ $dCounts['total'] > 0 ? $dPaidPct . '% paid in full' : 'No fee set yet' }}</p>
                        </div>
                    </div>
                    @if ($dCounts['total'] > 0)
                        @include('livewire.super-admin.partials.dash-donut', [
                            'segments' => [
                                ['label' => 'Paid', 'value' => $dCounts['paid'], 'color' => '#0d9488'],
                                ['label' => 'Part paid', 'value' => $dCounts['partial'], 'color' => '#99e0d3'],
                                ['label' => 'Pending', 'value' => $dCounts['pending'], 'color' => '#e5e7eb'],
                            ],
                            'center' => number_format($dCounts['paid']) . '/' . number_format($dCounts['total']), 'centerLabel' => 'Paid',
                            'size' => 148, 'legend' => true, 'format' => fn ($v) => number_format((int) $v),
                        ])
                    @else
                        <div class="py-14 text-center">
                            <p class="text-sm text-gray-400">No fee structure set yet.</p>
                            <button wire:click="openAddFeePanel" class="mt-3 text-sm font-semibold text-teal-700 hover:text-teal-900">Add Fee →</button>
                        </div>
                    @endif
                </div>
            </div>

            {{-- ═══════════════ Who pays · the fee · its progress ═══════════════
                 Three white cards alike (2026-11-26, the user's ask: Who Pays was
                 a dark card): a title row with its icon or link, then the
                 figures as label · value rows split by hairlines, teal for
                 what is done, rose for what is still due. --}}
            <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
                <div class="sa-card p-5 min-w-0 flex flex-col">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="sa-card-title">Who Pays</h3>
                            <p class="sa-card-sub">How this school's fee is collected</p>
                        </div>
                        <span class="w-9 h-9 rounded-xl bg-teal-50 text-teal-700 flex items-center justify-center flex-shrink-0">
                            <x-icon name="{{ $byStudent ? 'device-phone-mobile' : 'building-library' }}" class="w-4 h-4" />
                        </span>
                    </div>

                    @if ($dCollect['per_student'])
                        {{-- The switch: the school, or each student in the app. --}}
                        <div class="mt-4 grid grid-cols-2 gap-1 p-1 rounded-full bg-gray-100 text-sm" role="group" aria-label="Who pays">
                            @foreach (['school' => 'School', 'student' => 'Students'] as $mode => $label)
                                <button type="button" wire:click="confirmCollectFrom('{{ $mode }}')" aria-pressed="{{ $dCollect['mode'] === $mode ? 'true' : 'false' }}"
                                    class="h-8 px-3 rounded-full font-medium transition-colors {{ $dCollect['mode'] === $mode ? 'bg-white text-teal-700 shadow-sm ring-1 ring-black/5' : 'text-gray-500 hover:text-gray-800' }}">
                                    {{ $label }}
                                </button>
                            @endforeach
                        </div>
                    @endif

                    <p class="mt-4 text-[15px] font-semibold text-gray-900 leading-snug">{{ $byStudent ? 'Each student pays in the app' : 'The school pays' }}</p>
                    <p class="text-xs text-gray-500 mt-1 leading-relaxed">
                        @if ($byStudent)
                            Students see a payment screen with Pay Now (PhonePe) when they open the app. Until a student pays, their fee cannot be submitted and their attendance cannot be marked.
                        @elseif ($dCollect['per_student'])
                            The school pays SuperLMS for its students — mark it paid here as the money comes. Its students use the app as usual meanwhile.
                        @elseif ($dStructure)
                            The school pays its {{ strtolower($dPlan) }} fee — mark it paid here as the money comes.
                        @else
                            Set a fee for this school first.
                        @endif
                    </p>

                    <dl class="mt-4 divide-y divide-gray-100 border-t border-gray-100 text-sm">
                        @if ($byStudent)
                            <div class="flex items-center justify-between gap-2 py-2.5">
                                <dt class="flex items-center gap-2 text-gray-500"><span class="sa-dot" style="background:#0d9488"></span>Paid in the app</dt>
                                <dd class="font-semibold text-gray-900 tabular-nums">{{ number_format($dCollect['online']) }} · {{ $inr($dCollect['online_amount']) }}</dd>
                            </div>
                            @if ($dStructure->pay_from)
                                <div class="flex items-center justify-between gap-2 py-2.5">
                                    <dt class="flex items-center gap-2 text-gray-500"><span class="sa-dot" style="background:#f59e0b"></span>Payment screen {{ $dStructure->payStarted() ? 'since' : 'starts' }}</dt>
                                    <dd class="font-semibold text-gray-900 tabular-nums">{{ $dStructure->pay_from->format('d M Y') }}</dd>
                                </div>
                            @endif
                            <div class="flex items-center justify-between gap-2 py-2.5">
                                <dt class="flex items-center gap-2 text-gray-500"><span class="sa-dot" style="background:#f43f5e"></span>Locked till they pay</dt>
                                <dd class="font-semibold text-rose-600 tabular-nums">{{ number_format($dCollect['locked']) }} {{ $dCollect['locked'] === 1 ? 'student' : 'students' }}</dd>
                            </div>
                        @else
                            <div class="flex items-center justify-between gap-2 py-2.5">
                                <dt class="flex items-center gap-2 text-gray-500"><span class="sa-dot" style="background:#0d9488"></span>Marked paid</dt>
                                <dd class="font-semibold text-gray-900 tabular-nums">{{ $units($dCounts['paid']) }}</dd>
                            </div>
                            <div class="flex items-center justify-between gap-2 py-2.5">
                                <dt class="flex items-center gap-2 text-gray-500"><span class="sa-dot" style="background:#f43f5e"></span>Still to mark</dt>
                                <dd class="font-semibold {{ $dDue > 0 ? 'text-rose-600' : 'text-gray-900' }} tabular-nums">{{ $units($dDue) }}</dd>
                            </div>
                        @endif
                    </dl>

                    @if ($currentFeeType && !$byStudent)
                        <div class="mt-auto pt-4">
                            <button wire:click="openUpdatePanelForCurrent"
                                class="w-full inline-flex items-center justify-center gap-1.5 h-10 px-4 text-sm font-semibold text-white bg-teal-600 rounded-full hover:bg-teal-700 transition-colors">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                                Mark as Paid
                            </button>
                        </div>
                    @endif
                </div>

                <div class="sa-card p-5 min-w-0 flex flex-col">
                    <div class="flex items-start justify-between gap-3 mb-4">
                        <div class="min-w-0">
                            <h3 class="sa-card-title">Fee Structure</h3>
                            <p class="sa-card-sub">{{ $academicYear }}</p>
                        </div>
                        @if ($currentFeeType)
                            <button wire:click="openUpdateFeePanel" class="text-xs font-semibold text-teal-700 hover:text-teal-900 whitespace-nowrap">Edit →</button>
                        @endif
                    </div>

                    @if ($feeStructures->count())
                        <div class="space-y-4">
                            @foreach ($feeStructures as $fs)
                                @php
                                    $schoolKids = $dStats['total_students'];
                                    $fsStudents = $fs->fee_type === 'class_wise'
                                        ? \App\Models\Student\StudentDetail::where('organization_id', $selectedSchool->id)->where('standard_id', $fs->standard_id)->count()
                                        : $schoolKids;
                                    $fsExpected = \App\Support\SuperAdminFeeTotals::expected($fs, $schoolKids, $fsStudents);
                                    $fsAmount   = match (true) {
                                        $fs->fee_type === 'per_student' => $inr($fs->amount) . ' / student',
                                        $fs->fee_type === 'one_time'    => $inr($fsExpected) . ' / year',
                                        default                         => $inr($fs->amount) . ' / student',
                                    };
                                @endphp
                                <dl class="divide-y divide-gray-100 border-t border-gray-100 text-sm">
                                    @foreach (array_filter([
                                        ['Fee Type', $fs->fee_type === 'class_wise' ? ($fs->standard?->name ?? 'Class') : \App\Support\SuperAdminFeeTotals::planName($fs)],
                                        $fs->fee_label ? ['Label', $fs->fee_label] : null,
                                        ['Amount', $fsAmount],
                                        $fs->fee_type === 'per_student' ? ['Applies to', $fs->forActiveOnly() ? 'Active students' : 'All students'] : null,
                                        ['Students', number_format($fsStudents)],
                                        $fs->fee_type === 'per_student' ? ['Who pays', \App\Support\FeeAccess::collectFrom($fs) === 'student' ? 'Students, in the app' : 'The school'] : null,
                                    ]) as [$label, $val])
                                        <div class="flex items-baseline justify-between gap-3 py-2.5">
                                            <dt class="text-gray-500">{{ $label }}</dt>
                                            <dd class="font-semibold text-gray-900 text-right tabular-nums truncate">{{ $val }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            @endforeach
                        </div>
                    @else
                        <div class="flex-1 flex flex-col items-center justify-center text-center py-8">
                            <p class="text-sm text-gray-400">No fee structure set yet.</p>
                            <button wire:click="openAddFeePanel" class="mt-3 text-sm font-semibold text-teal-700 hover:text-teal-900">Add Fee →</button>
                        </div>
                    @endif
                </div>

                {{-- Collection: the share collected as one figure and its bar,
                     then the same label · value rows as the Fee Structure. --}}
                @php $colPct = min(100, max(0, (float) $dStats['collection_pct'])); @endphp
                <div class="sa-card p-5 min-w-0 flex flex-col md:col-span-2 xl:col-span-1">
                    <div class="flex items-start justify-between gap-3 mb-4">
                        <div class="min-w-0">
                            <h3 class="sa-card-title">Collection</h3>
                            <p class="sa-card-sub">{{ $academicYear }}</p>
                        </div>
                        <span class="w-9 h-9 rounded-xl bg-teal-50 text-teal-700 flex items-center justify-center flex-shrink-0">
                            <x-icon name="chart-pie" class="w-4 h-4" />
                        </span>
                    </div>
                    <div class="flex items-end justify-between gap-3">
                        <p class="text-[28px] leading-none font-semibold text-gray-900 tabular-nums">{{ $dStats['collection_pct'] }}%</p>
                        <p class="text-xs text-gray-500 text-right tabular-nums">{{ $inr($dStats['collected']) }} of {{ $inr($dStats['total_to_collect']) }}</p>
                    </div>
                    <div class="mt-3 h-2 rounded-full bg-gray-100 overflow-hidden" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ round($colPct) }}">
                        <div class="h-2 rounded-full bg-teal-600" style="width: {{ $colPct }}%"></div>
                    </div>
                    <dl class="mt-4 divide-y divide-gray-100 border-t border-gray-100 text-sm">
                        @foreach (array_filter([
                            [$dActive ? 'Active students' : 'Students', number_format($dStats['total_students']), 'text-gray-900'],
                            ['Payments', number_format(array_sum($fyCount)), 'text-gray-900'],
                            ['Remaining', $inr($dStats['remaining']), $dStats['remaining'] > 0.5 ? 'text-rose-600' : 'text-gray-900'],
                            // Money nobody owes yet (of deleted students, or above a fee made smaller): it goes to what is due next.
                            ($dStats['carried'] ?? 0) > 0.005 ? ['Carried', $inr($dStats['carried']), 'text-amber-600'] : ['Avg / student', $inr($dStats['avg_per_student']), 'text-gray-900'],
                        ]) as [$label, $val, $ink])
                            <div class="flex items-baseline justify-between gap-3 py-2.5">
                                <dt class="text-gray-500">{{ $label }}</dt>
                                <dd class="font-semibold {{ $ink }} text-right tabular-nums truncate">{{ $val }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            </div>

            {{-- ═══════════════════════════════ PAYMENTS ═══════════════════════════════
                 Each time money came this year (Update Fee's Amount Received,
                 Record, Mark Paid, a student's own payment in the app), newest
                 first — Date, Amount, Mode, what it was for, Remark; View, and
                 Edit in the Amount Received form. --}}
            @php $dPay = $this->schoolPayments(); @endphp
            <div class="sa-card min-w-0 overflow-hidden">
                <div class="px-5 pt-5 pb-3 flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h3 class="sa-card-title">Payments</h3>
                        <p class="sa-card-sub">{{ $academicYear }} · newest first</p>
                    </div>
                    <span class="sa-chip teal">{{ number_format($dPay['count']) }} {{ $dPay['count'] === 1 ? 'payment' : 'payments' }} · {{ $inr($dPay['total']) }}</span>
                </div>

                @if ($dPay['count'] === 0)
                    <p class="px-5 pb-10 pt-6 text-center text-sm text-gray-400 border-t border-gray-100">No payments yet — an amount saved in Update Fee{{ $byStudent ? ', or a student paying in the app,' : '' }} shows here.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm min-w-[720px]">
                            <thead class="text-gray-400 text-[11px] uppercase tracking-wide">
                                <tr class="border-y border-gray-100 bg-gray-50/60">
                                    <th class="px-5 py-2.5 text-left font-medium w-12">S.No</th>
                                    <th class="px-3 py-2.5 text-left font-medium">Date</th>
                                    <th class="px-3 py-2.5 text-right font-medium">Amount</th>
                                    <th class="px-3 py-2.5 text-left font-medium">Mode</th>
                                    <th class="px-3 py-2.5 text-left font-medium">For</th>
                                    <th class="px-3 py-2.5 text-left font-medium">Remark</th>
                                    <th class="px-5 py-2.5 text-center font-medium">Actions</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($dPay['rows'] as $i => $pay)
                                    <tr class="hover:bg-gray-50/70" wire:key="sa-fee-payment-{{ $pay->id }}">
                                        <td class="px-5 py-3 text-gray-400 tabular-nums">{{ $i + 1 }}</td>
                                        <td class="px-3 py-3 text-gray-700 whitespace-nowrap">{{ $pay->payment_date?->format('d M Y') ?? '—' }}</td>
                                        <td class="px-3 py-3 text-right font-semibold text-gray-900 tabular-nums whitespace-nowrap">{{ $inr($pay->amount) }}</td>
                                        <td class="px-3 py-3 whitespace-nowrap">
                                            <span class="inline-flex items-center gap-1.5 text-xs font-medium px-2 py-0.5 rounded-full {{ $pay->payment_mode === 'online' ? 'bg-teal-50 text-teal-700' : 'bg-gray-100 text-gray-600' }}">{{ $modeName($pay->payment_mode) }}</span>
                                        </td>
                                        <td class="px-3 py-3 text-gray-700">
                                            <span class="block truncate max-w-[14rem]" title="{{ $pay->label ?: $selectedSchool->name }}">{{ $pay->label ?: $selectedSchool->name }}</span>
                                        </td>
                                        <td class="px-3 py-3 text-gray-500">
                                            <span class="block truncate max-w-[16rem]" title="{{ $pay->remark }}">{{ $pay->remark ?: '—' }}</span>
                                        </td>
                                        <td class="px-5 py-3">
                                            <div class="flex items-center justify-center gap-1">
                                                <button wire:click="viewPayment({{ $pay->id }})" title="View"
                                                    class="p-1.5 text-teal-600 hover:bg-teal-50 rounded-lg transition-colors">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                                    </svg>
                                                </button>
                                                <button wire:click="openEditPayment({{ $pay->id }})" title="Edit"
                                                    class="p-1.5 text-amber-600 hover:bg-amber-50 rounded-lg transition-colors">
                                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                                    </svg>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    @if ($dPay['count'] > $dPay['rows']->count())
                        <div class="px-5 py-3 border-t border-gray-100 text-center">
                            <button wire:click="showMorePayments" class="text-xs font-semibold text-teal-700 hover:text-teal-900">
                                Show more ({{ number_format($dPay['count'] - $dPay['rows']->count()) }} more)
                            </button>
                        </div>
                    @endif
                @endif
            </div>

        @endif

            {{-- ═══════════════════ STUDENTS TAB (per student) ═══════════════════
                 In Analytics' look (2026-11-26): the classes on the left — each
                 with its paid / total, a bar of paid and part paid, and what is
                 still due; a tap picks the class — and the students on the
                 right, picked by class, section and status (the status chips
                 count the class picked). The MONTHS of a monthly / one time
                 fee stay on the Analytics page, under Payments. --}}
            @if ($onStudents)
                @php
                    $vfRows    = $this->viewFeeStudents();
                    $vfCounts  = $this->viewFeeStatusCounts();
                    $vfClasses = $this->viewFeeClasses();
                    $vfSel     = 'text-xs min-w-0 max-w-[13rem] bg-white border border-gray-200 rounded-lg px-2.5 py-1.5 text-gray-700 focus:ring-2 focus:ring-teal-500 focus:border-teal-500 disabled:bg-gray-50 disabled:text-gray-400';
                    $vfAll     = ['students' => 0, 'paid' => 0, 'partial' => 0, 'pending' => 0, 'collected' => 0.0, 'due' => 0.0];
                    foreach ($vfClasses as $c) {
                        foreach ($vfAll as $k => $_) {
                            $vfAll[$k] += $c[$k];
                        }
                    }
                    $vfPicked    = (string) $viewFeeStandardId;
                    $vfClassName = $vfPicked !== '' ? (collect($vfClasses)->firstWhere('id', (int) $vfPicked)['name'] ?? $viewStandards->firstWhere('id', (int) $vfPicked)?->name) : null;
                    $vfStatuses  = [
                        ''        => ['All', 'all', '#94a3b8', 'bg-teal-50 border-teal-300 text-teal-800'],
                        'paid'    => ['Paid', 'paid', '#10b981', 'bg-emerald-50 border-emerald-300 text-emerald-800'],
                        'partial' => ['Part paid', 'partial', '#f59e0b', 'bg-amber-50 border-amber-300 text-amber-800'],
                        'pending' => ['Pending', 'pending', '#f43f5e', 'bg-rose-50 border-rose-300 text-rose-700'],
                    ];
                @endphp
                <div class="grid grid-cols-1 xl:grid-cols-[300px_minmax(0,1fr)] gap-5 items-start">

                    {{-- Classes: all of them first, then class by class in the school's order. --}}
                    <div class="sa-card min-w-0 overflow-hidden" data-fee-classes>
                        <div class="px-5 pt-5 pb-3">
                            <h3 class="sa-card-title">Classes</h3>
                            <p class="sa-card-sub">Tap a class to see its students</p>
                        </div>
                        <div class="border-t border-gray-100 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-1">
                            @foreach (array_merge([['id' => '', 'name' => 'All Classes'] + $vfAll], $vfClasses) as $c)
                                @php
                                    $cId    = $c['id'] === null ? null : (string) $c['id'];
                                    $cOn    = $cId !== null && $cId === $vfPicked;
                                    $cPaid  = $c['students'] > 0 ? $c['paid'] / $c['students'] * 100 : 0;
                                    $cPart  = $c['students'] > 0 ? $c['partial'] / $c['students'] * 100 : 0;
                                @endphp
                                <button type="button"
                                    @if ($cId !== null) wire:click="$set('viewFeeStandardId', '{{ $cId }}')" @else disabled @endif
                                    wire:key="sa-fee-class-{{ $cId ?? 'none' }}"
                                    aria-pressed="{{ $cOn ? 'true' : 'false' }}"
                                    class="relative w-full text-left px-5 py-3 border-b border-gray-100 transition-colors disabled:cursor-default {{ $cOn ? 'bg-teal-50/70' : 'hover:bg-gray-50' }}">
                                    @if ($cOn)
                                        <span class="absolute left-0 top-2 bottom-2 w-[3px] rounded-r-full bg-teal-600" aria-hidden="true"></span>
                                    @endif
                                    <span class="flex items-baseline justify-between gap-3">
                                        <span class="min-w-0 truncate text-sm font-medium {{ $cOn ? 'text-teal-800' : 'text-gray-800' }}">{{ $c['name'] }}</span>
                                        <span class="flex-shrink-0 text-xs text-gray-500 tabular-nums"><b class="font-semibold text-gray-900">{{ number_format($c['paid']) }}</b> / {{ number_format($c['students']) }} paid</span>
                                    </span>
                                    <span class="mt-2 flex h-1.5 rounded-full bg-gray-100 overflow-hidden" aria-hidden="true">
                                        <i class="block h-full bg-teal-600" style="width: {{ round($cPaid, 2) }}%"></i>
                                        <i class="block h-full bg-amber-400" style="width: {{ round($cPart, 2) }}%"></i>
                                    </span>
                                    <span class="mt-1.5 flex items-baseline justify-between gap-3 text-[11px] text-gray-400 tabular-nums">
                                        <span class="truncate">{{ $c['partial'] > 0 ? number_format($c['partial']) . ' part paid · ' : '' }}{{ number_format($c['pending']) }} pending</span>
                                        <span class="flex-shrink-0 {{ $c['due'] > 0.5 ? 'text-rose-500' : 'text-emerald-600' }}">{{ $c['due'] > 0.5 ? $inr($c['due']) . ' due' : 'All paid' }}</span>
                                    </span>
                                </button>
                            @endforeach
                        </div>
                    </div>

                <div class="sa-card min-w-0 overflow-hidden">
                    <div class="px-5 pt-5 pb-3 flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="sa-card-title">{{ $vfClassName ? $vfClassName . ' — Students' : 'Students' }}</h3>
                            <p class="sa-card-sub">{{ $byStudent ? 'Who has paid in the app — and who is locked till they pay' : 'Who the school has paid for' }}{{ $dActive ? ' · active students only' : '' }}</p>
                        </div>
                        {{-- Status: a tap shows only those; the counts are of the class picked. --}}
                        <div class="flex flex-wrap items-center gap-1.5 text-xs" role="group" aria-label="Status">
                            @foreach ($vfStatuses as $val => [$sLabel, $sKey, $sDot, $sOn])
                                @php $sIsOn = $viewFeeStatus === $val; @endphp
                                <button type="button" wire:click="$set('viewFeeStatus', '{{ $val }}')" aria-pressed="{{ $sIsOn ? 'true' : 'false' }}"
                                    class="inline-flex items-center gap-1.5 h-7 px-2.5 rounded-full border font-medium transition-colors {{ $sIsOn ? $sOn : 'bg-white border-gray-200 text-gray-600 hover:border-gray-300 hover:text-gray-900' }}">
                                    <span class="sa-dot" style="background: {{ $sDot }}; width: .375rem; height: .375rem"></span>{{ $sLabel }}
                                    <b class="font-semibold tabular-nums">{{ number_format($vfCounts[$sKey]) }}</b>
                                </button>
                            @endforeach
                        </div>
                    </div>

                    {{-- Filter: class / section, and the sort --}}
                    <div class="px-5 pb-3 flex flex-wrap items-center gap-2">
                        <select wire:model.live="viewFeeStandardId" class="{{ $vfSel }}">
                            <option value="">All Classes</option>
                            @foreach ($viewStandards as $std)
                                <option value="{{ $std->id }}">{{ $std->name }}</option>
                            @endforeach
                        </select>
                        <select data-sole-section wire:model.live="viewFeeSectionId" @if (!$viewFeeStandardId) disabled @endif class="{{ $vfSel }}">
                            <option value="">All Sections</option>
                            @foreach ($viewFeeSections as $sec)
                                <option value="{{ $sec->id }}">{{ $sec->name }}</option>
                            @endforeach
                        </select>
                        {{-- Sort: class wise (the order the fee marks students paid in) or A to Z --}}
                        <select wire:model.live="viewFeeSort" title="Sort" class="{{ $vfSel }}">
                            <option value="class">Sort: Class wise</option>
                            <option value="name">Sort: A to Z</option>
                        </select>
                        @if ($viewFeeStandardId || $viewFeeSectionId || $viewFeeStatus !== '' || $viewFeeSort !== 'class')
                            <button wire:click="clearViewFeeFilters"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-medium text-rose-600 bg-white border border-rose-200 rounded-lg hover:bg-rose-50">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                                Clear
                            </button>
                        @endif
                    </div>

                    {{-- A class, section, status or sort slower than .5s: skeleton rows stand in. --}}
                    @php $vfReloads = 'viewFeeStandardId,viewFeeSectionId,viewFeeStatus,viewFeeSort,clearViewFeeFilters'; @endphp
                    <div class="hidden border-t border-gray-100 divide-y divide-gray-100" wire:loading.delay.longer.class.remove="hidden" wire:target="{{ $vfReloads }}" aria-hidden="true">
                        @foreach ([72, 58, 84, 66, 90, 62] as $w)
                            <div class="flex items-center gap-4 px-5 py-3.5">
                                <span class="sa-skel h-3 w-5 flex-shrink-0"></span>
                                <div class="flex-1 min-w-0 space-y-1.5">
                                    <span class="sa-skel block h-3" style="width: {{ round($w * 0.45) }}%"></span>
                                    <span class="sa-skel block h-2.5" style="width: {{ round($w * 0.3) }}%"></span>
                                </div>
                                <span class="sa-skel h-3 w-16"></span>
                                <span class="sa-skel h-3 w-16"></span>
                                <span class="sa-skel h-5 w-16 rounded-full"></span>
                                <span class="sa-skel h-6 w-24 rounded-lg"></span>
                            </div>
                        @endforeach
                    </div>
                    <div wire:loading.delay.longer.class="hidden" wire:target="{{ $vfReloads }}">
                    @if (empty($vfRows))
                        <p class="px-5 py-12 text-center text-sm text-gray-400 border-t border-gray-100">No students match the selected filters.</p>
                    @else
                        <div class="overflow-x-auto">
                            <table class="w-full text-sm min-w-[600px]">
                                <thead class="text-gray-400 text-[11px] uppercase tracking-wide">
                                    <tr class="border-y border-gray-100 bg-gray-50/60">
                                        <th class="px-5 py-2.5 text-left font-medium w-12">S.No</th>
                                        <th class="px-3 py-2.5 text-left font-medium">Student</th>
                                        <th class="px-3 py-2.5 text-right font-medium">Fee</th>
                                        <th class="px-3 py-2.5 text-right font-medium">Collected</th>
                                        <th class="px-3 py-2.5 text-left font-medium">Status</th>
                                        <th class="px-5 py-2.5 text-center font-medium">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100">
                                    @foreach ($vfRows as $row)
                                        @php [$pName, $pTone, $pDot] = $pill[$row['status']]; @endphp
                                        <tr class="hover:bg-gray-50/70" wire:key="sa-fee-student-{{ $row['id'] }}">
                                            <td class="px-5 py-3 text-gray-400 tabular-nums">{{ $row['serial'] }}</td>
                                            <td class="px-3 py-3 min-w-[180px]">
                                                <p class="font-medium text-gray-800 leading-tight">{{ $row['name'] }}</p>
                                                <p class="text-xs text-gray-400 mt-0.5">{{ $studentWhere($row) }}</p>
                                            </td>
                                            <td class="px-3 py-3 text-right text-gray-700 tabular-nums">{{ $inr($row['total_fee']) }}</td>
                                            <td class="px-3 py-3 text-right tabular-nums">
                                                <p class="font-semibold text-gray-900">{{ $inr($row['collected']) }}</p>
                                                @if ($row['status'] === 'partial')
                                                    <p class="text-xs text-rose-500">{{ $inr($row['remaining']) }} due</p>
                                                @endif
                                            </td>
                                            <td class="px-3 py-3">
                                                <span class="inline-flex items-center gap-1.5 text-xs font-medium px-2 py-0.5 rounded-full {{ $pTone }}">
                                                    <span class="sa-dot" style="background: {{ $pDot }}; width: .375rem; height: .375rem"></span>{{ $pName }}
                                                </span>
                                                @if ($row['status'] !== 'pending' && $row['payment_date'] !== '—')
                                                    <p class="text-[11px] text-gray-400 mt-1 whitespace-nowrap">{{ $row['payment_mode'] === 'online' ? 'In the app' : $modeName($row['payment_mode']) }} · {{ $row['payment_date'] }}</p>
                                                @elseif ($byStudent && $row['status'] !== 'paid')
                                                    <p class="text-[11px] text-rose-400 mt-1 whitespace-nowrap">Locked till paid</p>
                                                @endif
                                            </td>
                                            <td class="px-5 py-3">
                                                <div class="flex items-center justify-center gap-1">
                                                    <button
                                                        wire:click="openPayModal({{ $row['id'] }}, {{ $row['structure_id'] }}, {{ $row['total_fee'] }}, {{ $row['collected'] }}, {{ $row['payment_id'] ?? 'null' }})"
                                                        class="px-2.5 py-1 text-[11px] font-semibold rounded-lg transition-colors
                                                            {{ $row['status'] === 'pending' ? 'text-emerald-700 bg-emerald-50 hover:bg-emerald-100' : 'text-amber-700 bg-amber-50 hover:bg-amber-100' }}">
                                                        {{ $row['status'] === 'pending' ? 'Record' : 'Edit' }}
                                                    </button>
                                                    @if (!$row['is_paid'])
                                                        <button
                                                            wire:click="openMarkPaidModal({{ $row['id'] }}, {{ $row['structure_id'] }}, {{ $row['total_fee'] }}, {{ $row['collected'] }}, {{ $row['payment_id'] ?? 'null' }})"
                                                            class="px-2.5 py-1 text-[11px] font-semibold text-teal-700 bg-teal-50 hover:bg-teal-100 rounded-lg transition-colors">
                                                            Mark Paid
                                                        </button>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                    </div>
                </div>
                </div>
            @elseif ($dStructure?->fee_type === 'one_time')
                <div class="sa-card min-w-0 overflow-hidden">
                    <div class="px-5 pt-5 pb-3 flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="sa-card-title">{{ $dUnit === 'month' ? 'Months' : 'Fee' }}</h3>
                            <p class="sa-card-sub">{{ $dPlan }} · {{ $academicYear }}</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="inline-flex items-center gap-1.5 font-medium px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700"><span class="sa-dot" style="background:#10b981;width:.375rem;height:.375rem"></span>{{ $dCounts['paid'] }} paid</span>
                            <span class="inline-flex items-center gap-1.5 font-medium px-2 py-0.5 rounded-full bg-amber-50 text-amber-700"><span class="sa-dot" style="background:#f59e0b;width:.375rem;height:.375rem"></span>{{ $dCounts['partial'] }} part paid</span>
                            <span class="inline-flex items-center gap-1.5 font-medium px-2 py-0.5 rounded-full bg-rose-50 text-rose-600"><span class="sa-dot" style="background:#f43f5e;width:.375rem;height:.375rem"></span>{{ $dCounts['pending'] }} pending</span>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-sm min-w-[560px]">
                            <thead class="text-gray-400 text-[11px] uppercase tracking-wide">
                                <tr class="border-y border-gray-100 bg-gray-50/60">
                                    <th class="px-5 py-2.5 text-left font-medium">Period</th>
                                    <th class="px-3 py-2.5 text-right font-medium">Amount</th>
                                    <th class="px-3 py-2.5 text-right font-medium">Collected</th>
                                    <th class="px-3 py-2.5 text-left font-medium">Status</th>
                                    <th class="px-5 py-2.5 text-center font-medium">Action</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($dPeriods as $inst)
                                    @php [$pName, $pTone, $pDot] = $pill[$inst['status']]; @endphp
                                    <tr class="hover:bg-gray-50/70">
                                        <td class="px-5 py-3">
                                            <p class="font-medium text-gray-800">{{ $inst['label'] }}</p>
                                            @if ($inst['payment_date'] !== '—')
                                                <p class="text-xs text-gray-400">{{ $inst['payment_date'] }} · {{ $modeName($inst['payment_mode']) }}</p>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3 text-right text-gray-700 tabular-nums">{{ $inst['amount'] > 0 ? $inr($inst['amount']) : '—' }}</td>
                                        <td class="px-3 py-3 text-right tabular-nums">
                                            <p class="font-semibold text-gray-900">{{ $inr($inst['collected']) }}</p>
                                            @if ($inst['status'] === 'partial')
                                                <p class="text-xs text-rose-500">{{ $inr($inst['remaining']) }} due</p>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3">
                                            @if ($inst['amount'] > 0)
                                                <span class="inline-flex items-center gap-1.5 text-xs font-medium px-2 py-0.5 rounded-full {{ $pTone }}">
                                                    <span class="sa-dot" style="background: {{ $pDot }}; width: .375rem; height: .375rem"></span>{{ $pName }}
                                                </span>
                                            @else
                                                <span class="text-xs text-gray-300">No fee</span>
                                            @endif
                                        </td>
                                        <td class="px-5 py-3">
                                            @if ($inst['amount'] > 0)
                                                <div class="flex items-center justify-center gap-1">
                                                    <button
                                                        wire:click="openInstallmentPayModal('{{ $inst['key'] }}', '{{ $inst['label'] }}', {{ $inst['structure_id'] }}, {{ $inst['amount'] }}, {{ $inst['collected'] }}, {{ $inst['payment_id'] ?? 'null' }})"
                                                        class="px-2.5 py-1 text-[11px] font-semibold rounded-lg transition-colors
                                                            {{ $inst['status'] === 'pending' ? 'text-emerald-700 bg-emerald-50 hover:bg-emerald-100' : 'text-amber-700 bg-amber-50 hover:bg-amber-100' }}">
                                                        {{ $inst['status'] === 'pending' ? 'Record' : 'Edit' }}
                                                    </button>
                                                    @if ($inst['status'] !== 'paid')
                                                        <button
                                                            wire:click="openMarkInstallmentPaidModal('{{ $inst['key'] }}', '{{ $inst['label'] }}', {{ $inst['structure_id'] }}, {{ $inst['amount'] }}, {{ $inst['collected'] }}, {{ $inst['payment_id'] ?? 'null' }})"
                                                            class="px-2.5 py-1 text-[11px] font-semibold text-teal-700 bg-teal-50 hover:bg-teal-100 rounded-lg transition-colors">
                                                            Mark Paid
                                                        </button>
                                                    @endif
                                                </div>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    @endif

    </div>{{-- the list and a school's fee page --}}

    {{-- ══════════ ADD/UPDATE FEE SLIDE-IN PANEL ══════════
         In the Update Fee panel's look (the Students form's): a wide panel,
         plain labels over bordered boxes, the totals as a plain bordered row,
         Cancel and a dark Save in the footer. Same fields, bindings and save. --}}
    @if ($showFeePanel)
        @php
            $fpIn  = 'w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm bg-white focus:ring-1 focus:ring-blue-500 focus:border-blue-500';
            $fpLb  = 'block text-sm font-medium text-gray-700 mb-1.5';
            $fpErr = 'mt-1 text-xs text-red-500';
        @endphp
        <div class="fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden">
            <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closeFeePanel"></div>
            <div class="absolute top-0 right-0 bottom-0 w-full max-w-3xl bg-white shadow-2xl flex flex-col">

                {{-- Header --}}
                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold text-gray-900">Fee Structure</h2>
                        <p class="text-xs text-gray-500 mt-0.5 truncate">{{ $selectedSchool?->name }}</p>
                    </div>
                    <button wire:click="closeFeePanel" type="button"
                        class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100 flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>

                {{-- Scrollable Body --}}
                <div class="flex-1 overflow-y-auto">
                    <div class="px-6 py-6 space-y-5">

                    {{-- Step 1: Fee Type --}}
                    <div>
                        <label class="{{ $fpLb }}">Fee Type <span class="text-red-500">*</span></label>
                        <select wire:model.live="feePlan" class="{{ $fpIn }}">
                            <option value="monthly">Monthly</option>
                            <option value="one_time">One Time</option>
                            <option value="per_student">Per Student</option>
                        </select>
                    </div>

                    {{-- ── MONTHLY FIELDS (April → March) ── --}}
                    @if ($feePlan === 'monthly')
                        <div>
                            <label class="{{ $fpLb }}">Fee Label <span class="text-red-500">*</span></label>
                            <input wire:model="oneTimeLabel" type="text" placeholder="Annual Platform Fee"
                                class="{{ $fpIn }} @error('oneTimeLabel') border-red-400 @enderror" />
                            @error('oneTimeLabel') <p class="{{ $fpErr }}">{{ $message }}</p> @enderror
                        </div>

                        {{-- Per-month amounts (April → March) --}}
                        <div class="space-y-3" x-data="{
                                amounts: @js($periodAmounts),
                                get total() { return Object.values(this.amounts).reduce((sum, v) => sum + (parseFloat(v) || 0), 0); },
                             }">
                            <label class="{{ $fpLb }}">Amount per Month (₹)</label>
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                                @foreach ($this->currentPeriodsList() as $period)
                                    <div>
                                        <label class="block text-xs text-gray-500 mb-1">{{ $period['label'] }}</label>
                                        <input type="number" min="0" step="0.01" placeholder="0"
                                            wire:model="periodAmounts.{{ $period['key'] }}"
                                            x-on:input="amounts['{{ $period['key'] }}'] = $event.target.value"
                                            class="{{ $fpIn }} @error('periodAmounts.' . $period['key']) border-red-400 @enderror" />
                                        @error('periodAmounts.' . $period['key']) <p class="{{ $fpErr }}">{{ $message }}</p> @enderror
                                    </div>
                                @endforeach
                            </div>

                            <div class="border border-gray-200 rounded-md px-4 py-3 flex items-center justify-between gap-4">
                                <div class="min-w-0">
                                    <p class="text-sm font-medium text-gray-800">Total · {{ count($this->currentPeriodsList()) }} months</p>
                                    <p class="text-xs text-gray-400 mt-0.5">Sum of every month entered above</p>
                                </div>
                                <p class="text-lg font-semibold text-gray-900 tabular-nums flex-shrink-0" x-text="'₹' + total.toLocaleString('en-IN')"></p>
                            </div>
                        </div>
                    @endif

                    {{-- ── ONE TIME FIELDS (single full-year amount) ── --}}
                    @if ($feePlan === 'one_time')
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="{{ $fpLb }}">Fee Label <span class="text-red-500">*</span></label>
                                <input wire:model="oneTimeLabel" type="text" placeholder="Annual Platform Fee"
                                    class="{{ $fpIn }} @error('oneTimeLabel') border-red-400 @enderror" />
                                @error('oneTimeLabel') <p class="{{ $fpErr }}">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="{{ $fpLb }}">Complete Year Fee (₹) <span class="text-red-500">*</span></label>
                                <input wire:model.live="oneTimeAmount" type="number" placeholder="e.g. 6000" min="0.01" step="0.01"
                                    class="{{ $fpIn }} @error('oneTimeAmount') border-red-400 @enderror" />
                                @error('oneTimeAmount') <p class="{{ $fpErr }}">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        <div class="border border-gray-200 rounded-md px-4 py-3 flex items-center justify-between gap-4">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-gray-800">Full-Year Fee</p>
                                <p class="text-xs text-gray-400 mt-0.5">Charged once for the whole academic year</p>
                            </div>
                            <p class="text-lg font-semibold text-gray-900 tabular-nums flex-shrink-0">₹{{ number_format((float) ($oneTimeAmount ?: 0), 0) }}</p>
                        </div>
                    @endif

                    {{-- ── PER STUDENT FIELDS ── --}}
                    @if ($feePlan === 'per_student')
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="{{ $fpLb }}">Fee Label <span class="text-red-500">*</span></label>
                                <input wire:model="perStudentLabel" type="text" placeholder="Annual Platform Fee"
                                    class="{{ $fpIn }} @error('perStudentLabel') border-red-400 @enderror" />
                                @error('perStudentLabel') <p class="{{ $fpErr }}">{{ $message }}</p> @enderror
                            </div>
                            <div>
                                <label class="{{ $fpLb }}">Amount per Student (₹) <span class="text-red-500">*</span></label>
                                <input wire:model.live="perStudentAmount" type="number" placeholder="e.g. 500" min="0.01" step="0.01"
                                    class="{{ $fpIn }} @error('perStudentAmount') border-red-400 @enderror" />
                                @error('perStudentAmount') <p class="{{ $fpErr }}">{{ $message }}</p> @enderror
                            </div>
                        </div>

                        @php
                            // All the school's students, or its active ones: what the
                            // fee comes to with the choice made below.
                            $feeKids                 = $this->feeStudentCounts();
                            $perStudentTotalStudents = $feeKids[$feeAppliesTo] ?? $feeKids['all'];
                            $perStudentPreviewTotal  = (float) ($perStudentAmount ?: 0) * $perStudentTotalStudents;
                        @endphp
                        {{-- Who it is for: every student, or only those whose status is Active. --}}
                        <div>
                            <label class="{{ $fpLb }}">Fee Applies To <span class="text-red-500">*</span></label>
                            <select wire:model.live="feeAppliesTo" class="{{ $fpIn }} @error('feeAppliesTo') border-red-400 @enderror">
                                <option value="all">All students ({{ number_format($feeKids['all']) }})</option>
                                <option value="active">Active students only ({{ number_format($feeKids['active']) }})</option>
                            </select>
                            @error('feeAppliesTo') <p class="{{ $fpErr }}">{{ $message }}</p> @enderror
                        </div>

                        {{-- Who pays it: the school (marked paid here), or each student in the app. --}}
                        <div>
                            <label class="{{ $fpLb }}">Who Pays <span class="text-red-500">*</span></label>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                @foreach ([
                                    'school'  => ['The school', 'The school pays SuperLMS for its students. You mark it paid here as the money comes.'],
                                    'student' => ['Each student, in the app', 'Students see a Pay Now screen when they open the app. Until a student pays, their fee cannot be submitted and attendance cannot be marked.'],
                                ] as $mode => [$title, $hint])
                                    <label class="flex items-start gap-3 rounded-lg border p-3.5 cursor-pointer transition-colors
                                        {{ $feeCollectFrom === $mode ? 'border-violet-500 ring-1 ring-violet-500 bg-violet-50/50' : 'border-gray-300 hover:border-gray-400' }}">
                                        <input type="radio" wire:model.live="feeCollectFrom" value="{{ $mode }}" class="mt-0.5 text-violet-600 focus:ring-violet-500">
                                        <span class="min-w-0">
                                            <span class="block text-sm font-medium text-gray-900">{{ $title }}</span>
                                            <span class="block text-xs text-gray-500 mt-0.5 leading-snug">{{ $hint }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            @error('feeCollectFrom') <p class="{{ $fpErr }}">{{ $message }}</p> @enderror
                        </div>

                        @if ($feeCollectFrom === 'student' && \App\Models\SuperAdmin\SuperAdminFeeStructure::tracksPayFrom())
                            <div>
                                <label class="{{ $fpLb }}" for="fee-pay-from">Payment screen starts on</label>
                                <input id="fee-pay-from" type="date" wire:model="feePayFrom" class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm">
                                <p class="text-xs text-gray-400 mt-1">Blank: as soon as the session is live.</p>
                                @error('feePayFrom') <p class="{{ $fpErr }}">{{ $message }}</p> @enderror
                            </div>
                        @endif

                        <div class="border border-gray-200 rounded-md px-4 py-3 flex items-center justify-between gap-4">
                            <div class="min-w-0">
                                <p class="text-sm font-medium text-gray-800">Total to Collect</p>
                                <p class="text-xs text-gray-400 mt-0.5">₹{{ number_format((float) ($perStudentAmount ?: 0), 2) }} × {{ number_format($perStudentTotalStudents) }} {{ $feeAppliesTo === 'active' ? 'active students' : 'students' }}</p>
                            </div>
                            <p class="text-lg font-semibold text-gray-900 tabular-nums flex-shrink-0">₹{{ number_format($perStudentPreviewTotal, 0) }}</p>
                        </div>
                    @endif

                    <p class="text-xs text-amber-600">Saving replaces any earlier fee setup for this school.</p>
                    </div>
                </div>

                {{-- Footer --}}
                <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-end gap-2 flex-shrink-0">
                    <button wire:click="closeFeePanel" type="button"
                        class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">Cancel</button>
                    <button wire:click="saveFeeStructures" type="button" wire:loading.attr="disabled" wire:target="saveFeeStructures"
                        class="px-5 py-2 bg-gray-900 hover:bg-gray-800 text-white text-sm font-medium rounded-md flex items-center gap-1.5 disabled:opacity-60">
                        <span wire:loading.remove wire:target="saveFeeStructures">Save Fee Structure</span>
                        <span wire:loading wire:target="saveFeeStructures">Saving...</span>
                    </button>
                </div>

            </div>
        </div>
    @endif

    {{-- ══════════ UPDATE FEE SLIDE-IN PANEL (header — choose org → update payments) ══════════
         In the Students form's look: a wide panel, plain labels over bordered
         boxes, the plan as plain text (no chips), statuses as plain coloured
         words. Amount Received folds away behind its own row — click it to
         open the form. Same fields, bindings, previews and saves. --}}
    @if ($showUpdatePanel)
        @php
            $upIn  = 'w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm bg-white focus:ring-1 focus:ring-blue-500 focus:border-blue-500 disabled:bg-gray-50 disabled:text-gray-400';
            $upLb  = 'block text-sm font-medium text-gray-700 mb-1.5';
            $upErr = 'mt-1 text-xs text-red-500';
            $upStatusTone = ['paid' => 'text-emerald-600', 'partial' => 'text-amber-600', 'pending' => 'text-gray-500'];
            $upStatusName = ['paid' => 'Paid', 'partial' => 'Partial', 'pending' => 'Pending'];
        @endphp
        <div class="fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden" x-data="{{ $hideOnSave }}" x-show="!saving" @keydown.escape.window="$wire.closeUpdatePanel()">
            <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closeUpdatePanel"></div>
            <div class="absolute top-0 right-0 bottom-0 w-full max-w-3xl bg-white shadow-2xl flex flex-col">

                {{-- Header --}}
                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold text-gray-900">Update Fee</h2>
                        <p class="text-xs text-gray-500 mt-0.5">Choose a school, then record or edit its fee collections</p>
                    </div>
                    <button wire:click="closeUpdatePanel" type="button"
                        class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100 flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>

                {{-- Scrollable Body --}}
                <div class="flex-1 overflow-y-auto">
                    <div class="px-6 py-6 space-y-5">

                    {{-- Step 1: Choose Organization --}}
                    <div>
                        <label class="{{ $upLb }}">School / Organization <span class="text-red-500">*</span></label>
                        <select wire:model.live="updateOrgId" class="{{ $upIn }}">
                            <option value="">— Select a school —</option>
                            @foreach ($organizations as $org)
                                <option value="{{ $org->id }}">{{ $org->name }}</option>
                            @endforeach
                        </select>
                        {{-- The school's plan, as plain text --}}
                        @if ($updateOrgId !== '' && $updateOrgFeeType)
                            <p class="mt-1.5 text-xs text-gray-500">
                                @if ($updateOrgFeeType === 'one_time')
                                    One Time · {{ ucfirst($updateOrgFrequency ?: 'yearly') }}
                                @else
                                    Per Student
                                @endif
                                @if ($updateOrgFeeLabel)
                                    · {{ $updateOrgFeeLabel }} · {{ $academicYear }}
                                @endif
                            </p>
                        @endif
                    </div>

                    @if ($updateOrgId === '')
                        <div class="text-center py-14 text-sm text-gray-400">
                            Select a school above to see its fee structure.
                        </div>
                    @elseif (!$updateOrgFeeType)
                        <div class="text-center py-14">
                            <p class="text-sm text-gray-500 font-medium">No fee structure set</p>
                            <p class="text-xs text-gray-400 mt-1">
                                {{ $updateOrgName }} has no active fee structure for {{ $academicYear }}.
                                Open the school and click <strong>Add Fee</strong> first.
                            </p>
                        </div>
                    @else

                        {{-- ── AMOUNT RECEIVED: one sum from the school, put against what is due in
                             order (per student: first class, then the next…; monthly: April, then May…).
                             A row that opens like a dropdown; the form shows under it. ── --}}
                        @php $receive = $this->receivePreview(); @endphp
                        <div class="border border-gray-300 rounded-md" x-data="{ open: false }" wire:key="receive-box-{{ $updateOrgId }}">
                            <button type="button" x-on:click="open = ! open"
                                class="w-full flex items-center justify-between gap-3 px-4 py-3 text-left hover:bg-gray-50 rounded-md">
                                <span class="min-w-0">
                                    <span class="block text-sm font-medium text-gray-800">Amount Received</span>
                                    <span class="block text-xs text-gray-400 mt-0.5">
                                        @if ($receive['per_student'])
                                            Goes to the first class's {{ $receive['active_only'] ? 'active students' : 'students' }} first, then the next class, and so on.
                                        @elseif ($updateOrgFrequency === 'monthly')
                                            Goes to April first, then May, and so on.
                                        @else
                                            Goes to the year's fee.
                                        @endif
                                    </span>
                                </span>
                                <span class="flex items-center gap-3 flex-shrink-0">
                                    <span class="text-xs text-gray-500 whitespace-nowrap">Total due
                                        <strong class="{{ $receive['due'] > 0 ? 'text-red-500' : 'text-emerald-600' }}">₹{{ number_format($receive['due'], 0) }}</strong>
                                    </span>
                                    <svg class="w-4 h-4 text-gray-400 transition-transform" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
                                </span>
                            </button>

                            <div x-show="open" style="display: none" class="border-t border-gray-200 px-4 py-4 space-y-4">
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label class="{{ $upLb }}">Amount (₹) <span class="text-red-500">*</span></label>
                                        <input wire:model.live.debounce.400ms="receiveAmount" type="number" min="0" step="0.01" placeholder="e.g. 25000"
                                            class="{{ $upIn }} @error('receiveAmount') border-red-400 @enderror" />
                                        @error('receiveAmount') <p class="{{ $upErr }}">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label class="{{ $upLb }}">Payment Mode</label>
                                        <select wire:model="receiveMode" class="{{ $upIn }}">
                                            <option value="cash">Cash</option>
                                            <option value="online">Online</option>
                                            <option value="cheque">Cheque</option>
                                            <option value="upi">UPI</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="{{ $upLb }}">Payment Date</label>
                                        <input wire:model="receiveDate" type="date" class="{{ $upIn }} @error('receiveDate') border-red-400 @enderror" />
                                        @error('receiveDate') <p class="{{ $upErr }}">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label class="{{ $upLb }}">Remark</label>
                                        <input wire:model="receiveRemark" type="text" placeholder="Optional remark" class="{{ $upIn }} @error('receiveRemark') border-red-400 @enderror" />
                                        @error('receiveRemark') <p class="{{ $upErr }}">{{ $message }}</p> @enderror
                                    </div>
                                </div>

                                {{-- What the amount will cover, before it is saved. --}}
                                @if ($receive['amount'] > 0)
                                    @if ($receive['over'])
                                        <p class="text-xs text-red-500">More than the total due (₹{{ number_format($receive['due'], 0) }}).</p>
                                    @elseif (count($receive['lines']))
                                        <div class="border border-gray-200 rounded-md divide-y divide-gray-100 max-h-44 overflow-y-auto">
                                            @foreach ($receive['lines'] as $line)
                                                <div class="flex items-baseline justify-between gap-3 px-3 py-1.5 text-xs">
                                                    <span class="font-medium text-gray-700 whitespace-nowrap">{{ $line['label'] }}</span>
                                                    <span class="text-right {{ $line['full'] ? 'text-emerald-700' : 'text-amber-600' }}">{{ $line['text'] }}</span>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif
                                @endif

                                {{-- Asks once before saving: one amount can mark many students / months. --}}
                                <div x-data="{ ask: false }" class="flex items-center justify-end gap-2">
                                    <button type="button" x-show="!ask" x-on:click="ask = true"
                                        @disabled($receive['due'] <= 0)
                                        class="px-5 py-2 bg-gray-900 hover:bg-gray-800 disabled:opacity-50 disabled:cursor-not-allowed text-white text-sm font-medium rounded-md">
                                        Save Amount
                                    </button>
                                    <span x-show="ask" x-cloak class="text-xs text-gray-500 mr-auto">Save this amount against what is due?</span>
                                    <button type="button" x-show="ask" x-cloak x-on:click="ask = false"
                                        class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">
                                        Cancel
                                    </button>
                                    <button type="button" x-show="ask" x-cloak wire:click="applyReceivedAmount" x-on:click="ask = false; hideFor('applyReceivedAmount')"
                                        wire:loading.attr="disabled" wire:target="applyReceivedAmount"
                                        class="px-5 py-2 bg-gray-900 hover:bg-gray-800 text-white text-sm font-medium rounded-md disabled:opacity-60">
                                        Yes, save{{ $receive['amount'] > 0 ? ' ₹' . number_format($receive['amount'], 0) : '' }}
                                    </button>
                                </div>
                            </div>
                        </div>

                        {{-- ── PER STUDENT: class + section → students list ── --}}
                        @if ($updateOrgFeeType === 'per_student')
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <div>
                                    <label class="{{ $upLb }}">Class <span class="text-red-500">*</span></label>
                                    <select wire:model.live="updateStandardId" class="{{ $upIn }}">
                                        <option value="">— Select class —</option>
                                        @foreach ($standards as $std)
                                            <option value="{{ $std->id }}">{{ $std->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div data-sole-section-wrap>
                                    <label class="{{ $upLb }}">Section</label>
                                    <select data-sole-section="keep-all" wire:model.live="updateSectionId" @if(!$updateStandardId) disabled @endif class="{{ $upIn }}">
                                        <option value="">All Sections</option>
                                        @foreach ($updateSections as $sec)
                                            <option value="{{ $sec->id }}">{{ $sec->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            @if (!$updateStandardId)
                                <div class="text-center py-10 text-sm text-gray-400">Select a class to load its students.</div>
                            @elseif (empty($studentFeeList))
                                <div class="text-center py-10 text-sm text-gray-400">No students found in this class/section.</div>
                            @else
                                <div class="border border-gray-200 rounded-md overflow-hidden">
                                    <div class="overflow-x-auto">
                                        <table class="w-full min-w-[560px]">
                                            <thead class="bg-gray-50 border-b border-gray-200">
                                                <tr>
                                                    <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-500 w-10">#</th>
                                                    <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-500">Student</th>
                                                    <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-500">Fee</th>
                                                    <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-500">Collected</th>
                                                    <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-500">Status</th>
                                                    <th class="px-3 py-2.5 text-center text-xs font-semibold text-gray-500">Action</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-gray-100">
                                                @foreach ($studentFeeList as $row)
                                                    <tr class="hover:bg-gray-50/60">
                                                        <td class="px-3 py-2.5 text-xs text-gray-400">{{ $row['serial'] }}</td>
                                                        <td class="px-3 py-2.5">
                                                            <p class="text-sm font-medium text-gray-800 leading-tight">{{ $row['name'] }}</p>
                                                            <p class="text-[11px] text-gray-400">{{ $studentWhere($row) }}</p>
                                                        </td>
                                                        <td class="px-3 py-2.5 text-sm text-gray-700">₹{{ number_format($row['total_fee'], 0) }}</td>
                                                        <td class="px-3 py-2.5">
                                                            <p class="text-sm font-semibold text-gray-900">₹{{ number_format($row['collected'], 0) }}</p>
                                                            @if ($row['status'] === 'partial')
                                                                <p class="text-[11px] text-red-500">₹{{ number_format($row['remaining'], 0) }} due</p>
                                                            @endif
                                                        </td>
                                                        <td class="px-3 py-2.5 text-sm font-medium {{ $upStatusTone[$row['status']] ?? 'text-gray-500' }}">{{ $upStatusName[$row['status']] ?? ucfirst($row['status']) }}</td>
                                                        <td class="px-3 py-2.5">
                                                            <div class="flex items-center justify-center gap-1">
                                                                <button
                                                                    wire:click="openPayModal({{ $row['id'] }}, {{ $row['structure_id'] }}, {{ $row['total_fee'] }}, {{ $row['collected'] }}, {{ $row['payment_id'] ?? 'null' }})"
                                                                    class="px-2 py-1 text-[11px] font-semibold rounded-md transition-colors
                                                                        {{ $row['status'] === 'pending' ? 'text-emerald-700 bg-emerald-50 hover:bg-emerald-100' : 'text-amber-700 bg-amber-50 hover:bg-amber-100' }}">
                                                                    {{ $row['status'] === 'pending' ? 'Record' : 'Edit' }}
                                                                </button>
                                                                @if (!$row['is_paid'])
                                                                    <button
                                                                        wire:click="openMarkPaidModal({{ $row['id'] }}, {{ $row['structure_id'] }}, {{ $row['total_fee'] }}, {{ $row['collected'] }}, {{ $row['payment_id'] ?? 'null' }})"
                                                                        class="px-2 py-1 text-[11px] font-semibold text-blue-700 bg-blue-50 hover:bg-blue-100 rounded-md transition-colors">
                                                                        Mark Paid
                                                                    </button>
                                                                @endif
                                                            </div>
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            @endif
                        @endif

                        {{-- ── ONE TIME: installment periods (monthly Apr–Mar / quarterly / yearly) ── --}}
                        @if ($updateOrgFeeType === 'one_time')
                            @if (empty($installments))
                                <div class="text-center py-10 text-sm text-gray-400">No installment periods found.</div>
                            @else
                                <div class="border border-gray-200 rounded-md overflow-hidden">
                                    <div class="overflow-x-auto">
                                        <table class="w-full min-w-[560px]">
                                            <thead class="bg-gray-50 border-b border-gray-200">
                                                <tr>
                                                    <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-500">Period</th>
                                                    <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-500">Amount</th>
                                                    <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-500">Collected</th>
                                                    <th class="px-3 py-2.5 text-left text-xs font-semibold text-gray-500">Status</th>
                                                    <th class="px-3 py-2.5 text-center text-xs font-semibold text-gray-500">Action</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-gray-100">
                                                @foreach ($installments as $inst)
                                                    <tr class="hover:bg-gray-50/60">
                                                        <td class="px-3 py-2.5">
                                                            <p class="text-sm font-medium text-gray-800">{{ $inst['label'] }}</p>
                                                            @if ($inst['payment_date'] !== '—')
                                                                <p class="text-[11px] text-gray-400">{{ $inst['payment_date'] }} · {{ ucfirst($inst['payment_mode']) }}</p>
                                                            @endif
                                                        </td>
                                                        <td class="px-3 py-2.5 text-sm text-gray-700">₹{{ number_format($inst['amount'], 0) }}</td>
                                                        <td class="px-3 py-2.5">
                                                            <p class="text-sm font-semibold text-gray-900">₹{{ number_format($inst['collected'], 0) }}</p>
                                                            @if ($inst['status'] === 'partial')
                                                                <p class="text-[11px] text-red-500">₹{{ number_format($inst['remaining'], 0) }} due</p>
                                                            @endif
                                                        </td>
                                                        <td class="px-3 py-2.5 text-sm font-medium {{ $upStatusTone[$inst['status']] ?? 'text-gray-500' }}">{{ $upStatusName[$inst['status']] ?? ucfirst($inst['status']) }}</td>
                                                        <td class="px-3 py-2.5">
                                                            <div class="flex items-center justify-center gap-1">
                                                                <button
                                                                    wire:click="openInstallmentPayModal('{{ $inst['key'] }}', '{{ $inst['label'] }}', {{ $inst['structure_id'] }}, {{ $inst['amount'] }}, {{ $inst['collected'] }}, {{ $inst['payment_id'] ?? 'null' }})"
                                                                    class="px-2 py-1 text-[11px] font-semibold rounded-md transition-colors
                                                                        {{ $inst['status'] === 'pending' ? 'text-emerald-700 bg-emerald-50 hover:bg-emerald-100' : 'text-amber-700 bg-amber-50 hover:bg-amber-100' }}">
                                                                    {{ $inst['status'] === 'pending' ? 'Record' : 'Edit' }}
                                                                </button>
                                                                @if ($inst['status'] !== 'paid')
                                                                    <button
                                                                        wire:click="openMarkInstallmentPaidModal('{{ $inst['key'] }}', '{{ $inst['label'] }}', {{ $inst['structure_id'] }}, {{ $inst['amount'] }}, {{ $inst['collected'] }}, {{ $inst['payment_id'] ?? 'null' }})"
                                                                        class="px-2 py-1 text-[11px] font-semibold text-blue-700 bg-blue-50 hover:bg-blue-100 rounded-md transition-colors">
                                                                        Mark Paid
                                                                    </button>
                                                                @endif
                                                            </div>
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>

                                @php
                                    $instTotal     = collect($installments)->sum('amount');
                                    $instCollected = collect($installments)->sum('collected');
                                @endphp
                                <div class="border border-gray-200 rounded-md px-4 py-3 flex items-center justify-between text-sm">
                                    <span class="text-gray-500">Total collected</span>
                                    <span>
                                        <strong class="text-emerald-700">₹{{ number_format($instCollected, 0) }}</strong>
                                        <span class="text-gray-400"> / ₹{{ number_format($instTotal, 0) }}</span>
                                    </span>
                                </div>
                            @endif
                        @endif

                    @endif
                    </div>
                </div>

                {{-- Footer --}}
                <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-end gap-2 flex-shrink-0">
                    <button wire:click="closeUpdatePanel" type="button"
                        class="px-5 py-2 text-sm font-medium text-white bg-gray-900 hover:bg-gray-800 rounded-md">
                        Close
                    </button>
                </div>

            </div>
        </div>
    @endif

    {{-- ══════════ PAYMENT VIEW SLIDE-IN (school view → Payments → View) ══════════
         In the Push Notification view's look: one bordered card of label /
         value rows; Edit and Close in the footer. --}}
    @if ($viewPaymentId && ($vPay = $this->viewedPayment()))
        @php
            $vModeName = fn ($m) => ['upi' => 'UPI'][$m] ?? ($m ? ucwords(str_replace('_', ' ', $m)) : '—');
            $vRows = [
                ['School', $vPay->organization?->name ?? $selectedSchool?->name ?? '—'],
                ['Date', $vPay->payment_date?->format('d M Y') ?? '—'],
                ['Amount', '₹' . number_format((float) $vPay->amount, 2)],
                ['Payment Mode', $vModeName($vPay->payment_mode)],
                ['Remark', $vPay->remark ?: '—'],
                ['For', $vPay->label ?: ($vPay->feeStructure ? \App\Support\SuperAdminFeeTotals::planName($vPay->feeStructure) : '—')],
                ['Receipt No.', $vPay->receipt_number ?: '—'],
                ['Recorded', $vPay->created_at?->format('d M Y · g:i A') ?? '—'],
            ];
            if ($vPay->updated_at && $vPay->created_at && $vPay->updated_at->gt($vPay->created_at->copy()->addMinute())) {
                $vRows[] = ['Last Edited', $vPay->updated_at->format('d M Y · g:i A')];
            }
        @endphp
        <div class="fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden" x-data @keydown.escape.window="$wire.closeViewPayment()">
            <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closeViewPayment"></div>
            <div class="absolute top-0 right-0 bottom-0 w-full max-w-xl bg-white shadow-2xl flex flex-col">

                {{-- Header --}}
                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold text-gray-900 truncate">Payment</h2>
                        <p class="text-xs text-gray-500 mt-0.5 truncate">
                            ₹{{ number_format((float) $vPay->amount, 0) }} · {{ $vPay->payment_date?->format('d M Y') ?? '—' }}
                        </p>
                    </div>
                    <button wire:click="closeViewPayment" type="button"
                        class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition-colors flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>

                {{-- Body --}}
                <div class="flex-1 overflow-y-auto px-6 py-6">
                    <div class="rounded-xl border border-gray-200 divide-y divide-gray-100">
                        @foreach ($vRows as [$vLabel, $vValue])
                            <div class="px-4 py-3">
                                <p class="text-[11px] text-gray-400 uppercase tracking-wider">{{ $vLabel }}</p>
                                <p class="mt-1 text-sm {{ $vLabel === 'Amount' ? 'font-semibold text-gray-900' : 'text-gray-800' }} break-words">{{ $vValue }}</p>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Footer --}}
                <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-between flex-shrink-0">
                    <button type="button" wire:click="openEditPayment({{ $vPay->id }})"
                        class="px-4 py-2 text-sm font-medium text-amber-600 hover:bg-amber-50 rounded-md">
                        Edit
                    </button>
                    <button type="button" wire:click="closeViewPayment"
                        class="px-5 py-2 text-sm font-medium text-white bg-gray-900 hover:bg-gray-800 rounded-md transition-colors">
                        Close
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- ══════════ PAYMENT EDIT SLIDE-IN (school view → Payments → Edit) ══════════
         The Update Fee panel's Amount Received form, open and filled in with
         the payment: change the amount, date, mode or remark and save. More
         money goes on as Amount Received puts it; less comes off what this
         payment paid, last first (SuperAdminFeeAllocator::editReceipt). --}}
    @if ($editPaymentId && ($ePay = $this->editedPayment()))
        @php
            $epIn  = 'w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm bg-white focus:ring-1 focus:ring-blue-500 focus:border-blue-500';
            $epLb  = 'block text-sm font-medium text-gray-700 mb-1.5';
            $epErr = 'mt-1 text-xs text-red-500';
            $ePrev = $this->editPaymentPreview();
            $eFs   = $ePay->feeStructure;
        @endphp
        <div class="fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden" x-data="{{ $hideOnSave }}" x-show="!saving" @keydown.escape.window="$wire.closeEditPayment()">
            <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closeEditPayment"></div>
            <div class="absolute top-0 right-0 bottom-0 w-full max-w-3xl bg-white shadow-2xl flex flex-col">

                {{-- Header --}}
                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold text-gray-900">Edit Payment</h2>
                        <p class="text-xs text-gray-500 mt-0.5 truncate">Change the amount or date and save — the fee is updated to match</p>
                    </div>
                    <button wire:click="closeEditPayment" type="button"
                        class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100 flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>

                {{-- Body --}}
                <div class="flex-1 overflow-y-auto">
                    <div class="px-6 py-6 space-y-5">

                        {{-- The school (fixed: this payment is its own) and its plan, as plain text --}}
                        <div>
                            <label class="{{ $epLb }}">School / Organization</label>
                            <div class="{{ $epIn }} bg-gray-50 text-gray-700 truncate">{{ $ePay->organization?->name ?? $selectedSchool?->name ?? '—' }}</div>
                            @if ($eFs)
                                <p class="mt-1.5 text-xs text-gray-500">
                                    {{ \App\Support\SuperAdminFeeTotals::planName($eFs) }}{{ $eFs->fee_label ? ' · ' . $eFs->fee_label : '' }} · {{ $eFs->academic_year }}
                                </p>
                            @endif
                        </div>

                        {{-- ── AMOUNT RECEIVED, open, with this payment in it ── --}}
                        <div class="border border-gray-300 rounded-md">
                            <div class="flex items-center justify-between gap-3 px-4 py-3">
                                <span class="min-w-0">
                                    <span class="block text-sm font-medium text-gray-800">Amount Received</span>
                                    <span class="block text-xs text-gray-400 mt-0.5">
                                        Was ₹{{ number_format($ePrev['old'], 0) }} on {{ $ePay->payment_date?->format('d M Y') ?? '—' }}
                                        @if (!$ePrev['fixed'])
                                            · up to ₹{{ number_format($ePrev['max'], 0) }}
                                        @endif
                                    </span>
                                </span>
                                @if (!$ePrev['fixed'])
                                    <span class="text-xs text-gray-500 whitespace-nowrap flex-shrink-0">Total due
                                        <strong class="{{ $ePrev['due'] > 0 ? 'text-red-500' : 'text-emerald-600' }}">₹{{ number_format($ePrev['due'], 0) }}</strong>
                                    </span>
                                @endif
                            </div>

                            <div class="border-t border-gray-200 px-4 py-4 space-y-4">
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label class="{{ $epLb }}">Amount (₹) <span class="text-red-500">*</span></label>
                                        <input wire:model.live.debounce.400ms="editPayAmount" type="number" min="0" step="0.01" placeholder="e.g. 25000"
                                            @if ($ePrev['fixed']) readonly @endif
                                            class="{{ $epIn }} {{ $ePrev['fixed'] ? 'bg-gray-50 text-gray-500' : '' }} @error('editPayAmount') border-red-400 @enderror" />
                                        @error('editPayAmount') <p class="{{ $epErr }}">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label class="{{ $epLb }}">Payment Mode</label>
                                        <select wire:model="editPayMode" class="{{ $epIn }} @error('editPayMode') border-red-400 @enderror">
                                            @foreach ($this->editPaymentModes() as $mValue => $mName)
                                                <option value="{{ $mValue }}">{{ $mName }}</option>
                                            @endforeach
                                        </select>
                                        @error('editPayMode') <p class="{{ $epErr }}">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label class="{{ $epLb }}">Payment Date</label>
                                        <input wire:model="editPayDate" type="date" class="{{ $epIn }} @error('editPayDate') border-red-400 @enderror" />
                                        @error('editPayDate') <p class="{{ $epErr }}">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label class="{{ $epLb }}">Remark</label>
                                        <input wire:model="editPayRemark" type="text" placeholder="Optional remark" class="{{ $epIn }} @error('editPayRemark') border-red-400 @enderror" />
                                        @error('editPayRemark') <p class="{{ $epErr }}">{{ $message }}</p> @enderror
                                    </div>
                                </div>

                                {{-- What the new amount changes, before it is saved. --}}
                                @if ($ePrev['fixed'])
                                    <p class="text-xs text-gray-500">This payment's fee is no longer set, so only its date, mode and remark can change.</p>
                                @elseif ($ePrev['new'] > 0 && $ePrev['delta'] >= 0.005)
                                    @if ($ePrev['over'])
                                        <p class="text-xs text-red-500">More than is due — at most ₹{{ number_format($ePrev['max'], 0) }}.</p>
                                    @else
                                        <p class="text-xs text-gray-600">₹{{ number_format($ePrev['delta'], 0) }} more —
                                            {{ $ePrev['per_student'] ? 'goes to the next students due, class by class' : ($ePrev['monthly'] ? 'goes to the next months due' : "goes to the year's fee") }}:</p>
                                        @if (count($ePrev['lines']))
                                            <div class="border border-gray-200 rounded-md divide-y divide-gray-100 max-h-44 overflow-y-auto">
                                                @foreach ($ePrev['lines'] as $line)
                                                    <div class="flex items-baseline justify-between gap-3 px-3 py-1.5 text-xs">
                                                        <span class="font-medium text-gray-700 whitespace-nowrap">{{ $line['label'] }}</span>
                                                        <span class="text-right {{ $line['full'] ? 'text-emerald-700' : 'text-amber-600' }}">{{ $line['text'] }}</span>
                                                    </div>
                                                @endforeach
                                            </div>
                                        @endif
                                    @endif
                                @elseif ($ePrev['delete'])
                                    {{-- ₹0: the payment is deleted (SuperAdminFeeAllocator::editReceipt). --}}
                                    <p class="text-xs text-red-500">₹0 deletes this payment — the ₹{{ number_format($ePrev['old'], 0) }} it paid is taken back and it leaves Payments, Reports and the Ledger.</p>
                                @elseif ($ePrev['new'] > 0 && $ePrev['delta'] <= -0.005)
                                    <p class="text-xs text-gray-600">₹{{ number_format(-$ePrev['delta'], 0) }} less — taken back from what this payment paid, the last {{ $ePrev['per_student'] ? 'students' : ($ePrev['monthly'] ? 'months' : 'part') }} first.</p>
                                @endif

                                {{-- Asks once before saving, as Amount Received does. --}}
                                <div x-data="{ ask: false }" class="flex items-center justify-end gap-2">
                                    <button type="button" x-show="!ask" x-on:click="ask = true"
                                        class="px-5 py-2 {{ $ePrev['delete'] ? 'bg-red-600 hover:bg-red-700' : 'bg-gray-900 hover:bg-gray-800' }} text-white text-sm font-medium rounded-md">
                                        {{ $ePrev['delete'] ? 'Delete Payment' : 'Save Amount' }}
                                    </button>
                                    <span x-show="ask" x-cloak class="text-xs text-gray-500 mr-auto">{{ $ePrev['delete'] ? 'Delete this payment?' : 'Save the changes to this payment?' }}</span>
                                    <button type="button" x-show="ask" x-cloak x-on:click="ask = false"
                                        class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">
                                        Cancel
                                    </button>
                                    <button type="button" x-show="ask" x-cloak wire:click="saveEditPayment" x-on:click="ask = false; hideFor('saveEditPayment')"
                                        wire:loading.attr="disabled" wire:target="saveEditPayment"
                                        class="px-5 py-2 {{ $ePrev['delete'] ? 'bg-red-600 hover:bg-red-700' : 'bg-gray-900 hover:bg-gray-800' }} text-white text-sm font-medium rounded-md disabled:opacity-60">
                                        {{ $ePrev['delete'] ? 'Yes, delete payment' : 'Yes, save' . ($ePrev['new'] > 0 ? ' ₹' . number_format($ePrev['new'], 0) : '') }}
                                    </button>
                                </div>
                            </div>
                        </div>

                    </div>
                </div>

                {{-- Footer --}}
                <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-end gap-2 flex-shrink-0">
                    <button wire:click="closeEditPayment" type="button"
                        class="px-5 py-2 text-sm font-medium text-white bg-gray-900 hover:bg-gray-800 rounded-md">
                        Close
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- ══════════ LEGACY PER-CLASS FEE EDIT MODAL ══════════ --}}
    <x-modal-form :show="$showEditModal" title="Edit Fee" submitAction="saveEditFee" submitButton="Update"
        closeAction="closeEditModal">
        <div class="space-y-4">
            <x-input wire:model.defer="editLabel" label="Fee Label *" placeholder="Annual Platform Fee" />
            <x-input wire:model.defer="editAmount" label="Amount (₹) *" placeholder="0" type="number" />
        </div>
    </x-modal-form>

    {{-- ══════════ RECORD / EDIT PAYMENT MODAL ══════════ --}}
    @if ($showPayModal)
        <div class="fixed inset-x-0 bottom-0 top-16 z-[60] overflow-hidden" x-data @keydown.escape.window="$wire.closePayModal()">
            <div class="absolute inset-0 bg-black/[0.06] backdrop-blur-[1.5px]" wire:click="closePayModal"></div>
            <div class="absolute top-0 right-0 bottom-0 w-full max-w-md bg-white shadow-2xl flex flex-col">

                {{-- Header --}}
                <div class="flex items-center justify-between px-5 py-4 border-b border-gray-100 flex-shrink-0">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-lg flex items-center justify-center {{ $isEditPayment ? 'bg-amber-50' : 'bg-emerald-50' }}">
                            @if ($isEditPayment)
                                <svg class="w-5 h-5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                            @else
                                <svg class="w-5 h-5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z" /></svg>
                            @endif
                        </div>
                        <div>
                            <h3 class="text-sm font-bold text-gray-900">{{ $isEditPayment ? 'Update Payment' : 'Record Payment' }}</h3>
                            <p class="text-xs text-gray-400">{{ $payContextLabel }}</p>
                        </div>
                    </div>
                    <button wire:click="closePayModal" class="p-1.5 text-gray-400 hover:text-gray-600 hover:bg-gray-100 rounded-lg transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>

                {{-- Scrollable body --}}
                <div class="flex-1 overflow-y-auto p-5">
                <div x-data="{
                        amt: @js((float) ($payAmount ?: 0)),
                        total: @js((float) $payTotalFee),
                        fmt(n) { return '₹' + Math.round(n).toLocaleString('en-IN'); },
                        get remaining() { return Math.max(0, this.total - (parseFloat(this.amt) || 0)); },
                     }"
                     class="space-y-3">

                    {{-- Fee context --}}
                    <div class="grid grid-cols-2 gap-2">
                        <div class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-2">
                            <p class="text-[11px] text-gray-400">Total fee</p>
                            <p class="text-sm font-bold text-gray-800">₹{{ number_format($payTotalFee, 0) }}</p>
                        </div>
                        <div class="bg-gray-50 border border-gray-200 rounded-lg px-3 py-2">
                            <p class="text-[11px] text-gray-400">Already collected</p>
                            <p class="text-sm font-bold text-emerald-700">₹{{ number_format($payCollected, 0) }}</p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block text-xs font-medium text-gray-600">Total collected (₹)</label>
                                <div class="flex items-center gap-2">
                                    <button type="button"
                                        x-on:click="amt = total; $refs.amtInput.value = total; $wire.set('payAmount', total, false)"
                                        class="text-[11px] font-semibold text-emerald-600 hover:underline">Pay full</button>
                                    <button type="button"
                                        x-on:click="amt = 0; $refs.amtInput.value = ''; $wire.set('payAmount', 0, false)"
                                        class="text-[11px] font-semibold text-gray-400 hover:underline">Clear</button>
                                </div>
                            </div>
                            <input wire:model.defer="payAmount" type="number" min="0" step="0.01" x-ref="amtInput"
                                x-on:input="amt = parseFloat($event.target.value) || 0"
                                placeholder="0"
                                class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg
                                       focus:ring-2 focus:ring-blue-500 focus:border-blue-500" />

                            {{-- Live status hint --}}
                            <div class="mt-1.5 text-xs">
                                <template x-if="(parseFloat(amt) || 0) <= 0">
                                    <span class="text-gray-400">No amount entered — will be marked <strong>Pending</strong>.</span>
                                </template>
                                <template x-if="(parseFloat(amt) || 0) > 0 && total > 0 && (parseFloat(amt) || 0) + 0.01 >= total">
                                    <span class="text-emerald-600 font-medium">Fee fully paid ✓</span>
                                </template>
                                <template x-if="(parseFloat(amt) || 0) > 0 && (total <= 0 || (parseFloat(amt) || 0) + 0.01 < total)">
                                    <span class="text-amber-600 font-medium">
                                        Partial — <span x-text="fmt(remaining)"></span> will remain due.
                                    </span>
                                </template>
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Payment Mode</label>
                            <select wire:model.defer="payMode"
                                class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg
                                       focus:ring-2 focus:ring-blue-500 bg-white">
                                <option value="cash">Cash</option>
                                <option value="online">Online</option>
                                <option value="cheque">Cheque</option>
                                <option value="upi">UPI</option>
                            </select>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Payment Date</label>
                            <input wire:model.defer="payDate" type="date"
                                class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg
                                       focus:ring-2 focus:ring-blue-500 focus:border-blue-500" />
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Remark</label>
                            <input wire:model.defer="payRemark" type="text" placeholder="Optional remark"
                                class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg
                                       focus:ring-2 focus:ring-blue-500 focus:border-blue-500" />
                        </div>
                    </div>
                </div>

                </div>{{-- /scrollable body --}}

                {{-- Footer --}}
                <div class="flex-shrink-0 px-5 py-4 border-t border-gray-100 flex items-center gap-2 bg-gray-50/50">
                    <button wire:click="savePayment"
                        class="flex-1 py-2.5 text-white text-sm font-semibold rounded-lg transition-colors
                            {{ $isEditPayment ? 'bg-amber-500 hover:bg-amber-600' : 'bg-emerald-600 hover:bg-emerald-700' }}">
                        {{ $isEditPayment ? 'Update Payment' : 'Save Payment' }}
                    </button>
                    <button wire:click="closePayModal"
                        class="flex-1 py-2.5 bg-gray-100 hover:bg-gray-200 text-gray-600 text-sm font-medium rounded-lg transition-colors">
                        Cancel
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- The school page's Fee Collection chart. Defined here, with the page,
         and not inside the school view: that view comes in by a Livewire
         update, whose scripts never run. The canvas is wire:ignore'd and the
         chart updated in place from the figures after every re-render. --}}
    @include('livewire.super-admin.partials.dash-charts-js')
    <script>
        (function () {
            const TEAL = '#0d9488', INK = '#0c2620';
            const short = v => v >= 1e7 ? (v / 1e7).toFixed(1) + 'Cr' : v >= 1e5 ? (v / 1e5).toFixed(1) + 'L' : v >= 1e3 ? (v / 1e3).toFixed(0) + 'k' : v;
            const axis = { color: '#9ca3af', font: { size: 11 } };

            saCharts.define('saFeeSchool', {
                saFeeSchoolChart: p => ({
                    type: 'line',
                    data: {
                        labels: p.fee.labels || [],
                        datasets: [{
                            label: 'Collected', data: p.fee.data || [],
                            borderColor: TEAL, borderWidth: 2.5, tension: 0.42, fill: true,
                            backgroundColor: c => {
                                const a = c.chart.chartArea;
                                if (!a) return 'rgba(13,148,136,0.12)';
                                const g = c.chart.ctx.createLinearGradient(0, a.top, 0, a.bottom);
                                g.addColorStop(0, 'rgba(13,148,136,0.26)');
                                g.addColorStop(1, 'rgba(13,148,136,0)');
                                return g;
                            },
                            pointRadius: c => c.dataIndex === p.fee.peak ? 5 : 0,
                            pointHoverRadius: 5, pointBackgroundColor: '#fff', pointBorderColor: TEAL, pointBorderWidth: 2.5,
                        }]
                    },
                    options: {
                        responsive: true, maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { display: false },
                            tooltip: { backgroundColor: INK, padding: 10, cornerRadius: 8, displayColors: false,
                                callbacks: { label: c => '₹' + Number(c.parsed.y).toLocaleString('en-IN') } }
                        },
                        scales: {
                            x: { grid: { display: false }, border: { display: false }, ticks: Object.assign({ maxRotation: 0, autoSkip: true }, axis) },
                            y: { beginAtZero: true, border: { display: false }, grid: { color: 'rgba(17,24,39,0.05)' },
                                 ticks: Object.assign({ maxTicksLimit: 5, callback: v => '₹' + short(v) }, axis) }
                        }
                    }
                }),
            });
        })();
    </script>
</div>
