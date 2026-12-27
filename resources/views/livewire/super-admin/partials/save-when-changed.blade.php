{{-- The attributes of the box around an edit tab: `changed` is true while
     something in it differs from what is saved, and its Save buttons are off
     until then (the server checks the same: Concerns/SavesOnlyChanges).
     $saved   — the saved values by property name
     $uploads — properties holding a just-picked file (any file is a change) --}}
x-data="{
    saved: @js($saved),
    uploads: @js($uploads ?? []),
    tidy(v) {
        if (v === null || v === undefined) return '';
        if (Array.isArray(v)) return v.map(i => this.tidy(i));
        if (typeof v === 'object') {
            return Object.keys(v).sort().reduce((o, k) => { const t = this.tidy(v[k]); if (t !== '') o[k] = t; return o; }, {});
        }
        return String(v).replace(/\r\n?/g, '\n');
    },
    get changed() {
        return this.uploads.some(k => this.$wire[k])
            || Object.keys(this.saved).some(k => JSON.stringify(this.tidy(this.saved[k])) !== JSON.stringify(this.tidy(this.$wire[k])));
    },
}"
