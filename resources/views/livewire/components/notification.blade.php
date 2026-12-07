{{-- The bell's list. It only renders inside the nav-bar's notification
     panel, whose <style> holds the np-* look (user's ask of 2026-12-07):
     a toolbar (count + Mark all read / Delete all, or the ticked ones'
     Delete / Clear), then the notifications under Today / Yesterday /
     Earlier — plain rows, no cards, a hairline divider between them: icon
     circle, heading, small description in full, time; tick + delete at the
     end. Only .np-list scrolls, with a hairline bar like the sidebar menu's. --}}
<div class="np-body">
    @php
        $typeColors = [
            'about_app'      => 'bg-blue-100 text-blue-600',
            'privacy_policy' => 'bg-indigo-100 text-indigo-600',
            'terms_condition'=> 'bg-purple-100 text-purple-600',
            'terms_of_use'   => 'bg-violet-100 text-violet-600',
            'rating'         => 'bg-amber-100 text-amber-600',
            'enquiry'        => 'bg-cyan-100 text-cyan-600',
            'support'        => 'bg-rose-100 text-rose-600',
            'credit'         => 'bg-emerald-100 text-emerald-600',
            'activity'       => 'bg-blue-100 text-blue-600',
            'promo'          => 'bg-violet-100 text-violet-600',
            // ── Accounts desk (App\Support\AccountsNotifier) ──
            'fee_structure'  => 'bg-teal-100 text-teal-600',
            'fee_cycle'      => 'bg-violet-100 text-violet-600',
            'fee_payment'    => 'bg-emerald-100 text-emerald-600',
            'concession'     => 'bg-amber-100 text-amber-600',
            'message'        => 'bg-sky-100 text-sky-600',
        ];
        $selCount = count($selected);
    @endphp

    {{-- Toolbar: the ticked ones' actions while any is ticked, else the list's. --}}
    @if ($selCount > 0)
        <div class="np-bar is-sel">
            <span class="np-bar-txt">{{ $selCount }} selected</span>
            <div class="np-acts">
                <button type="button" class="np-act is-del" wire:click="deleteSelected">Delete</button>
                <button type="button" class="np-act is-mute" wire:click="$set('selected', [])">Clear</button>
            </div>
        </div>
    @elseif ($items->isNotEmpty())
        <div class="np-bar">
            <span class="np-bar-txt">{{ $items->count() }} {{ $items->count() === 1 ? 'notification' : 'notifications' }}</span>
            <div class="np-acts">
                <button type="button" class="np-act" wire:click="markAllAsRead">Mark all read</button>
                <button type="button" class="np-act is-del" wire:click="deleteAll" wire:confirm="Delete all notifications?">Delete all</button>
            </div>
        </div>
    @endif

    <div class="np-list">
        @php $lastGroup = null; @endphp
        @forelse ($items as $item)
            @php
                $data   = $item->data ?? [];
                $type   = $data['type'] ?? 'activity';
                $color  = $typeColors[$type] ?? '';
                $unread = is_null($item->read_at);
                $body  = trim((string) ($data['body'] ?? ''));
                $at     = $item->created_at;
                $group  = !$at ? 'Earlier' : ($at->isToday() ? 'Today' : ($at->isYesterday() ? 'Yesterday' : 'Earlier'));
            @endphp
            @if ($group !== $lastGroup)
                <div class="np-group" wire:key="np-g-{{ $group }}">{{ $group }}</div>
                @php $lastGroup = $group; @endphp
            @endif
            <div class="np-row {{ $unread ? 'is-unread' : '' }}" wire:key="np-{{ $item->id }}">
                {{-- First: the icon, centred in its circle. --}}
                <div class="np-ic {{ $color }}">
                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                    </svg>
                </div>
                {{-- The heading, then the description in full (small), then when. --}}
                <div class="np-main">
                    <div class="np-top">
                        <p class="np-name">{{ $data['title'] ?? 'Notification' }}</p>
                        @if ($unread)
                            <span class="np-dot" title="Unread"></span>
                        @endif
                    </div>
                    @if ($body !== '')
                        <p class="np-text">{{ $body }}</p>
                    @endif
                    @if ($at)
                        <p class="np-time" title="{{ $at->format('d M Y, h:i A') }}">{{ $at->diffForHumans() }}</p>
                    @endif
                </div>
                {{-- At the end: the tick (to delete several) and this one's delete. --}}
                <div class="np-side">
                    <input type="checkbox" class="np-check" wire:model.live="selected" value="{{ $item->id }}"
                        aria-label="Select {{ $data['title'] ?? 'notification' }}">
                    <button type="button" class="np-del" wire:click="deleteOne('{{ $item->id }}')" title="Delete" aria-label="Delete">
                        <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                        </svg>
                    </button>
                </div>
            </div>
        @empty
            <div class="np-empty">
                <div class="np-empty-ic">
                    <svg fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                    </svg>
                </div>
                <b>No notifications yet</b>
                <span>You're all caught up.</span>
            </div>
        @endforelse
    </div>
</div>
