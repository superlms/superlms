{{-- Says so while another session than the live one is on screen
     (partials/session-switch). $shown as there; $money: payments are recorded here. --}}
@php
    $snYear = $shown ?? \App\Support\ViewedSession::year();
    $snLive = \App\Support\FeeAccess::academicYear();
@endphp
@if ($snYear !== $snLive)
    @php
        $snName     = \App\Support\ViewedSession::ofYear($snYear)?->name ?? $snYear;
        $snLiveName = \App\Support\ViewedSession::ofYear($snLive)?->name ?? $snLive;
        $snAhead    = strcmp($snYear, $snLive) > 0;
    @endphp
    <div class="px-4 sm:px-6 pt-4" data-session-note>
        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-2.5 text-sm text-amber-900">
            <p class="min-w-0">
                <span class="font-semibold">{{ $snAhead ? 'Planning' : 'Looking at' }} {{ $snName }}.</span>
                @if ($snAhead)
                    Schools are on {{ $snLiveName }} and see none of this{{ ($money ?? false) ? '. Money recorded here is an advance for ' . $snName . '.' : '.' }}
                @else
                    The live session is {{ $snLiveName }}{{ ($money ?? false) ? '. Money recorded here goes on ' . $snName . '.' : '.' }}
                @endif
            </p>
            <button type="button" wire:click="viewSession(0)" class="font-semibold text-amber-900 underline underline-offset-2 hover:text-amber-700 flex-shrink-0">Back to {{ $snLiveName }}</button>
        </div>
    </div>
@endif
