{{-- A student's fee year by year ($ledger), and their receipts ($person->payments). --}}
<div>
    <h3 class="text-sm font-semibold text-gray-900 mb-2">Fee</h3>
    <table class="w-full text-sm border border-gray-200 rounded-lg" data-no-list-look>
        <thead><tr class="text-xs text-gray-500 border-b border-gray-200">
            <th class="px-3 py-2 text-left font-medium">Year</th><th class="px-3 py-2 text-right font-medium">Fee</th>
            <th class="px-3 py-2 text-right font-medium">Paid</th><th class="px-3 py-2 text-right font-medium">Balance</th>
        </tr></thead>
        <tbody class="divide-y divide-gray-100 tabular-nums">
            @foreach ($ledger as $row)
                <tr>
                    <td class="px-3 py-2 text-gray-800">{{ $row['label'] }}</td>
                    <td class="px-3 py-2 text-right">{{ $inr($row['fee']) }}</td>
                    <td class="px-3 py-2 text-right text-emerald-600">{{ $inr($row['paid']) }}</td>
                    <td class="px-3 py-2 text-right font-semibold {{ $row['balance'] > 0 ? 'text-rose-600' : 'text-gray-400' }}">{{ $inr($row['balance']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<div>
    <h3 class="text-sm font-semibold text-gray-900 mb-2">Receipts</h3>
    <div class="border border-gray-200 rounded-lg divide-y divide-gray-100">
        @forelse ($person->payments as $p)
            <div wire:key="iti-payment-{{ $p->id }}" class="px-3 py-2.5 flex items-center gap-3">
                <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold text-gray-900 tabular-nums">{{ $inr($p->amount) }} <span class="font-normal text-xs text-gray-500">· {{ $years[$p->year] ?? '' }} · {{ $p->modeLabel() }}</span></p>
                    <p class="text-xs text-gray-400 truncate">{{ $p->payment_date->format('d M Y') }} · {{ $p->receipt_number }}</p>
                </div>
                <a href="{{ $receipt($p->id) }}" target="_blank" rel="noopener" data-no-download-loader class="text-xs font-semibold text-blue-600 hover:underline">Receipt</a>
                @if ($this->canDeletePayments())
                    <button type="button" wire:click="askDeletePayment({{ $p->id }})" title="Delete" class="p-1 text-red-600 hover:bg-red-50 rounded"><x-icon name="trash" class="w-4 h-4" /></button>
                @endif
            </div>
        @empty
            <p class="px-3 py-4 text-sm text-gray-400 text-center">No fee paid yet.</p>
        @endforelse
    </div>
</div>
