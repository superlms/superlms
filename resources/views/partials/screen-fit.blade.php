{{-- Every page of both panels fits laptops, PCs and tablets (user's ask of
     2026-11-25: on a 14-inch laptop "some things get cut"). Measured on the
     real pages at 1024, 1280 and 1366 px: what overflowed was list tables a
     little wider than the screen, the chip rows and one table whose hidden
     label pushed its whole page sideways. CSS only, after the list theme;
     drop the include in layouts/app to undo it. Phones and
     tablets were gone through on 2026-12-21: resources/css/app.css ("safety
     net") has their rules for every panel, this file the list tables'. --}}
<style>
    /* A table's scroll box holds its own absolutely placed bits: a screen
       reader's label in a cell escaped it and made Boards' whole page scroll. */
    body.lms-ui #main-scroll .overflow-x-auto:has(> table) { position: relative; }

    /* ─── Tables: less room between columns on a laptop … ─── */
    @media (max-width: 1439px) {
        body.lms-ui #main-scroll table:not(.sk-table, .an-cmp, .border-separate) :is(th, td):not(:first-child):not(:last-child) { padding-left: 10px; padding-right: 10px; }
        body.lms-ui .and-table :is(th, td) { padding-left: 11px; padding-right: 11px; }
    }
    /* … and below 1366 px (a 14-inch laptop is 1280 px) a long value wraps
       onto a second line instead of pushing the table past the screen … */
    @media (max-width: 1365px) {
        body.lms-ui #main-scroll table:not(.sk-table, .an-cmp, .border-separate) :is(th, td):not(:first-child):not(:last-child) { padding-left: 8px; padding-right: 8px; }
        body.lms-ui #main-scroll table:not(.sk-table, .an-cmp, .border-separate) :is(th, td):is(.whitespace-nowrap, .truncate),
        body.lms-ui #main-scroll table:not(.sk-table, .an-cmp, .border-separate) td :is(.whitespace-nowrap, .truncate) { white-space: normal; text-overflow: clip; }
        body.lms-ui #main-scroll table:not(.sk-table, .an-cmp, .border-separate) th { white-space: normal; }
        body.lms-ui .and-table :is(th, td) { padding-left: 9px; padding-right: 9px; }
    }
    /* … and on a tablet the columns sit closer still. */
    @media (max-width: 1279px) {
        body.lms-ui #main-scroll table:not(.sk-table, .an-cmp, .border-separate) :is(th, td):not(:first-child):not(:last-child) { padding-left: 6px; padding-right: 6px; }
        body.lms-ui #main-scroll table:not(.sk-table, .an-cmp, .border-separate) :is(th, td):first-child { padding-left: 12px; }
        body.lms-ui #main-scroll table:not(.sk-table, .an-cmp, .border-separate) :is(th, td):last-child { padding-right: 12px; }
        body.lms-ui .and-table :is(th, td) { padding-left: 7px; padding-right: 7px; }
        /* Only here may a long word (an email) break inside itself. */
        body.lms-ui #main-scroll table:not(.sk-table, .an-cmp, .border-separate) td { overflow-wrap: anywhere; }
        /* … but never a badge's one word ("Act-iv-e"). */
        body.lms-ui #main-scroll table:not(.sk-table, .an-cmp, .border-separate) td span:is(.rounded-full, .rounded-md, .rounded) { overflow-wrap: normal; }
    }
    /* A tablet held upright (768 px, 515 of them beside the sidebar) is too
       narrow for a list of six or more columns: squeezed in, the names stood
       letter under letter. Such a list keeps a width it can be read at and its
       box scrolls it sideways (as on a phone); shorter lists fit as they are. */
    @media (min-width: 768px) and (max-width: 1023px) {
        body.lms-ui #main-scroll :not(td, th):has(> table:not(.sk-table, .an-cmp, .border-separate) th:nth-child(6)) { position: relative; overflow-x: auto; }
        body.lms-ui #main-scroll table:not(.sk-table, .an-cmp, .border-separate):not([class*="min-w-["]):has(th:nth-child(6)) { min-width: 800px; }
        body.lms-ui #main-scroll table:not(.sk-table, .an-cmp, .border-separate):not([class*="min-w-["]):has(th:nth-child(8)) { min-width: 940px; }
        /* It scrolls, so mobile numbers and emails stay whole. */
        body.lms-ui #main-scroll table:not(.sk-table, .an-cmp, .border-separate):has(th:nth-child(6)) td { overflow-wrap: break-word; }
    }

    /* ─── Chip rows (Analytics, Fee, Messaging …): a little tighter on a laptop
           so they stay on one row; on a tablet they take a second row rather
           than run off the edge. ─── */
    @media (max-width: 1365px) {
        body.lms-ui .an-chips { gap: 6px; }
        body.lms-ui .an-chip { padding: 0 12px; gap: 6px; font-size: 13px; }
        body.lms-ui .fee-chips { gap: 3px; }
        body.lms-ui .fee-chips .an-chip { padding: 0 7px; gap: 4px; font-size: 12.5px; }
    }
    @media (max-width: 1199px) {
        body.lms-ui .an-chips { flex-wrap: wrap; overflow-x: visible; }
    }

    /* ─── A header in Home's look whose buttons need a second line grows with
           them (School Data's stood over the title and out of the header). ─── */
    @media (min-width: 1024px) and (max-width: 1279px) {
        body.lms-ui #main-scroll .sa-home:not(.sk-ql) .sk-head { height: auto; min-height: var(--sa-head-h); padding-top: 6px; padding-bottom: 6px; }
        body.lms-ui #main-scroll .sa-home:not(.sk-ql) .sk-head .sk-title { flex-wrap: wrap; row-gap: 0; }
        body.lms-ui #main-scroll .sa-home:not(.sk-ql) .sk-head .sk-title p { white-space: normal; min-width: 0; }
    }
</style>
