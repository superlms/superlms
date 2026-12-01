{{-- The session whose SuperLMS fee this screen shows (App\Support\ViewedSession):
     no codes, this login only — the schools stay on the live one. Needs the
     FollowsViewedSession trait and the home-skin partial on the page.
     $shown: the fee year on screen, when the page keeps its own ("2027-2028"). --}}
@php
    $swSessions = \App\Support\ViewedSession::options();
    $swYear     = $shown ?? \App\Support\ViewedSession::year();
    $swLive     = \App\Support\FeeAccess::academicYear();
@endphp
@if ($swSessions->count() > 1)
    <span class="sa-skin inline-flex flex-shrink-0" style="background: transparent; min-height: 0" data-session-switch>
        {{-- Keyed on the year, so the box always shows the session on screen. --}}
        <select wire:key="session-switch-{{ $swYear }}" wire:change="viewSession($event.target.value)" wire:loading.attr="disabled" wire:target="viewSession"
            class="sk-select" aria-label="Session to look at" title="Look at another session's fees — schools stay on the live one">
            @foreach ($swSessions as $s)
                <option value="{{ $s->id }}" @selected($s->feeYear() === $swYear)>{{ $s->name }}{{ $s->feeYear() === $swLive && $swYear !== $swLive ? ' · Live' : '' }}</option>
            @endforeach
        </select>
    </span>
@endif
