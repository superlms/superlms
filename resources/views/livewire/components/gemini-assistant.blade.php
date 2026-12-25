{{--
    Super Assist — the Super LMS assistant panel.

    It has no launcher of its own — the top bar owns that button (next to the
    notification bell) and flips this open with a `gemini-toggle` browser event,
    so opening it costs no server round-trip. The panel covers the whole
    window, top bar and sidebar included (fixed, inset 0, above both layers).

    For the super admin (user's ask of 2026-11-18) it is "Ask AI" and opens
    as the superlms.in website's ask popup — a rounded card under the page's
    header at the right, in the website's colours (.gem-pop below); the
    header's Ask AI pill sends a `gemini-ask` event with the question, which
    opens the popup and asks it at once. The school admin's panel has the
    same Ask AI since 2026-11-19 (its Quick Links has the same header).

    Super Admin panel only (user's ask of 2026-12-24): a round button with the
    SuperLMS logo at the bottom right of every page opens it too (.gem-fab).
    For the main Super Admin, and a sub super admin with write access, the
    question takes the open page along (partials.ask-ai-page), so Ask AI can
    give that page's analytics; a read-only sub super admin has the plain one.

    Since 2026-12-25 the Super Admin's window is small and lies over the page
    without covering it: a click on the page puts it aside as a small bar at
    the bottom right (`mini`), and it is still there — chat, tabs and what was
    being typed — on the next page (sessionStorage here, assistant_chats on the
    server: App\Livewire\Concerns\KeepsAssistantChats). The other panels'
    Ask AI is as it was.
--}}
@php
    $gemPop   = auth()->check() && in_array(auth()->user()->role, ['super-admin', 'sub-super-admin', 'admin', 'sub-admin'], true);
    $gemTitle = $gemPop ? 'Ask AI' : 'Super Assist';
    $gemFab   = auth()->check() && in_array(auth()->user()->role, ['super-admin', 'sub-super-admin'], true);
@endphp
<div>
    @if ($enabled)
        <div x-data="{
                listening: false,
                recog: null,
                supportsVoice: !!(window.SpeechRecognition || window.webkitSpeechRecognition),

                // ── Open / close in the browser ─────────────────────
                // Livewire sends one request at a time per component, so while
                // an answer was being worked out a wire:click on the cross (or
                // Esc, or the backdrop) sat in the queue until it arrived. The
                // panel now shows and hides right here; the server is told
                // afterwards, whenever it is free.
                shown: false,
                clearing: false,
                wide: false,   // the larger window, for wide tables
                corner: false, // opened by the round button: the popup sits above it
                aside: false,  // a slide-in is open: the button makes way for its Save
@if ($gemFab)
                mini: false,   // put aside: the round button shows the chat's name
                still: false,  // back after a page change: no opening movement
                news: false,   // an answer came while it was put aside
                slot: 'lmsAskAi:{{ (int) auth()->id() }}',

                // The window as it was on the last page.
                init() {
                    let was = {};
                    try { was = JSON.parse(sessionStorage.getItem(this.slot)) || {}; } catch (e) {}
                    if (was.draft) $wire.prompt = was.draft;
                    this.wide = !! was.wide;
                    if (was.at === 'open') { this.still = true; this.corner = true; this.shown = true; this.scrollDown(); }
                    if (was.at === 'mini') this.mini = true;

                    // Asked just before the page changed: answered here.
                    if ($wire.pending) this.$nextTick(() => this.$dispatch('gemini-run'));

                    // A click on the page puts the window aside; the click itself still counts.
                    document.addEventListener('pointerdown', (e) => {
                        if (this.shown && e.target.closest && ! e.target.closest('.gem-box, #lms-toasts')) this.putAside();
                    }, true);
                },

                remember() {
                    const now = { at: this.shown ? 'open' : (this.mini ? 'mini' : ''), wide: this.wide, draft: $wire.prompt || '' };
                    try { sessionStorage.setItem(this.slot, JSON.stringify(now)); } catch (e) {}
                },

                putAside() {
                    this.shown = false;
                    this.still = false;
                    this.mini = $wire.messages.length > 0 || !! $wire.prompt;
                    this.asideAt = Date.now();
                    this.stopVoice();
                },
@endif

                // Watches the page for the round button: room under a long
                // page, and a slide-in opening or closing.
                watchPage() {
                    const main = document.getElementById('main-scroll');
                    const slot = main?.querySelector('.lms-slot');
                    if (! slot) return;

                    const look = () => {
                        const own = slot.offsetHeight - (slot.classList.contains('gem-room') ? 52 : 0);
                        const room = slot.classList.toggle('gem-room', own > main.clientHeight + 4);
                        // The room in the page's own colour, so it is not seen as an empty band.
                        const tint = room && slot.firstElementChild ? getComputedStyle(slot.firstElementChild).backgroundColor : '';
                        if (slot.dataset.gemTint !== tint) { slot.dataset.gemTint = tint; slot.style.backgroundColor = tint; }
                        this.aside = [...slot.querySelectorAll('.fixed > div.absolute.top-0.right-0.bottom-0')]
                            .some((panel) => panel.getClientRects().length > 0);
                    };
                    const soon = () => { clearTimeout(this._look); this._look = setTimeout(look, 60); };

                    look();
                    new ResizeObserver(soon).observe(slot);
                    new MutationObserver(soon).observe(slot, { childList: true, subtree: true, attributes: true, attributeFilter: ['style', 'class', 'hidden'] });
                },

                show() {
@if ($gemFab)
                    // The top bar's own button, pressed while open: put aside, not opened again.
                    if (Date.now() - (this.asideAt || 0) < 400) return;
                    this.mini = false;
                    this.news = false;
@endif
                    this.shown = true;
                    this.scrollDown();
                    $wire.opened();
                },

                hide() {
                    this.shown = false;
                    this.corner = false;
@if ($gemFab)
                    this.mini = false;
                    this.still = false;
@endif
                    this.stopVoice();
                    $wire.close();
                },

                // The chat empties at once; the server catches up (after the
                // answer being worked out, if there is one).
                clearChat() {
                    this.clearing = true;
                    $wire.clear().then(() => { this.clearing = false; });
                },

                // ── Taking things out of the panel ──────────────────
                // Everything below reads the rendered bubble in the DOM rather
                // than the markdown behind it: what you see is what you copy.
                toast: '',

                flash(message) {
                    this.toast = message;
                    clearTimeout(this._toastTimer);
                    this._toastTimer = setTimeout(() => { this.toast = ''; }, 1800);
                },

                bubble(el) {
                    return el.closest('[data-gem-row]')?.querySelector('[data-gem-bubble]') || null;
                },

                async writeClipboard(text) {
                    if (! text) return false;

                    try {
                        await navigator.clipboard.writeText(text);
                        return true;
                    } catch (e) {
                        // navigator.clipboard needs a secure context; the old
                        // textarea trick still works where it is missing.
                        const box = document.createElement('textarea');
                        box.value = text;
                        box.setAttribute('readonly', '');
                        box.style.position = 'fixed';
                        box.style.top = '-1000px';
                        document.body.appendChild(box);
                        box.select();
                        let ok = false;
                        try { ok = document.execCommand('copy'); } catch (err) { ok = false; }
                        box.remove();
                        return ok;
                    }
                },

                saveBlob(blob, name) {
                    const url = URL.createObjectURL(blob);
                    const link = document.createElement('a');
                    link.href = url;
                    link.download = name;
                    document.body.appendChild(link);
                    link.click();
                    link.remove();
                    setTimeout(() => URL.revokeObjectURL(url), 5000);
                },

                async saveUrl(url, name) {
                    // The panel's download loader shows while the file comes.
                    const job = window.lmsDownload ? window.lmsDownload.start(name) : null;
                    try {
                        const blob = await (await fetch(url, { mode: 'cors' })).blob();
                        const ext = (blob.type.split('/')[1] || '').split('+')[0].replace('jpeg', 'jpg');
                        const named = /\.[a-z0-9]{2,5}$/i.test(name) || ! ext ? name : name + '.' + ext;
                        this.saveBlob(blob, named);
                        if (job) window.lmsDownload.done(job, named);
                        return true;
                    } catch (e) {
                        // A cross-origin file without CORS headers cannot be
                        // read here — hand it to the browser instead of failing.
                        if (job) window.lmsDownload.stop(job);
                        window.open(url, '_blank', 'noopener');
                        return false;
                    }
                },

                async copyMessage(el) {
                    const bubble = this.bubble(el);
                    if (! bubble) return;
                    this.flash(await this.writeClipboard(bubble.innerText.trim()) ? 'Copied' : 'Copy failed');
                },

                async copyInput() {
                    const text = (this.$refs.input?.value || '').trim();
                    if (! text) { this.flash('Nothing to copy'); return; }
                    this.flash(await this.writeClipboard(text) ? 'Copied' : 'Copy failed');
                },

                // ── Tables ──
                readTables(el) {
                    return [...(this.bubble(el)?.querySelectorAll('table') || [])].map((table) => {
                        const rows = [...table.rows].map((row) =>
                            [...row.cells].map((cell) => cell.innerText.trim().replace(/\s+/g, ' ')));

                        return { headers: table.tHead ? (rows.shift() || []) : [], rows };
                    });
                },

                async copyTable(el) {
                    // Tab-separated, so it pastes into Excel or Sheets as cells
                    // rather than as one long line.
                    const text = this.readTables(el)
                        .map((t) => [t.headers, ...t.rows].filter((r) => r.length).map((r) => r.join('\t')).join('\n'))
                        .filter(Boolean).join('\n\n');

                    this.flash(await this.writeClipboard(text) ? 'Table copied' : 'Copy failed');
                },

                async tablePdf(el) {
                    const tables = this.readTables(el).filter((t) => t.headers.length || t.rows.length);
                    if (! tables.length) return;

                    this.flash('Making PDF…');
                    const job = window.lmsDownload ? window.lmsDownload.start('super-assist-table.pdf') : null;

                    try {
                        const response = await fetch('{{ route('assistant.table-pdf') }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/pdf',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            },
                            body: JSON.stringify({ title: 'Super Assist', tables }),
                        });

                        if (! response.ok) throw new Error(response.status);

                        this.saveBlob(await response.blob(), 'super-assist-table.pdf');
                        if (job) window.lmsDownload.done(job);
                        this.flash('PDF downloaded');
                    } catch (e) {
                        if (job) window.lmsDownload.fail(job);
                        this.flash('PDF failed');
                    }
                },

                // ── Images ──
                readImages(el) {
                    return [...(this.bubble(el)?.querySelectorAll('img') || [])];
                },

                async copyImage(el) {
                    const image = this.readImages(el)[0];
                    if (! image) return;

                    try {
                        const blob = await (await fetch(image.src, { mode: 'cors' })).blob();
                        // The clipboard only takes PNG; anything else goes
                        // through a canvas first.
                        const png = blob.type === 'image/png' ? blob : await this.toPng(image);
                        await navigator.clipboard.write([new ClipboardItem({ 'image/png': png })]);
                        this.flash('Image copied');
                    } catch (e) {
                        this.flash('Copy blocked — use Save');
                    }
                },

                toPng(image) {
                    return new Promise((resolve, reject) => {
                        const canvas = document.createElement('canvas');
                        canvas.width = image.naturalWidth;
                        canvas.height = image.naturalHeight;
                        canvas.getContext('2d').drawImage(image, 0, 0);
                        canvas.toBlob((blob) => blob ? resolve(blob) : reject(new Error('no blob')), 'image/png');
                    });
                },

                async saveImages(el) {
                    const images = this.readImages(el);
                    if (! images.length) return;

                    for (const [index, image] of images.entries()) {
                        await this.saveUrl(image.src, 'assistant-image-' + (index + 1));
                    }
                    this.flash(images.length > 1 ? 'Images downloaded' : 'Image downloaded');
                },

                // ── Files and documents behind links ──
                readLinks(el) {
                    return [...(this.bubble(el)?.querySelectorAll('a[href]') || [])]
                        .filter((a) => /^https?:/i.test(a.href));
                },

                async copyLinks(el) {
                    const urls = this.readLinks(el).map((a) => a.href).join('\n');
                    this.flash(await this.writeClipboard(urls) ? 'Link copied' : 'Copy failed');
                },

                async saveFiles(el) {
                    const links = this.readLinks(el);
                    if (! links.length) return;

                    for (const link of links) {
                        const guess = (link.href.split('?')[0].split('/').pop() || 'file');
                        await this.saveUrl(link.href, guess);
                    }
                    this.flash('Download started');
                },

                scrollDown() {
                    this.$nextTick(() => {
                        const box = this.$refs.stream;
                        if (box) box.scrollTop = box.scrollHeight;
                    });
                },

                // Web Speech API — runs entirely in the browser, nothing is
                // uploaded until the user presses send.
                toggleVoice() {
                    if (this.listening) { this.stopVoice(); return; }
                    const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
                    if (!Recognition) return;

                    const recog = new Recognition();
                    recog.lang = document.documentElement.lang || 'en-IN';
                    recog.interimResults = true;
                    recog.continuous = false;

                    let finalText = '';
                    recog.onresult = (event) => {
                        let interim = '';
                        for (let i = event.resultIndex; i < event.results.length; i++) {
                            const chunk = event.results[i][0].transcript;
                            if (event.results[i].isFinal) { finalText += chunk; } else { interim += chunk; }
                        }
                        const box = this.$refs.input;
                        if (box) box.value = (finalText + interim).trim();
                    };
                    recog.onerror = (event) => {
                        this.stopVoice();
                        // Say why the mic stopped rather than going quiet.
                        const why = {
                            'not-allowed': 'Allow the microphone for this site to speak',
                            'service-not-allowed': 'Allow the microphone for this site to speak',
                            'audio-capture': 'No microphone found',
                            'no-speech': 'Did not hear anything, try again',
                            'network': 'Voice needs an internet connection',
                        }[event.error];
                        if (why) this.flash(why);
                    };
                    recog.onend = () => {
                        this.listening = false;
                        const box = this.$refs.input;
                        // Hand the transcript to Livewire only once, at the end.
                        if (box && box.value.trim()) { $wire.set('prompt', box.value.trim()); }
                    };

                    this.recog = recog;
                    this.listening = true;
                    try { recog.start(); } catch (e) { this.listening = false; }
                },

                stopVoice() {
                    this.listening = false;
                    try { this.recog && this.recog.stop(); } catch (e) {}
                },
            }"
            x-on:gemini-run.window="{{ $readsPage ? '$wire.run(window.lmsReadPage ? window.lmsReadPage() : null)' : '$wire.run()' }}"
            x-on:gemini-scroll.window="scrollDown()"
            x-on:gemini-toggle.window="shown ? hide() : show()"
            x-on:gemini-ask.window="show(); $wire.prompt = $event.detail.q; $wire.submit();"
@if ($gemFab)
            x-on:keydown.escape.window="if (shown) putAside()"
            x-on:gemini-answered.window="scrollDown(); if (! shown) news = true"
            x-effect="remember()"
@else
            x-on:keydown.escape.window="if (shown) hide()"
@endif
            wire:key="gemini-assistant">

            <style>
                /* Element-level styling for the markdown the answer arrives as
                   — these tags come from the converter, not from Blade, so
                   utility classes cannot reach them. */
                .gem-md > *:first-child { margin-top: 0; }
                .gem-md > *:last-child  { margin-bottom: 0; }
                .gem-md p               { margin: 0 0 .5rem; }
                .gem-md ul, .gem-md ol  { margin: 0 0 .5rem; padding-left: 1.15rem; }
                .gem-md ul              { list-style: disc; }
                .gem-md ol              { list-style: decimal; }
                .gem-md li              { margin: .15rem 0; }
                .gem-md strong          { font-weight: 600; color: #111827; }
                .gem-md code            { background: #f3f4f6; padding: .05rem .3rem; border-radius: .25rem; font-size: .78rem; }
                .gem-md h1, .gem-md h2, .gem-md h3 { font-size: .82rem; font-weight: 700; margin: .6rem 0 .3rem; color: #111827; }
                .gem-md table           { width: 100%; border-collapse: collapse; margin: .4rem 0; font-size: .75rem; }
                .gem-md th, .gem-md td  { border: 1px solid #e5e7eb; padding: .25rem .4rem; text-align: left; }
                .gem-md th              { background: #f9fafb; font-weight: 600; }
                .gem-md a               { color: #2563eb; text-decoration: underline; }

                @keyframes gem-blink { 0%, 80%, 100% { opacity: .25; } 40% { opacity: 1; } }
                .gem-dot { animation: gem-blink 1.3s infinite; }
                .gem-dot:nth-child(2) { animation-delay: .18s; }
                .gem-dot:nth-child(3) { animation-delay: .36s; }

                @keyframes gem-pulse { 0% { box-shadow: 0 0 0 0 rgba(220,38,38,.45); } 70% { box-shadow: 0 0 0 10px rgba(220,38,38,0); } 100% { box-shadow: 0 0 0 0 rgba(220,38,38,0); } }
                .gem-listening { animation: gem-pulse 1.4s infinite; }

                /* Copy / download chips under a bubble. Always visible rather
                   than hover-only: half the panel's users are on a phone. */
                .gem-act { font-size: 10.5px; line-height: 1; padding: 3.5px 7px; border-radius: 6px;
                           color: #6b7280; background: #fff; border: 1px solid #e5e7eb; white-space: nowrap; }
                .gem-act:hover { color: #111827; background: #f9fafb; border-color: #d1d5db; }

                /* ── The super admin's Ask AI: the website's ask popup ── */
                .gem-pop { font-family: 'Geist', 'Segoe UI', system-ui, sans-serif; }
                .gem-pop .gem-shade { background: rgba(12,38,32,.06); -webkit-backdrop-filter: none; backdrop-filter: none; }
                .gem-pop .gem-box { top: calc(var(--sa-head-h, 60px) + 12px); right: 20px; bottom: auto; width: min(460px, calc(100vw - 24px)); max-width: none; height: min(640px, calc(100vh - 96px));
                    border-radius: 26px; border: 1px solid #e5eae8; overflow: hidden; transform-origin: 100% 0;
                    box-shadow: 0 44px 90px -30px rgba(12,38,32,.45), 0 10px 24px -12px rgba(12,38,32,.18); animation: gem-pop-in .3s cubic-bezier(.2,.7,.2,1) both; }
                @keyframes gem-pop-in { from { opacity: 0; transform: translateY(-10px) scale(.97); } to { opacity: 1; transform: none; } }
                .gem-pop .gem-head { gap: 10px; padding: 14px 12px 12px 16px; border-color: #e5eae8; }
                .gem-pop .gem-head > img { width: 36px; height: 36px; padding: 7px; border-radius: 12px; background: #effaf7; }
                .gem-pop .gem-title { font-family: 'Plus Jakarta Sans', 'Geist', system-ui, sans-serif; font-size: 15.5px; font-weight: 800; letter-spacing: -.02em; color: #0c2620; }
                .gem-pop .gem-sub { color: #6b7c76; }
                .gem-pop .gem-sub > span:first-child::before { content: ''; display: inline-block; width: 7px; height: 7px; margin-right: 6px; border-radius: 50%; background: #0d9488; vertical-align: 1px; }
                .gem-pop .gem-stream { background: #fff; padding: 18px 16px; }
                .gem-pop .gem-intro p:first-child { font-family: 'Plus Jakarta Sans', 'Geist', system-ui, sans-serif; font-size: 20px; font-weight: 800; letter-spacing: -.03em; color: #0c2620; }
                .gem-pop .gem-intro { text-align: left; padding: 4px 0 6px; }
                .gem-pop .gem-intro p + p { padding: 0; font-size: 14px; color: #6b7c76; }
                .gem-pop .gem-sugs { display: flex; flex-wrap: wrap; gap: 8px; }
                .gem-pop .gem-sug { width: auto; height: auto; padding: 9px 13px; border: 0; border-radius: 14px; background: #f4f6f5; font-size: 13.5px; color: #0c2620; line-height: 1.35; transition: background .2s, color .2s, transform .2s; }
                .gem-pop .gem-sug:hover { background: #effaf7; color: #115e56; transform: translateY(-1px); }
                .gem-pop .gem-user { background: #eceff0; color: #0c2620; border-radius: 18px 18px 6px 18px; font-size: 14px; }
                .gem-pop .gem-bot { border: 0; background: #f4f6f5; border-radius: 18px 18px 18px 6px; font-size: 14px; color: #2b433b; }
                .gem-pop .gem-md a { color: #0f766e; }
                .gem-pop .gem-composer { padding: 10px 12px 12px; border-color: #e5eae8; }
                .gem-pop .gem-input { border-radius: 22px; border-color: #e3e8e6; padding: 9px 14px; font-size: 14px; }
                .gem-pop .gem-input:focus { border-color: #b1e6db; box-shadow: 0 0 0 4px rgba(13,148,136,.12); }
                .gem-pop .gem-send { border-radius: 50%; background: #0c2620; }
                .gem-pop .gem-send:hover { background: #0d9488; }
                .gem-pop .gem-tool { border-radius: 50%; background: #f4f6f5; }

                /* Review card of a change Ask AI proposed */
                .gem-chg { margin-top: 8px; width: 100%; max-width: 95%; background: #fff; border: 1px solid #d9e4e1; border-radius: 16px; padding: 12px 14px; }
                .gem-chg-head { display: flex; align-items: flex-start; gap: 10px; }
                .gem-chg-badge { flex-shrink: 0; font-size: 11px; font-weight: 600; padding: 3px 9px; border-radius: 999px; background: #e6f4f1; color: #0f766e; }
                .gem-chg-badge.gem-chg-create { background: #e8f1fd; color: #1d4ed8; }
                .gem-chg-badge.gem-chg-delete { background: #fdecec; color: #b91c1c; }
                .gem-chg-title { font-size: 13.5px; font-weight: 600; color: #0c2620; line-height: 1.3; }
                .gem-chg-sub { font-size: 11.5px; color: #6b7f78; margin-top: 2px; }
                .gem-chg-sum { font-size: 12.5px; color: #2b433b; margin-top: 8px; line-height: 1.45; }
                .gem-chg-cap { margin-top: 14px; font-size: 12.5px; font-weight: 600; color: #4b625a; }
                .gem-chg-schools { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 7px; }
                .gem-chg-schools li { padding: 5px 11px; border-radius: 999px; background: #effaf7; color: #115e56; font-size: 12.5px; font-weight: 500; line-height: 1.35; }
                .gem-chg-items { margin-top: 12px; border-top: 1px solid #e5eae8; }
                .gem-chg-item { padding: 12px 0; border-bottom: 1px solid #e5eae8; }
                .gem-chg-name { margin-bottom: 7px; font-size: 14px; font-weight: 600; color: #0c2620; line-height: 1.4; }
                .gem-chg-name span { color: #6b7c76; font-weight: 500; }
                .gem-chg-name small { display: block; font-size: 12.5px; font-weight: 400; color: #6b7c76; }
                .gem-chg-item dl > div { display: grid; grid-template-columns: 104px minmax(0, 1fr); gap: 12px; padding: 4px 0; }
                .gem-chg-item dt { font-size: 13px; line-height: 1.55; color: #6b7c76; overflow-wrap: anywhere; }
                .gem-chg-item dd { font-size: 14px; line-height: 1.55; color: #0c2620; white-space: pre-line; overflow-wrap: anywhere; }
                .gem-chg-item del { color: #6b7c76; text-decoration-color: #b6c2be; }
                .gem-chg-item ins { font-weight: 600; text-decoration: none; }
                .gem-chg-to { color: #0d9488; }
                .gem-chg-item dd small { font-size: 12.5px; color: #6b7c76; }
                .gem-chg-all { margin-top: 10px; font-size: 13px; font-weight: 600; color: #0f766e; }
                .gem-chg-all:hover { text-decoration: underline; }
                .gem-chg-note { margin-top: 12px; font-size: 13px; line-height: 1.5; color: #7a5312; }
                .gem-chg-more { font-size: 11.5px; color: #6b7f78; margin-top: 6px; }
                .gem-chg-actions { display: flex; justify-content: flex-end; gap: 8px; margin-top: 10px; }
                .gem-chg-no, .gem-chg-yes { font-size: 12.5px; font-weight: 600; padding: 7px 14px; border-radius: 999px; }
                .gem-chg-no { color: #4b625a; background: #f4f6f5; }
                .gem-chg-no:hover { background: #e9eeec; }
                .gem-chg-yes { color: #fff; background: #0f766e; }
                .gem-chg-yes:hover { background: #0d9488; }
                .gem-chg-yes-del { background: #b91c1c; }
                .gem-chg-yes-del:hover { background: #dc2626; }
                .gem-chg-no:disabled, .gem-chg-yes:disabled { opacity: .6; }
                .gem-chg-state { margin-top: 10px; font-size: 12.5px; font-weight: 600; color: #6b7f78; }
                .gem-chg-is-done .gem-chg-state { color: #0f766e; }
                .gem-chg-is-failed .gem-chg-state { color: #b91c1c; }
                /* ── Replies, tables and cards in the Super Admin's Ask AI (2026-12-24) ──
                   The answer is plain text on the white window, at a size to
                   read; a table has room and scrolls by itself. */
                .gem-sa { pointer-events: none; }
                .gem-sa .gem-box { pointer-events: auto; width: min(420px, calc(100vw - 24px)); height: min(600px, calc(100vh - 84px)); border-radius: 18px; transition: width .25s cubic-bezier(.2,.7,.2,1); }
                .gem-sa.gem-still .gem-box { animation: none; }
                .gem-sa.gem-wide .gem-box { width: min(900px, calc(100vw - 40px)); height: min(760px, calc(100vh - 84px)); }
                .gem-sa .gem-stream { padding: 16px 14px; scrollbar-width: thin; scrollbar-color: #cfd8d5 transparent; }
                .gem-sa .gem-stream > * + * { margin-top: 14px; }
                .gem-sa .gem-user { max-width: 84%; padding: 7px 12px; border-radius: 14px 14px 4px 14px; background: #eef6f4; font-size: 13px; line-height: 1.5; }
                .gem-sa .gem-bot { width: 100%; max-width: 100%; padding: 0; border-radius: 0; background: none; overflow: visible; font-size: 13px; line-height: 1.6; color: #22372f; }
                .gem-sa .gem-md p, .gem-sa .gem-md ul, .gem-sa .gem-md ol { margin-bottom: 8px; }
                .gem-sa .gem-md li { margin: 4px 0; }
                .gem-sa .gem-md li::marker { color: #6b7c76; }
                .gem-sa .gem-md strong { color: #0c2620; }
                .gem-sa .gem-md :is(h1, h2, h3, h4) { margin: 14px 0 6px; font-size: 13.5px; font-weight: 700; line-height: 1.35; letter-spacing: -.01em; color: #0c2620; }
                .gem-sa .gem-md > :is(h1, h2, h3, h4):first-child { margin-top: 0; }
                .gem-sa .gem-table { margin: 12px 0 14px; overflow-x: auto; border: 1px solid #e1e8e5; border-radius: 10px; scrollbar-width: thin; scrollbar-color: #cfd8d5 transparent; }
                .gem-sa .gem-table table { margin: 0; font-size: 12.5px; line-height: 1.45; font-variant-numeric: tabular-nums; }
                .gem-sa .gem-table :is(th, td) { min-width: 76px; max-width: 260px; padding: 7px 10px; border: 0; vertical-align: top; overflow-wrap: break-word; }
                .gem-sa .gem-table th { background: #f3f7f6; color: #4b625a; font-weight: 600; white-space: nowrap; }
                .gem-sa .gem-table td { border-top: 1px solid #edf1f0; color: #22372f; }
                .gem-sa .gem-table :is(th, td):first-child { min-width: 0; }
                .gem-sa .gem-act { padding: 4px 6px; margin-left: -2px; border: 0; border-radius: 6px; background: none; font-size: 11.5px; color: #6b7c76; }
                .gem-sa .gem-act:hover { background: #f1f5f4; color: #0f766e; }
                .gem-sa .gem-chg { max-width: 100%; margin-top: 12px; padding: 14px; border-color: #dbe6e3; border-radius: 14px; }
                .gem-sa .gem-chg-badge { padding: 3px 8px; font-size: 11px; }
                .gem-sa .gem-chg-title { font-size: 13.5px; font-weight: 700; }
                .gem-sa .gem-chg-sub { font-size: 12px; }
                .gem-sa .gem-chg-sum { font-size: 13px; }
                .gem-sa :is(.gem-chg-name, .gem-chg-item dd) { font-size: 13px; }
                .gem-sa .gem-chg-item dt { font-size: 12px; }
                .gem-sa .gem-chg-actions { margin-top: 16px; }
                .gem-sa :is(.gem-chg-no, .gem-chg-yes) { padding: 7px 14px; font-size: 12.5px; }
                .gem-sa .gem-chg-state { font-size: 12.5px; }
                /* Header, tabs, first screen and the box to type in: small and plain (2026-12-25) */
                .gem-sa .gem-head { gap: 8px; padding: 8px 8px 8px 14px; border-color: #edf1f0; }
                .gem-sa .gem-head > img { width: 18px; height: 18px; padding: 0; border-radius: 0; background: none; }
                .gem-sa .gem-title { font-size: 13px; font-weight: 700; letter-spacing: -.01em; }
                .gem-ico { flex: none; display: flex; align-items: center; justify-content: center; width: 28px; height: 28px; border-radius: 8px; color: #6b7c76; transition: background .15s, color .15s; }
                .gem-ico:hover, .gem-ico.is-on { background: #f1f5f4; color: #0c2620; }
                .gem-ico:focus-visible, .gem-tab button:focus-visible, .gem-past button:focus-visible, .gem-sa .gem-sug:focus-visible { outline: 2px solid #0d9488; outline-offset: -1px; }
                .gem-sa :is(.gem-ico, .gem-tab button, .gem-past button):disabled { opacity: .45; cursor: default; }
                .gem-tabs { display: flex; flex-shrink: 0; gap: 2px; padding: 5px 8px; border-bottom: 1px solid #edf1f0; overflow-x: auto; scrollbar-width: none; }
                .gem-tabs::-webkit-scrollbar { display: none; }
                .gem-tab { display: flex; align-items: center; flex: 0 1 auto; min-width: 74px; max-width: 150px; border-radius: 7px; font-size: 12px; color: #6b7c76; }
                .gem-tab:hover { background: #f6f8f7; }
                .gem-tab.is-on { background: #eef6f4; color: #0f766e; font-weight: 500; }
                .gem-tab > button:first-child { flex: 1; min-width: 0; padding: 5px 2px 5px 9px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; text-align: left; }
                .gem-tab > button + button { flex: none; display: flex; align-items: center; justify-content: center; width: 20px; height: 20px; margin-right: 3px; border-radius: 5px; opacity: .55; }
                .gem-tab > button + button:hover { opacity: 1; background: rgba(12,38,32,.07); }
                .gem-toast { position: absolute; left: 50%; bottom: 76px; z-index: 2; transform: translateX(-50%); padding: 5px 11px; border-radius: 999px; background: #0c2620; color: #fff; font-size: 12px; white-space: nowrap; }
                .gem-sa .gem-intro { padding: 2px 0 0; }
                .gem-sa .gem-intro p:first-child { font-size: 14.5px; font-weight: 700; letter-spacing: -.015em; }
                .gem-sa .gem-intro p + p { margin-top: 2px; font-size: 12px; line-height: 1.5; }
                .gem-sa .gem-sugs { gap: 6px; }
                .gem-sa .gem-sug { padding: 5px 10px; border: 1px solid #e3e9e7; border-radius: 999px; background: none; font-size: 12px; line-height: 1.4; color: #3d544c; }
                .gem-sa .gem-sug:hover { border-color: #9fd8cd; background: none; color: #0f766e; transform: none; }
                .gem-sa .gem-composer { padding: 8px 10px 10px; border-color: #edf1f0; }
                .gem-sa .gem-composer .flex.items-end { gap: 4px; }
                .gem-sa .gem-input { padding: 6px 12px; border-radius: 16px; font-size: 13px; line-height: 1.45; }
                .gem-sa .gem-input:focus { box-shadow: 0 0 0 3px rgba(13,148,136,.1); }
                .gem-sa .gem-composer button { width: 32px; height: 32px; border-radius: 50%; }
                .gem-sa .gem-composer button:not(.gem-send, .gem-listening) { background: none; color: #6b7c76; }
                .gem-sa .gem-composer button:not(.gem-send, .gem-listening):hover { background: #f1f5f4; color: #0c2620; }
                .gem-past { flex: 1; overflow-y: auto; padding: 6px; background: #fff; scrollbar-width: thin; scrollbar-color: #cfd8d5 transparent; }
                .gem-past-find { width: 100%; margin-bottom: 4px; padding: 6px 10px; border: 0; border-bottom: 1px solid #edf1f0; background: none; font-size: 12.5px; color: #0c2620; outline: none; }
                .gem-past-find:focus { border-color: #0d9488; box-shadow: none; }
                .gem-past-row { display: flex; align-items: center; border-radius: 9px; }
                .gem-past-row:hover, .gem-past-row.is-on { background: #f4f7f6; }
                .gem-past-row > button:first-child { flex: 1; min-width: 0; display: flex; align-items: baseline; gap: 10px; padding: 8px 10px; text-align: left; font-size: 13px; color: #0c2620; }
                .gem-past-row span { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
                .gem-past-row small { flex: none; font-size: 11.5px; color: #6b7c76; }
                .gem-past-del { flex: none; min-width: 28px; height: 28px; margin-right: 4px; padding: 0 7px; border-radius: 7px; font-size: 11.5px; font-weight: 500; color: #6b7c76; }
                .gem-past-del:hover, .gem-past-del.is-sure { color: #be123c; background: #fff1f3; }
                .gem-past-none { padding: 28px 12px; text-align: center; font-size: 12.5px; color: #6b7c76; }
                .gem-again { font-size: 12.5px; color: #6b7c76; }
                .gem-again button { margin-left: 4px; font-weight: 600; color: #0f766e; }
                .gem-again button:hover { text-decoration: underline; }

                /* ── The round button at the bottom right (Super Admin panel) ── */
                .gem-fab { position: fixed; right: 20px; bottom: 20px; z-index: 30; display: flex; align-items: center; justify-content: center; width: 52px; height: 52px; padding: 0;
                    border: 1px solid #b1e6db; border-radius: 50%; background: #fff; cursor: pointer; box-shadow: 0 14px 30px -12px rgba(12,38,32,.45), 0 3px 8px -3px rgba(12,38,32,.18); transition: transform .2s, border-color .2s, box-shadow .2s; }
                .gem-fab:hover { transform: translateY(-2px); border-color: #0d9488; }
                .gem-fab:focus-visible { outline: none; box-shadow: 0 0 0 4px rgba(13,148,136,.22); }
                .gem-fab img { width: 28px; height: 28px; object-fit: contain; }
                /* Put aside: the chat's name beside the logo, a dot while it answers or when it has */
                .gem-fab.is-mini { width: auto; max-width: min(250px, calc(100vw - 40px)); height: 40px; gap: 8px; padding: 0 15px 0 11px; border-radius: 20px; font: 500 12.5px/1 'Geist', 'Segoe UI', system-ui, sans-serif; color: #0c2620; }
                .gem-fab.is-mini img { width: 18px; height: 18px; flex: none; }
                .gem-fab-name { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; line-height: 1.4; }
                .gem-fab-dot { flex: none; width: 7px; height: 7px; border-radius: 50%; background: #0d9488; }
                .gem-fab-dot.is-busy { animation: gem-blink 1.3s infinite; }
                /* Room under a long page, so its last row (Next, Delete) scrolls clear of the button. */
                #main-scroll > div > .lms-slot.gem-room { padding-bottom: 52px; }
                /* A chat's own Send sits in that corner: above it. */
                body:has(#main-scroll [data-ask-ai-lift]) .gem-fab { bottom: 88px; }
                /* A slide-in has its Save there: the button waits on the page's left,
                   and on a narrow window it steps aside. (A pop-up over the whole
                   window already covers it.) */
                .gem-fab.is-aside { right: auto; left: calc(var(--lms-sb, 226px) + 20px); }
                @media (max-width: 1199px) { .gem-fab.is-aside { visibility: hidden; } }
                .gem-pop.gem-corner .gem-box { top: auto; bottom: 20px; transform-origin: 100% 100%; }
                @media (prefers-reduced-motion: reduce) { .gem-fab { transition: none; } }

                @media (max-width: 767px) {
                    .gem-sa .gem-wider { display: none; }
                    .gem-sa .gem-stream { padding: 14px; }
                    .gem-ico { width: 36px; height: 36px; }
                    .gem-tab > button:first-child { padding-top: 8px; padding-bottom: 8px; }
                    .gem-tab > button + button { width: 28px; height: 28px; }
                    .gem-sa .gem-sug { padding: 8px 12px; }
                    .gem-sa .gem-composer button { width: 38px; height: 38px; }
                    .gem-sa .gem-input { font-size: 16px; }
                    .gem-sa .gem-chg { padding: 14px; }
                    .gem-chg-item dl > div { grid-template-columns: minmax(0, 1fr); gap: 0; }
                }
                @media (max-width: 767px) { .gem-pop .gem-box { top: 64px; right: 12px; height: calc(100vh - 80px); height: calc(100dvh - 80px); } }
            </style>

            @if ($gemFab)
                <button type="button" class="gem-fab" x-show="! shown"
                    x-init="watchPage()" x-bind:class="{ 'is-aside': aside, 'is-mini': mini }" x-on:click="corner = true; show()"
                    title="Ask AI" aria-label="Ask AI" data-ar-ignore>
                    <img src="{{ \App\Support\Platform::logoUrl() }}" alt="" width="28" height="28">
                    <span class="gem-fab-name" x-show="mini" style="display: none">{{ $tabs->firstWhere('id', $chatId)?->title ?? 'Ask AI' }}</span>
                    <span class="gem-fab-dot" x-show="mini && ($wire.pending || $wire.waiting || news)" style="display: none"
                        x-bind:class="($wire.pending || $wire.waiting) && 'is-busy'" x-bind:title="news ? 'Answer ready' : 'Answering'"></span>
                </button>
            @endif

            {{-- ───────────── Chat panel ─────────────
                 Always in the page and shown / hidden by `shown` above, so the
                 cross, Esc and the backdrop work at once — even while an
                 answer is still being worked out. --}}
                {{-- Over the whole window, as the lms-cover popups sit: the
                     panel runs the full height at the right, and the top bar
                     and the sidebar are dimmed and blurred with the page. --}}
                <div class="fixed inset-0 z-[9999] overflow-hidden {{ $gemPop ? 'gem-pop' : '' }} {{ $gemFab ? 'gem-sa' : '' }}" x-bind:class="{ 'gem-corner': corner, 'gem-wide': wide{{ $gemFab ? ", 'gem-still': still" : '' }} }" x-show="shown" style="display: none" {{ $gemFab ? 'data-ar-ignore' : '' }}>
                    {{-- The Super Admin's lies over the page without covering it. --}}
                    @unless ($gemFab)
                    <div class="gem-shade absolute inset-0 bg-black/[0.04] backdrop-blur-[1.5px]" x-on:click="hide()"></div>
                    @endunless
                    <div class="gem-box absolute top-0 right-0 bottom-0 w-full max-w-2xl bg-white shadow-2xl flex flex-col" x-on:click.stop>

                    @if ($gemFab)
                    {{-- Header: the name, then New chat, History, the size, put aside and close --}}
                    <div class="gem-head flex items-center border-b border-gray-200 flex-shrink-0">
                        <img src="{{ \App\Support\Platform::logoUrl() }}" alt="" width="18" height="18" class="object-contain flex-shrink-0">
                        <h2 class="gem-title flex-1 min-w-0 truncate">{{ $gemTitle }}</h2>
                        @unless ($unlimited)
                            <span data-ar-ignore class="text-[11px] text-gray-500 mr-1" title="Questions left today. Resets {{ $resetsAt }}.">{{ $remaining }}/{{ $dailyLimit }}</span>
                        @endunless
                        @if ($keeps)
                            <button type="button" class="gem-ico" wire:click="newChat" x-bind:disabled="$wire.pending" title="New chat" aria-label="New chat"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 5v14M5 12h14" /></svg></button>
                            <button type="button" class="gem-ico {{ $historyOpen ? 'is-on' : '' }}" wire:click="toggleHistory" x-bind:disabled="$wire.pending" title="History" aria-label="History" aria-pressed="{{ $historyOpen ? 'true' : 'false' }}"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 7v5l3 2M3.5 12a8.5 8.5 0 102.6-6.1M3.5 4v4h4" /></svg></button>
                        @elseif (count($messages))
                            <button type="button" class="gem-ico" x-on:click="clearChat()" x-show="! clearing" title="Clear chat" aria-label="Clear chat"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13" /></svg></button>
                        @endif
                        <button type="button" class="gem-ico gem-wider" x-on:click="wide = ! wide" x-bind:title="wide ? 'Smaller window' : 'Larger window'" title="Larger window" aria-label="Window size"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14 4h6v6M20 4l-7 7M10 20H4v-6M4 20l7-7" /></svg></button>
                        <button type="button" class="gem-ico" x-on:click="putAside()" title="Minimize" aria-label="Minimize"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18h12" /></svg></button>
                        <button type="button" class="gem-ico" x-on:click="hide()" title="Close" aria-label="Close"><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg></button>
                    </div>

                    {{-- The open chats, each a tab; × leaves a chat in History --}}
                    @if ($tabs->isNotEmpty())
                        <div class="gem-tabs">
                            @foreach ($tabs as $tab)
                                <div wire:key="gem-tab-{{ $tab->id }}" class="gem-tab {{ $tab->id === $chatId ? 'is-on' : '' }}"
                                    @if ($tab->id === $chatId) x-init="$el.scrollIntoView({ block: 'nearest', inline: 'nearest' })" @endif>
                                    <button type="button" wire:click="openChat({{ $tab->id }})" x-bind:disabled="$wire.pending" title="{{ $tab->title }}" @if ($tab->id === $chatId) aria-current="true" @endif>{{ $tab->title }}</button>
                                    <button type="button" wire:click="closeTab({{ $tab->id }})" x-bind:disabled="$wire.pending" title="Close tab" aria-label="Close tab"><svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg></button>
                                </div>
                            @endforeach
                            @if (! $chatId)
                                <div wire:key="gem-tab-new" class="gem-tab is-on"><button type="button" wire:click="newChat" aria-current="true">New chat</button></div>
                            @endif
                        </div>
                    @endif
                    <p class="gem-toast" role="status" x-show="toast" x-text="toast" style="display: none"></p>

                    {{-- History: every kept chat, the latest first --}}
                    @if ($historyOpen)
                        <div class="gem-past" wire:key="gem-past" x-data="{ find: '' }">
                            @if ($history->isEmpty())
                                <p class="gem-past-none">No chats yet. Ask something and it is kept here.</p>
                            @else
                                <input type="search" class="gem-past-find" x-model="find" placeholder="Search chats" aria-label="Search chats">
                                @foreach ($history as $past)
                                    <div wire:key="gem-past-{{ $past->id }}" class="gem-past-row {{ $past->id === $chatId ? 'is-on' : '' }}" data-name="{{ mb_strtolower($past->title) }}"
                                        x-data="{ sure: false }" x-show="$el.dataset.name.includes(find.trim().toLowerCase())" x-on:mouseleave="sure = false">
                                        <button type="button" wire:click="openChat({{ $past->id }})" title="{{ $past->title }}">
                                            <span>{{ $past->title }}</span>
                                            <small>{{ $past->updated_at?->isToday() ? $past->updated_at->format('g:i a') : ($past->updated_at?->isYesterday() ? 'Yesterday' : $past->updated_at?->format($past->updated_at->isCurrentYear() ? 'j M' : 'j M Y')) }}</small>
                                        </button>
                                        <button type="button" class="gem-past-del" x-bind:class="sure && 'is-sure'" aria-label="Delete chat"
                                            x-on:click="if (sure) { $wire.deleteChat({{ $past->id }}) } else { sure = true }">
                                            <span x-show="! sure"><svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13" /></svg></span>
                                            <span x-show="sure" style="display: none">Delete?</span>
                                        </button>
                                    </div>
                                @endforeach
                            @endif
                        </div>
                    @endif
                    @else
                    {{-- Header --}}
                    <div class="gem-head flex items-center gap-3 px-6 py-4 border-b border-gray-200 flex-shrink-0">
                        <img src="{{ \App\Support\Platform::logoUrl() }}" alt=""
                            width="36" height="36" class="w-9 h-9 object-contain flex-shrink-0">
                        <div class="min-w-0 flex-1">
                            <h2 class="gem-title text-lg font-semibold text-gray-900 leading-tight">{{ $gemTitle }}</h2>
                            {{-- One line does double duty: what the panel can see, and the
                                 last copy/download result, so a chip never acts silently. --}}
                            <p class="gem-sub text-xs mt-0.5 truncate">
                                <span x-show="! toast" class="text-gray-500">{{ config('gemini.brand', 'Super LMS') }} · {{ $scopeLabel }} data only</span>
                                <span x-show="toast" x-cloak x-text="toast" class="text-blue-600 font-medium"></span>
                            </p>
                        </div>
                        {{-- The day's shared allowance, at a glance. A role with
                             no cap gets no counter rather than a fake number. --}}
                        @if ($unlimited)
                            <span title="This login has no daily question limit."
                                class="text-xs font-semibold px-2 py-1 rounded-md flex-shrink-0 bg-emerald-50 text-emerald-700">
                                Unlimited
                            </span>
                        @else
                            {{-- data-ar-ignore: "Resets … (in N minutes)" changes every minute — not news for the page's auto-refresh. --}}
                            <span data-ar-ignore title="Questions left today, shared by every {{ $roleLabel }} login here. Resets {{ $resetsAt }}."
                                class="text-xs font-semibold px-2 py-1 rounded-md flex-shrink-0
                                       {{ $remaining === 0 ? 'bg-red-50 text-red-600' : ($remaining <= 5 ? 'bg-amber-50 text-amber-700' : 'bg-gray-100 text-gray-500') }}">
                                {{ $remaining }}/{{ $dailyLimit }}
                            </span>
                        @endif
                        @if (count($messages))
                            <button type="button" x-on:click="clearChat()" x-show="! clearing" title="Clear chat"
                                class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6M4 7h16M9 7V4a1 1 0 011-1h4a1 1 0 011 1v3" /></svg>
                            </button>
                        @endif
                        <button type="button" x-on:click="hide()" title="Close"
                            class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                        </button>
                    </div>

                    @endif

                    {{-- Stream --}}
                    <div x-ref="stream" x-init="scrollDown()" class="gem-stream {{ $historyOpen ? 'hidden' : '' }} flex-1 overflow-y-auto px-6 py-5 space-y-3 bg-gray-50">
                        @if (empty($messages))
                            <div class="gem-intro text-center pt-8 pb-4">
                                <p class="text-base font-semibold text-gray-700">{{ $gemFab ? 'Ask me anything' : ($gemPop ? 'Hi! Ask me anything' : 'Ask about your LMS data') }}</p>
                                <p class="text-xs text-gray-400 mt-1 px-6">{{ $gemFab ? ($readsPage ? 'About your schools, or the page you have open.' : 'About your schools, in English or Hindi.') : 'Students, fees, attendance, staff, certificates — type or speak, in English or Hindi.' }}</p>
                            </div>
                            {{-- Two-up: a single column of short prompts looked
                                 stranded once the panel got this wide. --}}
                            <div class="gem-sugs grid grid-cols-1 sm:grid-cols-2 gap-2">
                                @foreach ($suggestions as $i => $suggestion)
                                    <button type="button" wire:click="useSuggestion({{ $i }})"
                                        class="gem-sug w-full h-full text-left px-3.5 py-2.5 text-xs text-gray-700 bg-white border border-gray-200 rounded-lg hover:border-blue-300 hover:bg-blue-50/50">
                                        {{ $suggestion }}
                                    </button>
                                @endforeach
                            </div>
                        @endif

                        @foreach ($messages as $i => $message)
                            {{-- "Done — …" after a card: already on the card; kept in the
                                 chat only so Ask AI's next answer knows it was made. --}}
                            @if (isset($message['status']))
                                @continue
                            @endif
                            @if ($message['role'] === 'user')
                                <div wire:key="gm-{{ $i }}" data-gem-row x-show="! clearing" class="flex flex-col items-end">
                                    <div data-gem-bubble class="gem-user max-w-[85%] px-3 py-2 rounded-2xl rounded-br-sm bg-blue-600 text-white text-[13px] leading-relaxed whitespace-pre-wrap break-words">{{ $message['text'] }}</div>
                                    <div class="mt-1 flex items-center gap-1">
                                        <button type="button" class="gem-act" x-on:click="copyMessage($el)">Copy</button>
                                    </div>
                                </div>
                            @else
                                @php
                                    // What the bubble will actually contain decides which chips it
                                    // gets — no point offering "Download PDF" on a one-line answer.
                                    $rendered = $this->html($message['text']);
                                    $hasTable = str_contains($rendered, '<table');
                                    $hasImage = str_contains($rendered, '<img');
                                    $hasLink  = str_contains($rendered, '<a href');
                                @endphp
                                <div wire:key="gm-{{ $i }}" data-gem-row x-show="! clearing" class="flex flex-col items-start">
                                    <div data-gem-bubble class="gem-md gem-bot max-w-[90%] px-3 py-2 rounded-2xl rounded-bl-sm bg-white border border-gray-200 text-[13px] leading-relaxed text-gray-700 break-words overflow-x-auto">
                                        {!! $rendered !!}
                                    </div>
                                    <div class="mt-1 flex flex-wrap items-center gap-1">
                                        <button type="button" class="gem-act" x-on:click="copyMessage($el)">Copy</button>
                                        @if ($hasTable)
                                            <button type="button" class="gem-act" x-on:click="copyTable($el)">Copy table</button>
                                            <button type="button" class="gem-act" x-on:click="tablePdf($el)">Table PDF</button>
                                        @endif
                                        @if ($hasImage)
                                            <button type="button" class="gem-act" x-on:click="copyImage($el)">Copy image</button>
                                            <button type="button" class="gem-act" x-on:click="saveImages($el)">Save image</button>
                                        @endif
                                        @if ($hasLink)
                                            <button type="button" class="gem-act" x-on:click="copyLinks($el)">Copy link</button>
                                            <button type="button" class="gem-act" x-on:click="saveFiles($el)">Save file</button>
                                        @endif
                                    </div>

                                    {{-- A change Ask AI proposed (2026-12-23): what it will touch,
                                         and nothing happens until "Yes, do it" (LmsChanges). --}}
                                    @foreach ((array) ($message['changes'] ?? []) as $c => $card)
                                        @php $cardState = (string) ($card['state'] ?? 'waiting'); @endphp
                                        <div wire:key="gm-{{ $i }}-chg-{{ $c }}" class="gem-chg gem-chg-is-{{ $cardState }}">
                                            <div class="gem-chg-head">
                                                <span class="gem-chg-badge gem-chg-{{ $card['action'] ?? 'update' }}">{{ ['create' => 'Add', 'delete' => 'Delete'][$card['action'] ?? ''] ?? 'Change' }}</span>
                                                <div class="min-w-0">
                                                    <p class="gem-chg-title">{{ $card['title'] ?? '' }}</p>
                                                    @if (($card['school'] ?? '') !== '' && count((array) ($card['schools'] ?? [])) < 2)
                                                        <p class="gem-chg-sub">{{ $card['school'] }}</p>
                                                    @endif
                                                </div>
                                            </div>
                                            @if (($card['summary'] ?? '') !== '')
                                                <p class="gem-chg-sum">{{ $card['summary'] }}</p>
                                            @endif
                                            {{-- Where it goes: every school by name, never "several". --}}
                                            @if (count((array) ($card['schools'] ?? [])) > 1)
                                                <p class="gem-chg-cap">In these {{ count($card['schools']) }} schools</p>
                                                <ul class="gem-chg-schools">
                                                    @foreach ($card['schools'] as $name)<li>{{ $name }}</li>@endforeach
                                                </ul>
                                            @endif
                                            {{-- What it does: every record, every value, whole. Long lists open in full. --}}
                                            @if (! empty($card['items']))
                                                @php $itemCount = count($card['items']); @endphp
                                                <div x-data="{ all: false }">
                                                    <ol class="gem-chg-items">
                                                        @foreach ($card['items'] as $n => $item)
                                                            <li class="gem-chg-item" @if ($n >= 20) x-show="all" style="display: none" @endif>
                                                                @if (($item['name'] ?? '') !== '' || $itemCount > 1)
                                                                    <p class="gem-chg-name">
                                                                        @if ($itemCount > 1)<span>{{ $n + 1 }}.</span>@endif
                                                                        {{ $item['name'] ?? '' }}
                                                                        @if (($item['school'] ?? '') !== '')<small>{{ $item['school'] }}</small>@endif
                                                                    </p>
                                                                @endif
                                                                <dl>
                                                                    @foreach ((array) ($item['fields'] ?? []) as $f)
                                                                        <div>
                                                                            <dt>{{ $f['label'] ?? '' }}</dt>
                                                                            <dd>@if (array_key_exists('was', $f) && $f['was'] !== $f['now'])<del>{{ $f['was'] }}</del> <span class="gem-chg-to" aria-label="to">→</span> <ins>{{ $f['now'] }}</ins>@else{{ $f['now'] ?? '' }}@if (array_key_exists('was', $f)) <small>(same as now)</small>@endif @endif</dd>
                                                                        </div>
                                                                    @endforeach
                                                                </dl>
                                                            </li>
                                                        @endforeach
                                                    </ol>
                                                    @if ($itemCount > 20)
                                                        <button type="button" class="gem-chg-all" x-on:click="all = ! all" x-text="all ? 'Show fewer' : 'Show all {{ $itemCount }}'">Show all {{ $itemCount }}</button>
                                                    @endif
                                                </div>
                                                @if ((int) ($card['more'] ?? 0) > 0)
                                                    <p class="gem-chg-more">and {{ (int) $card['more'] }} more</p>
                                                @endif
                                            @endif
                                            @if (($card['note'] ?? '') !== '' && $cardState === 'waiting')
                                                <p class="gem-chg-note">{{ $card['note'] }}</p>
                                            @endif
                                            @if ($cardState === 'waiting')
                                                <div class="gem-chg-actions">
                                                    <button type="button" class="gem-chg-no" wire:click="rejectChange({{ $i }}, {{ $c }})"
                                                        wire:loading.attr="disabled" wire:target="approveChange,rejectChange">Cancel</button>
                                                    <button type="button" class="gem-chg-yes {{ ($card['action'] ?? '') === 'delete' ? 'gem-chg-yes-del' : '' }}"
                                                        wire:click="approveChange({{ $i }}, {{ $c }})"
                                                        wire:loading.attr="disabled" wire:target="approveChange,rejectChange">
                                                        <span wire:loading.remove wire:target="approveChange">Yes, do it</span>
                                                        <span wire:loading wire:target="approveChange">Working…</span>
                                                    </button>
                                                </div>
                                            @else
                                                <p class="gem-chg-state">{{ $card['result'] ?? '' }}</p>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        @endforeach

                        {{-- Asked on a page that was left; its answer is on its way, or never came --}}
                        @if ($waiting)
                            <div wire:poll.2s="checkAnswer" wire:key="gm-wait"></div>
                        @elseif ($unanswered)
                            <p class="gem-again">No answer came for this question. <button type="button" wire:click="retryAnswer">Ask again</button></p>
                        @endif

                        @if ($pending || $waiting)
                            <div x-show="! clearing" class="flex justify-start">
                                <div class="px-3 py-2.5 rounded-2xl rounded-bl-sm bg-white border border-gray-200 flex items-center gap-1">
                                    <span class="gem-dot w-1.5 h-1.5 rounded-full bg-gray-400"></span>
                                    <span class="gem-dot w-1.5 h-1.5 rounded-full bg-gray-400"></span>
                                    <span class="gem-dot w-1.5 h-1.5 rounded-full bg-gray-400"></span>
                                </div>
                            </div>
                        @endif

                        {{-- Keep the newest bubble in view after every render. --}}
                        <div x-init="scrollDown()" wire:key="gm-end-{{ count($messages) }}-{{ (int) $pending }}{{ $chatId ? '-' . $chatId : '' }}"></div>
                    </div>

                    {{-- Composer --}}
                    <div class="gem-composer {{ $historyOpen ? 'hidden' : '' }} border-t border-gray-200 px-6 py-3.5 flex-shrink-0 bg-white">
                        @if (! $unlimited && $remaining === 0)
                            {{-- Out of questions: say so, and say exactly when it comes back. --}}
                            <div class="flex items-start gap-2 px-3 py-2.5 bg-red-50 border border-red-200 rounded-xl">
                                <svg class="w-4 h-4 text-red-500 flex-shrink-0 mt-0.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M12 21a9 9 0 110-18 9 9 0 010 18z" /></svg>
                                <div class="min-w-0">
                                    <p class="text-xs font-semibold text-red-800">Daily limit reached</p>
                                    <p class="text-[11px] text-red-700 mt-0.5 leading-snug">
                                        All {{ $dailyLimit }} questions for the {{ $roleLabel }} logins of
                                        {{ $scopeLabel === 'This school' ? 'this school' : 'this panel' }} have been used today —
                                        the count is shared by everyone with this role.
                                        Resets <span data-ar-ignore class="font-semibold">{{ $resetsAt }}</span>.
                                    </p>
                                </div>
                            </div>
                        @else
                        <div class="flex items-end gap-2">
                            <textarea x-ref="input" wire:model="prompt" rows="1"
                                x-on:keydown.enter="if (!$event.shiftKey) { $event.preventDefault(); $wire.submit(); }"
                                x-bind:disabled="$wire.pending"
                                placeholder="{{ $readsPage ? 'Ask about this page…' : 'Ask about students, fees, attendance…' }}"
                                class="gem-input flex-1 resize-none max-h-28 px-3 py-2 border border-gray-300 rounded-xl text-[13px] focus:ring-1 focus:ring-blue-500 focus:border-blue-500 disabled:bg-gray-50"></textarea>

                            {{-- Copy the question you typed, before or after sending. --}}
                            <button type="button" x-on:click="copyInput()" title="Copy what you typed"
                                class="gem-tool w-9 h-9 flex items-center justify-center rounded-xl flex-shrink-0 bg-gray-100 text-gray-500 hover:bg-gray-200">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" /></svg>
                            </button>

                            <template x-if="supportsVoice">
                                <button type="button" x-on:click="toggleVoice()"
                                    x-bind:class="listening ? 'bg-red-600 text-white gem-listening' : 'bg-gray-100 text-gray-500 hover:bg-gray-200'"
                                    x-bind:title="listening ? 'Stop listening' : 'Speak your question'"
                                    class="w-9 h-9 flex items-center justify-center rounded-xl flex-shrink-0">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 15a3 3 0 003-3V6a3 3 0 10-6 0v6a3 3 0 003 3z" /><path stroke-linecap="round" stroke-linejoin="round" d="M19 11a7 7 0 01-14 0M12 18v3" /></svg>
                                </button>
                            </template>

                            <button type="button" wire:click="submit" wire:loading.attr="disabled" wire:target="submit,run"
                                class="gem-send w-9 h-9 flex items-center justify-center rounded-xl text-white flex-shrink-0 bg-blue-600 hover:bg-blue-700 disabled:opacity-50"
                                title="Send">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14M12 5l7 7-7 7" /></svg>
                            </button>
                        </div>
                        <p data-ar-ignore class="{{ $unlimited ? 'hidden' : '' }} mt-1.5 text-[10px] text-gray-400 text-center" x-show="!listening">
                            @if ($unlimited)
                                {{-- Nothing to count (2026-12-25) --}}
                            @else
                                {{ $remaining }} of {{ $dailyLimit }} questions left today · resets {{ $resetsAt }}
                            @endif
                        </p>
                        <p class="mt-1.5 text-[10px] text-red-500 text-center" x-show="listening" x-cloak>Listening… speak now</p>
                        @endif
                    </div>

                    </div>
                </div>

        </div>
    @endif
</div>
