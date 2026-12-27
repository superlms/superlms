{{-- Payroll → Pay through Razorpay (2026-12-27): who, how much and into which
     account; then an email code and a mobile code, each verified on its own;
     then Pay. App\Livewire\SuperAdmin\Concerns\PaysByRazorpay. --}}
@if ($showRzp)
    @include('livewire.super-admin.partials.payroll-styles')
    @php
        $inr2  = fn ($v) => '₹' . number_format((float) $v, fmod((float) $v, 1) ? 2 : 0);
        $one   = $rzpMany ? null : $rzpRows->first();
        $picked = $rzpRows->filter(fn ($r) => !$r['problem'] && in_array((string) $r['emp']->id, array_map('strval', $rzpIds), true));
        $both  = $rzpVerified['email'] && $rzpVerified['whatsapp'];
        $step  = !$rzpToken ? 1 : (!$rzpVerified['email'] ? 2 : (!$rzpVerified['whatsapp'] ? 3 : 4));
        $total = $rzpToken ? array_sum(array_column($rzpOrder, 'amount')) : $picked->sum('left');
    @endphp
    <div class="pr fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden" x-data @keydown.escape.window="$wire.closePayoutPanels()" wire:key="razorpay-panel">
        <div class="absolute inset-0 bg-black/[0.06] backdrop-blur-[1.5px]" wire:click="closePayoutPanels"></div>
        <div class="absolute top-0 right-0 bottom-0 w-full max-w-xl bg-white shadow-2xl flex flex-col">
            <div class="flex items-center justify-between gap-3 px-6 py-4 border-b border-gray-200 flex-shrink-0">
                <div class="min-w-0"><h2 class="text-lg font-semibold text-gray-900">Pay Salary</h2><p class="text-xs text-gray-500 mt-0.5 truncate">{{ $one ? $one['emp']->name . ' · ' : '' }}{{ \Carbon\Carbon::parse($rzpMonth . '-01')->format('F Y') }} · through Razorpay</p></div>
                <div class="flex items-center gap-2">@if ($rzpTest)<span class="pr-tag warn">Test keys</span>@endif
                    <button type="button" wire:click="closePayoutPanels" aria-label="Close" class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100"><x-icon name="x-mark" class="w-5 h-5" /></button></div>
            </div>

            <div class="flex-1 overflow-y-auto overflow-x-hidden px-6 py-5 space-y-5">
                <ol class="pr-steps">@foreach (['Review', 'Email code', 'Mobile code', 'Pay'] as $i => $text)<li class="{{ $step >= $i + 1 ? 'on' : '' }}"><i>{{ $i + 1 }}</i>{{ $text }}</li>@endforeach</ol>

                @if (!$rzpToken)
                    @if ($one)
                        <dl class="pr-dl pr-card" style="padding: 6px 18px">
                            @foreach (['Net pay' => $inr2($one['f']['net']), 'Paid so far' => $inr2($one['paid']), 'Left to pay' => $inr2($one['left']), 'Account holder' => $one['to']['name'], 'Bank' => $one['to']['bank'] ?: '—', 'Account no.' => $one['to']['account'] ?: '—', 'IFSC' => $one['to']['ifsc'] ?: '—'] as $label => $value)
                                <div @if ($loop->first) style="border-top: 0" @endif><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>
                            @endforeach
                        </dl>
                        @if ($one['problem'])
                            <p class="rounded-xl px-4 py-3 text-sm" style="background:#fff8ec;color:#92400e">{{ $one['problem'] }}. Correct it on the employee's Edit form first.</p>
                        @else
                            <div><label for="rzp-amount" class="block text-sm font-medium text-gray-700 mb-1.5">Amount to send (₹) <span class="text-red-500">*</span></label>
                                <input id="rzp-amount" type="number" min="1" step="0.01" max="{{ $one['left'] }}" wire:model="rzpAmount" class="pr-in" style="height: 44px; font-size: 16px; font-weight: 600">
                                @error('rzpAmount')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror</div>
                        @endif
                    @else
                        <div class="border border-gray-200 rounded-xl divide-y divide-gray-100">
                            @foreach ($rzpRows as $r)
                                <label class="flex items-center gap-3 px-4 py-2.5 {{ $r['problem'] ? 'opacity-70' : 'cursor-pointer' }}" wire:key="rzp-{{ $r['emp']->id }}">
                                    <input type="checkbox" value="{{ $r['emp']->id }}" wire:model.live="rzpIds" @disabled($r['problem']) class="rounded border-gray-300" style="color:#0d9488">
                                    <span class="min-w-0 flex-1"><span class="block text-sm font-medium text-gray-800 truncate">{{ $r['emp']->name }}</span>
                                        <span class="block text-xs truncate" style="color: {{ $r['problem'] ? '#b45309' : '#6b7280' }}">{{ $r['problem'] ?: trim($r['to']['bank'] . ' · ' . $r['to']['account'], ' ·') }}</span></span>
                                    <span class="text-sm font-semibold text-gray-900 tabular-nums">{{ $inr2($r['left']) }}</span>
                                </label>
                            @endforeach
                        </div>
                    @endif
                    @unless ($rzpOn)
                        <p class="rounded-xl px-4 py-3 text-sm" style="background:#fff8ec;color:#92400e">Razorpay is not connected yet. <button type="button" wire:click="openPaySettings" class="font-semibold underline underline-offset-2">Open Payroll Settings</button></p>
                    @else
                        @if ($rzpTo['error'] ?? null)<p class="rounded-xl px-4 py-3 text-sm" style="background:#fff8ec;color:#92400e">{{ $rzpTo['error'] }}</p>
                        @else<p class="text-[13px]" style="color:#6b7c76">Two codes will go: one to {{ $rzpTo['email'] }}, one on WhatsApp to {{ $rzpTo['whatsapp'] }}. The money goes only after both are verified.</p>@endif
                    @endunless
                @else
                    <div class="border border-gray-200 rounded-xl divide-y divide-gray-100 max-h-56 overflow-y-auto">
                        @foreach ($rzpOrder as $o)<div class="flex items-center gap-3 px-4 py-2.5 text-sm"><span class="min-w-0 flex-1 truncate font-medium text-gray-800">{{ $o['name'] }} <span class="font-normal text-gray-500">{{ $o['account'] }}</span></span><b class="tabular-nums text-gray-900">{{ $inr2($o['amount']) }}</b></div>@endforeach
                    </div>
                    @foreach ([['email', 'rzpEmailOtp', 'Email code', 'Sent to ' . ($rzpTo['email'] ?? '')], ['whatsapp', 'rzpWhatsappOtp', 'Mobile code', 'Sent on WhatsApp to ' . ($rzpTo['whatsapp'] ?? '')]] as [$channel, $field, $label, $where])
                        @php $ok = $rzpVerified[$channel]; $wait = max(0, ($rzpResendAt[$channel] ?? 0) - now()->timestamp); @endphp
                        <div class="pr-otp {{ $ok ? 'done' : '' }}" wire:key="rzp-otp-{{ $channel }}">
                            <div class="flex items-center gap-3">
                                <div class="min-w-0 flex-1"><label for="rzp-code-{{ $channel }}" class="block text-sm font-semibold" style="color:#0c2620">{{ $label }}</label><p class="text-xs truncate" style="color:#6b7c76">{{ $where }}</p></div>
                                @if ($ok)<span class="pr-tag ok">Verified</span>
                                @else
                                    <div class="text-xs" wire:key="rzp-wait-{{ $channel }}-{{ $rzpResendAt[$channel] ?? 0 }}" x-data="{ left: {{ $wait }} }" x-init="const t = setInterval(() => { left > 0 ? left-- : clearInterval(t) }, 1000)">
                                        <span x-show="left > 0" class="text-gray-500 tabular-nums" x-text="'Resend in ' + left + 's'"></span>
                                        <button type="button" x-show="left <= 0" x-cloak wire:click="resendRazorpayCode('{{ $channel }}')" class="font-semibold" style="color:#0f766e">Resend</button></div>
                                @endif
                            </div>
                            @unless ($ok)
                                <form wire:submit="verifyRazorpayCode('{{ $channel }}')" class="mt-3 flex items-center gap-2">
                                    <input id="rzp-code-{{ $channel }}" type="text" wire:model="{{ $field }}" inputmode="numeric" maxlength="6" autocomplete="one-time-code" placeholder="••••••" class="pr-code">
                                    <button type="submit" class="pr-btn" style="height: 44px" wire:loading.attr="disabled" wire:target="verifyRazorpayCode('{{ $channel }}')">Verify</button>
                                </form>
                                @error($field)<p class="mt-1.5 text-xs text-red-500">{{ $message }}</p>@enderror
                            @endunless
                        </div>
                    @endforeach
                    <button type="button" wire:click="forgetRazorpayCodes" class="text-[13px] font-semibold hover:underline" style="color:#6b7c76">Change the amount or people</button>
                @endif
                @error('rzp')<p class="text-sm text-red-500">{{ $message }}</p>@enderror
            </div>

            <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-end gap-2 flex-shrink-0">
                <button type="button" wire:click="closePayoutPanels" class="px-4 py-2 text-sm font-medium text-gray-600 hover:text-gray-800 rounded-lg">Cancel</button>
                @if (!$rzpToken)
                    <button type="button" class="pr-btn disabled:opacity-60" wire:click="sendRazorpayCodes" wire:loading.attr="disabled" wire:target="sendRazorpayCodes" @disabled(!$rzpOn || $picked->isEmpty() || ($rzpTo['error'] ?? null))>
                        <span wire:loading.remove wire:target="sendRazorpayCodes">Send Codes{{ $rzpMany && $picked->isNotEmpty() ? ' for ' . $inr2($total) : '' }}</span><span wire:loading wire:target="sendRazorpayCodes">Sending…</span></button>
                @else
                    <button type="button" class="pr-btn disabled:opacity-60" wire:click="payByRazorpay" wire:loading.attr="disabled" wire:target="payByRazorpay" @disabled(!$both)>
                        <span wire:loading.remove wire:target="payByRazorpay">Pay {{ $inr2($total) }}</span><span wire:loading wire:target="payByRazorpay">Paying…</span></button>
                @endif
            </div>
        </div>
    </div>
@endif
