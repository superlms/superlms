{{-- Payroll → Employees (2026-12-26): the photo in the middle on top, the name,
     designation and type, how to reach them, the salary and what of this month
     is earned so far, then View. Edit and Delete are on the View panel.
     Salary Account shows the same cards ($account): there View opens the account. --}}
@include('livewire.super-admin.partials.payroll-styles')
@php $account = $account ?? false; @endphp
@if ($employeesList->count())
    <div class="pr pr-grid">
        @foreach ($employeesList as $emp)
            <article class="pr-card pr-emp" wire:key="{{ $account ? 'acc' : 'emp' }}-{{ $emp->id }}">
                <div class="pr-emp-top"></div>
                @include('livewire.super-admin.partials.payroll-face', ['of' => $emp, 'size' => ''])
                <h3>{{ $emp->name }}</h3>
                <p class="role">{{ $payRole($emp) }}</p>
                @unless ($emp->is_active)<span class="pr-tag bad" style="margin-top: 6px">Left</span>@endunless
                <div class="pr-reach">
                    <p><x-icon name="phone" /><span>{{ $emp->mobile ?: 'No mobile' }}</span></p>
                    <p title="{{ $emp->email }}"><x-icon name="envelope" /><span>{{ $emp->email ?: 'No email' }}</span></p>
                </div>
                <div class="pr-pay" style="margin-top: auto">
                    <div><p>Salary</p><b>₹{{ number_format($emp->salary, 0) }}</b></div>
                    <div title="By the days gone and the attendance marked"><p>{{ now()->format('M') }} so far</p><b style="color:#0f766e">{{ $emp->is_active ? '₹' . number_format($nowPay[$emp->id] ?? 0, 0) : '—' }}</b></div>
                </div>
                <button type="button" class="pr-view" wire:click="{{ $account ? "\$set('salaryEmpId', '{$emp->id}')" : "viewEmployee({$emp->id})" }}" aria-label="{{ $account ? "Open {$emp->name}'s salary account" : "View {$emp->name}" }}">View</button>
            </article>
        @endforeach
    </div>
@else
    <div class="bg-white rounded-xl border border-gray-200 px-4 py-16 text-center">
        <p class="text-sm font-medium text-gray-600">No employees found</p>
        @unless ($account)<button type="button" wire:click="openEmpModal()" class="text-sm text-blue-600 hover:underline mt-1">Add an employee →</button>@endunless
    </div>
@endif
