<div>
    {{-- The super admin's top bar has a few touches of its own: a rounder Back
         and a pill search — the school admin's and sub-admin's bar has those
         too ($saLook) — and the session switcher and Profile (super admin
         only, $saBar). The accounts panel keeps its own. The buttons on the
         right are everyone's blue ones. --}}
    @php
        $saBar  = in_array(auth()->user()->role, ['super-admin', 'sub-super-admin']);
        $saLook = $saBar || in_array(auth()->user()->role, ['admin', 'sub-admin']);
    @endphp
    @if ($saLook)
        <style>
            /* Search: a white pill with the login fields' border, blue once typed in. */
            .sa-search {
                background: #fff; color: #111827; border: 1.5px solid #d1d5db; border-radius: 9999px;
                outline: none; box-shadow: none; transition: border-color .15s;
            }
            .sa-search:hover { border-color: #9ca3af; }
            .sa-search:focus { outline: none; box-shadow: none !important; border-color: #9ca3af; }
            .sa-search:not(:placeholder-shown) { border-color: #2563eb; }
            .sa-search-wrap:has(.sa-search:not(:placeholder-shown)) > svg { color: #2563eb; }

        </style>
    @endif
    {{-- lms-navbar-row: the bar itself — on md+ shown only on Quick Links for
         the admin and super admin panels (components.layouts.app); the
         popups below it stay available everywhere. --}}
    <nav class="lms-navbar-row bg-white border-b border-gray-200 px-2 sm:px-6 lg:px-8">
        <div class="flex items-center justify-between h-16 gap-2 sm:gap-4">

            {{-- ── LEFT ── --}}
            <div class="flex items-center gap-3 flex-shrink-0">
                {{-- Hamburger (mobile only) --}}
                <div class="md:hidden">
                    <button x-on:click="offcanvas = true" type="button"
                        class="flex items-center justify-center w-9 h-9 rounded-lg border border-gray-200
                               text-gray-400 hover:text-gray-600 hover:bg-gray-50 transition-colors">
                        <span class="sr-only">Open sidebar</span>
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>
                </div>
                <div class="md:hidden w-px h-5 bg-gray-200"></div>

                {{-- Back button --}}
                <button onclick="history.back()"
                    class="flex items-center gap-1.5 {{ $saLook ? 'px-3 py-1.5 rounded-xl' : 'px-2.5 py-1.5 rounded-lg' }} border border-gray-200
                           text-gray-500 hover:text-gray-800 hover:bg-gray-50 text-sm transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" />
                    </svg>
                    <span class="hidden sm:inline">Back</span>
                </button>

                <div class="hidden lg:flex items-center gap-2">
                    <h2 class="text-[15px] font-medium text-gray-900 leading-none">
                        @if (auth()->user()->role === 'accounts')
                            Welcome! {{ auth()->user()->organization->name }} Accounts
                        @elseif (in_array(auth()->user()->role, ['admin', 'sub-admin']))
                            Welcome! {{ auth()->user()->organization->name }}
                        @else
                            Welcome! SuperLMS Admin
                        @endif
                    </h2>
                    {{-- The current academic session (Super Admin → Session). A
                         super admin who may open that page can pick another one to
                         look at here when there is more than one — no codes, this
                         login only (ViewedSession) — else open the page. --}}
                    @php
                        $sessionLabel = \App\Models\AcademicSession::currentLabel();
                        $sessionLink  = $saBar && auth()->user()->canAccessSuperAdminRoute('super-admin.sessions');
                        $sessionList  = $sessionLink ? \App\Models\AcademicSession::switchable() : collect();
                        $sessionSeen  = $sessionLink ? \App\Support\ViewedSession::picked() : null;
                        $sessionYear  = $sessionLink ? \App\Support\ViewedSession::year() : null;
                    @endphp
                    @if ($sessionLink && $sessionList->count() > 1)
                        <div class="relative" x-data="{ open: false }" x-on:click.away="open = false"
                            x-on:keydown.escape.window="open = false">
                            <button type="button" x-on:click="open = !open" :aria-expanded="open" aria-haspopup="listbox"
                                title="Session to look at — schools stay on the live one"
                                class="inline-flex items-center gap-1 text-xs font-medium pl-2.5 pr-2 py-1 rounded-full bg-blue-50 text-blue-600
                                       border border-blue-100 whitespace-nowrap hover:bg-blue-100 hover:border-blue-200 transition-colors">
                                {{ $sessionSeen?->name ?? $sessionLabel }}
                                <svg class="w-3.5 h-3.5 transition-transform duration-200" :class="open && 'rotate-180'"
                                    fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                </svg>
                            </button>

                            <div x-show="open" style="display: none"
                                x-transition:enter="transition ease-out duration-150"
                                x-transition:enter-start="opacity-0 -translate-y-1 scale-95"
                                x-transition:enter-end="opacity-100 translate-y-0 scale-100"
                                x-transition:leave="transition ease-in duration-100"
                                x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
                                class="absolute left-0 top-full mt-2 w-64 bg-white rounded-xl border border-gray-200 shadow-lg z-[999] overflow-hidden">
                                <p class="px-3 pt-2.5 pb-1.5 text-[11px] font-semibold text-gray-400 uppercase tracking-wider">Session to look at</p>
                                <div class="max-h-64 overflow-y-auto pb-1" role="listbox">
                                    {{-- Only what this login looks at. A session becomes current on
                                         Session, behind its two codes (an email one and a WhatsApp one). --}}
                                    @foreach ($sessionList as $s)
                                        @if ($s->feeYear() === $sessionYear)
                                            <div role="option" aria-selected="true"
                                                class="w-full flex items-center gap-3 px-3 py-2 text-left bg-blue-50/60">
                                                <span class="flex-1 min-w-0">
                                                    <span class="block text-sm font-semibold text-blue-700">{{ $s->name }}{{ \App\Support\ViewedSession::isLive($s) ? ' · Live' : '' }}</span>
                                                    <span class="block text-xs text-gray-400">{{ $s->durationLabel() }}</span>
                                                </span>
                                                <svg class="w-4 h-4 text-blue-600 flex-shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                            </div>
                                        @else
                                            <button type="button" role="option" wire:click="viewSession({{ $s->id }})" x-on:click="open = false"
                                                title="Look at {{ $s->name }} — schools stay on the live session"
                                                class="w-full flex items-center gap-3 px-3 py-2 text-left transition-colors hover:bg-gray-50">
                                                <span class="flex-1 min-w-0">
                                                    <span class="block text-sm font-medium text-gray-800">{{ $s->name }}{{ \App\Support\ViewedSession::isLive($s) ? ' · Live' : '' }}</span>
                                                    <span class="block text-xs text-gray-400">{{ $s->durationLabel() }}</span>
                                                </span>
                                            </button>
                                        @endif
                                    @endforeach
                                </div>
                                <a href="{{ route('super-admin.sessions') }}"
                                    class="flex items-center justify-between px-3 py-2.5 border-t border-gray-100 text-xs font-medium text-gray-600 hover:text-blue-700 hover:bg-gray-50 transition-colors">
                                    Manage sessions
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                                </a>
                            </div>
                        </div>
                    @elseif ($sessionLink)
                        <a href="{{ route('super-admin.sessions') }}" title="Current session — change it on Session"
                            class="text-xs font-medium px-2.5 py-1 rounded-full bg-blue-50 text-blue-600 border border-blue-100
                                   whitespace-nowrap hover:bg-blue-100 hover:border-blue-200 transition-colors">{{ $sessionLabel }}</a>
                    @else
                        <span title="Current session"
                            class="text-xs font-medium px-2.5 py-1 rounded-full bg-blue-50
                                         text-blue-600 border border-blue-100 whitespace-nowrap">{{ $sessionLabel }}</span>
                    @endif
                </div>
            </div>

            {{-- ── CENTER — Search (hidden on the smallest phones; reach pages via the
                 hamburger menu instead so the navbar stays uncluttered) ── --}}
            <div class="hidden sm:block flex-1 max-w-md mx-auto" x-data="{ open: false }" x-on:click.away="open = false"
                x-on:keydown.escape.window="open = false">

                <div class="relative">
                    {{-- Input --}}
                    {{-- Super admin: a white pill with the login fields' border —
                         grey while empty, blue as soon as something is typed. --}}
                    <div class="relative {{ $saLook ? 'sa-search-wrap' : '' }}">
                        <svg class="absolute {{ $saLook ? 'left-4' : 'left-3' }} top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400 pointer-events-none"
                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z" />
                        </svg>
                        @if ($saLook)
                            <input wire:model.live.debounce.250ms="search" x-on:focus="open = true" type="text"
                                placeholder="Search pages..." autocomplete="off"
                                class="sa-search w-full pl-10 pr-9 py-2 text-sm placeholder-gray-400" />
                        @else
                            <input wire:model.live.debounce.250ms="search" x-on:focus="open = true" type="text"
                                placeholder="Search pages..." autocomplete="off"
                                class="w-full pl-9 pr-8 py-2 text-sm bg-gray-50 border border-gray-200
                                       rounded-xl focus:outline-none focus:ring-2 focus:ring-blue-500/20
                                       focus:border-blue-400 focus:bg-white transition-all placeholder-gray-400" />
                        @endif

                        @if ($search)
                            <button wire:click="$set('search', '')" x-on:click="open = true"
                                class="absolute {{ $saLook ? 'right-3.5' : 'right-2.5' }} top-1/2 -translate-y-1/2 text-gray-400
                                       hover:text-gray-600 transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        @endif
                    </div>

                    {{-- Dropdown --}}
                    <div x-show="open" x-transition:enter="transition ease-out duration-150"
                        x-transition:enter-start="opacity-0 scale-95 -translate-y-1"
                        x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                        x-transition:leave="transition ease-in duration-100"
                        x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                        x-transition:leave-end="opacity-0 scale-95 -translate-y-1"
                        class="absolute top-full mt-2 left-0 right-0 bg-white rounded-xl border border-gray-200
                               shadow-lg z-[999] overflow-hidden"
                        style="display: none;">

                        {{-- ── Search Results ── --}}
                        @if ($search && count($searchResults) > 0)
                            <div class="py-1.5">
                                <p
                                    class="px-3 pt-2 pb-1 text-[11px] font-semibold text-gray-400 uppercase tracking-wider">
                                    Results
                                </p>
                                @foreach ($searchResults as $item)
                                    <button
                                        wire:click="navigateTo('{{ $item['link'] }}', '{{ addslashes($item['title']) }}', '{{ $item['icon'] }}', '{{ $item['bgClass'] }}', '{{ $item['textClass'] }}')"
                                        x-on:click="open = false"
                                        class="w-full flex items-center gap-3 px-3 py-2.5 hover:bg-gray-50
                                               text-left transition-colors group">
                                        <div
                                            class="w-8 h-8 rounded-lg {{ $item['bgClass'] }} flex items-center
                                                    justify-center flex-shrink-0">
                                            <x-icon :name="$item['icon']" class="w-4 h-4 {{ $item['textClass'] }}" />
                                        </div>
                                        <span
                                            class="text-sm text-gray-700 group-hover:text-gray-900 font-medium flex-1">
                                            {{ $item['title'] }}
                                        </span>
                                        <svg class="w-3.5 h-3.5 text-gray-300 group-hover:text-gray-500" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 5l7 7-7 7" />
                                        </svg>
                                    </button>
                                @endforeach
                            </div>

                            {{-- ── No Results ── --}}
                        @elseif ($search && count($searchResults) === 0)
                            <div class="px-4 py-8 text-center">
                                <svg class="w-8 h-8 text-gray-300 mx-auto mb-2" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z" />
                                </svg>
                                <p class="text-sm text-gray-400">
                                    No pages found for
                                    <strong class="text-gray-600">"{{ $search }}"</strong>
                                </p>
                            </div>

                            {{-- ── Recent Searches ── --}}
                        @elseif (!$search && count($recentSearches) > 0)
                            <div class="py-1.5">
                                <div class="flex items-center justify-between px-3 pt-2 pb-1">
                                    <p class="text-[11px] font-semibold text-gray-400 uppercase tracking-wider">
                                        Recent
                                    </p>
                                    <button wire:click="clearRecentSearches"
                                        class="text-[11px] text-gray-400 hover:text-red-500 transition-colors">
                                        Clear all
                                    </button>
                                </div>
                                @foreach ($recentSearches as $recent)
                                    <button
                                        wire:click="navigateTo('{{ $recent['route'] }}', '{{ addslashes($recent['title']) }}', '{{ $recent['icon'] }}', '{{ $recent['bgClass'] }}', '{{ $recent['textClass'] }}')"
                                        x-on:click="open = false"
                                        class="w-full flex items-center gap-3 px-3 py-2.5 hover:bg-gray-50
                                               text-left transition-colors group">
                                        <div
                                            class="w-8 h-8 rounded-lg {{ $recent['bgClass'] }} flex items-center
                                                    justify-center flex-shrink-0">
                                            <x-icon :name="$recent['icon']" class="w-4 h-4 {{ $recent['textClass'] }}" />
                                        </div>
                                        <span class="text-sm text-gray-600 group-hover:text-gray-900 flex-1">
                                            {{ $recent['title'] }}
                                        </span>
                                        <svg class="w-3.5 h-3.5 text-gray-300 group-hover:text-gray-500"
                                            fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M9 5l7 7-7 7" />
                                        </svg>
                                    </button>
                                @endforeach
                            </div>

                            {{-- ── Empty (no search, no recents) ── --}}
                        @else
                            <div class="px-4 py-6 text-center">
                                <svg class="w-7 h-7 text-gray-300 mx-auto mb-2" fill="none" stroke="currentColor"
                                    viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M21 21l-4.35-4.35M17 11A6 6 0 115 11a6 6 0 0112 0z" />
                                </svg>
                                <p class="text-sm text-gray-400">Type to search pages...</p>
                            </div>
                        @endif

                    </div>
                </div>
            </div>

            {{-- ── RIGHT — Actions — the blue outlined round buttons, the
                 super admin's as everyone's (2026-11-03: back to these). ── --}}
            <div class="flex items-center gap-1.5 flex-shrink-0">
                {{-- LMS assistant. The panel itself lives in the global
                     components.gemini-assistant component at the end of the
                     layout; this only flips it open, via a browser event, so
                     opening it costs no server round-trip. --}}
                @if ($assistantEnabled)
                    <button type="button" x-on:click="$dispatch('gemini-toggle')"
                        title="Super Assist"
                        aria-label="Super Assist"
                        class="h-9 w-9 rounded-full bg-white border border-gray-300 hover:bg-gray-50 hover:border-gray-400 flex items-center justify-center transition-colors">
                        <img src="{{ \App\Support\Platform::logoUrl() }}" alt=""
                            width="20" height="20" class="w-5 h-5 object-contain">
                    </button>
                @endif

                <div class="relative inline-flex" wire:poll.60s>
                    <x-button rounded class="h-9 w-9 bg-white" icon="bell-alert" outline
                        wire:click="$toggle('showNotifications')" title="Notifications" />
                    @if (($unreadNotifications ?? 0) > 0)
                        <span class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-red-500 text-white text-[10px] font-bold flex items-center justify-center pointer-events-none">{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>
                    @endif
                </div>

                {{-- The super admin's Profile, just before Logout (2026-11-01): OTP
                     numbers, platform logo and details live there. Admin/sub-admin
                     reach Profile from More, accounts from the sidebar. --}}
                @if ($saBar)
                    <x-button rounded class="h-9 w-9 bg-white" icon="user" outline
                        href="{{ route('super-admin.profile') }}" title="Profile" aria-label="Profile" />
                @endif

                @if (in_array(auth()->user()->role, ['accounts', 'admin', 'sub-admin']))
                    <div class="relative inline-flex"
                        x-data="{ count: {{ (int) ($unreadMessages ?? 0) }} }"
                        x-on:chat-sync.window="count = $event.detail.unread">
                        <x-button rounded class="h-9 w-9 bg-white" icon="chat-bubble-oval-left-ellipsis" outline
                            wire:click="messagesPage" title="Messages" />
                        <span x-show="count > 0" x-cloak x-text="count > 99 ? '99+' : count"
                            class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-red-500 text-white text-[10px] font-bold flex items-center justify-center pointer-events-none"></span>
                    </div>
                @endif

                <x-button rounded class="h-9 w-9 bg-white" icon="arrow-right-on-rectangle" outline
                    wire:click="confirmLogout" title="Logout" />
            </div>

        </div>
    </nav>

    {{-- ── Notification Panel ──
         In the panels' website look (user's ask of 2026-12-07): one header
         (title, unread count, close — the list's own "Notifications" title is
         gone), the list's toolbar under it, and a hairline scrollbar like the
         sidebar menu's instead of the browser's wide one with arrows. No
         cards (user's ask): each notification is a plain row — the icon in a
         circle first, then the heading and a small description in full —
         with a hairline divider between rows; the tick and delete sit at the
         row's end. 460px wide so a long description has room. Only the list
         scrolls; the header and toolbar stay put. Every panel's bell opens
         this same panel. The np-* styles below are also used by
         livewire.components.notification, which only ever renders in here. --}}
    @if ($showNotifications)
        <style>
            .np { --np-ink: #0c2620; --np-text: #44544f; --np-mute: #8b9893; --np-line: #eef1f0; --np-hover: #f3f6f5;
                  --np-teal: #0d9488; --np-teal-50: #e4f6f2; --np-rose: #e11d48;
                  font-family: 'Geist', 'Segoe UI', system-ui, -apple-system, sans-serif; color: var(--np-text); }
            .np-shade { position: absolute; inset: 0; background: rgba(12, 38, 32, .22); -webkit-backdrop-filter: blur(3px); backdrop-filter: blur(3px); animation: np-fade .2s ease both; }
            .np-panel { position: absolute; top: 0; right: 0; z-index: 10; height: 100%; width: 100%; max-width: 460px; background: #fff;
                        display: flex; flex-direction: column; border-left: 1px solid var(--np-line);
                        box-shadow: -24px 0 60px -32px rgba(12, 38, 32, .35); animation: np-in .32s cubic-bezier(.2, .7, .2, 1) both; }
            @keyframes np-fade { from { opacity: 0; } to { opacity: 1; } }
            @keyframes np-in { from { transform: translateX(100%); } to { transform: translateX(0); } }
            @media (prefers-reduced-motion: reduce) { .np-shade, .np-panel { animation: none; } }

            /* Header: as tall as the pages' headers (--sa-head-h), the same line under it. */
            .np-head { display: flex; align-items: center; gap: 8px; height: var(--sa-head-h, 56px); padding: 0 12px 0 18px; flex-shrink: 0;
                       border-bottom: var(--sa-hw, 1px) solid var(--sa-hline, var(--np-line)); }
            .np-title { font-size: 15px; font-weight: 600; letter-spacing: -.01em; color: var(--np-ink); }
            .np-count { min-width: 20px; height: 20px; padding: 0 7px; border-radius: 999px; display: inline-grid; place-items: center;
                        background: var(--np-teal-50); color: var(--np-teal); font-size: 11px; font-weight: 600; line-height: 1; }
            .np-x { margin-left: auto; width: 30px; height: 30px; border-radius: 999px; display: grid; place-items: center; color: var(--np-mute); transition: background .2s, color .2s; }
            .np-x:hover { background: var(--np-hover); color: var(--np-ink); }
            .np-x svg { width: 16px; height: 16px; }

            /* The list (livewire.components.notification) */
            .np-body { flex: 1; min-height: 0; display: flex; flex-direction: column; }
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

            /* Only the list scrolls — a hairline bar like the sidebar menu's (#sidebar-nav). */
            .np-list { flex: 1; min-height: 0; overflow-y: auto; overscroll-behavior: contain; padding: 0 16px 16px 18px; }
            .np-list::-webkit-scrollbar { width: 3px; }
            .np-list::-webkit-scrollbar-track { background: transparent; }
            .np-list::-webkit-scrollbar-thumb { background: #d1d5db; border-radius: 3px; }
            .np-list::-webkit-scrollbar-button { display: none; }
            @supports not selector(::-webkit-scrollbar) { .np-list { scrollbar-width: thin; scrollbar-color: #d1d5db transparent; } }

            .np-group { padding: 16px 0 2px; font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--np-mute); }
            .np-group:first-child { padding-top: 6px; }

            /* A row (no card, no background): icon circle · heading / description / time · tick and delete.
               A hairline divider between rows. */
            .np-row { display: flex; align-items: flex-start; gap: 12px; padding: 14px 0; border-bottom: 1px solid var(--np-line); }
            .np-row:last-child { border-bottom: 0; }
            .np .np-check { -webkit-appearance: none; appearance: none; flex-shrink: 0; width: 15px; height: 15px; margin: 0; padding: 0;
                            border: 1.5px solid #c9d3cf; border-radius: 5px; background: #fff center / 11px no-repeat; cursor: pointer;
                            box-shadow: none; outline: none; transition: background-color .15s, border-color .15s; }
            .np .np-check:hover { border-color: var(--np-teal); }
            .np .np-check:focus-visible { box-shadow: 0 0 0 3px rgba(13, 148, 136, .2); }
            .np .np-check:checked { background-color: var(--np-teal); border-color: var(--np-teal);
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
        <div class="np fixed inset-0 z-[100]" x-data
            x-on:keydown.escape.window="if (!$event.defaultPrevented) $wire.set('showNotifications', false)">
            <div class="np-shade" wire:click="$set('showNotifications', false)"></div>

            <aside class="np-panel" aria-label="Notifications">
                <div class="np-head">
                    <h3 class="np-title">Notifications</h3>
                    @if (($unreadNotifications ?? 0) > 0)
                        <span class="np-count" title="Unread">{{ $unreadNotifications > 99 ? '99+' : $unreadNotifications }}</span>
                    @endif
                    <button type="button" class="np-x" wire:click="$set('showNotifications', false)" title="Close" aria-label="Close">
                        <svg fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>
                <livewire:components.notification />
            </aside>
        </div>
    @endif

    {{-- ── Super Admin / School Admin Logout Modal ──
         In the superlms.in website's card look (its "pcards", user's ask of
         2026-11-18): a white card whose top is a pastel stage holding a white
         panel with only the question and one line under it (no icons or other
         text, user's ask), then the website's pill buttons. A click outside or
         Esc cancels. The school admin's is the same card since 2026-11-19
         (its sidebar is in the Super Admin's style). --}}
    @if ($showSuperAdminLogoutModal || $showAdminLogoutModal)
        @php
            $loSchool = $showAdminLogoutModal && !$showSuperAdminLogoutModal;
            $loRole   = $loSchool
                ? (auth()->user()->role === 'sub-admin' ? 'Sub Admin' : 'School Admin')
                : (auth()->user()->role === 'sub-super-admin' ? 'Sub Super Admin' : 'Super Admin');
            $loFlag   = $loSchool ? 'showAdminLogoutModal' : 'showSuperAdminLogoutModal';
            $loAction = $loSchool ? 'adminLogout' : 'superAdminLogout';
        @endphp
        <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600&family=Plus+Jakarta+Sans:wght@700;800&display=swap">
        <style>
            .lo-shade { background: rgba(12, 38, 32, .32); -webkit-backdrop-filter: blur(6px); backdrop-filter: blur(6px); animation: lo-fade .2s ease both; }
            .lo-card { width: 100%; max-width: 380px; border-radius: 26px; background: #fff; overflow: hidden; font-family: 'Geist', 'Segoe UI', system-ui, sans-serif;
                box-shadow: 0 2px 4px rgba(12,38,32,.05), 0 44px 90px -30px rgba(12,38,32,.45); animation: lo-pop .35s cubic-bezier(.2,.7,.2,1) both; }
            .lo-stage { margin: 10px 10px 0; padding: 26px 22px 0; border-radius: 20px; overflow: hidden; background: linear-gradient(160deg, #fde6cf 0%, #f7c9a0 100%); }
            .lo-panel { margin-bottom: -16px; padding: 26px 22px 40px; border-radius: 16px 16px 0 0; background: #fff; text-align: center; box-shadow: 0 12px 30px -16px rgba(12,38,32,.35); }
            .lo-panel h3 { font-family: 'Plus Jakarta Sans', 'Geist', system-ui, sans-serif; font-size: 20px; font-weight: 800; letter-spacing: -.03em; line-height: 1.25; color: #0c2620; text-wrap: balance; }
            .lo-panel p { margin-top: 8px; font-size: 14px; line-height: 1.6; color: #6b7c76; text-wrap: balance; }
            .lo-btns { display: flex; gap: 10px; padding: 20px 22px 22px; }
            .lo-btn { flex: 1; height: 46px; border-radius: 999px; border: 1px solid transparent; font-size: 15px; font-weight: 500; letter-spacing: -.01em; transition: background .2s, border-color .2s, box-shadow .25s, transform .25s cubic-bezier(.2,.7,.2,1); }
            .lo-btn.ghost { background: #fff; color: #0c2620; border-color: #e5eae8; }
            .lo-btn.ghost:hover { border-color: #d6dedb; box-shadow: 0 1px 2px rgba(12,38,32,.06), 0 1px 3px rgba(12,38,32,.05); }
            .lo-btn.danger { background: #f0506e; color: #fff; }
            .lo-btn.danger:hover { background: #e11d48; box-shadow: 0 12px 26px -10px rgba(240,80,110,.7); transform: translateY(-1px); }
            .lo-btn:disabled { opacity: .7; cursor: wait; }
            @keyframes lo-fade { from { opacity: 0; } to { opacity: 1; } }
            @keyframes lo-pop { from { opacity: 0; transform: translateY(14px) scale(.96); } to { opacity: 1; transform: none; } }
            @media (prefers-reduced-motion: reduce) { .lo-shade, .lo-card { animation: none; } }
        </style>
        <div class="lms-cover lo-shade fixed inset-0 flex items-center justify-center z-[9999] px-4"
            wire:click.self="$set('{{ $loFlag }}', false)"
            x-data x-on:keydown.escape.window="$wire.set('{{ $loFlag }}', false)">
            <div class="lo-card" role="dialog" aria-modal="true" aria-labelledby="lo-title">
                <div class="lo-stage">
                    <div class="lo-panel">
                        <h3 id="lo-title">Logout from the {{ $loRole }} panel?</h3>
                        <p>You’ll be signed out on this device. Sign in again any time with your email, password and OTP.</p>
                    </div>
                </div>
                <div class="lo-btns">
                    <button type="button" wire:click="$set('{{ $loFlag }}', false)" class="lo-btn ghost">Cancel</button>
                    <button type="button" wire:click="{{ $loAction }}" wire:loading.attr="disabled" class="lo-btn danger">
                        <span wire:loading.remove wire:target="{{ $loAction }}">Yes, Logout</span>
                        <span wire:loading wire:target="{{ $loAction }}">Logging out…</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- ── Accounts Logout Modal ── --}}
    @if ($showAccountsLogoutModal)
        <div class="lms-cover fixed inset-0 flex items-center justify-center bg-black/30 backdrop-blur-sm z-[9999] px-4">
            <div class="bg-white rounded-2xl shadow-xl p-6 max-w-sm w-full">
                <div class="flex items-center gap-3 mb-4">
                    <div class="w-9 h-9 bg-red-50 rounded-lg flex items-center justify-center flex-shrink-0">
                        <svg class="w-5 h-5 text-red-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4M16 17l5-5-5-5M21 12H9" />
                        </svg>
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold text-gray-900">Accounts Logout</h3>
                        <p class="text-xs text-gray-400">Accounts Panel</p>
                    </div>
                </div>
                <p class="text-sm text-gray-500 mb-5">Are you sure you want to logout from the Accounts Panel?</p>
                <div class="flex items-center gap-2">
                    <button wire:click="accountsLogout"
                        class="flex-1 py-2 bg-red-500 hover:bg-red-600 text-white text-sm
                               font-medium rounded-lg transition-colors">
                        Yes, Logout
                    </button>
                    <button wire:click="$set('showAccountsLogoutModal', false)"
                        class="flex-1 py-2 bg-gray-100 hover:bg-gray-200 text-gray-600 text-sm
                               font-medium rounded-lg transition-colors">
                        Cancel
                    </button>
                </div>
            </div>
        </div>
    @endif

</div>
