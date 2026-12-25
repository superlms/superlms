<div class="min-h-screen bg-gray-50">

    @if ($showExportPicker)
        <x-admin.export-picker excel="exportTeachers" pdf="exportTeachersPdf" />
    @endif

    {{-- ══════════════════════════════════════════════════
         HEADER (sticky) + INLINE FILTER STRIP
    ══════════════════════════════════════════════════ --}}
    <div class="bg-white border-b border-gray-200 sticky top-0 z-50">
        <div class="px-4 sm:px-6 py-3">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h1 class="text-lg sm:text-xl font-bold text-gray-900">Teachers</h1>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <div class="hidden lg:flex items-center gap-4 text-sm text-gray-500 mr-3 divide-x divide-gray-200">
                        <span class="pr-4">Total: <strong class="text-gray-800">{{ $totalTeachers }}</strong></span>
                        <span class="px-4">Active: <strong class="text-emerald-600">{{ $activeTeachers }}</strong></span>
                        <span class="px-4">Inactive: <strong class="text-red-500">{{ $inactiveTeachers }}</strong></span>
                        <span class="pl-4">This Year: <strong class="text-blue-600">{{ $thisYearJoining }}</strong></span>
                    </div>
                    <button wire:click="openExportPicker"
                        class="inline-flex items-center gap-1.5 px-3 sm:px-4 py-2 bg-gray-100 hover:bg-gray-200
                               text-gray-700 text-sm font-semibold rounded-lg transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                        </svg>
                        <span class="hidden sm:inline">Export</span>
                    </button>
                    <button wire:click="onAddTeacher"
                        class="inline-flex items-center gap-1.5 px-3 sm:px-4 py-2 bg-blue-600 hover:bg-blue-700
                               text-white text-sm font-semibold rounded-lg shadow-sm transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                        <span class="hidden sm:inline">Add Teacher</span>
                    </button>
                </div>
            </div>

            {{-- Mobile stats --}}
            <div class="flex lg:hidden items-center gap-3 sm:gap-4 text-xs text-gray-500 mt-3 flex-wrap">
                <span>Total: <strong class="text-gray-800">{{ $totalTeachers }}</strong></span>
                <span>Active: <strong class="text-emerald-600">{{ $activeTeachers }}</strong></span>
                <span>Inactive: <strong class="text-red-500">{{ $inactiveTeachers }}</strong></span>
                <span>This Year: <strong class="text-blue-600">{{ $thisYearJoining }}</strong></span>
            </div>
        </div>

        {{-- Filter bar — as the Students list has it: the search box gives up
             width before Clear drops to a line of its own. --}}
        <div class="border-t border-gray-200 bg-gray-50 px-4 sm:px-6 py-3">
            <div class="flex flex-wrap items-center gap-3">
                <div class="flex items-center gap-1.5 text-sm font-semibold text-gray-700">
                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" />
                    </svg>
                    Filter by:
                </div>

                <input wire:model.live.debounce.300ms="search" type="text"
                    placeholder="Search name, email, ID, phone…"
                    class="text-xs bg-white border border-gray-200 rounded-md px-3 py-1.5 text-gray-700 flex-[1_1_8rem] min-w-0 max-w-64
                           focus:ring-2 focus:ring-blue-500 focus:border-blue-500" />

                <select wire:model.live="filterClass"
                    class="text-xs bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700">
                    <option value="">All Classes</option>
                    @foreach ($standards as $standard)
                        <option value="{{ $standard->id }}">{{ $standard->name }}</option>
                    @endforeach
                </select>

                <select data-sole-section wire:model.live="filterSection" @disabled(!$filterClass)
                    class="text-xs bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700 disabled:opacity-50 disabled:cursor-not-allowed">
                    <option value="">All Sections</option>
                    @foreach ($filterSections as $section)
                        <option value="{{ $section->id }}">{{ $section->name }}</option>
                    @endforeach
                </select>

                <select wire:model.live="filterGender"
                    class="text-xs bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700">
                    <option value="">All Genders</option>
                    <option value="male">Male</option>
                    <option value="female">Female</option>
                    <option value="other">Other</option>
                </select>

                <select wire:model.live="filterStatus"
                    class="text-xs bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700">
                    <option value="">All Status</option>
                    <option value="1">Active</option>
                    <option value="0">Inactive</option>
                </select>

                @if ($search || $filterGender || $filterStatus !== '' || $filterClass || $filterSection)
                    <button wire:click="clearFilters" title="Clear all filters"
                        class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-red-600 bg-white border border-red-200 rounded-md hover:bg-red-50">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                        Clear
                    </button>
                @endif
            </div>
        </div>
    </div>

    <div class="p-4 sm:p-6 space-y-4 sm:space-y-5">

        {{-- ══════════════════════════════════════════════════
             DESKTOP TABLE
        ══════════════════════════════════════════════════ --}}
        <div class="hidden md:block bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full">
                    <thead class="bg-gray-50 border-b border-gray-200">
                        <tr>
                            <th
                                class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider w-12">
                                S.No</th>
                            <th
                                class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                                Teacher</th>
                            <th
                                class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                                Mobile</th>
                            <th
                                class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                                Email</th>
                            <th
                                class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                                Class Teacher</th>
                            <th
                                class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                                Gender</th>
                            <th
                                class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase tracking-wider">
                                Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse ($teachers as $index => $teacher)
                            <tr class="hover:bg-gray-50/70 transition-colors">
                                <td class="px-4 py-3">
                                    <span
                                        class="text-sm text-gray-500 font-medium">{{ $teachers->firstItem() + $index }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-3">
                                        @if ($teacher->user?->image && ($circle = \App\Support\PhotoCircle::of($teacher->user)))
                                            {{-- The circle set with Profile on the large photo --}}
                                            <span class="relative w-9 h-9 rounded-full overflow-hidden border border-gray-200 flex-shrink-0 cursor-pointer"
                                                wire:click="onImageClick({{ $teacher->user->id }})">
                                                <img src="{{ $teacher->user->image }}" alt="" style="{{ \App\Support\PhotoCircle::imgStyle($circle) }}">
                                            </span>
                                        @elseif ($teacher->user?->image)
                                            <img src="{{ $teacher->user->image }}"
                                                class="w-9 h-9 rounded-full object-cover object-top border border-gray-200 flex-shrink-0 cursor-pointer"
                                                wire:click="onImageClick({{ $teacher->user->id }})">
                                        @else
                                            <div
                                                class="w-9 h-9 rounded-full bg-teal-100 flex items-center justify-center flex-shrink-0">
                                                <span
                                                    class="text-xs font-semibold text-teal-600">{{ strtoupper(substr($teacher->user?->name ?? 'T', 0, 1)) }}</span>
                                            </div>
                                        @endif
                                        <div class="min-w-0">
                                            <p class="text-sm font-semibold text-gray-900 truncate"
                                                title="{{ $teacher->user?->name ?? '' }}">
                                                {{ $teacher->user?->name ?? '—' }}</p>
                                            {{-- What they sign in with --}}
                                            <p class="text-xs text-gray-400 truncate" title="{{ $teacher->user?->username ?? '' }}">
                                                {{ $teacher->user?->username ?? '' }}</p>
                                        </div>
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="text-sm text-gray-700">{{ $teacher->phone ?? '—' }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="text-sm text-gray-600 truncate block max-w-[200px]"
                                        title="{{ $teacher->user?->email ?? '' }}">{{ $teacher->user?->email ?: '—' }}</span>
                                </td>
                                {{-- Class this teacher is class-teacher of, as the Students list
                                     shows a class: plain text, the section's last letter after it (Class 8-A).
                                     Two or more sections of one class share its line: Class 6 A & B. --}}
                                <td class="px-4 py-3">
                                    @php
                                        $classTeacherOf = implode(', ', \App\Support\SectionNames::classLines($teacher->assignedClasses));
                                    @endphp
                                    <span class="text-sm {{ $classTeacherOf !== '' ? 'text-gray-700' : 'text-gray-400' }}">{{ $classTeacherOf !== '' ? $classTeacherOf : '—' }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="text-sm text-gray-700 capitalize">{{ $teacher->user?->gender ?: '—' }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="flex items-center justify-center gap-1">
                                        <span
                                            class="w-2 h-2 rounded-full flex-shrink-0 mr-1 {{ $teacher->user?->is_active ? 'bg-green-500' : 'bg-red-500' }}"
                                            title="{{ $teacher->user?->is_active ? 'Active' : 'Inactive' }}"></span>
                                        <button wire:click="onViewTeacherAdmin({{ $teacher->id }})"
                                            class="p-1.5 text-blue-600 hover:bg-blue-50 rounded-lg transition-colors"
                                            title="View">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M15 12a3 3 0 11-6 0 3 3 0 016 0zM2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                            </svg>
                                        </button>
                                        <button wire:click="onEditTeacher({{ $teacher->id }})"
                                            class="p-1.5 text-amber-600 hover:bg-amber-50 rounded-lg transition-colors"
                                            title="Edit">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                            </svg>
                                        </button>
                                        <button wire:click="onDeleteTeacher({{ $teacher->id }})"
                                            class="p-1.5 text-red-600 hover:bg-red-50 rounded-lg transition-colors"
                                            title="Delete">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor"
                                                viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                            </svg>
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-16 text-center">
                                    <div
                                        class="w-16 h-16 bg-gray-100 rounded-full flex items-center justify-center mx-auto mb-4">
                                        <svg class="w-8 h-8 text-gray-400" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5"
                                                d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                                        </svg>
                                    </div>
                                    <p class="text-gray-500 text-sm">No teachers found</p>
                                    @if ($search || $filterGender || $filterStatus !== '' || $filterClass || $filterSection)
                                        <button wire:click="clearFilters"
                                            class="mt-3 text-sm text-blue-600 hover:text-blue-800 font-medium">Clear
                                            filters</button>
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Pagination --}}
            @if ($teachers->hasPages())
                <div
                    class="px-6 py-4 border-t border-gray-100 flex flex-col sm:flex-row items-center justify-between gap-3">
                    <p class="text-sm text-gray-500">
                        Showing <span class="font-medium text-gray-700">{{ $teachers->firstItem() }}</span>
                        to <span class="font-medium text-gray-700">{{ $teachers->lastItem() }}</span>
                        of <span class="font-medium text-gray-700">{{ $teachers->total() }}</span>
                    </p>
                    <div class="flex items-center gap-1">
                        @if ($teachers->onFirstPage())
                            <span
                                class="px-3 py-1.5 text-sm text-gray-300 border border-gray-200 rounded-lg cursor-not-allowed">&laquo;
                                Prev</span>
                        @else
                            <button wire:click="previousPage"
                                class="px-3 py-1.5 text-sm text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-50">&laquo;
                                Prev</button>
                        @endif
                        @foreach ($teachers->getUrlRange(max(1, $teachers->currentPage() - 2), min($teachers->lastPage(), $teachers->currentPage() + 2)) as $page => $url)
                            <button wire:click="gotoPage({{ $page }})"
                                class="px-3 py-1.5 text-sm rounded-lg {{ $page == $teachers->currentPage() ? 'bg-blue-600 text-white border border-blue-600' : 'text-gray-600 border border-gray-300 hover:bg-gray-50' }}">{{ $page }}</button>
                        @endforeach
                        @if ($teachers->hasMorePages())
                            <button wire:click="nextPage"
                                class="px-3 py-1.5 text-sm text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-50">Next
                                &raquo;</button>
                        @else
                            <span
                                class="px-3 py-1.5 text-sm text-gray-300 border border-gray-200 rounded-lg cursor-not-allowed">Next
                                &raquo;</span>
                        @endif
                    </div>
                </div>
            @endif
        </div>

        {{-- ══════════════════════════════════════════════════
             MOBILE CARDS
        ══════════════════════════════════════════════════ --}}
        <div class="md:hidden space-y-3">
            @forelse ($teachers as $index => $teacher)
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                    <div class="flex items-center gap-3 p-4 border-b border-gray-100">
                        <span
                            class="text-xs font-bold text-gray-400 w-6 text-center">{{ $teachers->firstItem() + $index }}</span>
                        @if ($teacher->user?->image && ($circle = \App\Support\PhotoCircle::of($teacher->user)))
                            {{-- The circle set with Profile on the large photo --}}
                            <span class="relative w-10 h-10 rounded-full overflow-hidden border border-gray-200 flex-shrink-0"
                                wire:click="onImageClick({{ $teacher->user->id }})">
                                <img src="{{ $teacher->user->image }}" alt="" style="{{ \App\Support\PhotoCircle::imgStyle($circle) }}">
                            </span>
                        @elseif ($teacher->user?->image)
                            <img src="{{ $teacher->user->image }}"
                                class="w-10 h-10 rounded-full object-cover object-top border border-gray-200 flex-shrink-0"
                                wire:click="onImageClick({{ $teacher->user->id }})">
                        @else
                            <div
                                class="w-10 h-10 rounded-full bg-teal-100 flex items-center justify-center flex-shrink-0">
                                <span
                                    class="text-sm font-semibold text-teal-600">{{ strtoupper(substr($teacher->user?->name ?? 'T', 0, 1)) }}</span>
                            </div>
                        @endif
                        <div class="flex-1 min-w-0">
                            <p class="text-sm font-semibold text-gray-900 truncate">{{ $teacher->user?->name ?? '—' }}
                            </p>
                            @if ($teacher->user?->username)
                                <p class="text-xs text-gray-500 truncate">{{ $teacher->user->username }}</p>
                            @endif
                            <p class="text-xs text-gray-400">{{ $teacher->user?->email ?: '—' }}</p>
                        </div>
                        @if ($teacher->user?->is_active)
                            <span
                                class="inline-flex items-center gap-1 text-xs px-2 py-0.5 bg-green-50 text-green-700 rounded-full font-medium border border-green-100">
                                <span class="w-1.5 h-1.5 bg-green-500 rounded-full"></span> Active
                            </span>
                        @else
                            <span
                                class="inline-flex items-center gap-1 text-xs px-2 py-0.5 bg-red-50 text-red-600 rounded-full font-medium border border-red-100">
                                <span class="w-1.5 h-1.5 bg-red-500 rounded-full"></span> Inactive
                            </span>
                        @endif
                    </div>
                    <div class="px-4 py-3 space-y-2">
                        <div class="grid grid-cols-2 gap-2 text-sm">
                            <div class="min-w-0">
                                <p class="text-xs text-gray-400">Mobile</p>
                                <p class="text-gray-700 font-medium truncate">{{ $teacher->phone ?? '—' }}</p>
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs text-gray-400">Class Teacher</p>
                                <div class="flex flex-wrap gap-1.5 mt-0.5">
                                    @forelse (\App\Support\SectionNames::classLines($teacher->assignedClasses) as $classLine)
                                        <span
                                            class="text-xs px-2 py-0.5 bg-blue-50 text-blue-700
                                            rounded-full font-medium border border-blue-100 whitespace-nowrap">
                                            {{ $classLine }}
                                        </span>
                                    @empty
                                        <p class="text-gray-700 font-medium">—</p>
                                    @endforelse
                                </div>
                            </div>
                            <div class="min-w-0">
                                <p class="text-xs text-gray-400">Gender</p>
                                <p class="text-gray-700 font-medium truncate capitalize">{{ $teacher->user?->gender ?: '—' }}</p>
                            </div>
                        </div>
                    </div>
                    <div class="flex items-center border-t border-gray-100 divide-x divide-gray-100">
                        <button wire:click="onViewTeacherAdmin({{ $teacher->id }})"
                            class="flex-1 flex items-center justify-center gap-1.5 py-2.5 text-xs font-medium text-blue-600 hover:bg-blue-50">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M15 12a3 3 0 11-6 0 3 3 0 016 0zM2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                            </svg> View
                        </button>
                        <button wire:click="onEditTeacher({{ $teacher->id }})"
                            class="flex-1 flex items-center justify-center gap-1.5 py-2.5 text-xs font-medium text-amber-600 hover:bg-amber-50">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                            </svg> Edit
                        </button>
                        <button wire:click="onDeleteTeacher({{ $teacher->id }})"
                            class="flex-1 flex items-center justify-center gap-1.5 py-2.5 text-xs font-medium text-red-600 hover:bg-red-50">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                            </svg> Delete
                        </button>
                    </div>
                </div>
            @empty
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm p-8 text-center">
                    <p class="text-gray-500 text-sm">No teachers found</p>
                    @if ($search || $filterGender || $filterStatus !== '' || $filterClass || $filterSection)
                        <button wire:click="clearFilters"
                            class="mt-3 text-sm text-blue-600 hover:text-blue-800 font-medium">Clear filters</button>
                    @endif
                </div>
            @endforelse

            @if ($teachers->hasPages())
                <div
                    class="flex items-center justify-between bg-white rounded-xl border border-gray-200 shadow-sm px-4 py-3">
                    <p class="text-xs text-gray-500">{{ $teachers->firstItem() }}–{{ $teachers->lastItem() }} of
                        {{ $teachers->total() }}</p>
                    <div class="flex items-center gap-1">
                        @if (!$teachers->onFirstPage())
                            <button wire:click="previousPage"
                                class="px-2.5 py-1 text-xs text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-50">Prev</button>
                        @endif
                        <span
                            class="px-2.5 py-1 text-xs bg-blue-600 text-white rounded-lg">{{ $teachers->currentPage() }}</span>
                        @if ($teachers->hasMorePages())
                            <button wire:click="nextPage"
                                class="px-2.5 py-1 text-xs text-gray-600 border border-gray-300 rounded-lg hover:bg-gray-50">Next</button>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- ══════════════════════════════════════════════════
         ADD / EDIT TEACHER SLIDE-IN PANEL (Exams style)
         In a file of its own: Payroll's Add → Teacher shows the same form.
    ══════════════════════════════════════════════════ --}}
    @include('livewire.partials.teacher-form-panel')

    {{-- ══════════════════════════════════════════════════
         VIEW TEACHER SLIDE-IN PANEL
    ══════════════════════════════════════════════════ --}}
    @if ($showViewModal && !empty($viewData))
        <div class="fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden">
            <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closeViewModal"></div>
            <div class="absolute top-0 right-0 bottom-0 w-full max-w-xl bg-white shadow-2xl flex flex-col">

                {{-- Fixed header --}}
                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold text-gray-900 truncate">{{ $viewData['user']->name ?? ($viewModalTitle ?: 'Teacher Details') }}</h2>
                        <p class="text-xs text-gray-500 mt-0.5 truncate">
                            {{ ($viewData['user']->email ?? '') !== '' ? $viewData['user']->email . ' · ' : '' }}{{ ($viewData['user']->is_active ?? false) ? 'Active' : 'Inactive' }}
                        </p>
                    </div>
                    <button wire:click="closeViewModal" class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100 flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>

                {{-- Scrollable body — one plain label/value row list, same as Exam's view panel --}}
                <div class="flex-1 overflow-y-auto px-6 py-6 space-y-4">
                    {{-- The photo; a click opens it large, to change or take off --}}
                    <div class="flex justify-center pb-2">
                        @if ($viewData['user']->image ?? null)
                            <button type="button" wire:click="openPhotoViewer" title="View photo"
                                class="rounded-full focus:outline-none focus:ring-2 focus:ring-blue-500 focus:ring-offset-2">
                                <img src="{{ $viewData['user']->image }}" alt="{{ $viewData['user']->name ?? '' }}"
                                    class="w-24 h-24 rounded-full object-cover border border-gray-200 cursor-zoom-in hover:opacity-90">
                            </button>
                        @else
                            <button type="button" wire:click="openPhotoViewer" title="Add a photo"
                                class="w-24 h-24 rounded-full bg-teal-100 flex items-center justify-center">
                                <span class="text-3xl font-semibold text-teal-600">{{ strtoupper(substr($viewData['user']->name ?? 'T', 0, 1)) }}</span>
                            </button>
                        @endif
                    </div>

                    @php
                        // Dates as the Students panel shows them (12 Sep 2024); whatever
                        // can't be read as a date is shown as it is.
                        $viewDate = function ($d) {
                            if (!$d) {
                                return 'N/A';
                            }
                            try {
                                return \Carbon\Carbon::parse($d)->format('d M Y');
                            } catch (\Throwable $e) {
                                return (string) $d;
                            }
                        };
                    @endphp
                    @foreach ([
                        'Username'           => $viewData['user']->username ?? 'N/A',
                        'Employee ID'        => $viewData['detail']->employee_id ?? 'N/A',
                        'Mobile'             => $viewData['user']->mobile_number ?? 'N/A',
                        'Gender'             => $viewData['user']->gender ? ucfirst($viewData['user']->gender) : 'N/A',
                        'Date of Birth'      => $viewDate($viewData['user']->dob ?? null),
                        'Emergency Contact'  => $viewData['detail']->emergency_contact ?? 'N/A',
                        'Date of Joining'    => $viewDate($viewData['detail']->date_of_joining ?? null),
                        'Qualification'      => $viewData['detail']->qualification ?? 'N/A',
                        'Address'            => $viewData['detail']->address ?? 'N/A',
                        'City'               => $viewData['detail']->city ?? 'N/A',
                        'State'              => $viewData['detail']->state ?? 'N/A',
                        'Pincode'            => $viewData['detail']->pincode ?? 'N/A',
                    ] as $label => $value)
                        <div class="grid grid-cols-3 gap-3 text-sm">
                            <span class="text-xs text-gray-400 uppercase tracking-wider">{{ $label }}</span>
                            <span class="col-span-2 text-gray-800 font-medium">{{ $value }}</span>
                        </div>
                    @endforeach

                    @if (!empty($viewData['assignments']) && count($viewData['assignments']) > 0)
                        <div class="grid grid-cols-3 gap-3 text-sm">
                            <span class="text-xs text-gray-400 uppercase tracking-wider">Assigned Classes</span>
                            <span class="col-span-2 text-gray-800 font-medium">
                                {{ collect($viewData['assignments'])->map(fn ($a) => trim(($a->standard?->name ?? '—') . ($a->section ? ' - ' . $a->section->name : '')))->implode(', ') }}
                            </span>
                        </div>
                    @endif

                    {{-- The ID card the attendance machines know them by (biometric attendance on) --}}
                    @if (!empty($viewData['detail']?->id) && \App\Support\Biometric::enabled((int) $viewData['detail']->organization_id))
                        <livewire:admin.biometric-card holder-type="teacher" :holder-id="(int) $viewData['detail']->id" :key="'bio-card-t-' . $viewData['detail']->id" />
                    @endif

                    {{-- Attendance, overall — "-" where nothing is marked yet --}}
                    <div class="pt-4 mt-2 border-t border-gray-100 space-y-4">
                        <div class="grid grid-cols-3 gap-3 text-sm">
                            <span class="text-xs text-gray-400 uppercase tracking-wider">Attendance</span>
                            <span class="col-span-2 text-gray-800 font-medium">{{ $viewData['attendance'] ?? '-' }}</span>
                        </div>
                    </div>
                </div>

                {{-- Fixed footer --}}
                <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-between flex-shrink-0">
                    @if (!empty($viewData['detail']?->id))
                        <button wire:click="onEditTeacher({{ $viewData['detail']->id }})" type="button"
                            class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">Edit</button>
                    @else
                        <span></span>
                    @endif
                    <div class="flex items-center gap-2">
                        {{-- Only when the super admin has Send Credentials on for the school (WhatsApp tab). --}}
                        @if (\App\Services\SchoolWhatsApp::credentialsOn((int) ($viewData['user']->organization_id ?? 0)))
                        {{-- Send Credentials: the WhatsApp welcome again — admission no. / username and password (2026-10-14). --}}
                        <button type="button" wire:click="sendCredentials" wire:confirm="Send the login details again on WhatsApp?"
                            wire:loading.attr="disabled" wire:target="sendCredentials"
                            class="inline-flex items-center gap-1.5 px-3 sm:px-4 py-2 text-sm font-medium text-emerald-700 border border-emerald-200 hover:bg-emerald-50 rounded-md whitespace-nowrap disabled:opacity-60">
                            <svg class="w-4 h-4 flex-shrink-0" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.47 14.38c-.3-.15-1.75-.86-2.02-.96-.27-.1-.47-.15-.67.15-.2.3-.77.96-.94 1.16-.17.2-.35.22-.64.07-.3-.15-1.25-.46-2.38-1.47-.88-.79-1.47-1.76-1.65-2.06-.17-.3-.02-.46.13-.6.13-.14.3-.35.45-.52.15-.18.2-.3.3-.5.1-.2.05-.37-.03-.52-.07-.15-.67-1.6-.92-2.2-.24-.58-.49-.5-.67-.5h-.57c-.2 0-.52.07-.79.37-.27.3-1.04 1.02-1.04 2.48 0 1.46 1.07 2.88 1.22 3.08.15.2 2.1 3.2 5.08 4.48.71.31 1.26.49 1.7.63.71.23 1.36.2 1.87.12.57-.08 1.75-.72 2-1.41.25-.7.25-1.29.17-1.41-.07-.13-.27-.2-.57-.35M12.05 21.5h-.01a9.4 9.4 0 01-4.8-1.31l-.34-.2-3.57.94.95-3.48-.22-.36a9.39 9.39 0 01-1.44-5.01c0-5.2 4.23-9.43 9.44-9.43 2.52 0 4.89.98 6.67 2.77a9.37 9.37 0 012.76 6.67c0 5.2-4.23 9.43-9.44 9.43m8.03-17.47A11.28 11.28 0 0012.05.7C5.79.7.7 5.79.7 12.04c0 2 .52 3.95 1.52 5.67L.6 23.6l6.03-1.58a11.33 11.33 0 005.42 1.38h.01c6.25 0 11.34-5.09 11.34-11.34 0-3.03-1.18-5.88-3.32-8.02" /></svg>
                            Send Credentials
                        </button>
                        @endif
                        <button wire:click="closeViewModal" type="button"
                            class="px-5 py-2 text-sm font-medium text-white bg-gray-900 hover:bg-gray-800 rounded-md">Close</button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- ══════════════════════════════════════════════════
         PHOTO VIEWER — the teacher's photo large, with edit and remove
    ══════════════════════════════════════════════════ --}}
    @if ($showViewModal && $showPhotoViewer && !empty($viewData))
        {{-- In the middle of the whole window: lms-cover lifts the page's layer
             over the top bar and the sidebar while it is open, so its buttons are
             no longer hidden under the bar. It scrolls rather than clips when it
             is taller than the window (m-auto centres without cutting off the top). --}}
        <div class="lms-cover fixed inset-0 z-[9999] flex overflow-y-auto p-4 bg-black/80"
            wire:click.self="closePhotoViewer">
            <div class="relative m-auto flex flex-col items-center max-w-full">
                {{-- Edit, remove and close --}}
                <div class="flex items-center gap-2 mb-3 self-end">
                    <label title="{{ ($viewData['user']->image ?? null) ? 'Change photo' : 'Add photo' }}"
                        class="w-10 h-10 flex items-center justify-center rounded-full bg-white/15 hover:bg-white/25 text-white cursor-pointer">
                        <x-admin.photo-editor model="viewPhotoUpload" class="hidden" save="Save" />
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
                    </label>
                    @if ($viewData['user']->image ?? null)
                        {{-- The photo cropped, and saved at once (as Change does) --}}
                        <button type="button" x-data title="Crop photo"
                            x-on:click="$dispatch('lms-crop-photo', { model: 'viewPhotoUpload', url: @js(route('admin.teacher.photo', ['organization' => auth()->user()->organization_id, 'user' => $viewData['user']->id])) })"
                            class="w-10 h-10 flex items-center justify-center rounded-full bg-white/15 hover:bg-white/25 text-white">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 2v14a2 2 0 002 2h14M18 22V8a2 2 0 00-2-2H2" /></svg>
                        </button>
                        <button type="button" wire:click="$set('confirmPhotoRemove', true)" title="Remove photo"
                            class="w-10 h-10 flex items-center justify-center rounded-full bg-white/15 hover:bg-red-600 text-white">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                        </button>
                    @endif
                    <button type="button" wire:click="closePhotoViewer" title="Close"
                        class="w-10 h-10 flex items-center justify-center rounded-full bg-white/15 hover:bg-white/25 text-white">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>

                @if ($viewData['user']->image ?? null)
                    {{-- Every photo in one square, whatever its own size: filled (as the round
                         avatar is), and small enough to leave room for the buttons above it. --}}
                    <img src="{{ $viewData['user']->image }}" alt="{{ $viewData['user']->name ?? '' }}"
                        style="--photo: min(28rem, 90vw, calc(100vh - 8rem)); width: var(--photo); height: var(--photo)"
                        class="rounded-lg object-cover shadow-2xl bg-white">
                @else
                    <div class="w-64 h-64 rounded-lg bg-teal-100 flex items-center justify-center">
                        <span class="text-7xl font-semibold text-teal-600">{{ strtoupper(substr($viewData['user']->name ?? 'T', 0, 1)) }}</span>
                    </div>
                @endif

                <p wire:loading wire:target="viewPhotoUpload" class="mt-3 text-sm text-white">Uploading…</p>
                @error('viewPhotoUpload')<p class="mt-3 text-sm text-red-300">{{ $message }}</p>@enderror

                @if ($confirmPhotoRemove)
                    <div class="mt-4 bg-white rounded-lg shadow-xl px-4 py-3 flex items-center gap-3">
                        <span class="text-sm text-gray-800">Remove this photo?</span>
                        <button type="button" wire:click="$set('confirmPhotoRemove', false)" class="px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-100 rounded-md">Cancel</button>
                        <button type="button" wire:click="removeTeacherPhoto" wire:loading.attr="disabled"
                            class="px-3 py-1.5 text-sm font-medium text-white bg-red-600 hover:bg-red-700 rounded-md disabled:opacity-60">Remove</button>
                    </div>
                @endif
            </div>
        </div>
    @endif

    {{-- ══════════════════════════════════════════════════
         LIST PHOTO — a photo in the list, clicked, shown large in the
         middle of the window (lms-cover), its cross in its own corner
    ══════════════════════════════════════════════════ --}}
    @if ($openImage && $imagePath)
        <div class="lms-cover fixed inset-0 z-[9999] flex overflow-y-auto p-4 bg-black/80"
            wire:click.self="closeImage" x-on:keydown.escape.window="$wire.closeImage()">
            <div class="relative m-auto max-w-full">
                {{-- The whole photo, nothing of it cut off --}}
                <img src="{{ $imagePath }}" alt=""
                    style="max-width: min(56rem, 92vw); max-height: calc(100vh - 6rem); min-width: 8rem"
                    class="block w-auto h-auto rounded-lg shadow-2xl bg-white">
                @if ($imageUserId)
                    {{-- Profile: the circle the lists show of it, set by moving and
                         zooming the photo under it; the photo is left as it is --}}
                    <x-admin.photo-circle method="saveListPhotoCircle" />
                    <button type="button" x-data title="Profile photo"
                        data-url="{{ $imagePath }}" data-circle="{{ json_encode($imageCircle) }}"
                        x-on:click="$dispatch('lms-circle-photo', { method: 'saveListPhotoCircle', url: $el.dataset.url, circle: JSON.parse($el.dataset.circle || 'null') })"
                        class="absolute top-2 w-9 h-9 flex items-center justify-center rounded-full bg-black/50 hover:bg-black/70 text-white"
                        style="right: 5.5rem">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17.982 18.725A7.488 7.488 0 0012 15.75a7.488 7.488 0 00-5.982 2.975m11.963 0a9 9 0 10-11.963 0m11.963 0A8.966 8.966 0 0112 21a8.966 8.966 0 01-5.982-2.275M15 9.75a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                    </button>

                    {{-- Crop it here and Save: the cut photo replaces it at once (crop only — no circle) --}}
                    <x-admin.photo-editor model="listPhotoUpload" class="hidden" save="Save" :circle="false" />
                    <button type="button" x-data title="Crop photo"
                        x-on:click="$dispatch('lms-crop-photo', { model: 'listPhotoUpload', url: @js(route('admin.teacher.photo', ['organization' => auth()->user()->organization_id, 'user' => $imageUserId])) })"
                        class="absolute top-2 right-12 w-9 h-9 flex items-center justify-center rounded-full bg-black/50 hover:bg-black/70 text-white">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 2v14a2 2 0 002 2h14M18 22V8a2 2 0 00-2-2H2" /></svg>
                    </button>
                @endif
                <p wire:loading wire:target="listPhotoUpload" class="absolute bottom-2 left-2 px-2 py-1 rounded bg-black/60 text-xs text-white">Saving…</p>
                <button type="button" wire:click="closeImage" title="Close"
                    class="absolute top-2 right-2 w-9 h-9 flex items-center justify-center rounded-full bg-black/50 hover:bg-black/70 text-white">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
            </div>
        </div>
    @endif

    {{-- ══════════════════════════════════════════════════
         DELETE CONFIRM OVERLAY (replaces broken WireUI dialog)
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
                        <h3 class="text-base font-semibold text-gray-900 mb-1">Delete teacher?</h3>
                        <p class="text-sm text-gray-500">This will permanently delete the teacher account, profile, class assignments, and uploaded photo. This action cannot be undone.</p>
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2 mt-5">
                    <button wire:click="cancelDelete" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md transition-colors">Cancel</button>
                    <button wire:click="confirmDelete" wire:loading.attr="disabled"
                        class="px-4 py-2 text-sm font-medium text-white bg-red-600 hover:bg-red-700 rounded-md disabled:opacity-60 flex items-center gap-1.5">
                        <span wire:loading.remove wire:target="confirmDelete">Delete Teacher</span>
                        <span wire:loading wire:target="confirmDelete">Deleting...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

</div>
