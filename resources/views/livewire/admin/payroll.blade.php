<div class="min-h-screen bg-gray-50">
    <style>[x-cloak]{display:none !important;}</style>

    {{-- The Super Admin's Payroll (livewire/super-admin/payroll and its payroll-*
         partials) with the school's own people (user's ask of 2027-01-01): the
         same header, tabs, filter bars, cards, Payout, Salary Account,
         Payments and Documents. The add forms — teacher, driver, management,
         employee — are the school's. Change a shared partial: see both. --}}
    @php
        $typeChip = [
            'teacher'    => 'bg-blue-50 text-blue-700 border-blue-100',
            'management' => 'bg-purple-50 text-purple-700 border-purple-100',
            'employee'   => 'bg-emerald-50 text-emerald-700 border-emerald-100',
            'driver'     => 'bg-amber-50 text-amber-700 border-amber-100',
        ];
        $typeOptions = [
            'management' => 'Management',
            'teacher'    => 'Teacher',
            'driver'     => 'Driver',
            'employee'   => 'Employee',
        ];
        $typeName = fn ($t) => $typeOptions[$t] ?? ucfirst((string) $t);
        // "Principal · Management"; "Teacher, Driver" for one person who is both.
        $payRole  = function ($e) use ($typeName) {
            $types = array_map($typeName, $e->types());
            $says  = trim((string) $e->designation);
            $known = in_array(mb_strtolower($says), array_map('mb_strtolower', $types), true);
            return $says !== '' && !$known ? $says . ' · ' . implode(', ', $types) : implode(', ', $types);
        };
        $payIcon  = 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065zM15 12a3 3 0 11-6 0 3 3 0 016 0z';
    @endphp

    {{-- ══════════ STICKY: HEADER + TABS + FILTERS ══════════ --}}
    <div class="sticky top-0 z-40">
    {{-- ══════════ HEADER ══════════ --}}
    <div class="bg-white border-b border-gray-200 px-4 sm:px-6 py-3">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 sm:min-h-9">
            <div class="flex items-center gap-2.5">
                {{-- Salary Account: a month goes back to the months, a person to everyone. --}}
                @if ($activeTab === 'salary' && $salaryPerson)
                    @php $backTo = $salaryMonthView !== '' ? 'All months' : 'Everyone'; @endphp
                    <button type="button" wire:click="{{ $salaryMonthView !== '' ? 'closeSalaryMonth' : "\$set('salaryEmpId', '')" }}" title="{{ $backTo }}" aria-label="{{ $backTo }}"
                        class="inline-flex items-center justify-center w-9 h-9 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 rounded-full transition-colors"><x-icon name="arrow-left" class="w-4 h-4" /></button>
                @endif
                <h1 class="text-lg sm:text-xl font-bold text-gray-900">Payroll</h1>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                {{-- Same divided analytics strip the Students header uses --}}
                <div class="hidden lg:flex items-center gap-4 text-sm text-gray-500 mr-3 divide-x divide-gray-200">
                    <span class="pr-4">Total: <strong class="text-gray-800">{{ $empStats['total'] }}</strong></span>
                    <span class="px-4">Mgmt: <strong class="text-purple-600">{{ $empStats['management'] }}</strong></span>
                    <span class="px-4">Teachers: <strong class="text-blue-600">{{ $empStats['teacher'] }}</strong></span>
                    <span class="px-4">Drivers: <strong class="text-amber-600">{{ $empStats['driver'] }}</strong></span>
                    <span class="pl-4">Employees: <strong class="text-emerald-600">{{ $empStats['employee'] }}</strong></span>
                </div>

                @if ($activeTab === 'employees')
                    <button wire:click="openEmpModal()"
                        class="inline-flex items-center gap-1.5 px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg shadow-sm transition-colors ml-1">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                        Add Employee
                    </button>
                @endif

                {{-- Paid leaves, the pay day and the weekly off --}}
                @if ($activeTab === 'salary')
                    <button type="button" wire:click="openPaySettings" title="Payroll settings" aria-label="Payroll settings"
                        class="inline-flex items-center justify-center w-9 h-9 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 rounded-full transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $payIcon }}" /></svg>
                    </button>
                @endif
                @if ($activeTab === 'payout' && ($payoutSum['left'] ?? 0) > 0 && ($payoutSum['over'] ?? false))
                    @if ($rzpOn)
                        <button type="button" wire:click="openPayAll" title="Payments already made outside Razorpay"
                            class="inline-flex items-center gap-1.5 px-3 sm:px-4 py-2 bg-white border border-gray-200 hover:bg-gray-50 text-gray-700 text-sm font-semibold rounded-lg transition-colors">Record All</button>
                    @endif
                    <button type="button" wire:click="{{ $rzpOn ? 'openRazorpayAll' : 'openPayAll' }}"
                        class="inline-flex items-center gap-1.5 px-3 sm:px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg shadow-sm transition-colors">
                        Pay All Due
                    </button>
                @endif

                {{-- Mark Salary tab: Add Payment on a month's own screen, for that month
                     (the months list has none) --}}
                @if ($activeTab === 'salary' && $salaryPerson && $salaryMonthView !== ''
                    && collect($salaryAccount['months'] ?? [])->contains('ym', $salaryMonthView))
                    <button wire:click="openSalaryPayment('{{ $salaryMonthView }}')"
                        class="inline-flex items-center gap-1.5 px-3 sm:px-4 py-2 bg-blue-600 hover:bg-blue-700
                               text-white text-sm font-semibold rounded-lg shadow-sm transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" /></svg>
                        Add Payment
                    </button>
                @endif

                {{-- Attendance tab: opens the mark panel on today, for everyone at once --}}
                @if ($activeTab === 'attendance' && $attendanceMode === 'view')
                    <button wire:click="openMarkPanel"
                        class="inline-flex items-center gap-1.5 px-3 sm:px-4 py-2 bg-blue-600 hover:bg-blue-700
                               text-white text-sm font-semibold rounded-lg shadow-sm transition-colors">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01" /></svg>
                        Mark Attendance
                    </button>
                @endif
            </div>
        </div>

        {{-- Mobile / Tablet stats --}}
        <div class="flex lg:hidden items-center gap-3 sm:gap-4 text-xs text-gray-500 mt-3 flex-wrap">
            <span>Total: <strong class="text-gray-800">{{ $empStats['total'] }}</strong></span>
            <span>Mgmt: <strong class="text-purple-600">{{ $empStats['management'] }}</strong></span>
            <span>Teachers: <strong class="text-blue-600">{{ $empStats['teacher'] }}</strong></span>
            <span>Drivers: <strong class="text-amber-600">{{ $empStats['driver'] }}</strong></span>
            <span>Employees: <strong class="text-emerald-600">{{ $empStats['employee'] }}</strong></span>
        </div>
    </div>

    {{-- ══════════ TABS ══════════ --}}
    <div class="bg-white border-b border-gray-200 px-4 sm:px-6">
        <nav class="flex gap-1 overflow-x-auto">
            @foreach (['analytics' => 'Analytics', 'employees' => 'Employees', 'attendance' => 'Attendance', 'payout' => 'Payout', 'salary' => 'Salary Account', 'payments' => 'Payments', 'documents' => 'Documents'] as $tab => $label)
                <button wire:click="$set('activeTab', '{{ $tab }}')"
                    class="py-3 px-4 text-sm font-medium whitespace-nowrap border-b-2 transition-colors
                        {{ $activeTab === $tab ? 'border-blue-600 text-blue-600' : 'border-transparent text-gray-500 hover:text-gray-700' }}">
                    {{ $label }}
                </button>
            @endforeach
        </nav>
    </div>

    {{-- ══════════ FILTER BAND (full-width, exams-style, per tab) ══════════ --}}
    @php $filterIcon = 'M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z'; @endphp

    @if ($activeTab === 'employees')
        <div class="bg-gray-50 border-b border-gray-200 px-4 sm:px-6 py-3">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <div class="flex items-center gap-1.5 text-sm font-semibold text-gray-700">
                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $filterIcon }}" /></svg>
                    Filter by:
                </div>
                <input wire:model.live.debounce.300ms="empSearch" type="text" placeholder="Search name, designation, mobile…"
                    class="text-xs bg-white border border-gray-200 rounded-md px-3 py-1.5 text-gray-700 flex-[1_1_8rem] min-w-0 max-w-64 focus:ring-2 focus:ring-blue-500 focus:border-blue-500" />
                <select wire:model.live="empTypeFilter" class="text-xs min-w-0 max-w-[13rem] bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700">
                    <option value="">All Types</option>
                    @foreach ($typeOptions as $val => $label)<option value="{{ $val }}">{{ $label }}</option>@endforeach
                </select>
                <span class="text-gray-300">·</span>
                <div class="flex items-center gap-1.5 text-xs font-semibold text-gray-700">
                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 4h13M3 8h9m-9 4h6m4 0l4-4m0 0l4 4m-4-4v12" /></svg>
                    Sort:
                </div>
                <select wire:model.live="empSort" class="text-xs min-w-0 max-w-[13rem] bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700">
                    <option value="type_order">Type (Mgmt → Teacher → Driver → Employee)</option>
                    <option value="name_asc">Name (A–Z)</option>
                    <option value="name_desc">Name (Z–A)</option>
                    <option value="salary_asc">Salary (Low–High)</option>
                    <option value="salary_desc">Salary (High–Low)</option>
                </select>
                @if ($empSearch || $empTypeFilter || $empSort !== 'type_order')
                    <button wire:click="clearEmpFilters" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-red-600 bg-white border border-red-200 rounded-md hover:bg-red-50">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                        Clear
                    </button>
                @endif
            </div>
        </div>

    @elseif ($activeTab === 'attendance' && $attendanceMode === 'view')
        {{-- Two ways in: a person (their months), or a date (everyone, that day).
             The type is optional and only shortens either list (2026-12-26). --}}
        <div class="bg-gray-50 border-b border-gray-200 px-4 sm:px-6 py-3">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <div class="flex items-center gap-1.5 text-sm font-semibold text-gray-700">
                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $filterIcon }}" /></svg>
                    Filter by:
                </div>
                <select wire:model.live="filterAttendanceType" class="text-xs min-w-0 max-w-[13rem] bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700">
                    <option value="">All types</option>
                    @foreach ($typeOptions as $val => $label)<option value="{{ $val }}">{{ $label }}</option>@endforeach
                </select>
                <select wire:model.live="attEmpId"
                    class="text-xs min-w-0 max-w-[13rem] bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700 disabled:opacity-50 disabled:cursor-not-allowed">
                    <option value="">Select employee</option>
                    @foreach ($attEmployees as $emp)
                        <option value="{{ $emp->id }}">{{ $emp->name }}</option>
                    @endforeach
                </select>
                <span class="text-gray-300 text-xs">or</span>
                <div class="flex items-center gap-1.5">
                    <label class="text-xs text-gray-500">Date</label>
                    <input type="date" wire:model.live="attendanceDate" max="{{ now()->format('Y-m-d') }}"
                        class="text-xs bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700 focus:ring-2 focus:ring-blue-500 focus:border-blue-500" />
                </div>
                @if ($attendanceDate || $filterAttendanceType || $attEmpId)
                    <button wire:click="clearAttFilters" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-red-600 bg-white border border-red-200 rounded-md hover:bg-red-50">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                        Clear
                    </button>
                @endif
            </div>
        </div>

    @elseif ($activeTab === 'payout')
        {{-- The month (this one as it opens), who is still to be paid, the type and a name. --}}
        <div class="bg-gray-50 border-b border-gray-200 px-4 sm:px-6 py-3">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <div class="flex items-center gap-1.5 text-sm font-semibold text-gray-700">
                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $filterIcon }}" /></svg>
                    Filter by:
                </div>
                <input type="month" wire:model.live="payoutMonth" max="{{ now()->format('Y-m') }}" aria-label="Month" class="text-xs bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700" />
                <select wire:model.live="payoutStatus" aria-label="Status" class="text-xs min-w-0 max-w-[13rem] bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700">
                    <option value="">Everyone</option>
                    <option value="due">To pay</option>
                    <option value="paid">Paid</option>
                </select>
                <select wire:model.live="payoutType" aria-label="Type" class="text-xs min-w-0 max-w-[13rem] bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700">
                    <option value="">All types</option>
                    @foreach ($typeOptions as $val => $label)<option value="{{ $val }}">{{ $label }}</option>@endforeach
                </select>
                <input type="text" wire:model.live.debounce.300ms="payoutSearch" placeholder="Search employee…"
                    class="text-xs bg-white border border-gray-200 rounded-md px-3 py-1.5 text-gray-700 flex-[1_1_8rem] min-w-0 max-w-64" />
                @if ($payoutMonth !== now()->format('Y-m') || $payoutStatus !== '' || $payoutType !== '' || $payoutSearch !== '')
                    <button wire:click="clearPayoutFilters" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-red-600 bg-white border border-red-200 rounded-md hover:bg-red-50">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                        Clear
                    </button>
                @endif
            </div>
        </div>

    @elseif ($activeTab === 'salary')
        {{-- A person (the type only shortens the list): the tab is their salary account. --}}
        <div class="bg-gray-50 border-b border-gray-200 px-4 sm:px-6 py-3">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <div class="flex items-center gap-1.5 text-sm font-semibold text-gray-700">
                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $filterIcon }}" /></svg>
                    Filter by:
                </div>
                <select wire:model.live="salaryType" class="text-xs min-w-0 max-w-[13rem] bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700">
                    <option value="">All types</option>
                    @foreach ($typeOptions as $val => $label)<option value="{{ $val }}">{{ $label }}</option>@endforeach
                </select>
                <select wire:model.live="salaryEmpId"
                    class="text-xs min-w-0 max-w-[13rem] bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700 disabled:opacity-50 disabled:cursor-not-allowed">
                    <option value="">Select employee</option>
                    @foreach ($salaryPeople as $emp)
                        <option value="{{ $emp->id }}">{{ $emp->name }}</option>
                    @endforeach
                </select>
                @if ($salaryPerson && $salaryAccount)
                    {{-- The month open (its row's arrow sets it); All months goes back to the list. --}}
                    <select wire:model.live="salaryMonthView"
                        class="text-xs min-w-0 max-w-[13rem] bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700">
                        <option value="">All months</option>
                        @foreach ($salaryAccount['months'] as $mo)
                            <option value="{{ $mo['ym'] }}">{{ $mo['label'] }}</option>
                        @endforeach
                    </select>
                @endif
                @if ($salaryType || $salaryEmpId)
                    <button wire:click="clearSalaryPerson" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-red-600 bg-white border border-red-200 rounded-md hover:bg-red-50">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                        Clear
                    </button>
                @endif
            </div>
        </div>

    @elseif ($activeTab === 'payments')
        {{-- A type, a person, a month — each on its own or together. Nothing picked: every payment. --}}
        <div class="bg-gray-50 border-b border-gray-200 px-4 sm:px-6 py-3">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <div class="flex items-center gap-1.5 text-sm font-semibold text-gray-700">
                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $filterIcon }}" /></svg>
                    Filter by:
                </div>
                <select wire:model.live="filterPaymentType" class="text-xs min-w-0 max-w-[13rem] bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700">
                    <option value="">All types</option>
                    @foreach ($typeOptions as $val => $label)<option value="{{ $val }}">{{ $label }}</option>@endforeach
                </select>
                <select wire:model.live="filterPaymentEmpId"
                    class="text-xs min-w-0 max-w-[13rem] bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700 disabled:opacity-50 disabled:cursor-not-allowed">
                    <option value="">All employees</option>
                    @foreach ($paymentPeople as $emp)
                        <option value="{{ $emp->id }}">{{ $emp->name }}</option>
                    @endforeach
                </select>
                <div class="flex items-center gap-1.5">
                    <label class="text-xs text-gray-500">Month</label>
                    <input type="month" wire:model.live="filterPaymentMonth" class="text-xs bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700" />
                </div>
                @if ($filterPaymentType || $filterPaymentEmpId || $filterPaymentMonth)
                    <button wire:click="clearPaymentFilters" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-red-600 bg-white border border-red-200 rounded-md hover:bg-red-50">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                        Clear
                    </button>
                @endif
            </div>
        </div>
    @elseif ($activeTab === 'documents')
        <div class="bg-gray-50 border-b border-gray-200 px-4 sm:px-6 py-3">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2">
                <div class="flex items-center gap-1.5 text-sm font-semibold text-gray-700">
                    <svg class="w-4 h-4 text-gray-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $filterIcon }}" /></svg>
                    Filter by:
                </div>
                <select wire:model.live="docType" class="text-xs min-w-0 max-w-[13rem] bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700">
                    <option value="">All types</option>
                    @foreach ($typeOptions as $val => $label)<option value="{{ $val }}">{{ $label }}</option>@endforeach
                </select>
                <select wire:model.live="docEmpId" class="text-xs min-w-0 max-w-[13rem] bg-white border border-gray-200 rounded-md px-2.5 py-1.5 text-gray-700">
                    <option value="">All employees</option>
                    @foreach ($docPeople as $emp)<option value="{{ $emp->id }}">{{ $emp->name }}</option>@endforeach
                </select>
                @if ($docType || $docEmpId)
                    <button wire:click="clearDocFilters" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-red-600 bg-white border border-red-200 rounded-md hover:bg-red-50">Clear</button>
                @endif
            </div>
        </div>
    @endif
    </div>{{-- /sticky
 header+tabs+filters --}}

    <div class="p-4 sm:p-6 space-y-5">

        @if ($activeTab === 'analytics' && $stats)
            @include('livewire.super-admin.partials.payroll-analytics')
        @endif

        {{-- ══════════ EMPLOYEES TAB ══════════ --}}
        @if ($activeTab === 'employees')

            @include('livewire.super-admin.partials.payroll-cards')
        @endif

        {{-- ══════════ ATTENDANCE TAB ══════════ --}}
        @if ($activeTab === 'attendance')

            {{-- The earlier marking screen (startMarking) is kept below; the page
                 now marks from the Mark Attendance panel. --}}
            @if ($attendanceMode === 'pick_date')
                {{-- ─── STEP 1: WHICH DAY ARE WE MARKING? ─── --}}
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm max-w-lg mx-auto">
                    <div class="px-5 py-4 border-b border-gray-100">
                        <h3 class="text-base font-semibold text-gray-900">Mark Attendance</h3>
                        <p class="text-xs text-gray-500 mt-0.5">Step 1 of 2 — pick the date you are marking.</p>
                    </div>
                    <div class="px-5 py-6">
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Date <span class="text-red-500">*</span></label>
                        <input type="date" wire:model.defer="markDate" max="{{ now()->format('Y-m-d') }}"
                            class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                        @error('markDate')<p class="mt-1.5 text-xs text-red-500">{{ $message }}</p>@enderror
                        <p class="text-xs text-gray-500 mt-3">
                            Teachers are not marked here — their attendance comes from the Teacher Attendance module.
                        </p>
                    </div>
                    <div class="px-5 py-3.5 border-t border-gray-200 flex items-center justify-end gap-2">
                        <button wire:click="cancelMarking" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">Cancel</button>
                        <button wire:click="confirmMarkDate"
                            class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold rounded-md inline-flex items-center gap-1.5">
                            Continue
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" /></svg>
                        </button>
                    </div>
                </div>

            @elseif ($attendanceMode === 'mark')
                {{-- ─── STEP 2: MARK THE STAFF (no teachers) ─── --}}
                <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                    <div class="px-4 py-3 border-b border-gray-100 bg-gradient-to-r from-emerald-50 to-teal-50 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-semibold text-gray-700">Mark Attendance — {{ \Carbon\Carbon::parse($attendanceDate)->format('d M Y') }}</h3>
                            <p class="text-[11px] text-gray-500 mt-0.5">Step 2 of 2 — management, drivers and employees.</p>
                        </div>
                        <button wire:click="backToDatePick" class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-gray-600 bg-white border border-gray-200 rounded-md hover:bg-gray-50">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" /></svg>
                            Change date
                        </button>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full">
                            <thead class="bg-gray-50 border-b border-gray-200">
                                <tr>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 w-10">#</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500">Employee</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500">Type</th>
                                    <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500">Mark</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @forelse ($markEmployees as $i => $emp)
                                    @php $sel = $attendanceDraft[$emp->id] ?? $this->getAttendanceStatus($emp->id); @endphp
                                    <tr class="hover:bg-gray-50/50 transition-colors" wire:key="mark-{{ $emp->id }}">
                                        <td class="px-4 py-3 text-xs text-gray-400">{{ $i + 1 }}</td>
                                        <td class="px-4 py-3">
                                            <div class="flex items-center gap-2.5">
                                                @if ($emp->photo)
                                                    <img src="{{ $emp->photo }}" class="w-8 h-8 rounded-full object-cover border border-gray-200 flex-shrink-0">
                                                @else
                                                    <div class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center flex-shrink-0"><span class="text-xs font-bold text-gray-600">{{ strtoupper(substr($emp->name, 0, 1)) }}</span></div>
                                                @endif
                                                <div><p class="text-sm font-medium text-gray-800">{{ $emp->name }}</p><p class="text-xs text-gray-400">{{ $emp->designation ?? '' }}</p></div>
                                            </div>
                                        </td>
                                        <td class="px-4 py-3">
                                            <span class="inline-flex flex-wrap gap-1">@foreach ($emp->types() as $t)<span class="text-xs px-2 py-0.5 rounded-full font-medium border capitalize {{ $typeChip[$t] ?? 'bg-gray-50 text-gray-600 border-gray-200' }}">{{ $t }}</span>@endforeach</span>
                                        </td>
                                        <td class="px-4 py-3">
                                            <div class="flex items-center gap-1">
                                                @foreach (['present' => 'P', 'absent' => 'A', 'half_day' => 'H', 'leave' => 'L'] as $st => $ltr)
                                                    @php $active = ['present' => 'bg-green-500 text-white', 'absent' => 'bg-red-500 text-white', 'half_day' => 'bg-yellow-400 text-yellow-900', 'leave' => 'bg-blue-500 text-white'][$st]; @endphp
                                                    <button wire:click="setDraft({{ $emp->id }}, '{{ $st }}')"
                                                        class="w-8 h-7 text-xs font-bold rounded-lg transition-colors {{ $sel === $st ? $active : 'bg-gray-100 text-gray-600 hover:bg-gray-200' }}">{{ $ltr }}</button>
                                                @endforeach
                                                @isset($attendanceDraft[$emp->id])
                                                    <span class="ml-1 text-[10px] text-amber-600 font-medium">unsaved</span>
                                                @endisset
                                            </div>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="px-4 py-8 text-center text-sm text-gray-400">No employees found</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div class="px-4 py-3 border-t border-gray-200 flex items-center justify-end gap-2">
                        <button wire:click="cancelMarking" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">Cancel</button>
                        <button wire:click="submitAttendance" wire:loading.attr="disabled" wire:target="submitAttendance"
                            class="px-5 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold rounded-md flex items-center gap-1.5 disabled:opacity-60">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
                            <span wire:loading.remove wire:target="submitAttendance">Submit Attendance</span>
                            <span wire:loading wire:target="submitAttendance">Saving…</span>
                        </button>
                    </div>
                </div>
            @elseif ($attView === 'date')
                {{-- ─── DATE VIEW: everyone on the chosen date ─── --}}
                @include('livewire.super-admin.partials.payroll-attendance-all', ['date' => $attendanceDate, 'people' => $dayEmployees, 'marks' => $dayMarks])

            @elseif ($attView === 'employee' && $attEmp)
                {{-- ─── EMPLOYEE VIEW: the school Attendance's own month cards ─── --}}
                @include('livewire.super-admin.partials.payroll-attendance-months')
            @else
                {{-- Nobody and no date picked: everyone today --}}
                @include('livewire.super-admin.partials.payroll-attendance-all', ['date' => now()->toDateString(), 'people' => $attEmployees, 'marks' => $attNow])
            @endif
        @endif

        {{-- ══════════ PAYOUT TAB ══════════ --}}
        @if ($activeTab === 'payout')
            @include('livewire.super-admin.partials.payroll-payout')
        @endif

        {{-- ══════════ SALARY TAB ══════════ --}}
        @if ($activeTab === 'salary')
            @include('livewire.super-admin.partials.payroll-account')
        @endif

        @if ($activeTab === 'documents')
            @include('livewire.super-admin.partials.payroll-documents')
        @endif

        {{-- ══════════ PAYMENTS TAB ══════════ --}}
        @if ($activeTab === 'payments')
            @include('livewire.super-admin.partials.payroll-styles')
            @include('livewire.super-admin.partials.payroll-payment-view')

            <div class="bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full">
                        <thead class="bg-gray-50 border-b border-gray-200">
                            <tr>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 w-10">#</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500">Employee</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500">Type</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500">Month</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500">Amount</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500">Mode</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500">Paid By</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500">Status</th>
                                <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500">Date</th>
                                <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500">Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @forelse ($payments as $i => $payment)
                                <tr class="hover:bg-gray-50/50 transition-colors" wire:key="pay-{{ $payment->id }}">
                                    <td class="px-4 py-3 text-xs text-gray-400">{{ $i + 1 }}</td>
                                    <td class="px-4 py-3">
                                        <p class="text-sm font-medium text-gray-800">{{ $payment->employee?->name ?? '—' }}</p>
                                    </td>
                                    <td class="px-4 py-3 text-sm text-gray-600">{{ $payment->employee ? implode(', ', array_map($typeName, $payment->employee->types())) : '—' }}</td>
                                    <td class="px-4 py-3 text-sm text-gray-700">{{ \Carbon\Carbon::parse($payment->month . '-01')->format('M Y') }}</td>
                                    <td class="px-4 py-3 text-sm font-bold text-gray-800">₹{{ number_format($payment->amount, 0) }}</td>
                                    <td class="px-4 py-3 text-sm text-gray-600 capitalize">{{ str_replace('_', ' ', $payment->payment_mode) }}@if ($payment->transaction_id)<p class="text-xs text-gray-400 normal-case">{{ $payment->transaction_id }}</p>@endif</td>
                                    <td class="px-4 py-3 text-sm text-gray-600">{{ $payment->paid_by ?? '—' }}</td>
                                    <td class="px-4 py-3">
                                        @if ($payment->status === 'paid')
                                            <span class="inline-flex items-center gap-1 text-xs px-2.5 py-1 rounded-full font-medium bg-green-50 text-green-700 border border-green-100"><span class="w-1.5 h-1.5 bg-green-500 rounded-full"></span> Paid</span>
                                        @else
                                            <span class="inline-flex items-center gap-1 text-xs px-2.5 py-1 rounded-full font-medium bg-amber-50 text-amber-700 border border-amber-100"><span class="w-1.5 h-1.5 bg-amber-400 rounded-full"></span> Pending</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-xs text-gray-600">{{ $payment->payment_date?->format('d M Y') ?? '—' }}</td>
                                    <td class="px-4 py-2.5">
                                        <div class="flex items-center justify-center gap-2">
                                            <button type="button" class="pr-ic" wire:click="viewPayment({{ $payment->id }})" title="View" aria-label="View payment to {{ $payment->employee?->name }}"><x-icon name="eye" /></button>
                                            @php $hasSlip = $payment->employee && $payment->month < now()->format('Y-m'); @endphp
                                            <button type="button" class="pr-ic" @disabled(!$hasSlip) wire:click="downloadSlip({{ $payment->admin_employee_id }}, '{{ $payment->month }}')" title="{{ $hasSlip ? 'Download salary slip' : 'The slip is ready once the month is over' }}" aria-label="Download salary slip"><x-icon name="arrow-down-tray" /></button>
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="10" class="px-4 py-10 text-center text-sm text-gray-400">No payment records found</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>

    {{-- ══════════ ADD/EDIT EMPLOYEE SLIDE-IN PANEL ══════════
         The Students form's look: a wide panel, the photo row, one flat
         two-column grid, the actions in the footer.

         Adding opens on "who are you adding?". Management and Employee carry on
         in the form below; Driver gets the driver's own form (Transport's
         fields beside the salary and bank details) and becomes a Transport
         driver too; Teacher opens the Teachers page's own form (further down).
         An entry being edited keeps the form it always had, type included. --}}
    @if ($showEmpModal)
        @php
            $addingDriver = !$editEmpId && $empTypeChosen && $empType === 'driver';
            $kindLabel    = ['management' => 'Management', 'teacher' => 'Teacher', 'driver' => 'Driver', 'employee' => 'Employee'];
        @endphp
        <div class="fixed inset-x-0 bottom-0 top-16 z-[9999] overflow-hidden">
            <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closeEmpModal"></div>
            <div class="absolute top-0 right-0 bottom-0 w-full max-w-3xl bg-white shadow-2xl flex flex-col">

                {{-- Fixed header --}}
                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold text-gray-900">
                            {{ $editEmpId ? 'Edit Employee' : ($empTypeChosen ? 'New ' . ($kindLabel[$empType] ?? 'Employee') : 'Add Employee') }}
                        </h2>
                        <p class="text-xs text-gray-500 mt-0.5">
                            @if ($editEmpId)
                                Update the details below
                            @elseif (!$empTypeChosen)
                                Choose who you are adding
                            @elseif ($addingDriver)
                                Also added under Transport → Drivers, with a login on the default password 123456
                            @else
                                Fill in the details below
                            @endif
                        </p>
                    </div>
                    <button wire:click="closeEmpModal" type="button"
                        class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100 flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                {{-- Scrollable body --}}
                <div class="flex-1 overflow-y-auto overflow-x-hidden">
                    <div class="px-6 py-6 space-y-5">

                        {{-- Adding: first say who it is; the form follows the answer. The
                             row is in a file of its own — it sits on top of the teacher
                             form as well. --}}
                        @unless ($editEmpId)
                            @include('livewire.partials.payroll-add-chooser', ['selected' => $empTypeChosen ? $empType : '', 'call' => 'chooseEmpType'])
                        @endunless

                        @if ($empTypeChosen)
                        {{-- Photo (single inline row, as on Students) --}}
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">
                                {{ $addingDriver ? 'Driver' : 'Employee' }} Photo <span class="text-gray-400 font-normal">(Optional, max 1 MB)</span>
                            </label>
                            <div class="flex items-center gap-3">
                                @if ($empPhoto)
                                    <img src="{{ $empPhoto->temporaryUrl() }}"
                                        class="w-12 h-12 rounded-full object-cover border border-gray-200 flex-shrink-0">
                                @elseif ($empExistingPhoto)
                                    <img src="{{ $empExistingPhoto }}"
                                        class="w-12 h-12 rounded-full object-cover border border-gray-200 flex-shrink-0">
                                @else
                                    <div class="w-12 h-12 rounded-full bg-blue-100 flex items-center justify-center flex-shrink-0">
                                        <svg class="w-6 h-6 text-blue-400" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                        </svg>
                                    </div>
                                @endif
                                <x-admin.photo-cropper model="empPhoto" class="flex-1 text-sm" />
                            </div>
                            <div wire:loading wire:target="empPhoto" class="text-xs text-blue-600 mt-1">Uploading…</div>
                            @error('empPhoto')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>

                        {{-- One flat two-column grid --}}
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Full Name <span class="text-red-500">*</span></label>
                                <input wire:model.defer="empName" type="text" maxlength="255" placeholder="Enter full name"
                                    class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500
                                           @error('empName') border-red-400 @enderror">
                                @error('empName')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Email <span class="text-gray-400 font-normal text-xs">(optional)</span></label>
                                <input wire:model.defer="empEmail" type="email" placeholder="name@example.com"
                                    class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500
                                           @error('empEmail') border-red-400 @enderror">
                                @error('empEmail')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Mobile @if ($addingDriver)<span class="text-red-500">*</span>@endif</label>
                                <input wire:model.defer="empMobile" type="tel" maxlength="10" inputmode="numeric"
                                    oninput="this.value=this.value.replace(/\D/g,'').slice(0,10)" placeholder="10-digit mobile"
                                    class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500
                                           @error('empMobile') border-red-400 @enderror">
                                @error('empMobile')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                            @if ($addingDriver)
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">License No.</label>
                                <input wire:model.defer="drvLicenseNo" type="text" maxlength="50" placeholder="Driving license number"
                                    class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500
                                           @error('drvLicenseNo') border-red-400 @enderror">
                                @error('drvLicenseNo')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Vehicle No.</label>
                                <input wire:model.defer="drvVehicleNo" type="text" maxlength="30" placeholder="e.g. RJ14 AB 1234"
                                    class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500
                                           @error('drvVehicleNo') border-red-400 @enderror">
                                @error('drvVehicleNo')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Experience (yrs)</label>
                                <input wire:model.defer="drvExperience" type="number" min="0" max="50" placeholder="0"
                                    class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500
                                           @error('drvExperience') border-red-400 @enderror">
                                @error('drvExperience')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                            @else
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Designation</label>
                                <input wire:model.defer="empDesignation" type="text" maxlength="100" placeholder="e.g. Manager"
                                    class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500
                                           @error('empDesignation') border-red-400 @enderror">
                                @error('empDesignation')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                            @endif
                            {{-- An entry being edited can still be moved to another type, as before. --}}
                            @if ($editEmpId)
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Type <span class="text-red-500">*</span></label>
                                    <select wire:model.live="empType"
                                        class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                                        <option value="teacher">Teacher</option>
                                        <option value="management">Management</option>
                                        <option value="employee">Employee</option>
                                        <option value="driver">Driver</option>
                                    </select>
                                    @error('empType')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                                </div>
                            @endif
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Salary (₹) <span class="text-red-500">*</span></label>
                                <input wire:model.defer="empSalary" type="number" min="0" placeholder="Monthly salary"
                                    class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500
                                           @error('empSalary') border-red-400 @enderror">
                                @error('empSalary')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Joining Date</label>
                                <input wire:model.defer="empJoiningDate" type="date"
                                    class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500
                                           @error('empJoiningDate') border-red-400 @enderror">
                                @error('empJoiningDate')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                            @if ($editEmpId && $empType === 'teacher')
                                <div class="sm:col-span-2">
                                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Link to Teacher Detail <span class="text-gray-400 font-normal text-xs">(optional — links attendance to teacher records)</span></label>
                                    <select wire:model.defer="empTeacherDetailId"
                                        class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                                        <option value="">— Don't link —</option>
                                        @foreach (\App\Models\Teacher\TeacherDetail::with('user')->where('organization_id', auth()->user()->organization_id)->tap(fn ($q) => \App\Support\NameOrder::teachers($q))->get() as $td)
                                            <option value="{{ $td->id }}">{{ $td->user?->name ?? 'Teacher #' . $td->id }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Bank Name</label>
                                <input wire:model.defer="empBankName" type="text" maxlength="100" placeholder="Bank name"
                                    class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500
                                           @error('empBankName') border-red-400 @enderror">
                                @error('empBankName')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Account Holder</label>
                                <input wire:model.defer="empHolderName" type="text" maxlength="100" placeholder="Account holder name"
                                    class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500
                                           @error('empHolderName') border-red-400 @enderror">
                                @error('empHolderName')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Account Number</label>
                                <input wire:model.defer="empAccountNo" type="text" maxlength="20" inputmode="numeric" placeholder="Account number"
                                    class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500
                                           @error('empAccountNo') border-red-400 @enderror">
                                @error('empAccountNo')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">IFSC Code</label>
                                <input wire:model.defer="empIfsc" type="text" maxlength="11" placeholder="e.g. HDFC0001234"
                                    class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500
                                           @error('empIfsc') border-red-400 @enderror">
                                @error('empIfsc')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Branch</label>
                                <input wire:model.defer="empBranch" type="text" maxlength="100" placeholder="Branch name"
                                    class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500
                                           @error('empBranch') border-red-400 @enderror">
                                @error('empBranch')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                        </div>

                        {{-- The split, monthly deductions, PAN and UAN --}}
                        @include('livewire.super-admin.partials.payroll-pay-fields')

                        {{-- Full-width address --}}
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Address</label>
                            <textarea wire:model.defer="empAddress" rows="2" maxlength="500" placeholder="Address"
                                class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500 resize-none
                                       @error('empAddress') border-red-400 @enderror"></textarea>
                            @error('empAddress')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>

                        @if ($addingDriver)
                            {{-- The routes this driver runs, as Transport's driver form assigns them --}}
                            <div>
                                <label class="block text-sm font-medium text-gray-700 mb-1.5">Assign Routes <span class="text-gray-400 font-normal text-xs">(select one or more)</span></label>
                                @if (count($driverRouteOptions) === 0)
                                    <p class="text-xs text-gray-400 border border-dashed border-gray-200 rounded-md p-3">No routes yet. Create them under Transport, then assign them to this driver there.</p>
                                @else
                                    <div class="border border-gray-300 rounded-md divide-y divide-gray-100 max-h-56 overflow-y-auto">
                                        @foreach ($driverRouteOptions as $r)
                                            <label class="flex items-center gap-2.5 px-3 py-2.5 hover:bg-gray-50 cursor-pointer">
                                                <input type="checkbox" wire:model.defer="drvRoutes" value="{{ $r->id }}" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                                                <span class="text-sm text-gray-700">
                                                    {{ $r->route_name }}
                                                    @if ($r->vehicle_type)
                                                        <span class="text-xs text-gray-400">· {{ $r->vehicle_type }}</span>
                                                    @endif
                                                </span>
                                            </label>
                                        @endforeach
                                    </div>
                                @endif
                            </div>

                            {{-- Active toggle --}}
                            <label class="inline-flex items-center gap-2 cursor-pointer">
                                <input type="checkbox" wire:model.defer="drvActive" class="rounded">
                                <span class="text-sm text-gray-700">Active (can log in)</span>
                            </label>
                        @endif
                        @endif
                    </div>
                </div>

                {{-- Fixed footer --}}
                <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-end gap-2 flex-shrink-0">
                    <button wire:click="closeEmpModal" type="button" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">Cancel</button>
                    {{-- Nothing to save until "who are you adding?" is answered. --}}
                    @if ($empTypeChosen)
                        <button wire:click="saveEmployee" type="button" wire:loading.attr="disabled" wire:target="saveEmployee, empPhoto"
                            class="px-5 py-2 bg-gray-900 hover:bg-gray-800 text-white text-sm font-medium rounded-md flex items-center gap-1.5 disabled:opacity-60">
                            <span wire:loading.remove wire:target="saveEmployee">{{ $editEmpId ? 'Update Employee' : 'Save ' . ($kindLabel[$empType] ?? 'Employee') }}</span>
                            <span wire:loading wire:target="saveEmployee">Saving...</span>
                        </button>
                    @endif
                </div>
            </div>
        </div>
    @endif

    {{-- ══════════ ADD → TEACHER ══════════
         The Teachers page's own add form — the same component, in its form-only
         mode — so a teacher added from here is added exactly as there (username,
         welcome mail and all) and then has a payroll row like every teacher. --}}
    @if ($showTeacherForm)
        @livewire(\App\Livewire\Admin\Teacher::class, ['formOnly' => true], key('payroll-add-teacher'))
    @endif

    {{-- ══════════ EMPLOYEE DETAIL SLIDE-IN PANEL ══════════ --}}
    @if ($showEmpDetailModal && $selectedEmployee)
        @include('livewire.super-admin.partials.payroll-view', ['moreDetails' => array_intersect_key($employeeDetails, array_flip(['Linked Teacher', 'Linked Driver']))])
    @endif

    {{-- Pay, edit a payment, Pay All Due, extras, Settings, change the salary --}}
    @include('livewire.super-admin.partials.payroll-panels')

    {{-- ══════════ ADD PAYMENT SLIDE-IN PANEL ══════════
         A payment to the person the Mark Salary tab is on: amount, date, from
         and a remark. (The month-by-month pay panel below is the earlier one,
         kept; this page no longer opens it.) --}}
    @if ($showSalaryPayPanel && $salaryPerson)
        <div class="fixed inset-x-0 bottom-0 top-16 z-[9999] overflow-hidden">
            <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closeSalaryPayment"></div>
            <div class="absolute top-0 right-0 bottom-0 w-full max-w-xl bg-white shadow-2xl flex flex-col">
                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
                    <div class="min-w-0">
                        <h2 class="text-lg font-semibold text-gray-900">Add Payment</h2>
                        @php
                            $spFor = $spMonth !== '' ? collect($salaryAccount['months'] ?? [])->firstWhere('ym', $spMonth) : null;
                        @endphp
                        @if ($spFor)
                            <p class="text-xs text-gray-500 mt-0.5 truncate">{{ $salaryPerson->name }} · {{ $spFor['label'] }} · balance ₹{{ number_format(max(0, $spFor['payable'] - $spFor['paid']), 0) }}</p>
                        @else
                            <p class="text-xs text-gray-500 mt-0.5 truncate">{{ $salaryPerson->name }} · balance ₹{{ number_format((float) ($salaryAccount['balance'] ?? 0), 0) }}</p>
                        @endif
                    </div>
                    <button wire:click="closeSalaryPayment" type="button"
                        class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100 flex-shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto px-6 py-6 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Amount (₹) <span class="text-red-500">*</span></label>
                            <input wire:model.defer="spAmount" type="number" step="1" min="1" placeholder="0"
                                class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500
                                       @error('spAmount') border-red-400 @enderror">
                            @error('spAmount')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1.5">Date <span class="text-red-500">*</span></label>
                            <input wire:model.defer="spDate" type="date" max="{{ now()->format('Y-m-d') }}"
                                class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500
                                       @error('spDate') border-red-400 @enderror">
                            @error('spDate')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">From <span class="text-red-500">*</span></label>
                        <input wire:model.defer="spFrom" type="text" maxlength="255" placeholder="Who is making this payment"
                            class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500
                                   @error('spFrom') border-red-400 @enderror">
                        @error('spFrom')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 mb-1.5">Remark</label>
                        <textarea wire:model.defer="spRemark" rows="3" maxlength="500" placeholder="What is this payment for?"
                            class="w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500 resize-none
                                   @error('spRemark') border-red-400 @enderror"></textarea>
                        @error('spRemark')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-end gap-2 flex-shrink-0">
                    <button wire:click="closeSalaryPayment" type="button" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">Cancel</button>
                    <button wire:click="saveSalaryPayment" type="button" wire:loading.attr="disabled" wire:target="saveSalaryPayment"
                        class="px-5 py-2 bg-gray-900 hover:bg-gray-800 text-white text-sm font-medium rounded-md flex items-center gap-1.5 disabled:opacity-60">
                        <span wire:loading.remove wire:target="saveSalaryPayment">Save Payment</span>
                        <span wire:loading wire:target="saveSalaryPayment">Saving...</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- ══════════ PAY SALARY SLIDE-IN PANEL ══════════ --}}
    @if ($showPayModal)
        @php $payEmp = \App\Models\Admin\AdminEmployee::find($payEmployeeId); @endphp
        <div class="fixed inset-x-0 bottom-0 top-16 z-[9999] overflow-hidden">
            <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closePayModal"></div>
            <div class="absolute top-0 right-0 bottom-0 w-full max-w-xl bg-white shadow-2xl flex flex-col">
                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
                    <div>
                        <h2 class="text-lg font-semibold text-gray-900">Pay Salary</h2>
                        <p class="text-xs text-gray-500 mt-0.5">{{ $payEmp?->name }} · {{ \Carbon\Carbon::parse($salaryMonth . '-01')->format('M Y') }}</p>
                    </div>
                    <button wire:click="closePayModal" class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition-colors">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>

                <div class="flex-1 overflow-y-auto overflow-x-hidden px-6 py-6 space-y-4">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Amount (₹) * <span class="text-gray-400 font-normal">(attendance-adjusted)</span></label>
                        <input type="number" wire:model.defer="payAmount" min="0" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-emerald-400 focus:border-emerald-400">
                        @error('payAmount')<p class="text-xs text-red-500 mt-0.5">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Payment Mode *</label>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach (['cash' => 'Cash', 'online' => 'Online', 'bank_transfer' => 'Bank Transfer', 'cheque' => 'Cheque'] as $mode => $label)
                                <button type="button" wire:click="$set('payMode', '{{ $mode }}')"
                                    class="py-2 text-xs font-semibold rounded-lg border transition-colors {{ $payMode === $mode ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-gray-600 border-gray-300 hover:border-emerald-400 hover:text-emerald-600' }}">{{ $label }}</button>
                            @endforeach
                        </div>
                        @if (in_array($payMode, ['online', 'bank_transfer']))
                            <p class="mt-1.5 text-[11px] text-emerald-700 bg-emerald-50 border border-emerald-100 rounded-md px-2 py-1">Amount will be credited to the employee's account.</p>
                        @endif
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Paid By *</label>
                            <input type="text" wire:model.defer="payPaidBy" placeholder="Who is making this payment"
                                class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-emerald-400 focus:border-emerald-400">
                            @error('payPaidBy')<p class="text-xs text-red-500 mt-0.5">{{ $message }}</p>@enderror
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Payment Date *</label>
                            <input type="date" wire:model.defer="payDate" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-emerald-400 focus:border-emerald-400">
                        </div>
                    </div>

                    @if (in_array($payMode, ['online', 'bank_transfer', 'cheque']))
                        <div>
                            <label class="block text-xs font-medium text-gray-600 mb-1">Transaction / Cheque ID</label>
                            <input type="text" wire:model.defer="payTransactionId" placeholder="Transaction reference" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-emerald-400 focus:border-emerald-400">
                        </div>
                    @endif

                    <div>
                        <label class="block text-xs font-medium text-gray-600 mb-1">Remark (Optional)</label>
                        <input type="text" wire:model.defer="payRemark" placeholder="Optional note" class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-emerald-400 focus:border-emerald-400">
                    </div>
                </div>

                <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-end gap-2 flex-shrink-0">
                    <button wire:click="closePayModal" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">Cancel</button>
                    <button wire:click="savePayment" class="px-5 py-2 text-sm font-semibold rounded-md text-white {{ in_array($payMode, ['online', 'bank_transfer']) ? 'bg-blue-600 hover:bg-blue-700' : 'bg-emerald-600 hover:bg-emerald-700' }}">
                        {{ in_array($payMode, ['online', 'bank_transfer']) ? 'Pay & Credit' : 'Mark as Paid' }}
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- ══════════ MARK ATTENDANCE SLIDE-IN ══════════
         The Attendance page's mark panel: light scrim, plain header, one quiet
         toolbar, a flat list of rows and the actions in the footer. Everyone is
         on it at once — teachers first, then management, drivers and employees,
         A to Z within each. Picking a status is handled by Alpine and only
         synced to the component (no request per click); it all saves together.
         Every row offers Present, Absent, Half and Holiday; a teacher's is saved
         to the Attendance module's records, everyone else's to payroll's. --}}
    @php
        // The same four on every row — teacher or not. (Leave used to be offered
        // to everyone but teachers; it is off the panel.)
        $markOpts = ['present' => 'Present', 'absent' => 'Absent', 'half_day' => 'Half', 'holiday' => 'Holiday'];
        // The remark every row shares, if they share one, for the "Remark for
        // all" box — a saved holiday opens with its remark in it.
        $panelRemarks = collect($panelRows)->map(fn ($r) => (string) ($r['remark'] ?? ''))->unique();
        $panelCommon  = $panelRemarks->count() === 1 ? $panelRemarks->first() : '';
        $markSel = [
            'present'  => 'bg-emerald-50 text-emerald-700 font-medium',
            'absent'   => 'bg-red-50 text-red-600 font-medium',
            'half_day' => 'bg-yellow-100 text-yellow-800 font-medium',
            'holiday'  => 'bg-indigo-50 text-indigo-700 font-medium',
        ];
    @endphp
    @if ($showMarkPanel)
    <div class="fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden">
        <div class="absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" wire:click="closeMarkPanel"></div>
        <div class="absolute top-0 right-0 bottom-0 w-full max-w-3xl bg-white shadow-2xl flex flex-col"
            wire:key="pmark-{{ count($panelRows) }}"
            {{-- x-data carries no server data, so it reads the same on every
                 render and a date change updates the panel in place; the rows
                 come from the seed below. --}}
            x-data="{
                rows: {},
                remarks: {},
                common: '',
                get total() { return Object.keys(this.rows).length },
                get marked() { return Object.values(this.rows).filter(v => v !== '').length },
                get allHoliday() { return this.total > 0 && Object.values(this.rows).every(v => v === 'holiday') },
                /* Everyone on Holiday: the day has to say what it is for, so no
                   row may go without a remark. */
                get remarkMissing() {
                    return this.allHoliday && Object.keys(this.rows).some(id => ! String(this.remarks[id] || '').trim());
                },
                /* The one remark of a holiday for everyone, written into every
                   row — each can still be changed on its own. (The remarks are
                   kept here as well as on the component, so the check above
                   follows every keystroke.) */
                remarkAll(text) {
                    Object.keys(this.rows).forEach(id => {
                        this.remarks[id] = text;
                        this.$wire.$set('panelRows.' + id + '.remark', text, false);
                    });
                },
                pick(id, v) {
                    this.rows[id] = v;
                    /* Local set: the change rides along with the next request
                       (Save) instead of costing a round trip per click. */
                    this.$wire.$set('panelRows.' + id + '.status', v, false);
                },
                all(v) { Object.keys(this.rows).forEach(id => this.pick(id, v)) },
            }">

            {{-- Seeds the rows when the panel opens, and again for each new date
                 (a new key is a new element, so its x-init runs again). --}}
            <div class="hidden" wire:key="pmark-seed-{{ $panelDate }}"
                x-init="rows = @js(collect($panelRows)->map(fn ($r) => (string) ($r['status'] ?? ''))->all()); remarks = @js(collect($panelRows)->map(fn ($r) => (string) ($r['remark'] ?? ''))->all()); common = @js($panelCommon)"></div>

            {{-- Header --}}
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
                <div class="min-w-0">
                    <h2 class="text-lg font-semibold text-gray-900">Mark Attendance</h2>
                    <p class="text-xs text-gray-500 mt-0.5">{{ \Carbon\Carbon::parse($panelDate)->format('l, d M Y') }}</p>
                </div>
                <button wire:click="closeMarkPanel" type="button"
                    class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100 flex-shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>

            {{-- Toolbar --}}
            <div class="px-6 py-3 border-b border-gray-100 flex flex-wrap items-center gap-2 flex-shrink-0">
                {{-- Left alone by re-renders, so the calendar and a date being
                     typed are never torn down mid-way; only a whole date is
                     sent, once the typing pauses. --}}
                <input type="date" wire:ignore value="{{ $panelDate }}" max="{{ now()->toDateString() }}"
                    x-on:input.debounce.400ms="if (/^(19|20)\d{2}-\d{2}-\d{2}$/.test($el.value) && $el.value !== $wire.panelDate) $wire.$set('panelDate', $el.value)"
                    class="text-sm border border-gray-300 rounded-md px-3 py-1.5 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                <div class="inline-flex items-center rounded-md border border-gray-200 overflow-hidden text-xs">
                    <button type="button" x-on:click="all('present')" class="px-2.5 py-1.5 text-gray-600 hover:bg-gray-50">All present</button>
                    <button type="button" x-on:click="all('absent')" class="px-2.5 py-1.5 text-gray-600 hover:bg-gray-50 border-l border-gray-200">All absent</button>
                    <button type="button" x-on:click="all('holiday')" class="px-2.5 py-1.5 text-gray-600 hover:bg-gray-50 border-l border-gray-200">All holiday</button>
                    <button type="button" x-on:click="all('')" class="px-2.5 py-1.5 text-gray-500 hover:bg-gray-50 border-l border-gray-200">Clear</button>
                </div>
                <span class="ml-auto text-xs text-gray-400 tabular-nums" x-text="marked + ' of ' + total + ' marked'"></span>
            </div>

            {{-- Everyone on Holiday: one remark, typed once, goes on every row —
                 and it is compulsory. --}}
            <div x-show="allHoliday" style="display: none" class="px-6 py-2.5 border-b border-gray-100 flex-shrink-0">
                <div class="flex items-center gap-3">
                    <label for="pmark-remark-all" class="text-xs font-medium text-gray-600 flex-shrink-0">Remark for all <span class="text-red-500">*</span></label>
                    <input id="pmark-remark-all" type="text" x-model="common" x-on:input="remarkAll(common)" maxlength="255" placeholder="e.g. Diwali"
                        class="flex-1 min-w-0 text-sm border rounded-md px-3 py-1.5 focus:ring-1 focus:ring-gray-400 focus:border-gray-400"
                        :class="remarkMissing ? 'border-red-300' : 'border-gray-300'">
                </div>
                <p x-show="remarkMissing" class="mt-1 text-xs text-red-500">Say what the holiday is for — it is needed before saving.</p>
            </div>

            {{-- One quiet line explaining the day --}}
            @if ($panelExisting)
                <p class="px-6 py-2 text-xs text-amber-700 border-b border-gray-100 flex-shrink-0">Already marked for this date — change what you need and save to update it.</p>
            @else
                <p class="px-6 py-2 text-xs text-gray-500 border-b border-gray-100 flex-shrink-0">Only the rows you set are saved — an unmarked day stays open.</p>
            @endif

            {{-- Rows. The status classes are bound as objects, so a date change
                 (which updates these rows in place) takes the old day's
                 colours off again. --}}
            <div class="flex-1 overflow-y-auto divide-y divide-gray-100">
                @forelse ($markPeople as $i => $emp)
                    @php
                        $typeLine  = implode(', ', array_map('ucfirst', $emp->types()));
                        $subLine   = $emp->designation && strcasecmp((string) $emp->designation, $typeLine) !== 0
                            ? $typeLine . ' · ' . $emp->designation
                            : $typeLine;
                    @endphp
                    <div wire:key="pmark-row-{{ $emp->id }}" class="flex flex-wrap items-center gap-x-3 gap-y-2 px-6 py-2.5"
                        :class="{ 'bg-gray-50/60': rows[{{ $emp->id }}] === '' }">
                        <span class="w-5 text-[11px] text-gray-300 tabular-nums flex-shrink-0">{{ $i + 1 }}</span>
                        @if ($emp->photo)
                            <img src="{{ $emp->photo }}" class="w-8 h-8 rounded-full object-cover border border-gray-200 flex-shrink-0">
                        @else
                            <div class="w-8 h-8 rounded-full bg-gray-100 flex items-center justify-center text-gray-500 text-[11px] font-medium flex-shrink-0">{{ strtoupper(substr($emp->name, 0, 1)) }}</div>
                        @endif
                        <div class="min-w-0 flex-1">
                            <p class="text-sm text-gray-800 truncate">{{ $emp->name }}</p>
                            <p class="text-[11px] text-gray-400 truncate">{{ $subLine }}</p>
                        </div>
                        <input type="text" wire:model="panelRows.{{ $emp->id }}.remark" x-on:input="remarks[{{ $emp->id }}] = $event.target.value" placeholder="Remark" maxlength="255"
                            class="w-28 sm:w-36 text-xs border border-gray-200 rounded-md px-2.5 py-1.5 focus:ring-1 focus:ring-gray-400 focus:border-gray-400">
                        {{-- One width for every status, so the rows line up down the list. --}}
                        <div class="inline-flex items-center rounded-md border border-gray-200 overflow-hidden text-[11px] flex-shrink-0">
                            @foreach ($markOpts as $st => $label)
                                <button type="button" x-on:click="pick({{ $emp->id }}, '{{ $st }}')"
                                    class="w-14 py-1.5 text-center {{ $loop->first ? '' : 'border-l border-gray-200' }}"
                                    :class="{ '{{ $markSel[$st] }}': rows[{{ $emp->id }}] === '{{ $st }}', 'text-gray-500 hover:bg-gray-50': rows[{{ $emp->id }}] !== '{{ $st }}' }">{{ $label }}</button>
                            @endforeach
                            {{-- Leave a row blank and it saves nothing at all, so the
                                 day stays open to be marked later. --}}
                            <button type="button" x-on:click="pick({{ $emp->id }}, '')" title="Leave unmarked"
                                class="px-2 py-1.5 border-l border-gray-200"
                                :class="{ 'bg-gray-100 text-gray-500': rows[{{ $emp->id }}] === '', 'text-gray-300 hover:text-gray-600 hover:bg-gray-50': rows[{{ $emp->id }}] !== '' }">&times;</button>
                        </div>
                    </div>
                @empty
                    <p class="py-16 text-center text-sm text-gray-400">No employees found.</p>
                @endforelse
            </div>

            {{-- Footer --}}
            <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-end gap-2 flex-shrink-0">
                <button type="button" wire:click="closeMarkPanel" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">Cancel</button>
                <button type="button" wire:click="saveMarkPanel" wire:loading.attr="disabled" wire:target="saveMarkPanel"
                    :disabled="marked === 0 || remarkMissing"
                    class="px-5 py-2 bg-gray-900 hover:bg-gray-800 text-white text-sm font-medium rounded-md flex items-center gap-1.5 disabled:opacity-60">
                    <span wire:loading.remove wire:target="saveMarkPanel">{{ $panelExisting ? 'Update Attendance' : 'Save Attendance' }}</span>
                    <span wire:loading wire:target="saveMarkPanel">Saving...</span>
                </button>
            </div>
        </div>
    </div>
    @endif

    {{-- ══════════ DELETE EMPLOYEE CONFIRM ══════════
         The page's own modal (the Attendance page's), not WireUI's dialog —
         that one's runtime classes are not in the compiled Tailwind bundle. --}}
    @if ($pendingDeleteEmpId !== null)
        <div class="lms-cover fixed inset-x-0 bottom-0 top-16 z-[9999] flex items-center justify-center p-4">
            <div class="absolute inset-0 bg-black/40 backdrop-blur-[1.5px]" wire:click="cancelDeleteEmployee"></div>
            <div class="relative bg-white rounded-xl shadow-2xl w-full max-w-sm p-6">
                <div class="flex items-start gap-4">
                    <div class="w-10 h-10 bg-red-50 rounded-full flex items-center justify-center flex-shrink-0">
                        <svg class="w-5 h-5 text-red-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" /></svg>
                    </div>
                    <div class="flex-1">
                        <h3 class="text-base font-semibold text-gray-900 mb-1">Delete Employee?</h3>
                        <p class="text-sm text-gray-500">This will delete the employee and all their records.</p>
                    </div>
                </div>
                <div class="flex items-center justify-end gap-2 mt-5">
                    <button wire:click="cancelDeleteEmployee" class="px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-100 rounded-md">No</button>
                    <button wire:click="doDeleteEmployee" wire:loading.attr="disabled" wire:target="doDeleteEmployee" class="px-4 py-2 text-sm font-medium text-white bg-red-600 hover:bg-red-700 rounded-md disabled:opacity-60">Yes, delete</button>
                </div>
            </div>
        </div>
    @endif


    @include('livewire.super-admin.partials.payroll-charts-js')
</div>
