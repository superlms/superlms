{{-- Payroll → Employees as cards (2026-12-26), in the look of Transport's: the
     photo, name and designation; salary, this month's attendance and the
     Machine No.; how the month now payable stands, with Pay; the actions. The
     dot turns someone off the payouts when they leave. --}}
@include('livewire.admin._partials.class-card-styles')
@php $payLabel = now()->subMonthNoOverflow()->format('M Y'); @endphp
@if ($employeesList->count())
    <div class="sc-grid">
        @foreach ($employeesList as $emp)
            @php
                $typeLabel = $typeName($emp->type);
                $says = trim((string) $emp->designation);
                $sub  = $says !== '' && mb_strtolower($says) !== mb_strtolower($typeLabel) ? $typeLabel . ' · ' . $says : $typeLabel;
                $att  = $monthAttendance[$emp->id] ?? null;
                $pay  = $cardPay[$emp->id] ?? null;
            @endphp
            <article class="sc-card go {{ $emp->is_active ? '' : 'sc-off' }}" wire:key="emp-{{ $emp->id }}" wire:click="viewEmployee({{ $emp->id }})">
                <div class="sc-top">
                    @if ($emp->photo)
                        <img class="sc-face" style="cursor: inherit" src="{{ $emp->photo }}" alt="">
                    @else
                        <span class="sc-face" aria-hidden="true">{{ mb_strtoupper(mb_substr($emp->name, 0, 1)) }}</span>
                    @endif
                    <div class="sc-name">
                        <h3 title="{{ $emp->name }}">{{ $emp->name }}</h3>
                        <p title="{{ $sub }}">{{ $sub }}</p>
                    </div>
                    <span class="sc-no" title="Employee ID">{{ $emp->code }}</span>
                </div>
                <div class="sc-figs">
                    <div>Salary <b style="color:#0f766e">₹{{ number_format($emp->salary, 0) }}</b></div>
                    <div title="Present days of the working days marked this month">{{ now()->format('M') }} days <b>{{ $att && $att['working'] > 0 ? \App\Support\StaffPayroll::days($att['present']) . ' / ' . $att['working'] : '—' }}</b></div>
                    <div title="Their number on the biometric machine">Machine <b>{{ $emp->biometric_no ?: '—' }}</b></div>
                </div>
                <div class="sc-info">
                    <p>Mobile: <b>{{ $emp->mobile ?: '—' }}</b></p>
                    <p>
                        @if (!$emp->is_active)
                            <b>Left</b> · not on the payouts
                        @elseif (!$pay)
                            Nothing to pay for {{ $payLabel }}
                        @elseif ($pay['left'] > 0)
                            {{ $payLabel }}: <b style="color:{{ $pay['status'] === 'overdue' ? '#dc2626' : '#b45309' }}">₹{{ number_format($pay['left'], 0) }} to pay</b>
                        @else
                            {{ $payLabel }}: <b style="color:#0f766e">₹{{ number_format($pay['paid'], 0) }} paid</b>
                        @endif
                    </p>
                </div>
                <div class="sc-acts" wire:click.stop>
                    <button type="button" wire:click.stop="toggleEmployee({{ $emp->id }})" class="sc-dotbtn" title="{{ $emp->is_active ? 'Working' : 'Left' }}" aria-label="{{ $emp->is_active ? 'Working — mark as left' : 'Left — mark as working' }}">
                        <span class="sc-dot {{ $emp->is_active ? 'bg-green-500' : 'bg-red-500' }}"></span>
                    </button>
                    <button type="button" wire:click.stop="viewEmployee({{ $emp->id }})" class="sc-btn sc-view" title="View" aria-label="View"><x-icon name="eye" /></button>
                    <button type="button" wire:click.stop="openEmpModal({{ $emp->id }})" class="sc-btn sc-edit" title="Edit" aria-label="Edit"><x-icon name="pencil-square" /></button>
                    <button type="button" wire:click.stop="confirmDeleteEmployee({{ $emp->id }})" class="sc-btn sc-del" title="Delete" aria-label="Delete"><x-icon name="trash" /></button>
                    @if ($pay && $pay['left'] > 0)
                        <button type="button" wire:click.stop="openPayout({{ $emp->id }}, '{{ now()->subMonthNoOverflow()->format('Y-m') }}')" class="sc-status" style="color:#0f766e">Pay</button>
                    @endif
                </div>
            </article>
        @endforeach
    </div>
@else
    <div class="bg-white rounded-xl border border-gray-200 px-4 py-16 text-center">
        <p class="text-sm font-medium text-gray-600">No employees found</p>
        <button type="button" wire:click="openEmpModal()" class="text-sm text-blue-600 hover:underline mt-1">Add an employee →</button>
    </div>
@endif
