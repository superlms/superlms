{{-- Payroll Settings → Razorpay: the RazorpayX account salaries go out from.
     Only the main Super Admin sees the fields; a saved secret is never shown. --}}
@php $rzpCfg = \App\Support\SalaryPayouts::config(); @endphp
<div class="space-y-3 border-b border-gray-100 pb-5">
    <div class="flex items-center justify-between gap-3"><h3 class="text-sm font-semibold text-gray-900">Razorpay payouts</h3>
        <span class="pr-tag {{ $rzpOn ? ($rzpTest ? 'warn' : 'ok') : '' }}">{{ $rzpOn ? ($rzpTest ? 'Test keys' : 'Connected') : 'Not connected' }}</span></div>
    @if (auth()->user()?->role === 'super-admin')
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div><label class="{{ $lab }}">Key ID</label><input type="text" autocomplete="off" wire:model="rzpKeyId" placeholder="rzp_live_…" class="{{ $box }}">@error('rzpKeyId')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror</div>
            <div><label class="{{ $lab }}">Key secret</label><input type="password" autocomplete="new-password" wire:model="rzpKeySecret" placeholder="{{ $rzpCfg['key_secret'] !== '' ? 'Saved. Type to change' : 'Key secret' }}" class="{{ $box }}">@error('rzpKeySecret')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror</div>
            <div><label class="{{ $lab }}">RazorpayX account number</label><input type="text" autocomplete="off" wire:model="rzpAccount" placeholder="Salaries go out from it" class="{{ $box }}">@error('rzpAccount')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror</div>
            <div><label class="{{ $lab }}">Webhook secret</label><input type="password" autocomplete="new-password" wire:model="rzpWebhookSecret" placeholder="{{ $rzpCfg['webhook_secret'] !== '' ? 'Saved. Type to change' : 'Webhook secret' }}" class="{{ $box }}">@error('rzpWebhookSecret')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror</div>
        </div>
        <p class="text-xs text-gray-500">In RazorpayX, add this webhook with the same secret and tick all the payout events:<br><span class="font-medium text-gray-700 break-all select-all">{{ \App\Support\SalaryPayouts::webhookUrl() }}</span></p>
        <button type="button" class="pr-btn soft" wire:click="saveRazorpaySettings" wire:loading.attr="disabled" wire:target="saveRazorpaySettings">Save Razorpay</button>
    @else
        <p class="text-xs text-gray-500">Only the main Super Admin can set this.</p>
    @endif
</div>
