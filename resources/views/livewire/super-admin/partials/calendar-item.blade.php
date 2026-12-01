{{-- One meeting, task or event in the Calendar's list, as a row of the school
     admin's calendar card: the day and date, a dot in its colour and the title,
     then one line of details. The row opens it (to change or delete); a task
     has its tick and a place that is a link its own button on the right.
     Params: $e (SuperAdminCalendarEvent), $picked (bool: on the day picked on
     the month), $tint (bool: shade the picked day's rows), $away (bool: a task
     of another month under "Not done yet", so it says which month). --}}
@php
    $dot = [
        'meeting' => 'bg-blue-500',
        'task'    => 'bg-amber-500',
        'event'   => 'bg-violet-500',
    ][$e->type] ?? 'bg-gray-400';
    $isTask = $e->type === 'task';
    $past   = $e->date->lt(\Carbon\Carbon::today());
    // A task is done when ticked; a meeting or an event once its day is over.
    $done   = $isTask ? $e->is_done : $past;
    $late   = $isTask && !$done && $past;
    $isLink = $e->location && preg_match('~^https?://~i', $e->location);
    $meta   = collect([
        $e->timeLabel() ?? ($isTask ? 'Any time' : 'All day'),
        \App\Models\SuperAdmin\SuperAdminCalendarEvent::TYPES[$e->type] ?? ucfirst($e->type),
        $e->with_whom ? 'With ' . $e->with_whom : null,
        $isLink ? null : $e->location,
    ])->filter()->implode(' · ');
@endphp
<div wire:key="cal-item-{{ $e->id }}" @if ($picked) data-picked @endif
    class="flex items-center pr-4 transition-colors {{ $picked && $tint ? 'bg-blue-50/60' : 'hover:bg-gray-50' }}">
    <button type="button" wire:click="openEdit({{ $e->id }})" title="{{ $e->title }} · {{ $meta }}{{ $e->notes ? "\n" . $e->notes : '' }}"
        class="min-w-0 flex-1 flex items-start gap-3 pl-4 py-2.5 text-left">
        <span class="w-10 flex-shrink-0 text-center leading-tight {{ $e->date->isToday() ? 'text-gray-900' : 'text-gray-500' }}">
            <span class="block text-[10px] font-semibold uppercase tracking-wide">{{ $e->date->format('D') }}</span>
            <span class="block text-lg font-semibold {{ $done ? 'text-gray-400' : 'text-gray-900' }}">{{ $e->date->format('j') }}</span>
        </span>
        <span class="min-w-0 flex-1 pt-0.5">
            <span class="flex items-center gap-1.5 min-w-0">
                <span class="w-1.5 h-1.5 rounded-full flex-shrink-0 {{ $dot }}"></span>
                <span class="truncate text-sm font-medium {{ $done ? 'text-gray-400' : 'text-gray-900' }}">{{ $e->title }}</span>
                @if ($done)
                    <span class="flex-shrink-0 text-[10px] font-semibold uppercase tracking-wide text-gray-400">Done</span>
                @elseif ($late)
                    <span class="flex-shrink-0 text-[10px] font-semibold uppercase tracking-wide text-red-600">{{ $away ? $e->date->format($e->date->isCurrentYear() ? 'M' : 'M Y') : 'Not done' }}</span>
                @endif
            </span>
            <span class="block mt-0.5 text-xs text-gray-500 truncate">{{ $meta }}</span>
        </span>
    </button>

    @if ($isLink)
        <a href="{{ $e->location }}" target="_blank" rel="noopener noreferrer" title="{{ $e->location }}"
            class="ml-2 flex-shrink-0 text-xs font-medium text-blue-600 hover:text-blue-800">{{ $e->type === 'meeting' ? 'Join' : 'Open' }}</a>
    @endif
    @if ($isTask)
        <button type="button" wire:click="toggleDone({{ $e->id }})" title="{{ $done ? 'Mark as not done' : 'Mark as done' }}" aria-label="{{ $done ? 'Mark as not done' : 'Mark as done' }}"
            class="ml-2 w-[18px] h-[18px] flex-shrink-0 rounded-[5px] border flex items-center justify-center transition-colors {{ $done ? 'bg-emerald-500 border-emerald-500 text-white' : 'border-gray-300 bg-white hover:border-gray-500' }}">
            @if ($done)
                <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" /></svg>
            @endif
        </button>
    @endif
</div>
