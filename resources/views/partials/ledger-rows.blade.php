{{-- Both Ledgers' lists (Super Admin's, and the school's with the accounts
     panel's): every row is the same height whatever the entry says (user's ask
     of 2026-12-27) — a line never wraps; one too long for its column ends in
     "…" (whole under the pointer and on View). A name (.lg-line, --em from
     App\Support\OneLine) and an amount set smaller to stay whole instead. --}}
<style>
    .lg-cell { container-type: inline-size; }
    .lg-line { display: block; white-space: nowrap !important; overflow: hidden; text-overflow: ellipsis;
               line-height: 1.25rem; font-size: clamp(9px, calc(97cqi / var(--em)), 14px); }
    /* A name typed by hand: never tiny, cut with "…" instead. */
    .lg-line.is-hand { font-size: clamp(12px, calc(97cqi / var(--em)), 14px); }
    .lg-rows > tbody > tr > td:not([colspan]) { height: 60px; padding-top: 0 !important; padding-bottom: 0 !important; vertical-align: middle; }
    .lg-rows > tbody > tr > td:not([colspan], :last-child) { overflow: hidden; text-overflow: ellipsis; }
    .lg-rows > tbody > tr > td:not([colspan], :last-child),
    .lg-rows > tbody > tr > td:not([colspan], :last-child) :is(p, div, span) { white-space: nowrap !important; overflow-wrap: normal !important; word-break: normal !important; }
    .lg-rows > tbody > tr > td:not([colspan], :last-child) :is(p, div, span.block) { overflow: hidden; text-overflow: ellipsis !important; }
</style>
