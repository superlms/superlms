{{-- Payroll's slide-ins of 2026-12-26: Pay / edit a payment, Pay All Due, a
     month's extras, and Settings (the office's machine, timings, pay day). --}}
@php
    $box   = 'w-full px-3.5 py-2.5 border border-gray-300 rounded-md text-sm focus:ring-1 focus:ring-blue-500 focus:border-blue-500';
    $lab   = 'block text-sm font-medium text-gray-700 mb-1.5';
    $inr   = fn ($v) => '₹' . number_format((float) $v, 0);
    $panel = $showPayout && $poRow ? 'pay' : ($showPayAll ? 'all' : ($showExtras && $poRow ? 'extras' : ($showPaySettings ? 'settings' : ($showRaise && $rsEmp ? 'raise' : null))));
    $poLabel = $poMonth !== '' ? \Carbon\Carbon::parse($poMonth . '-01')->format('F Y') : '';
@endphp
@if ($panel)
    @include('livewire.super-admin.partials.payroll-styles')
    <div class="fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden" x-data @keydown.escape.window="$wire.closePayoutPanels()" wire:key="payroll-panel-{{ $panel }}">
        <div class="absolute inset-0 bg-black/[0.06] backdrop-blur-[1.5px]" wire:click="closePayoutPanels"></div>
        <div class="absolute top-0 right-0 bottom-0 w-full max-w-xl bg-white shadow-2xl flex flex-col">
            <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
                <div class="min-w-0">
                    <h2 class="text-lg font-semibold text-gray-900">{{ ['pay' => $poPaymentId ? 'Edit Payment' : 'Pay Salary', 'all' => 'Pay All Due', 'extras' => 'Extra Earnings & Deductions', 'settings' => 'Payroll Settings', 'raise' => 'Change Salary'][$panel] }}</h2>
                    <p class="text-xs text-gray-500 mt-0.5 truncate">{{ $panel === 'settings' ? ($P::MACHINE ? 'Machine, timings, leaves and pay day' : 'Leaves, pay day and weekly off') : ($panel === 'all' ? $poLabel : ($panel === 'raise' ? $rsEmp->name . ' · ' . $inr($rsEmp->salary) . ' a month' : $poRow['emp']->name . ' · ' . $poLabel)) }}</p>
                </div>
                <button type="button" wire:click="closePayoutPanels" aria-label="Close" class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100 flex-shrink-0"><x-icon name="x-mark" class="w-5 h-5" /></button>
            </div>

            <div class="flex-1 overflow-y-auto overflow-x-hidden px-6 py-6 space-y-5">
                @if ($panel === 'pay' || $panel === 'extras')
                    {{-- How the net pay is made --}}
                    @php $f = $poRow['f']; @endphp
                    <div class="border border-gray-200 rounded-xl p-4 text-sm space-y-1.5 tabular-nums">
                        @foreach ($f['earnings'] as $x)<div class="flex justify-between gap-3"><span class="text-gray-600">{{ $x['label'] }}</span><span class="text-gray-900">{{ $inr($x['amount']) }}</span></div>@endforeach
                        @foreach ($f['deductions'] as $x)<div class="flex justify-between gap-3"><span class="text-gray-600">{{ $x['label'] }}</span><span class="text-red-600">− {{ $inr($x['amount']) }}</span></div>@endforeach
                        <div class="flex justify-between gap-3 border-t border-gray-100 pt-2 font-semibold text-gray-900"><span>Net pay</span><span>{{ $inr($f['net']) }}</span></div>
                        @if ($poRow['paid'] > 0)
                            <div class="flex justify-between gap-3"><span class="text-gray-600">Paid so far</span><span class="text-emerald-600">{{ $inr($poRow['paid']) }}</span></div>
                            <div class="flex justify-between gap-3 font-semibold text-gray-900"><span>Left</span><span>{{ $inr($poRow['left']) }}</span></div>
                        @endif
                    </div>
                @endif

                @if ($panel === 'all')
                    <div class="border border-gray-200 rounded-xl divide-y divide-gray-100">
                        @foreach ($payAllRows as $r)
                            <label class="flex items-center gap-3 px-4 py-2.5 cursor-pointer" wire:key="payall-{{ $r['emp']->id }}">
                                <input type="checkbox" value="{{ $r['emp']->id }}" wire:model.live="payAllIds" class="rounded border-gray-300 text-blue-600">
                                <span class="min-w-0 flex-1"><span class="block text-sm font-medium text-gray-800 truncate">{{ $r['emp']->name }}</span>
                                    <span class="block text-xs text-gray-500 truncate">{{ $r['emp']->bank_account_no ? trim($r['emp']->bank_name . ' · ' . $r['emp']->bank_account_no, ' ·') : 'No bank account saved' }}</span></span>
                                <span class="text-sm font-semibold text-gray-900 tabular-nums">{{ $inr($r['left']) }}</span>
                            </label>
                        @endforeach
                    </div>
                    @error('payAllIds')<p class="text-xs text-red-500">{{ $message }}</p>@enderror
                @endif

                @if ($panel === 'pay' || $panel === 'all')
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        @if ($panel === 'pay')
                            <div>
                                <label class="{{ $lab }}">Amount (₹) <span class="text-red-500">*</span></label>
                                <input type="number" min="1" step="0.01" wire:model.defer="poAmount" class="{{ $box }}">
                                @error('poAmount')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                            </div>
                        @endif
                        <div>
                            <label class="{{ $lab }}">Paid through <span class="text-red-500">*</span></label>
                            <select wire:model.defer="poMode" class="{{ $box }} bg-white">
                                @foreach (\App\Livewire\SuperAdmin\Payroll::MODES as $val => $text)<option value="{{ $val }}">{{ $text }}</option>@endforeach
                            </select>
                            @error('poMode')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="{{ $lab }}">Date <span class="text-red-500">*</span></label>
                            <input type="date" max="{{ now()->toDateString() }}" wire:model.defer="poDate" class="{{ $box }}">
                            @error('poDate')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="{{ $lab }}">Paid by <span class="text-red-500">*</span></label>
                            <input type="text" maxlength="255" wire:model.defer="poBy" class="{{ $box }}">
                            @error('poBy')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <label class="{{ $lab }}">Transaction / cheque no.</label>
                            <input type="text" maxlength="100" wire:model.defer="poRef" class="{{ $box }}">
                        </div>
                        <div>
                            <label class="{{ $lab }}">Remark</label>
                            <input type="text" maxlength="500" wire:model.defer="poRemark" class="{{ $box }}">
                        </div>
                    </div>
                    <p class="text-xs text-gray-500">This records a payment you have already made. No money moves from here.</p>
                @endif

                @if ($panel === 'extras')
                    @if ($poExtras->isNotEmpty())
                        <div class="border border-gray-200 rounded-xl divide-y divide-gray-100">
                            @foreach ($poExtras as $x)
                                <div class="flex items-center gap-3 px-4 py-2.5 text-sm" wire:key="extra-{{ $x->id }}">
                                    <span class="flex-1 min-w-0 truncate text-gray-800">{{ $x->label }}</span>
                                    <span class="tabular-nums {{ $x->kind === 'earning' ? 'text-emerald-600' : 'text-red-600' }}">{{ $x->kind === 'earning' ? '+' : '−' }} {{ $inr($x->amount) }}</span>
                                    <button type="button" wire:click="removeExtra({{ $x->id }})" title="Remove" aria-label="Remove {{ $x->label }}" class="p-1 text-gray-400 hover:text-red-600"><x-icon name="x-mark" class="w-4 h-4" /></button>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="{{ $lab }}">Kind</label>
                            <select wire:model.live="exKind" class="{{ $box }} bg-white"><option value="earning">Earning (added)</option><option value="deduction">Deduction (cut)</option></select>
                        </div>
                        <div>
                            <label class="{{ $lab }}">Amount (₹) <span class="text-red-500">*</span></label>
                            <input type="number" min="1" wire:model.defer="exAmount" class="{{ $box }}">
                            @error('exAmount')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div class="sm:col-span-2">
                            <label class="{{ $lab }}">Name on the slip <span class="text-red-500">*</span></label>
                            <input type="text" list="po-extra-names" maxlength="100" wire:model.defer="exLabel" placeholder="{{ $exKind === 'earning' ? 'e.g. Bonus' : 'e.g. Advance Recovery' }}" class="{{ $box }}">
                            <datalist id="po-extra-names">@foreach ($exKind === 'earning' ? ['Bonus', 'Incentive', 'Overtime', 'Arrears', 'Travel Reimbursement'] : ['Advance Recovery', 'Loan EMI', 'Late Fine', 'Other Deduction'] as $n)<option value="{{ $n }}"></option>@endforeach</datalist>
                            @error('exLabel')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                    </div>
                @endif

                @if ($panel === 'raise')
                    <div class="grid grid-cols-2 gap-2">
                        @foreach (['increment' => 'Increment', 'decrement' => 'Decrement'] as $val => $text)
                            <button type="button" wire:click="$set('rsKind', '{{ $val }}')" aria-pressed="{{ $rsKind === $val ? 'true' : 'false' }}" class="pr-pick {{ $rsKind === $val ? 'on' : '' }}">{{ $text }}</button>
                        @endforeach
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div><label class="{{ $lab }}">By</label>
                            <select wire:model.live="rsBy" class="{{ $box }} bg-white"><option value="amount">Amount (₹)</option><option value="percent">Percent (%)</option></select></div>
                        <div><label class="{{ $lab }}">{{ $rsBy === 'percent' ? 'Percent' : 'Amount (₹)' }} <span class="text-red-500">*</span></label>
                            <input type="number" min="0" step="any" wire:model.live.debounce.400ms="rsValue" class="{{ $box }}">
                            @error('rsValue')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror</div>
                        <div><label class="{{ $lab }}">From the salary of</label>
                            <select wire:model="rsFrom" class="{{ $box }} bg-white">@foreach ($rsMonths as $ym => $text)<option value="{{ $ym }}">{{ $text }}</option>@endforeach</select>
                            @error('rsFrom')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror</div>
                        <div><label class="{{ $lab }}">Reason</label><input type="text" maxlength="255" wire:model="rsNote" placeholder="e.g. Yearly appraisal" class="{{ $box }}"></div>
                    </div>
                    <div class="rounded-xl px-4 py-3 flex items-center justify-between gap-3" style="background:#f1f8f6">
                        <span class="text-sm text-gray-600">New monthly salary</span>
                        <b class="text-lg tabular-nums" style="color:#0f766e">{{ $rsNew !== null && $rsNew > 0 ? $inr($rsNew) : '—' }}</b>
                    </div>
                    <p class="text-xs text-gray-500">Earlier months keep the old salary. A month already paid cannot be picked.</p>
                    @if ($rsHistory->isNotEmpty())
                        <div>
                            <h3 class="text-sm font-semibold text-gray-900 mb-2">Changes so far</h3>
                            <div class="border border-gray-200 rounded-xl divide-y divide-gray-100">
                                @foreach ($rsHistory as $c)
                                    <div class="flex items-center gap-3 px-4 py-2.5 text-sm" wire:key="raise-{{ $c->id }}">
                                        <span class="min-w-0 flex-1"><span class="block font-medium text-gray-800 tabular-nums">{{ $inr($c->old_salary) }} → {{ $inr($c->new_salary) }}</span>
                                            <span class="block text-xs text-gray-500 truncate">From {{ \Carbon\Carbon::parse($c->from_month . '-01')->format('F Y') }}{{ $c->note ? ' · ' . $c->note : '' }}</span></span>
                                        @if ($loop->first && (float) $rsEmp->salary === (float) $c->new_salary)
                                            <button type="button" wire:click="undoRaise({{ $c->id }})" wire:confirm="Take back this change? The salary goes back to {{ $inr($c->old_salary) }}." class="text-xs font-semibold text-red-600 hover:underline">Undo</button>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endif

                @if ($panel === 'settings')
                    @if ($P::MACHINE)
                    <div class="space-y-3">
                        <h3 class="text-sm font-semibold text-gray-900">Office biometric machine</h3>
                        @foreach ($machines as $mc)
                            <div class="flex items-center gap-3 border border-gray-200 rounded-xl px-4 py-3" wire:key="machine-{{ $mc->id }}">
                                <span class="w-2 h-2 rounded-full flex-shrink-0 {{ $mc->online() ? 'bg-green-500' : 'bg-gray-300' }}"></span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-sm font-medium text-gray-800 truncate">{{ $mc->name ?: 'Machine' }} · {{ $mc->serial_number }}</p>
                                    <p class="text-xs text-gray-500">{{ $mc->online() ? 'Online' : ($mc->last_seen_at ? 'Last heard ' . $mc->last_seen_at->diffForHumans() : 'Not heard from yet') }}</p>
                                </div>
                                <button type="button" wire:click="removeMachine({{ $mc->id }})" wire:confirm="Remove machine {{ $mc->serial_number }}? Its punches stop marking attendance." class="text-xs font-semibold text-red-600 hover:underline">Remove</button>
                            </div>
                        @endforeach
                        <div class="flex flex-wrap items-start gap-2">
                            <div class="flex-1 min-w-[9rem]"><input type="text" wire:model.defer="bioSerial" placeholder="Serial number" class="{{ $box }}">@error('bioSerial')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror</div>
                            <div class="flex-1 min-w-[7rem]"><input type="text" wire:model.defer="bioName" placeholder="Name (Office gate)" class="{{ $box }}"></div>
                            <button type="button" wire:click="addMachine" class="px-4 py-2.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg">Add</button>
                        </div>
                        <ol class="list-decimal pl-5 text-xs text-gray-500 space-y-1">
                            <li>Point the machine at this server, as the schools' machines are (server IP and port 80).</li>
                            <li>Add its serial number here.</li>
                            <li>On the machine, register each person's finger or card under their number below.</li>
                        </ol>
                        @if ($machinePeople->isNotEmpty())
                            <dl class="grid sm:grid-cols-2 gap-x-6 text-[13px]">
                                @foreach ($machinePeople as $mp)<div class="flex justify-between gap-3 py-1"><dt class="text-gray-600 truncate">{{ $mp->name }}</dt><dd class="font-semibold text-gray-900 tabular-nums">No. {{ $mp->biometric_no }}</dd></div>@endforeach
                            </dl>
                        @endif
                    </div>
                    @endif

                    <div class="space-y-3 {{ $P::MACHINE ? 'border-t border-gray-100 pt-5' : '' }}">
                        <h3 class="text-sm font-semibold text-gray-900">Attendance rules</h3>
                        <div class="grid grid-cols-2 gap-4">
                            @if ($P::MACHINE)
                            <div><label class="{{ $lab }}">Punch in time</label><input type="time" wire:model.defer="setIn" class="{{ $box }}">@error('setIn')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror</div>
                            <div><label class="{{ $lab }}">Punch out time</label><input type="time" wire:model.defer="setOut" class="{{ $box }}">@error('setOut')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror</div>
                            <div><label class="{{ $lab }}">Late after</label><input type="time" wire:model.defer="setLate" class="{{ $box }}">@error('setLate')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror</div>
                            <div><label class="{{ $lab }}">Half day after</label><input type="time" wire:model.defer="setHalf" class="{{ $box }}">@error('setHalf')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror</div>
                            @endif
                            <div><label class="{{ $lab }}">Paid leaves a month</label><input type="number" min="0" max="31" wire:model.defer="setLeaves" class="{{ $box }}">@error('setLeaves')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror</div>
                            <div><label class="{{ $lab }}">Pay salaries by (day of next month)</label><input type="number" min="1" max="28" wire:model.defer="setPayDay" class="{{ $box }}">@error('setPayDay')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror</div>
                        </div>
                        <p class="text-xs text-gray-500">That many absents a month cost nothing; each after them cuts a day's pay. Months already paid stay as they are.</p>
                        <div>
                            <p class="text-sm font-medium text-gray-700 mb-2">Weekly off <span class="font-normal text-gray-500">(one or more days)</span></p>
                            <div class="flex flex-wrap gap-2">
                                @foreach (['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $n => $day)
                                    <label class="pr-day" wire:key="off-{{ $n }}"><input type="checkbox" value="{{ $n }}" wire:model="setOffs" class="sr-only"><span>{{ $day }}</span></label>
                                @endforeach
                            </div>
                        </div>
                        @if ($P::MACHINE)
                        <label class="flex items-start gap-2.5 text-sm text-gray-700"><input type="checkbox" wire:model.defer="setAbsent" class="mt-0.5 rounded border-gray-300 text-blue-600">
                            <span>Mark Absent at night who did not punch<span class="block text-xs text-gray-500">Not on the weekly off, nor on a day nobody punched.</span></span></label>
                        @endif
                    </div>
                @endif
            </div>

            <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-end gap-2 flex-shrink-0">
                <button type="button" wire:click="closePayoutPanels" class="px-4 py-2 text-sm font-medium text-gray-600 hover:text-gray-800 rounded-lg">{{ $panel === 'extras' ? 'Done' : 'Cancel' }}</button>
                @php
                    [$do, $text] = match ($panel) {
                        'pay'      => ['savePayout', $poPaymentId ? 'Update Payment' : 'Record Payment'],
                        'all'      => ['savePayAll', 'Record ' . $inr($payAllRows->filter(fn ($r) => in_array((string) $r['emp']->id, array_map('strval', $payAllIds), true))->sum('left'))],
                        'extras'   => ['addExtra', 'Add'],
                        'settings' => ['savePaySettings', 'Save Settings'],
                        'raise'    => ['saveRaise', 'Save'],
                    };
                @endphp
                <button type="button" wire:click="{{ $do }}" wire:loading.attr="disabled" wire:target="{{ $do }}" class="inline-flex items-center px-5 py-2 bg-blue-600 hover:bg-blue-700 disabled:opacity-60 text-white text-sm font-medium rounded-lg">
                    <span wire:loading.remove wire:target="{{ $do }}">{{ $text }}</span><span wire:loading wire:target="{{ $do }}">Saving…</span>
                </button>
            </div>
        </div>
    </div>
@endif
