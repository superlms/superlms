{{-- The notifications list (user's ask of 2026-12-07). Two homes:
     - inside the bell's slide-in (nav-bar, :panel="true"): the panel has
       the header; this is the toolbar + the list, and only the list scrolls,
       with a hairline bar like the sidebar menu's;
     - the school admin's own page (/notification): the panels' page header
       (title + unread count), then the same toolbar + list on one white
       sheet, the page itself scrolling.
     Toolbar: count + Mark all read / Delete all, or the ticked ones' Delete /
     Clear. The notifications under Today / Yesterday / Earlier — plain rows,
     no cards, a hairline divider between them: icon circle first, heading,
     small description in full, time; tick + delete at the row's end. The
     np-* styles are all here, so both homes look the same. --}}
<div class="np-body {{ $panel ? 'is-panel' : 'is-page min-h-screen bg-gray-50' }}">
    <style>
        .np-body { --np-ink: #0c2620; --np-mute: #8b9893; --np-line: #eef1f0; --np-hover: #f3f6f5;
                   --np-teal: #0d9488; --np-teal-50: #e4f6f2; --np-rose: #e11d48;
                   font-family: 'Geist', 'Segoe UI', system-ui, -apple-system, sans-serif; color: #44544f; }
        .np-body.is-panel { flex: 1; min-height: 0; display: flex; flex-direction: column; }
        .np-body.is-panel :is(.np-wrap, .np-sheet) { flex: 1; min-height: 0; display: flex; flex-direction: column; }
        /* The page: one white sheet on the grey page, as wide as reads well. */
        .np-body.is-page .np-wrap { padding: 16px; }
        @media (min-width: 640px) { .np-body.is-page .np-wrap { padding: 24px; } }
        .np-body.is-page .np-sheet { max-width: 920px; margin: 0 auto; background: #fff; border: 1px solid var(--np-line); border-radius: 16px; overflow: hidden; }
        .np-body.is-page .np-bar { padding: 10px 20px; border-bottom: 1px solid var(--np-line); }
        .np-body.is-page .np-bar.is-sel { margin: 10px 14px; border-bottom: 0; }
        .np-body.is-page .np-list { padding: 0 20px 8px; }
        .np-pill { min-width: 22px; height: 22px; padding: 0 8px; border-radius: 999px; display: inline-grid; place-items: center; flex-shrink: 0;
                   background: var(--np-teal-50); color: var(--np-teal); font-size: 12px; font-weight: 600; line-height: 1; }

        .np-bar { display: flex; align-items: center; justify-content: space-between; gap: 10px; min-height: 40px; padding: 6px 18px; flex-shrink: 0; font-size: 12px; }
        .np-bar.is-sel { margin: 8px 12px 2px; padding: 6px 10px 6px 12px; border-radius: 10px; background: #fff1f2; }
        .np-bar-txt { color: var(--np-mute); font-weight: 500; }
        .np-bar.is-sel .np-bar-txt { color: #be123c; }
        .np-acts { display: flex; align-items: center; gap: 2px; }
        .np-act { height: 26px; padding: 0 9px; border-radius: 999px; font-size: 12px; font-weight: 500; color: var(--np-teal); transition: background .2s, color .2s; }
        .np-act:hover { background: var(--np-teal-50); }
        .np-act.is-del { color: var(--np-rose); }
        .np-act.is-del:hover { background: #ffe4e8; }
        .np-act.is-mute { color: var(--np-mute); }
        .np-act.is-mute:hover { background: var(--np-hover); color: var(--np-ink); }

        /* In the slide-in only the list scrolls — a hairline bar like the sidebar menu's (#sidebar-nav). */
        .np-list { padding: 0 16px 16px 18px; }
        .np-body.is-panel .np-list { flex: 1; min-height: 0; overflow-y: auto; overscroll-behavior: contain; }
        .np-list::-webkit-scrollbar { width: 3px; }
        .np-list::-webkit-scrollbar-track { background: transparent; }
        .np-list::-webkit-scrollbar-thumb { background: #d1d5db; border-radius: 3px; }
        .np-list::-webkit-scrollbar-button { display: none; }
        @supports not selector(::-webkit-scrollbar) { .np-list { scrollbar-width: thin; scrollbar-color: #d1d5db transparent; } }

        .np-group { padding: 16px 0 2px; font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--np-mute); }
        .np-group:first-child { padding-top: 6px; }
        .np-body.is-page .np-group:first-child { padding-top: 14px; }

        /* A row (no card, no background): icon circle · heading / description / time · tick and delete.
           A hairline divider between rows. */
        .np-row { display: flex; align-items: flex-start; gap: 12px; padding: 14px 0; border-bottom: 1px solid var(--np-line); }
        .np-row:last-child { border-bottom: 0; }
        .np-body .np-check { -webkit-appearance: none; appearance: none; flex-shrink: 0; width: 15px; height: 15px; margin: 0; padding: 0;
                             border: 1.5px solid #c9d3cf; border-radius: 5px; background: #fff center / 11px no-repeat; cursor: pointer;
                             box-shadow: none; outline: none; transition: background-color .15s, border-color .15s; }
        .np-body .np-check:hover { border-color: var(--np-teal); }
        .np-body .np-check:focus { box-shadow: none; outline: none; }
        .np-body .np-check:focus-visible { box-shadow: 0 0 0 3px rgba(13, 148, 136, .2); }
        .np-body .np-check:checked { background-color: var(--np-teal); border-color: var(--np-teal);
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='none' stroke='%23fff' stroke-width='2.4' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M3.5 8.5l3 3 6-7'/%3E%3C/svg%3E"); }
        /* The icon centred in its circle, first in the row. */
        .np-ic { flex-shrink: 0; width: 36px; height: 36px; border-radius: 999px; display: flex; align-items: center; justify-content: center; }
        .np-ic:not([class*="bg-"]) { background: #eef6f4; color: var(--np-teal); }
        .np-ic svg { display: block; width: 17px; height: 17px; }
        .np-main { flex: 1; min-width: 0; }
        .np-top { display: flex; align-items: center; gap: 7px; min-height: 20px; }
        .np-name { min-width: 0; font-size: 13.5px; font-weight: 500; line-height: 1.4; color: var(--np-ink); overflow-wrap: anywhere; }
        .np-row.is-unread .np-name { font-weight: 600; }
        .np-dot { flex-shrink: 0; width: 7px; height: 7px; border-radius: 999px; background: var(--np-teal); }
        .np-text { margin-top: 3px; font-size: 11.5px; line-height: 1.55; color: #7a8a84; overflow-wrap: anywhere; white-space: pre-line; }
        .np-time { margin-top: 5px; font-size: 10.5px; color: var(--np-mute); }
        .np-side { flex-shrink: 0; display: flex; flex-direction: column; align-items: center; gap: 6px; padding-top: 3px; }
        .np-del { width: 24px; height: 24px; border-radius: 999px; display: grid; place-items: center;
                  color: #a3b0ab; opacity: 0; transition: opacity .15s, background .2s, color .2s; }
        .np-row:hover .np-del, .np-del:focus-visible { opacity: 1; }
        .np-del:hover { background: #ffe4e8; color: var(--np-rose); }
        .np-del svg { width: 14px; height: 14px; }
        @media (hover: none) { .np-del { opacity: 1; } }

        .np-empty { padding: 64px 24px; text-align: center; }
        .np-empty-ic { width: 48px; height: 48px; margin: 0 auto 12px; border-radius: 999px; display: grid; place-items: center; background: #eef6f4; color: var(--np-teal); }
        .np-empty-ic svg { width: 22px; height: 22px; }
        .np-empty b { display: block; font-size: 14px; font-weight: 600; color: var(--np-ink); }
        .np-empty span { display: block; margin-top: 4px; font-size: 12.5px; color: var(--np-mute); }
    </style>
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

    {{-- The page's header (the slide-in has its own). --}}
    @unless ($panel)
        <div class="bg-white border-b border-gray-200 px-4 sm:px-6 py-3">
            <div class="flex items-center justify-between gap-3 sm:min-h-9">
                <div class="flex items-center gap-2.5 min-w-0">
                    <h1 class="text-lg sm:text-xl font-bold text-gray-900 truncate">Notifications</h1>
                    @if ($unread > 0)
                        <span class="np-pill" title="Unread">{{ $unread > 99 ? '99+' : $unread }}</span>
                    @endif
                </div>
            </div>
        </div>
    @endunless

    <div class="np-wrap">
        <div class="np-sheet">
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
                        $unreadRow = is_null($item->read_at);
                        $body   = trim((string) ($data['body'] ?? ''));
                        $at     = $item->created_at;
                        $group  = !$at ? 'Earlier' : ($at->isToday() ? 'Today' : ($at->isYesterday() ? 'Yesterday' : 'Earlier'));
                    @endphp
                    @if ($group !== $lastGroup)
                        <div class="np-group" wire:key="np-g-{{ $group }}">{{ $group }}</div>
                        @php $lastGroup = $group; @endphp
                    @endif
                    <div class="np-row {{ $unreadRow ? 'is-unread' : '' }}" wire:key="np-{{ $item->id }}">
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
                                @if ($unreadRow)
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
    </div>
</div>
