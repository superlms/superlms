{{-- Every pop-up of the Super Admin's and the school admin's panels
     (body.lms-ui) in one simple look (user's ask of 2026-12-27): a plain white
     card — the question or name on top, its line under it, then "Cancel" and
     the action as two equal pills. No coloured stage, no icon tile.

     The questions (deletes, wire:confirm) are drawn by partials.delete-confirm
     and Logout by the nav bar, both in these same measures; this is for the
     pop-ups that stay the page's own markup (Export, Edit Payment Date, Mark
     Paid, a code to type, …):
       .lms-pop       the card (inside its fixed overlay)
       .lms-pop-btns  its row of buttons: white = Cancel, red stays red,
                      any other `text-white` one is the main action (teal)
     CSS only; the accounts panel (no lms-ui) keeps its own classes. --}}
<style>
    body.lms-ui .fixed:has(> .lms-pop):not(:has(> .absolute.inset-0)),
    body.lms-ui .fixed:has(> .lms-pop) > .absolute.inset-0 { background: rgba(12,38,32,.3) !important; -webkit-backdrop-filter: blur(4px); backdrop-filter: blur(4px); }
    body.lms-ui .lms-pop { padding: 24px; border-radius: 22px !important; background: #fff; text-align: left; color: #0c2620;
        font-family: 'Geist', 'Segoe UI', system-ui, sans-serif; box-shadow: 0 30px 70px -28px rgba(12,38,32,.45); }
    /* A card with a header, a scrolling body and a footer of their own. */
    body.lms-ui .lms-pop.is-split { padding: 0; }
    body.lms-ui .lms-pop.is-split.flex-col { overflow: hidden; }
    body.lms-ui .lms-pop h3 { margin: 0; font-family: 'Plus Jakarta Sans', 'Geist', system-ui, sans-serif; font-size: 18px; font-weight: 700; letter-spacing: -.02em; line-height: 1.35; color: #0c2620; overflow-wrap: anywhere; }
    body.lms-ui .lms-pop h3 + p { margin-top: 4px; }
    body.lms-ui .lms-pop > p:not([class*="text-red"]) { font-size: 14px; line-height: 1.5; color: #6b7c76; }
    /* A pop-up moved to <body> is out of the page's field rules: its boxes the same pills. */
    body.lms-ui > .fixed > .lms-pop :is(select, input[type="text"], input[type="date"]) { min-height: 42px; padding-left: 16px; border-color: #d6dedb; border-radius: 999px; font-size: 14.5px; }
    body.lms-ui .lms-pop-btns { display: flex; gap: 10px; margin-top: 22px; }
    body.lms-ui .lms-pop.is-split .lms-pop-btns { margin-top: 0; }
    body.lms-ui .lms-pop-btns > button[class~="text-white"] { order: 1; }   /* the action always on the right */
    body.lms-ui .lms-pop-btns > button { flex: 1 1 0; min-width: 0; height: 42px; padding: 0 14px !important; border: 1px solid transparent; border-radius: 999px !important;
        font-size: 14.5px; font-weight: 500; line-height: 1; white-space: nowrap; text-align: center; cursor: pointer; transition: background .2s, border-color .2s; }
    body.lms-ui .lms-pop-btns > button:not([class~="text-white"]) { background: #fff; color: #0c2620; border-color: #e5eae8; }
    body.lms-ui .lms-pop-btns > button:not([class~="text-white"]):hover { background: #f6f9f8; border-color: #d6dedb; }
    body.lms-ui .lms-pop-btns > button[class~="text-white"] { background: #0d9488; }
    body.lms-ui .lms-pop-btns > button[class~="text-white"]:hover { background: #0f766e; }
    body.lms-ui .lms-pop-btns > button[class~="text-white"][class~="bg-red-600"] { background: #f0506e; }
    body.lms-ui .lms-pop-btns > button[class~="text-white"][class~="bg-red-600"]:hover { background: #e11d48; }
    @media (max-width: 480px) { body.lms-ui .lms-pop:not(.is-split) { padding: 20px; } }
    /* Two dates side by side on a phone: room for the whole year before the calendar icon. */
    @media (max-width: 480px) { body.lms-ui .lms-pop .grid-cols-2 input[type="date"] { padding-left: 12px !important; padding-right: 8px !important; font-size: 13px !important; } }
    body.lms-ui .lms-pop-btns > button:disabled { opacity: .55; }
    body.lms-ui .lms-pop-btns > button:focus-visible { outline: 2px solid #99e2d6; outline-offset: 2px; }
</style>
