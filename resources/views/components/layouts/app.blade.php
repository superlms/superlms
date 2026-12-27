<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    {{-- Restore the collapsed/expanded sidebar preference before first paint (no FOUC).
         Default is EXPANDED (the width every functionality screen is laid out for);
         collapse to the icon rail only when the user explicitly chose it.
         The Super Admin's sidebar has no menu button: it is always open, and
         it leaves the saved preference (the accounts panel's) alone. The
         school admin's sidebar is in the Super Admin's style since 2026-11-19:
         always open as well. --}}
    @if (Auth::check() && in_array(Auth::user()->role, ['super-admin', 'sub-super-admin', 'admin', 'sub-admin'], true))
    <script>document.documentElement.classList.add('sidebar-expanded');</script>
    {{-- The Super Admin's and the school admin's panels are in the website's
         fonts (user's ask of 2026-11-19): Geist for the text and Plus Jakarta
         Sans for the headings, as superlms.in. Only the face changes — every
         size stays as it was. (The panel's own 'Instrument Sans' was never
         loaded, so the pages fell back to the system's font.) --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Geist:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <style>
        body.lms-ui {
            --font-sans: 'Geist', 'Segoe UI', system-ui, -apple-system, sans-serif;
            --lms-display: 'Plus Jakarta Sans', 'Geist', system-ui, -apple-system, 'Segoe UI', sans-serif;
            font-family: var(--font-sans);
        }
        body.lms-ui :is(h1, h2, h3) { font-family: var(--lms-display); }
    </style>
    {{-- The panels' looks, here in the <head> so every page is drawn in them
         from its first frame (at the end of the page the old buttons and
         fields showed for a moment while a page loaded — 2026-11-19). --}}
    @include('partials.panel-ui-styles')
    {{-- The website's look for the Super Admin's and (since 2026-11-20) the
         school admin's pages: 50px header rows, teal pill buttons, the
         login's fields. --}}
    @include('partials.super-admin-theme')
    {{-- Every list of both panels in Home / Analytics' look (2026-11-22) —
         CSS only; drop this line to bring the old list look back. --}}
    @include('partials.list-theme')
    {{-- Every empty list of both panels in the Users page's empty look, a
         funnel where the filter must be used first (2026-11-26) — drop this
         line to undo. --}}
    @include('partials.empty-states')
    {{-- Laptops, PCs and tablets (2026-11-25): tables, chip rows and the
         like fit every screen from 768 px up — drop this line to undo. --}}
    @include('partials.screen-fit')
    {{-- Every delete pop-up of both panels in the logout pop-up's look
         (2026-11-22) — drop this line to bring the old pop-ups back. --}}
    @include('partials.delete-confirm')
    {{-- Every other pop-up of both panels in the same simple card (2026-12-27). --}}
    @include('partials.popup-look')
    @else
    <script>try{ if(localStorage.getItem('lmsSidebar')!=='closed'){ document.documentElement.classList.add('sidebar-expanded'); } }catch(e){}</script>
    @endif
    {{-- A page the browser brings back with the Back button (from its cache, or
         a plain back/forward hit) still carries the Livewire snapshot it was
         serialised with. The server has moved on, so the restored page looks
         fine but every filter/typing update silently does nothing until the
         user reloads by hand. Reload once when we arrive that way — screens
         keep their filters in the URL, so the list comes back as it was. --}}
    <script>
        window.addEventListener('pageshow', function (e) {
            var nav = (window.performance && performance.getEntriesByType)
                ? performance.getEntriesByType('navigation')[0] : null;
            if (e.persisted || (nav && nav.type === 'back_forward')) {
                window.location.reload();
            }
        });
    </script>
    <link rel="icon" type="image/png" href="{{ url('website-image/Group 11525.png') }}" />
    @include('partials.pwa-head')
    {{-- The next page is asked for as the mouse button goes down on a link of
         the sidebar, Quick Links or More, not when it comes up again — about a
         tenth of a second sooner. "conservative": never on a mere hover, so
         the page is as fresh as a click's. Browsers without it ignore it. --}}
    <script type="speculationrules">
        {"prefetch": [{"where": {"selector_matches": ".lms-aside a[href], a.sk-tile[href]"}, "eagerness": "conservative"}]}
    </script>
    @wireUiScripts
    @livewireStyles
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- Our own copy, and it no longer holds the page back: it is ready before
         Alpine and Livewire start, which is when the charts are drawn. --}}
    <script defer src="{{ asset('js/chart-4.6.4.min.js') }}"></script>
    {{-- A window of the installed School Admin app reads "SuperLMS Admin - <this
         title>" in its title bar: the school's name goes there. --}}
    @php
        $lmsAppTitle = \App\Support\AppWindow::isApp()
            && (\App\Support\PanelApp::panelOf(Auth::user())[0] ?? null) === 'admin'
                ? (Auth::user()->organization?->name ?: null)
                : null;
    @endphp
    <title>{{ $title ?? $lmsAppTitle ?? 'SuperLMS' }}</title>


    <style>
        /* The top bar's real height: the 4rem row plus the 1px bottom border it
           draws. Overlays that must sit UNDER the top bar anchor to this, not to
           `top-16` — 64px lands on the border itself, and an overlay with a
           background or a backdrop-blur then smears that line across the page. */
        :root { --lms-nav-h: 65px; }

        /* Prevent any horizontal scroll at root level */
        html,
        body {
            overflow: hidden;
            height: 100%;
            width: 100%;
        }

        /* Lock body scroll when the mobile drawer is open */
        body.drawer-open {
            overflow: hidden;
        }

        /* ─── Page header: title/tabs slide away, filter bar stays pinned ───
           Every admin/accounts page uses the same `sticky top-0` header: some
           title/stats/tab rows, then a gray (`bg-gray-50`) filter bar. We pull
           the header's sticky top UP by the height of the rows above the filter
           bar (measured into `--lms-hdr-top`), so scrolling down slides those
           rows out of the scrollport and parks the filter bar at the top, and
           scrolling back to the very top brings them in again with the content.
           It is plain CSS stickiness — nothing is toggled per scroll event, so a
           fast flick or a Livewire re-render can never strand the header
           half-drawn or leave it hidden at the top of the list.
           The `:has()` rule keeps working even in the frame right after a
           Livewire DOM morph wipes the JS-added class. */
        #main-scroll div.lms-pagehead,
        #main-scroll div.sticky.top-0:has(> div.bg-gray-50) {
            top: var(--lms-hdr-top, 0px);
        }

        /* ─── Popups over the whole window ───
           A delete confirmation (and a photo shown large) carries `lms-cover`:
           it sits in the middle of the window, and the top bar and the sidebar
           are dimmed and blurred with the page behind it. Such a popup lives in
           #main-scroll, whose layer sits under the top bar (z-40) and the
           sidebar (z-50) — so while one is open that layer is lifted over both.
           The logout popups live in the top bar, whose layer sits under the
           sidebar; it is lifted the same way. */
        #main-scroll:has(.lms-cover) { z-index: 60; }
        #main-scroll .lms-cover { inset: 0 !important; }

        /* ─── The page's scrollbar on the right: slim, as the sidebar's, but 8px ───
           wide so it can be caught with the mouse and dragged; a little darker
           under the pointer. The same bar for a slide-in panel's scrolling body. */
        #main-scroll::-webkit-scrollbar,
        #main-scroll div[class*="absolute top-0 right-0 bottom-0 w-full max-w-"] .overflow-y-auto::-webkit-scrollbar { width: 8px; }
        #main-scroll::-webkit-scrollbar-track,
        #main-scroll div[class*="absolute top-0 right-0 bottom-0 w-full max-w-"] .overflow-y-auto::-webkit-scrollbar-track { background: transparent; }
        #main-scroll::-webkit-scrollbar-thumb,
        #main-scroll div[class*="absolute top-0 right-0 bottom-0 w-full max-w-"] .overflow-y-auto::-webkit-scrollbar-thumb { background: #d1d5db; border-radius: 4px; }
        #main-scroll::-webkit-scrollbar-thumb:hover,
        #main-scroll div[class*="absolute top-0 right-0 bottom-0 w-full max-w-"] .overflow-y-auto::-webkit-scrollbar-thumb:hover { background: #9ca3af; }
        #main-scroll::-webkit-scrollbar-button,
        #main-scroll div[class*="absolute top-0 right-0 bottom-0 w-full max-w-"] .overflow-y-auto::-webkit-scrollbar-button { display: none; }
        @supports not selector(::-webkit-scrollbar) {
            #main-scroll,
            #main-scroll div[class*="absolute top-0 right-0 bottom-0 w-full max-w-"] .overflow-y-auto { scrollbar-width: thin; scrollbar-color: #d1d5db transparent; }
        }
        /* A finger needs no bar to catch: on a phone or a tablet it only stood in
           an 8px empty strip of its own down the right edge of every page (and of
           every slide-in). A table that scrolls sideways keeps its bar below. */
        @media (pointer: coarse) {
            #main-scroll::-webkit-scrollbar,
            #main-scroll :is(.overflow-y-auto, .overflow-auto)::-webkit-scrollbar { width: 0 !important; }
        }
        /* While a slide-in is open the page behind it stands still. The page's
           scrollbar was drawn over the panel's own at the window's right edge,
           so dragging the panel's bar (or the wheel on that strip) scrolled the
           page instead. With the page held, the bar there is the panel's. A
           slide-in hidden by Alpine (x-show → display: none) does not count. */
        #main-scroll:has(.fixed:not(.lms-cover):not([x-cloak]):not([style*="display: none"]) div[class*="absolute top-0 right-0 bottom-0 w-full max-w-"]) {
            overflow-y: hidden;
        }

        /* ─── Slide-in panels (Add / Edit): the Mark Attendance panel's look ───
           Every slide-in that holds fields to fill — `absolute top-0 right-0
           bottom-0 w-full max-w-…` inside its `fixed` overlay, with a text box,
           a dropdown or a textarea in it — keeps its own fields, layout and
           code; only its look follows the Mark Attendance panel. A View panel
           (nothing to fill; a hidden photo picker does not count) keeps the
           look it always had. The same panel switching between view and edit
           (Calendar) follows what it shows at the moment:
           - each panel keeps its own width;
           - big form boxes (py-2 / py-2.5 / py-3, px-3.5 / px-4) are its compact boxes, with
             a grey focus ring (a box showing an error keeps its red border);
           - a field's label is small and grey;
           (no lines between fields — the user had them taken off). */
        
        #main-scroll div[class*="absolute top-0 right-0 bottom-0 w-full max-w-"]:has(:is(input:not([type="hidden"]):not([type="file"]), select, textarea)) :is(input, select, textarea):is([class~="py-2"], [class~="py-2.5"], [class~="py-3"]) {
            padding-top: .375rem;
            padding-bottom: .375rem;
        }
        /* A dropdown made of a button that looks like a box (the Certificate /
           TC student picker) is made as compact as the boxes beside it. */
        #main-scroll div[class*="absolute top-0 right-0 bottom-0 w-full max-w-"]:has(:is(input:not([type="hidden"]):not([type="file"]), select, textarea)) button[class~="w-full"][class~="border"]:is([class~="py-2"], [class~="py-2.5"]) {
            padding-top: .375rem;
            padding-bottom: .375rem;
        }
        #main-scroll div[class*="absolute top-0 right-0 bottom-0 w-full max-w-"]:has(:is(input:not([type="hidden"]):not([type="file"]), select, textarea)) :is(input, textarea):is([class~="px-3.5"], [class~="px-4"]) {
            padding-left: .75rem;
            padding-right: .75rem;
        }
        #main-scroll div[class*="absolute top-0 right-0 bottom-0 w-full max-w-"]:has(:is(input:not([type="hidden"]):not([type="file"]), select, textarea)) select:is([class~="px-3.5"], [class~="px-4"]) {
            padding-left: .75rem;
        }
        #main-scroll div[class*="absolute top-0 right-0 bottom-0 w-full max-w-"]:has(:is(input:not([type="hidden"]):not([type="file"]), select, textarea)) :is(input, select, textarea):focus:not([class*="border-red"]) {
            border-color: rgb(156 163 175);
            --tw-ring-color: rgb(156 163 175);
        }
        #main-scroll div[class*="absolute top-0 right-0 bottom-0 w-full max-w-"]:has(:is(input:not([type="hidden"]):not([type="file"]), select, textarea)) label.block[class*="mb-"] {
            font-size: .75rem;
            line-height: 1rem;
            font-weight: 500;
            color: rgb(75 85 99);
            margin-bottom: .25rem;
        }
        
        .lms-navbar:has(.lms-cover) { z-index: 60; }

        /* Sidebar logo, expanded state. The collapsed rail overrides it below. */
        .lms-logo-img { width: 4.5rem !important; height: 4.5rem !important; }

        /* ─── Collapsible desktop sidebar ───
           Default (no `.sidebar-expanded` on <html>) = icon-only rail; clicking
           the three-dot toggle expands it to the full labelled sidebar and the
           content area shrinks to match. Widths are driven by a CSS variable so
           we never depend on Tailwind classes that aren't in the compiled build. */
        @media (min-width: 768px) {
            :root { --lms-sb: 4.75rem; }
            html.sidebar-expanded { --lms-sb: 253px; }

            .lms-aside, .lms-rail { width: var(--lms-sb) !important; transition: width .2s ease; }
            .lms-navbar { left: var(--lms-sb) !important; padding-left: 0 !important; transition: left .2s ease; }
            .lms-main   { left: var(--lms-sb) !important; transition: left .2s ease; }

            /* A slide-in panel's overlay is `fixed inset-x-0`, so its blurred
               backdrop ran on under the sidebar. The page behind it stops at
               the sidebar's edge, and the blur, reaching past that edge into
               nothing, drew a dark line down the side of the sidebar while a
               panel was open. The overlay starts where the page does. (Popups
               that cover the whole window carry `lms-cover` and are left alone.) */
            #main-scroll .fixed.inset-x-0.top-16.overflow-hidden:not(.lms-cover) { left: var(--lms-sb) !important; }

            /* Collapsed state: hide labels/section titles/logo text, center icons. */
            html:not(.sidebar-expanded) .lms-label,
            html:not(.sidebar-expanded) .lms-section-title,
            html:not(.sidebar-expanded) .lms-logo-name,
            html:not(.sidebar-expanded) .lms-logo-sub { display: none !important; }

            html:not(.sidebar-expanded) .lms-nav-link { justify-content: center; padding-left: .5rem; padding-right: .5rem; }
            html:not(.sidebar-expanded) .lms-ico { margin-right: 0 !important; }
            html:not(.sidebar-expanded) .lms-topbar { justify-content: center !important; }
            html:not(.sidebar-expanded) .lms-logo-wrap { padding-left: .25rem !important; padding-right: .25rem !important; }
            html:not(.sidebar-expanded) .lms-logo-img { width: 2.5rem !important; height: 2.5rem !important; }
            html:not(.sidebar-expanded) .lms-nav { padding-left: .5rem !important; padding-right: .5rem !important; }

            /* ─── Top bar on Quick Links only (admin and super admin) ───
               Every other page of those panels shows its own header alone: the
               bar is gone, and the page — and every slide-in or popup anchored
               under the bar (`top-16`) — starts at the top of the window. The
               bar's popups (notifications, logout) stay where they are. On a
               phone the bar stays: its menu button opens the sidebar. */
            body.lms-no-topbar { --lms-nav-h: 0px; }
            body.lms-no-topbar .lms-navbar-row { display: none !important; }
            body.lms-no-topbar #main-scroll { top: 0 !important; }
            body.lms-no-topbar #main-scroll .fixed.top-16 { top: 0 !important; }
            body.lms-no-topbar #main-scroll [class~="h-[calc(100vh-4rem)]"] { height: 100vh !important; }
        }
    </style>
</head>

{{-- offcanvas drives the mobile sidebar drawer (the navbar hamburger flips it).
     Kept at body level so every page inherits the same state.
     lms-no-topbar: no top bar on md+ (see the style above) on every super
     admin page — its Quick Links carries the bar's buttons on its own header
     (2026-11-18) — and, in the same style since 2026-11-19, on every school
     admin page, its Quick Links included. --}}
@php
    $lmsNoTopbar = Auth::check()
        && in_array(Auth::user()->role, ['super-admin', 'sub-super-admin', 'admin', 'sub-admin'], true);
    // The sidebar is always open (no menu button) for these panels: nothing to remember.
    $lmsSideFixed = Auth::check() && in_array(Auth::user()->role, ['super-admin', 'sub-super-admin', 'admin', 'sub-admin'], true);
    // The panels' own touches (partials.panel-ui): login-style fields and button
    // spinners on the Super Admin's and the school admin's panels; dropping a
    // file on a picker on the Super Admin's.
    $lmsSuperAdmin = Auth::check() && in_array(Auth::user()->role, ['super-admin', 'sub-super-admin'], true);
    $lmsPanelUi    = $lmsSuperAdmin || (Auth::check() && in_array(Auth::user()->role, ['admin', 'sub-admin'], true));
@endphp
<body class="bg-gray-50 h-screen w-screen overflow-hidden {{ $lmsNoTopbar ? 'lms-no-topbar' : '' }} {{ $lmsPanelUi ? 'lms-ui' : '' }} {{ $lmsSuperAdmin ? 'lms-sa' : '' }}"
      x-data="{ offcanvas: false, sidebarOpen: document.documentElement.classList.contains('sidebar-expanded') }"
      x-effect="document.body.classList.toggle('drawer-open', offcanvas);
                document.documentElement.classList.toggle('sidebar-expanded', sidebarOpen);
                @if (!$lmsSideFixed) try { localStorage.setItem('lmsSidebar', sidebarOpen ? 'open' : 'closed'); } catch (e) {} @endif"
      x-on:keydown.escape.window="offcanvas = false">

    <x-notifications position="top-end" />
    <x-dialog z-index="z-50" blur="md" align="center" />

    @if (Auth::user())
        {{-- ─── SIDEBAR — invisible/non-blocking on mobile, fixed rail on md+
             (each sidebar partial includes BOTH a `md:hidden` off-canvas
              drawer and a `hidden md:flex` static rail). ─── --}}
        <aside class="lms-aside z-50 w-0 md:fixed md:inset-y-0 md:left-0
                      md:shadow-md md:overflow-y-auto md:overflow-x-hidden">
            @if (in_array(Auth::user()->role, ['super-admin', 'sub-super-admin']))
                @include('admin-components.super-admin-sidebar')
            @elseif (in_array(Auth::user()->role, ['admin', 'sub-admin']))
                @include('admin-components.admin-sidebar')
            @elseif (Auth::user()->role === 'accounts')
                @include('admin-components.accounts-sidebar')
            @endif
        </aside>
    @endif

    {{-- ─── NAVBAR (fixed, sits above everything; offset by sidebar on md+) ─── --}}
    <header class="lms-navbar fixed top-0 left-0 right-0 z-40">
        @livewire('components.nav-bar')
    </header>

    {{-- ─── MAIN CONTENT WRAPPER ─── --}}
    {{-- Offset left by sidebar width, offset top by navbar height --}}
    {{-- Only THIS div scrolls --}}
    <div id="main-scroll" class="lms-main fixed inset-0 top-16 overflow-y-auto overflow-x-hidden">

        {{-- Background decorative blobs (contained inside this wrapper) --}}
        <div class="relative min-h-full w-full">
            <div
                class="pointer-events-none absolute w-[400px] h-[400px] bg-pink-200 rounded-full opacity-30 blur-3xl top-[-50px] left-[-100px]">
            </div>
            <div
                class="pointer-events-none absolute w-[500px] h-[500px] bg-purple-200 rounded-full opacity-30 blur-3xl top-0 right-[50px]">
            </div>
            <div
                class="pointer-events-none absolute w-[300px] h-[300px] bg-orange-200 rounded-full opacity-30 blur-3xl top-[100px] right-[150px]">
            </div>

            {{-- Slot content --}}
            <div class="relative z-10 lms-slot">
                {{ $slot }}
            </div>
            {{-- A list's skeleton, shown in place of the page from the moment its
                 link is clicked until the page arrives (partials.panel-ui). --}}
            <div class="relative z-10 lms-skeleton" hidden></div>
        </div>

    </div>

    {{-- ─── Live chat notifications (toast preview + badge sync) ─── --}}
    @if (Auth::user() && in_array(Auth::user()->role, ['admin', 'sub-admin', 'accounts', 'super-admin', 'sub-super-admin']))
        @livewire('chat.notifier')
        {{-- … and its calls: voice, video, the screen (2026-12-21) --}}
        @include('partials.chat-call')
    @endif

    {{-- ─── Super LMS assistant panel ───
         The launcher lives in the top bar (next to the bell); this is only the
         panel it opens. Renders nothing unless the role is allowed AND an API
         key is set, so a deployment without one has no button. --}}
    @if (Auth::user() && in_array(Auth::user()->role, (array) config('gemini.roles', [])))
        @livewire('components.gemini-assistant')
        {{-- … and, where Ask AI reads the open page, what reads it (2026-12-24) --}}
        @if (\App\Services\Gemini\LmsScope::for(Auth::user())?->readsPage())
            @include('partials.ask-ai-page')
        @endif
    @endif

    @livewireScripts
    @livewireCalendarScripts
    @include('partials.auto-refresh')

    {{-- ─── Photo cropper (x-admin.photo-cropper): pick, fit in the circle, upload ─── --}}
    @include('partials.photo-cropper-js')

    {{-- ─── Photo editor (x-admin.photo-editor): crop from any side, see the list's circle, upload ─── --}}
    @include('partials.photo-editor-js')

    {{-- ─── Profile (x-admin.photo-circle): the circle the lists show of a photo ─── --}}
    @include('partials.photo-circle-js')

    {{-- ─── Keyboard: Enter to the next field / row, ← → along a row ─── --}}
    @include('partials.keyboard-nav')

    {{-- ─── Filter bars: a class with one section picks it by itself ─── --}}
    @include('partials.sole-section')

    {{-- ─── One loader for every download: exports, PDFs, documents ─── --}}
    @include('partials.download-loader')

    {{-- ─── Super Admin and school admin: login-style fields, button spinners; Super Admin: drop a file on any picker ─── --}}
    @if ($lmsPanelUi)
        @include('partials.panel-ui')
    @endif
    {{-- (Both panels: the website's look on every page — partials.super-admin-theme, in the <head>.) --}}
    {{-- ─── Super Admin: the lists' skeletons, shown while their page loads ─── --}}
    @if ($lmsSuperAdmin)
        @include('livewire.super-admin.partials.list-skeletons')
    @endif

    {{-- ─── Tell the installed app the panel is open (it then opens without a code) ─── --}}
    @include('partials.panel-app-open')

    {{-- ─── Follow the super-admin's "Login as school" into this tab ─── --}}
    @if (Auth::user() && in_array(Auth::user()->role, ['admin', 'sub-admin']))
        @include('partials.school-login-sync')
    @endif

    {{-- ─── A notification coming in while the admin / super-admin works: a toast and a chime ─── --}}
    @if (Auth::user() && in_array(Auth::user()->role, ['admin', 'sub-admin'], true) && Auth::user()->organization_id && Route::has('admin.notification.live'))
        @include('partials.live-notify', ['liveUrl' => route('admin.notification.live', ['organization' => Auth::user()->organization_id])])
    @elseif (Auth::user() && in_array(Auth::user()->role, ['super-admin', 'sub-super-admin'], true) && Route::has('super-admin.notification.live'))
        @include('partials.live-notify', ['liveUrl' => route('super-admin.notification.live')])
    @endif

    {{-- ─── Global toast for Livewire `notify` events ───
         Many components dispatch `$this->dispatch('notify', ['type'=>.., 'message'=>..])`.
         Render them as a lightweight top-end toast so success/error feedback is
         actually visible (WireUI's <x-notifications> only listens to its own API).
         Since 2026-12-21 a white card under the page's header row, never over
         its buttons: an icon in the message's colour, the words, a × and a thin
         line that runs out with it (it waits while the pointer is on it).
         type: success (default) | error | warning | info. --}}
    <style>
        #lms-toasts { position: fixed; top: 62px; right: 20px; z-index: 9999; display: flex; flex-direction: column; align-items: flex-end; gap: 10px; width: 340px; max-width: calc(100vw - 32px); pointer-events: none; }
        .lms-toast { --c: #0d9488; --bg: #e7f5f2; position: relative; display: flex; align-items: center; gap: 12px; max-width: 100%; padding: 12px 10px 13px 13px; overflow: hidden; pointer-events: auto;
            border: 1px solid #e5eae8; border-radius: 16px; background: #fff; color: #0c2620; font: 500 13.5px/1.45 'Geist', 'Segoe UI', system-ui, sans-serif;
            box-shadow: 0 1px 2px rgba(12,38,32,.05), 0 18px 40px -18px rgba(12,38,32,.32); opacity: 0; transform: translateX(16px); transition: opacity .22s ease, transform .28s cubic-bezier(.2,.7,.2,1); }
        .lms-toast.is-in { opacity: 1; transform: none; }
        .lms-toast.is-error { --c: #e11d48; --bg: #fff1f3; }
        .lms-toast.is-warning { --c: #d97706; --bg: #fff7e8; }
        .lms-toast.is-info { --c: #2563eb; --bg: #eef4ff; }
        .lms-toast > i { flex: none; display: flex; align-items: center; justify-content: center; width: 32px; height: 32px; border-radius: 50%; background: var(--bg); color: var(--c); }
        .lms-toast > i svg { width: 17px; height: 17px; }
        .lms-toast > span { min-width: 0; overflow-wrap: anywhere; }
        .lms-toast > button { flex: none; display: flex; align-items: center; justify-content: center; width: 28px; height: 28px; margin-left: 4px; padding: 0; border: 0; border-radius: 50%; background: none; color: #9aa8a3; cursor: pointer; transition: background .2s, color .2s; }
        .lms-toast > button:hover { background: #f1f5f4; color: #0c2620; }
        .lms-toast > button svg { width: 14px; height: 14px; }
        .lms-toast::after { content: ''; position: absolute; left: 0; bottom: 0; width: 100%; height: 2px; background: var(--c); opacity: .55; transform-origin: left; animation: lms-toast-run 4.5s linear forwards; }
        .lms-toast:hover::after { animation-play-state: paused; }
        @keyframes lms-toast-run { to { transform: scaleX(0); } }
        @media (max-width: 767px) { #lms-toasts { top: 76px; right: 16px; } }
        @media (prefers-reduced-motion: reduce) { .lms-toast { transition: none; transform: none; } }
    </style>
    <div id="lms-toasts"></div>
    <script>
        (function () {
            if (window.__lmsNotify) return;
            window.__lmsNotify = 1;

            // Shared notification sound — used by the chat notifier and by
            // foreground web-push (FCM) so incoming notifications sound the same
            // everywhere. Browsers block audio until the first user gesture; we
            // ignore the rejected promise silently in that case.
            var __notifUrl = '{{ asset('sounds/notification.mp3') }}';
            var __notifAudio = null;
            window.lmsPlayNotifSound = function () {
                try {
                    var a = __notifAudio || new Audio(__notifUrl);
                    a.currentTime = 0;
                    a.volume = 0.6;
                    var p = a.play();
                    if (p && p.catch) p.catch(function () {});
                } catch (e) {}
            };

            // Autoplay policies only let a page make noise after the user has
            // interacted with it, so prime one Audio element on the very first
            // gesture — from then on incoming messages can chime on their own.
            (function () {
                function unlock() {
                    document.removeEventListener('pointerdown', unlock);
                    document.removeEventListener('keydown', unlock);
                    try {
                        var a = new Audio(__notifUrl);
                        a.volume = 0;
                        var p = a.play();
                        if (p && p.then) {
                            p.then(function () {
                                a.pause();
                                a.currentTime = 0;
                                __notifAudio = a;
                            }).catch(function () {});
                        }
                    } catch (e) {}
                }
                document.addEventListener('pointerdown', unlock, { once: true });
                document.addEventListener('keydown', unlock, { once: true });
            })();
            function toast(p) {
                p = Array.isArray(p) ? p[0] : p;
                if (!p || !p.message) return;
                var wrap = document.getElementById('lms-toasts');
                if (!wrap) return;
                var type = ICONS[p.type] ? p.type : (!p.type ? 'success' : 'error');
                // The same words again (Refresh pressed twice): one card, started over.
                Array.prototype.forEach.call(wrap.children, function (old) {
                    if (old.dataset.words === type + p.message) old.remove();
                });
                var el = document.createElement('div');
                el.setAttribute('role', type === 'error' ? 'alert' : 'status');
                el.className = 'lms-toast is-' + type;
                el.dataset.words = type + p.message;
                el.innerHTML = '<i>' + icon(ICONS[type]) + '</i><span></span><button type="button" aria-label="Close">' + icon('<path d="M6 6l12 12M18 6L6 18"/>') + '</button>';
                el.querySelector('span').textContent = p.message;
                wrap.appendChild(el);
                requestAnimationFrame(function () { el.classList.add('is-in'); });

                function close() {
                    el.classList.remove('is-in');
                    setTimeout(function () { el.remove(); }, 300);
                }
                el.querySelector('button').addEventListener('click', close);
                // Gone when its line has run out; a pointer on the card holds both.
                var left = 4500, since = Date.now(), t = setTimeout(close, left);
                el.addEventListener('mouseenter', function () { clearTimeout(t); left -= Date.now() - since; });
                el.addEventListener('mouseleave', function () { since = Date.now(); t = setTimeout(close, Math.max(400, left)); });
            }
            var ICONS = {
                success: '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
                error: '<path d="M12 7v6M12 16.8v.2"/>',
                warning: '<path d="M12 7v6M12 16.8v.2"/>',
                info: '<path d="M12 11v6M12 7v.2"/>',
            };
            function icon(path) {
                return '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + path + '</svg>';
            }
            // Also reachable from plain JS (e.g. the chat "Copied" confirmation).
            window.lmsToast = toast;

            document.addEventListener('livewire:init', function () {
                if (window.Livewire && typeof window.Livewire.on === 'function') {
                    window.Livewire.on('notify', toast);
                }
            });
        })();
    </script>

    {{-- ─── Page header offset ───
         Measures the header rows above the filter bar into `--lms-hdr-top` so
         the CSS above can slide them out of view on scroll (not for the super
         admin or the school admin, whose headers stay whole at the top). Re-measured when the
         header changes size (tab switch, wrapping row) and after Livewire
         re-renders; there is no per-scroll state to get wrong. --}}
    @if (Auth::user() && in_array(Auth::user()->role, ['admin', 'sub-admin', 'accounts', 'super-admin', 'sub-super-admin']))
        <script>
            (function () {
                if (window.__lmsHdr) return;
                window.__lmsHdr = 1;

                // The super admin's page headers stay whole at the top while
                // the page scrolls under them: nothing slides away. So do the
                // school admin's, since that panel took the super admin's look
                // (user's ask of 2026-11-20: the header no longer slides up).
                // Only the accounts desk's title rows still slide away.
                var PIN_ALL = {{ $lmsPanelUi ? 'true' : 'false' }};

                function getHeader() {
                    var c = document.getElementById('main-scroll');
                    return c ? c.querySelector('div.sticky.top-0') : null;
                }

                // Height of the rows sitting ABOVE the gray filter bar — how far
                // the header may slide up before the filter bar hits the top.
                // Filter bar first (it IS the header) → pin it as is; no filter
                // bar at all → let the whole header scroll away, as it used to.
                function offsetFor(header) {
                    // A header marked to stay whole (the Calendar's), and every
                    // super admin header, never slides.
                    if (PIN_ALL || header.hasAttribute('data-lms-pin')) return 0;
                    var kids = header.children, filterIdx = -1;
                    for (var i = kids.length - 1; i >= 0; i--) {
                        if (kids[i].classList.contains('bg-gray-50')) { filterIdx = i; break; }
                    }
                    if (filterIdx === 0) return 0;
                    var end = filterIdx < 0 ? kids.length : filterIdx;
                    var h = 0;
                    for (var j = 0; j < end; j++) { h += kids[j].offsetHeight; }
                    return h;
                }

                var ro = null, roTarget = null;
                function observe(header) {
                    if (typeof ResizeObserver === 'undefined' || roTarget === header) return;
                    if (!ro) { ro = new ResizeObserver(function () { apply(); }); }
                    ro.disconnect();
                    ro.observe(header);
                    roTarget = header;
                }

                function apply() {
                    var container = document.getElementById('main-scroll');
                    if (!container) return;
                    var header = getHeader();
                    if (!header) { container.style.removeProperty('--lms-hdr-top'); return; }
                    header.classList.add('lms-pagehead');
                    observe(header);
                    container.style.setProperty('--lms-hdr-top', '-' + offsetFor(header) + 'px');
                }

                // A Livewire morph re-renders the header from server HTML, which
                // drops the JS-added class; re-add it (and re-measure) in the same
                // task, before paint.
                function registerMorphGuard() {
                    if (window.__lmsHdrHook) return;
                    if (!window.Livewire || typeof window.Livewire.hook !== 'function') return;
                    window.__lmsHdrHook = 1;
                    window.Livewire.hook('commit', function (payload) {
                        if (typeof payload.succeed === 'function') {
                            payload.succeed(function () { apply(); });
                        }
                    });
                }

                var rzT;
                window.addEventListener('resize', function () {
                    clearTimeout(rzT);
                    rzT = setTimeout(apply, 150);
                });

                // Late layout shifts (web fonts, a logo image) change the header
                // height after the first measurement — re-measure once they land.
                if (document.fonts && document.fonts.ready) {
                    document.fonts.ready.then(function () { apply(); });
                }

                document.addEventListener('DOMContentLoaded', function () { apply(); setTimeout(apply, 300); });
                document.addEventListener('livewire:init', function () { registerMorphGuard(); apply(); });
                document.addEventListener('livewire:navigated', function () { roTarget = null; apply(); });
                if (window.Livewire) registerMorphGuard();
                if (document.readyState !== 'loading') apply();
            })();
        </script>
    @endif

    {{-- ─── Web Push (FCM) registration — super-admin only ─── --}}
    @if (Auth::user() && in_array(Auth::user()->role, ['super-admin', 'sub-super-admin']))
        {{-- Fetched once the page is up: as plain scripts here they held back
             Livewire, and so every button of the page, until they had come. --}}
        <script>
            window.addEventListener('load', function () {
                var base = 'https://www.gstatic.com/firebasejs/10.12.2/';
                function script(file, then) {
                    var el = document.createElement('script');
                    el.src = base + file;
                    el.onload = then;
                    document.head.appendChild(el);
                }
                script('firebase-app-compat.js', function () { script('firebase-messaging-compat.js', startPush); });
            });
            function startPush() {
                if (typeof firebase === 'undefined' || !('serviceWorker' in navigator)) return;
                try {
                    firebase.initializeApp({
                        apiKey: 'AIzaSyBmS5hLvwYWXVvnAQBsCsvMeT73kJZ0Hzg',
                        authDomain: 'super-lms-48c90.firebaseapp.com',
                        projectId: 'super-lms-48c90',
                        storageBucket: 'super-lms-48c90.firebasestorage.app',
                        messagingSenderId: '1003028261382',
                        appId: '1:1003028261382:web:26be364e5bb6792d933187',
                    });

                    const messaging = firebase.messaging();
                    const VAPID_KEY = 'BGrupAUEMUzVBLV9lPd4DGYo5_9AKltHbcTOKWiFMiHlpixwoP9_qfHu_OnVBqyGbUFduqdOuCADp7sjRmPSqhY';

                    navigator.serviceWorker.register('/firebase-messaging-sw.js').then(function (registration) {
                        Notification.requestPermission().then(function (permission) {
                            if (permission !== 'granted') return;
                            messaging.getToken({ vapidKey: VAPID_KEY, serviceWorkerRegistration: registration })
                                .then(function (token) {
                                    if (!token) return;
                                    fetch('{{ route('super-admin.fcm-token') }}', {
                                        method: 'POST',
                                        headers: {
                                            'Content-Type': 'application/json',
                                            'Accept': 'application/json',
                                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                        },
                                        body: JSON.stringify({ token: token }),
                                    }).catch(function () {});
                                })
                                .catch(function (e) { console.warn('FCM getToken failed', e); });
                        });
                    }).catch(function (e) { console.warn('FCM SW registration failed', e); });

                    // Foreground messages → show a native notification + play the sound.
                    messaging.onMessage(function (payload) {
                        const n = payload.notification || {};
                        if (window.lmsPlayNotifSound) window.lmsPlayNotifSound();
                        try {
                            new Notification(n.title || 'SuperLMS', { body: n.body || '' });
                        } catch (e) {}
                    });
                } catch (e) {
                    console.warn('FCM init failed', e);
                }
            }
        </script>
    @endif
</body>

</html>
