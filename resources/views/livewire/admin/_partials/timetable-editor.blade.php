{{-- Filling in (or changing) a section's timetable — user's ask of 2026-12-25: clean cards that
     fit the screen, and one panel beside them where the period picked gets its subject and its
     teacher. A school has many teachers, so the panel's list is searched, not scrolled: the ones
     who teach the subject first, then the others who are free, the busy ones last (not pickable).
     Once a period has both, the next empty one opens by itself.

     Everything is drawn from data-tt (TimeTable::editorData()) and kept in the page until Save:
     edits['day|HH:MM|HH:MM'] = { subject_id, teacher_id }, only what was changed — what
     saveCells() has always taken. wire:ignore: a refresh of the page never undoes what is picked;
     each opening (and each class, section or type) is a new element, so it starts fresh.

     Uses $week, $editor, $isSimple, $layoutPending, $ttCols, $ttRows, $today, $hm, $clock. --}}
<div class="tt-ed" wire:ignore data-tt-editor data-tt="{{ json_encode($editor, JSON_UNESCAPED_UNICODE) }}"
    data-pending="{{ $layoutPending && $week['lessons'] > 0 ? '1' : '0' }}"
    x-data="{
        d: { cells: [], subjects: [], teachers: [], teaches: {}, where: {} },
        base: {}, edits: {}, at: null, part: 's', q: '', hi: 0, busy: false, pending: false, sheet: false, note: '',
        init() {
            this.d = JSON.parse(this.$el.dataset.tt);
            this.pending = this.$el.dataset.pending === '1';
            const base = {};
            this.d.cells.forEach(c => base[c.key] = { s: c.s, t: c.t });
            this.base = base;
            const first = this.d.cells.find(c => !c.s || !c.t) || this.d.cells[0];
            if (first) { this.at = first.key; this.part = first.s && !first.t ? 't' : 's'; }
        },
        get n() { return Object.keys(this.edits).length },
        get filled() { return this.d.cells.filter(c => this.val(c.key).s && this.val(c.key).t).length },
        get cell() { return this.d.cells.find(c => c.key === this.at) || null },
        val(k) {
            const b = this.base[k] || { s: 0, t: 0 }, e = this.edits[k] || {};
            return { s: 'subject_id' in e ? e.subject_id : b.s, t: 'teacher_id' in e ? e.teacher_id : b.t };
        },
        subject(id) { return this.d.subjects.find(x => x.id === id) || null },
        teacher(id) { return this.d.teachers.find(x => x.id === id) || null },
        subName(k) { const s = this.subject(this.val(k).s); return s ? s.name : (this.val(k).t ? 'Choose subject' : 'Add subject') },
        whoName(k) { const v = this.val(k), t = this.teacher(v.t); return t ? t.name : (v.s ? 'Choose teacher' : '') },
        half(k) { const v = this.val(k); return !v.s !== !v.t },
        look(id) { const s = this.subject(id); return s ? '--c:' + s.color : '' },
        glyph(id) { const s = this.subject(id); return s ? s.glyph : `<path d='M12 5v14M5 12h14'/>` },
        ini(name) { return name.trim().split(/\s+/).slice(0, 2).map(w => w[0]).join('').toUpperCase() },
        set(k, field, id) {
            const f = field === 's' ? 'subject_id' : 'teacher_id', e = Object.assign({}, this.edits[k] || {});
            if (id === (this.base[k] || {})[field]) delete e[f]; else e[f] = id;
            const all = Object.assign({}, this.edits);
            if (Object.keys(e).length) all[k] = e; else delete all[k];
            this.edits = all;
        },
        open(k, part) {
            this.at = k; this.note = '';
            this.part = part || (this.val(k).s ? 't' : 's');
            this.sheet = true;
            this.ready();
        },
        show(part) { this.part = part; this.ready() },
        ready() {
            this.q = ''; this.hi = 0;
            this.$nextTick(() => {
                if (this.$refs.list) this.$refs.list.scrollTop = 0;
                if (window.matchMedia('(min-width: 1024px) and (hover: hover)').matches && this.$refs.q) this.$refs.q.focus({ preventScroll: true });
            });
        },
        hit(name) {
            const q = this.q.trim().toLowerCase(), v = name.toLowerCase();
            return !q || v.startsWith(q) || v.split(/[\s.]+/).some(w => w.startsWith(q)) || (q.length > 2 && v.includes(q));
        },
        busyIn(k, id) {
            const w = (this.d.where[k] || {})[id];
            return w && w.clash && (this.base[k] || {}).t !== id ? w.clash : '';
        },
        get list() {
            const k = this.at, v = this.val(k), out = [];
            if (this.part === 's') {
                this.d.subjects.filter(s => this.hit(s.name)).forEach(s => out.push({ key: 's' + s.id, id: s.id, name: s.name, note: '', on: v.s === s.id }));
                return out;
            }
            const knows = this.d.teaches[v.s] || [], hits = this.d.teachers.filter(t => this.hit(t.name));
            const add = (title, rows, off) => rows.forEach((t, i) => out.push({
                key: 't' + t.id, id: t.id, name: t.name, img: t.image, on: v.t === t.id, off: off,
                head: i ? '' : title,
                note: off ? this.busyIn(k, t.id) : (((this.d.where[k] || {})[t.id] || {}).with ? 'with Sec ' + this.d.where[k][t.id].with : ''),
            }));
            const free = hits.filter(t => !this.busyIn(k, t.id)), mine = free.filter(t => knows.includes(t.id));
            const s = this.subject(v.s);
            add(s ? 'Teaches ' + s.name : '', mine, false);
            add(mine.length ? 'Other free teachers' : 'Free teachers', free.filter(t => !knows.includes(t.id)), false);
            add('Busy at this time', hits.filter(t => this.busyIn(k, t.id)), true);
            return out;
        },
        move(by) {
            const can = this.list.map((o, i) => o.off ? -1 : i).filter(i => i >= 0);
            if (!can.length) return;
            const now = can.indexOf(this.hi);
            this.hi = can[Math.max(0, Math.min(can.length - 1, (now < 0 ? 0 : now) + by))];
            this.$nextTick(() => { const el = this.$refs.list.querySelector('.is-at'); if (el) el.scrollIntoView({ block: 'nearest' }) });
        },
        enter() { const o = this.list[this.hi]; if (o && !o.off) this.choose(o.id) },
        choose(id) {
            const k = this.at, was = this.val(k), whole = !!(was.s && was.t);
            this.note = '';
            this.set(k, this.part, id);
            if (whole) return;
            const v = this.val(k);
            if (!v.t) return this.show('t');
            if (!v.s) return this.show('s');
            this.next();
        },
        next() {
            const all = this.d.cells, i = all.findIndex(c => c.key === this.at);
            const to = all.slice(i + 1).concat(all.slice(0, i)).find(c => { const v = this.val(c.key); return !v.s || !v.t });
            if (to) this.open(to.key); else { this.sheet = false; this.q = '' }
        },
        clear() { this.set(this.at, 's', 0); this.set(this.at, 't', 0); this.show('s') },
        everyDay() {
            const c = this.cell, v = this.val(this.at), left = [];
            this.d.cells.filter(x => x.slot === c.slot && x.key !== c.key).forEach(x => {
                if (v.t && this.busyIn(x.key, v.t)) { left.push(x.day); return }
                this.set(x.key, 's', v.s); this.set(x.key, 't', v.t);
            });
            this.note = left.length ? 'Not put on ' + left.join(', ') + ': the teacher is busy then.' : 'Put on every day.';
        },
        save() {
            if (this.busy) return;
            this.busy = true;
            this.$wire.saveCells(this.edits).then(ok => {
                if (!ok) return;
                const base = Object.assign({}, this.base);
                Object.keys(this.edits).forEach(k => base[k] = this.val(k));
                this.base = base; this.edits = {}; this.pending = false;
            }).finally(() => this.busy = false);
        },
    }"
    x-on:keydown.escape="sheet = false">

    <div class="tt-bar">
        <div class="tt-title">
            <h3>{{ $week['standard'] . ' · ' . $week['section'] }}</h3>
            <p>
                @if (empty($editSubjects))
                    No subjects in this section yet — add them under Classes → Subjects, then pick them here
                @else
                    <span x-text="filled + ' of ' + d.cells.length + ' periods filled'">{{ count($editor['cells']) }} periods</span>@if ($week['lessons'] === 0) · {{ $isSimple ? 'New simple timetable, the same every day' : 'New timetable' }}@elseif ($isSimple) · Simple — the same every day{{ $week['mixed'] ? '; Save makes each period the same on all six days' : '' }}@endif
                @endif
            </p>
        </div>
        <div class="tt-do">
            <button type="button" class="tt-btn" wire:click="cancelEditing">Cancel</button>
            {{-- Dull while there is nothing new to save; a timetable opened in the other type has its switch to save. --}}
            <button type="button" class="tt-btn is-main" x-on:click="save()" x-bind:disabled="busy || (!n && !pending)">
                <span x-text="busy ? 'Saving…' : (n ? 'Save (' + n + ')' : 'Save')">Save</span>
            </button>
        </div>
    </div>

    <div class="tt-work">
        @if ($isSimple)
            <div class="tt-cardbox">
                <div class="tt-cards" role="group" aria-label="Simple timetable" style="--n: {{ $ttCols }}; --rows: {{ $ttRows }}">
                    @foreach ($week['rows'] as $r)
                        @if ($r['type'] === 'lunch')
                            <div class="tt-break"><span>Lunch break, {{ $hm($r['start']) }} – {{ $hm($r['end']) }}</span></div>
                        @else
                            @php
                                $k   = '0|' . $r['start'] . '|' . $r['end'];
                                $cur = $r['one'] ?? null;
                            @endphp
                            <button type="button" class="tt-card" data-tt-cell="{{ $k }}" x-on:click="open('{{ $k }}')"
                                x-bind:class="{ 'is-on': at === '{{ $k }}', 'is-new': !val('{{ $k }}').s && !val('{{ $k }}').t, 'is-half': half('{{ $k }}') }">
                                <span class="tt-card-in">
                                    <span class="tt-card-top">
                                        <span class="tt-tile" x-bind:class="{ 'is-none': !val('{{ $k }}').s }" x-bind:style="look(val('{{ $k }}').s)">
                                            <svg viewBox="0 0 24 24" aria-hidden="true" x-html="glyph(val('{{ $k }}').s)"></svg>
                                        </span>
                                        <span class="tt-when"><b>{{ $r['no'] ? 'Period ' . $r['no'] : 'Period –' }}</b> <span>{{ $hm($r['start']) }} – {{ $hm($r['end']) }}</span></span>
                                    </span>
                                    <span class="tt-name" x-text="subName('{{ $k }}')">{{ $cur['subject'] ?? 'Add subject' }}</span>
                                    <span class="tt-by"><span x-text="whoName('{{ $k }}')">{{ $cur['teacher'] ?? '' }}</span></span>
                                </span>
                            </button>
                        @endif
                    @endforeach
                </div>
            </div>
        @else
            <div class="tt-sheet tt-box">
                <div class="tt-grid is-edit" role="group" aria-label="Weekly timetable"
                    style="--tt-cols: minmax(104px, .62fr) repeat({{ count($week['days']) }}, minmax(0, 1fr)); --tt-rows: {{ $ttRows }}; min-width: {{ 104 + count($week['days']) * 98 }}px">
                    <div class="tt-row">
                        <div class="tt-h">Period</div>
                        @foreach ($week['days'] as $d)
                            <div class="tt-h {{ $d === $today ? 'is-today' : '' }}">{{ $daysOfWeekFull[$d] }}</div>
                        @endforeach
                    </div>
                    @foreach ($week['rows'] as $r)
                        @if ($r['type'] === 'lunch')
                            <div class="tt-lunch-bar">Lunch break, {{ $hm($r['start']) }} – {{ $hm($r['end']) }}</div>
                        @else
                            <div class="tt-row">
                                <div class="tt-time">
                                    <span class="tt-no">{{ $r['no'] ? 'Period ' . $r['no'] : 'Period –' }}</span>
                                    <span class="tt-tm" title="{{ $clock($r['start']) }} – {{ $clock($r['end']) }}">{{ $hm($r['start']) }} – {{ $hm($r['end']) }}</span>
                                </div>
                                @foreach ($week['days'] as $d)
                                    @php
                                        $k   = $d . '|' . $r['start'] . '|' . $r['end'];
                                        $cur = ($r['cells'][$d] ?? [])[0] ?? null;
                                    @endphp
                                    <div class="tt-slot {{ $d === $today ? 'is-today' : '' }}">
                                        <button type="button" class="tt-cell" data-tt-cell="{{ $k }}" x-on:click="open('{{ $k }}')"
                                            aria-label="{{ $daysOfWeekFull[$d] }}, {{ $r['no'] ? 'Period ' . $r['no'] : $r['start'] }}"
                                            x-bind:class="{ 'is-on': at === '{{ $k }}', 'is-new': !val('{{ $k }}').s && !val('{{ $k }}').t, 'is-half': half('{{ $k }}'), 'is-changed': !!edits['{{ $k }}'] }">
                                            <span class="tt-sub"><i class="tt-dot" x-show="val('{{ $k }}').s" x-bind:style="look(val('{{ $k }}').s)"></i><span x-text="val('{{ $k }}').s || val('{{ $k }}').t ? subName('{{ $k }}') : '+'">{{ $cur['subject'] ?? '+' }}</span></span>
                                            <span class="tt-who" x-text="whoName('{{ $k }}')">{{ $cur['teacher'] ?? '' }}</span>
                                        </button>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    @endforeach
                </div>
            </div>
        @endif

        {{-- The panel: the period picked, its subject and teacher, and the list to pick from.
             Beside the timetable; on a phone or tablet a sheet from the bottom. --}}
        <div class="tt-shade" x-show="sheet" x-cloak x-transition.opacity x-on:click="sheet = false"></div>
        <aside class="tt-side" x-bind:class="{ 'is-open': sheet }" aria-label="Subject and teacher of the period">
            <div class="tt-side-head">
                <div>
                    <h4 x-text="cell ? cell.name : ''"></h4>
                    <p x-text="cell ? cell.time : ''"></p>
                </div>
                <button type="button" class="tt-x" x-on:click="sheet = false" aria-label="Close">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>
            <div class="tt-parts">
                <button type="button" class="tt-part" x-on:click="show('s')" x-bind:class="{ 'is-on': part === 's' }" x-bind:aria-pressed="part === 's'">
                    <small>Subject</small><span x-text="at && subject(val(at).s) ? subject(val(at).s).name : 'Choose'" x-bind:class="{ 'is-none': !at || !val(at).s }"></span>
                </button>
                <button type="button" class="tt-part" x-on:click="show('t')" x-bind:class="{ 'is-on': part === 't' }" x-bind:aria-pressed="part === 't'">
                    <small>Teacher</small><span x-text="at && teacher(val(at).t) ? teacher(val(at).t).name : 'Choose'" x-bind:class="{ 'is-none': !at || !val(at).t }"></span>
                </button>
            </div>
            <label class="tt-find">
                <svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.5"/><path d="M16 16l4 4"/></svg>
                <input type="text" x-ref="q" x-model="q" autocomplete="off" x-on:input="hi = 0"
                    x-bind:placeholder="part === 's' ? 'Search subject' : 'Search ' + d.teachers.length + ' teachers'" aria-label="Search"
                    x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)" x-on:keydown.enter.prevent="enter()">
            </label>
            <div class="tt-list" x-ref="list">
                <template x-for="(o, i) in list" x-bind:key="o.key">
                    <div>
                        <p class="tt-group" x-show="o.head" x-text="o.head"></p>
                        <button type="button" class="tt-opt" x-on:click="choose(o.id)" x-bind:disabled="!!o.off"
                            x-bind:class="{ 'is-at': i === hi && !o.off, 'is-on': o.on }" x-bind:aria-pressed="o.on">
                            <template x-if="part === 's'"><span class="tt-tile" x-bind:style="look(o.id)"><svg viewBox="0 0 24 24" aria-hidden="true" x-html="glyph(o.id)"></svg></span></template>
                            <template x-if="part === 't' && o.img"><img class="tt-avi" x-bind:src="o.img" alt="" loading="lazy"></template>
                            <template x-if="part === 't' && !o.img"><span class="tt-avi is-ini" aria-hidden="true" x-text="ini(o.name)"></span></template>
                            <span class="tt-opt-name" x-text="o.name"></span>
                            <small x-show="o.note" x-text="o.note" x-bind:class="{ 'is-busy': o.off }"></small>
                            <svg class="tt-tick" x-show="o.on" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.500l4.500 4.500L19 7.500"/></svg>
                        </button>
                    </div>
                </template>
                <p class="tt-group" x-show="!list.length" x-text="part === 's' && !d.subjects.length ? 'No subjects in this section yet. Add them under Classes → Subjects.' : 'No match'"></p>
            </div>
            <div class="tt-side-foot">
                <p x-show="note" x-text="note" role="status"></p>
                <button type="button" class="tt-btn" x-show="at && (val(at).s || val(at).t)" x-on:click="clear()">Clear</button>
                @unless ($isSimple)
                    <button type="button" class="tt-btn is-soft" x-show="at && val(at).s && val(at).t" x-on:click="everyDay()">Same on all days</button>
                @endunless
            </div>
        </aside>
    </div>
</div>
