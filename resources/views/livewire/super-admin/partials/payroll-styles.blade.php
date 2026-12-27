{{-- Payroll's cards (2026-12-26): the employee cards, Salary Account, a month's
     own screen and Documents. Soft white cards in the panel's teal and type. --}}
@once
<style>
    .pr { font-family: 'Geist', 'Segoe UI', system-ui, sans-serif; color: #2b433b; }
    .pr-grid { display: grid; gap: 14px; grid-template-columns: repeat(auto-fill, minmax(min(100%, 236px), 1fr)); }
    .pr-two { display: grid; gap: 16px; } @media (min-width: 900px) { .pr-two { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .pr-card { min-width: 0; background: #fff; border: 1px solid #e6ecea; border-radius: 20px; box-shadow: 0 1px 2px rgba(12,38,32,.03), 0 16px 34px -30px rgba(12,38,32,.35); }
    button.pr-card, .pr-card.go { text-align: left; cursor: pointer; transition: transform .2s, border-color .2s, box-shadow .2s; }
    button.pr-card:hover, .pr-card.go:hover { transform: translateY(-2px); border-color: #b1e6db; box-shadow: 0 22px 38px -26px rgba(12,38,32,.42); }
    button.pr-card:focus-visible { outline: 2px solid #0d9488; outline-offset: 2px; }

    .pr-face { width: 84px; height: 84px; border-radius: 999px; object-fit: cover; background: #e8f6f2; color: #0f766e; font-size: 30px; font-weight: 700; display: flex; align-items: center; justify-content: center; flex: none; border: 4px solid #fff; box-shadow: 0 8px 20px -10px rgba(12,38,32,.45); }
    .pr-face.md { width: 56px; height: 56px; font-size: 20px; border-width: 3px; } .pr-face.sm { width: 36px; height: 36px; font-size: 13px; border-width: 2px; box-shadow: none; }

    /* An employee: photo on top, then who they are, how to reach them and their pay. */
    .pr-emp { display: flex; flex-direction: column; align-items: center; text-align: center; overflow: hidden; }
    .pr-emp-top { align-self: stretch; height: 58px; margin-bottom: -46px; background: linear-gradient(120deg, #e2f5f0, #f3fbf9); }
    .pr-emp h3 { margin-top: 10px; padding: 0 14px; font-size: 16px; line-height: 1.25; font-weight: 700; letter-spacing: -.02em; color: #0c2620; overflow-wrap: anywhere; }
    .pr-emp .role { padding: 2px 14px 0; font-size: 12.5px; color: #6b7c76; }
    .pr-reach { margin: 10px 0 14px; padding: 0 14px; display: grid; gap: 4px; justify-items: center; font-size: 12.5px; color: #44544f; max-width: 100%; }
    .pr-reach p { display: flex; align-items: center; gap: 6px; max-width: 100%; min-width: 0; } .pr-reach span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; } .pr-reach svg { width: 14px; height: 14px; color: #0d9488; flex: none; }
    .pr-pay { align-self: stretch; margin: 14px 14px 0; display: grid; grid-template-columns: 1fr 1fr; }
    .pr-pay > div { padding: 4px 6px; min-width: 0; }
    .pr-pay p { font-size: 11px; color: #7b8b85; } .pr-pay b { display: block; margin-top: 1px; font-size: 15.5px; font-weight: 700; color: #0c2620; font-variant-numeric: tabular-nums; }
    .pr-view { align-self: stretch; margin: 12px 14px 14px; height: 38px; border-radius: 999px; background: #e8f6f2; color: #0f766e; font-size: 13.5px; font-weight: 600; transition: background-color .2s, color .2s; }
    .pr-view:hover { background: #0d9488; color: #fff; }

    /* A titled card of label / value lines. */
    .pr-h { display: flex; align-items: center; gap: 10px; padding: 16px 18px 12px; } .pr-h > svg { width: 34px; height: 34px; padding: 8px; border-radius: 11px; background: #e8f6f2; color: #0f766e; flex: none; }
    .pr-h h3 { font-size: 15px; font-weight: 700; letter-spacing: -.015em; color: #0c2620; } .pr-h small { display: block; font-size: 12px; color: #7b8b85; font-weight: 400; letter-spacing: 0; } .pr-h > :last-child:not(:first-child):not(div:nth-child(2)) { margin-left: auto; }
    .pr-dl { padding: 0 18px 14px; } .pr-dl > div { display: flex; justify-content: space-between; gap: 16px; padding: 9px 0; font-size: 13.5px; border-top: 1px solid #f0f4f2; }
    .pr-dl dt { color: #7b8b85; flex: none; } .pr-dl dd { font-weight: 600; color: #1d352d; text-align: right; min-width: 0; overflow-wrap: anywhere; font-variant-numeric: tabular-nums; }
    .pr-dl .sum { border-top: 1px solid #d9e4e0; } .pr-dl .sum dt { color: #0c2620; font-weight: 600; } .pr-dl .sum dd { font-size: 16px; font-weight: 700; color: #0f766e; } .pr-dl .cut { color: #dc2626; }

    /* Months. */
    .pr-mon { display: block; width: 100%; padding: 16px; } .pr-mon header { display: flex; align-items: flex-start; justify-content: space-between; gap: 8px; }
    .pr-mon h4 { font-size: 15px; font-weight: 700; color: #0c2620; letter-spacing: -.015em; } .pr-mon small { font-size: 11.5px; color: #7b8b85; }
    .pr-mon .big { margin-top: 12px; font-size: 23px; line-height: 1.1; font-weight: 700; letter-spacing: -.03em; color: #0c2620; font-variant-numeric: tabular-nums; }
    .pr-mon .line { margin-top: 3px; font-size: 12px; color: #6b7c76; font-variant-numeric: tabular-nums; }
    .pr-bar { height: 6px; margin-top: 12px; border-radius: 999px; background: #edf1f0; overflow: hidden; } .pr-bar i { display: block; height: 100%; border-radius: 999px; background: #0d9488; }
    .pr-tag { display: inline-flex; align-items: center; height: 24px; padding: 0 10px; border-radius: 999px; font-size: 11.5px; font-weight: 600; white-space: nowrap; background: #f1f4f3; color: #6b7c76; }
    .pr-tag.ok { background: #e6f7ef; color: #047857; } .pr-tag.warn { background: #fff4e0; color: #b45309; } .pr-tag.bad { background: #fdecec; color: #dc2626; }

    .pr-kpis { display: grid; gap: 12px; grid-template-columns: repeat(2, minmax(0, 1fr)); } @media (min-width: 900px) { .pr-kpis { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
    .pr-kpi { padding: 14px 16px; } .pr-kpi p { font-size: 12.5px; color: #7b8b85; } .pr-kpi b { display: block; margin-top: 3px; font-size: 21px; font-weight: 700; letter-spacing: -.025em; color: #0c2620; font-variant-numeric: tabular-nums; }

    /* A month's attendance. */
    .pr-att { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; padding: 0 18px 12px; } .pr-att div { padding: 9px 4px; border-radius: 12px; background: #f5faf8; text-align: center; font-size: 11.5px; color: #6b7c76; } .pr-att b { display: block; font-size: 18px; font-weight: 700; color: #0c2620; }
    .pr-cal { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 5px; padding: 0 18px 16px; text-align: center; font-size: 12px; } .pr-cal b { font-size: 11px; font-weight: 600; color: #95a39e; padding-bottom: 2px; }
    .pr-cal i { font-style: normal; height: 30px; display: grid; place-items: center; border-radius: 9px; background: #f4f6f5; color: #95a39e; font-variant-numeric: tabular-nums; }
    .pr-cal .present { background: #dff3ee; color: #0f766e; font-weight: 600; } .pr-cal .absent { background: #fde4e4; color: #dc2626; font-weight: 600; } .pr-cal .half_day { background: #fff0d4; color: #b45309; font-weight: 600; } .pr-cal .leave { background: #e4edfd; color: #2563eb; font-weight: 600; } .pr-cal .holiday { background: #eceff0; color: #55645f; }

    .pr-btn { display: inline-flex; align-items: center; justify-content: center; gap: 7px; height: 38px; padding: 0 16px; border-radius: 999px; background: #0d9488; color: #fff; font-size: 13.5px; font-weight: 600; white-space: nowrap; } .pr-btn:hover { background: #0f766e; } .pr-btn svg { width: 16px; height: 16px; }
    .pr-btn.soft { background: #e8f6f2; color: #0f766e; } .pr-btn.soft:hover { background: #cfeee6; } .pr-btn.del { background: #fdecec; color: #dc2626; } .pr-btn.del:hover { background: #fbd5d5; }
    .pr-in { width: 100%; min-width: 0; height: 38px; padding: 0 12px; border: 1px solid #dfe7e4; border-radius: 10px; font-size: 13.5px; background: #fff; } .pr-in:focus { outline: none; border-color: #0d9488; box-shadow: 0 0 0 3px rgba(13,148,136,.14); }
    .pr-row { display: grid; grid-template-columns: minmax(0, 1fr) 128px 28px; gap: 8px; align-items: center; } .pr-x { width: 28px; height: 28px; display: grid; place-items: center; border-radius: 999px; color: #95a39e; } .pr-x:hover { background: #fdecec; color: #dc2626; } .pr-x svg { width: 15px; height: 15px; }

    .pr-doc { display: flex; flex-direction: column; overflow: hidden; } .pr-doc .pic { height: 128px; display: grid; place-items: center; background: #f1f8f6; color: #0f766e; font-size: 18px; font-weight: 700; letter-spacing: .04em; } .pr-doc .pic img { width: 100%; height: 128px; object-fit: cover; }
    .pr-doc h4 { padding: 12px 14px 0; font-size: 14px; font-weight: 600; color: #0c2620; overflow-wrap: anywhere; } .pr-doc p { padding: 2px 14px 0; font-size: 12px; color: #7b8b85; } .pr-doc .acts { display: flex; gap: 6px; padding: 10px 12px 12px; margin-top: auto; }
    .pr-ic { width: 34px; height: 34px; display: grid; place-items: center; border-radius: 999px; background: #e8f6f2; color: #0f766e; } .pr-ic:hover { background: #cfeee6; } .pr-ic svg { width: 16px; height: 16px; } .pr-ic.del { background: #fdecec; color: #dc2626; margin-left: auto; }
    .pr-day { cursor: pointer; } .pr-day span { display: grid; place-items: center; height: 38px; min-width: 54px; padding: 0 12px; border: 1px solid #dfe7e4; border-radius: 999px; background: #fff; font-size: 13px; font-weight: 500; color: #6b7c76; }
    .pr-day input:checked + span { background: #0d9488; border-color: #0d9488; color: #fff; font-weight: 600; } .pr-day input:focus-visible + span { outline: 2px solid #0d9488; outline-offset: 2px; }
    .pr-pick { height: 42px; border: 1px solid #dfe7e4; border-radius: 12px; background: #fff; font-size: 14px; font-weight: 600; color: #6b7c76; } .pr-pick.on { background: #e8f6f2; border-color: #0d9488; color: #0f766e; }

    /* A day's attendance, everyone in a list. */
    .pr-list { overflow-x: auto; } .pr-list table { width: 100%; min-width: 640px; border-collapse: collapse; }
    .pr-list th { padding: 11px 16px; font-size: 12px; font-weight: 600; color: #7b8b85; text-align: left; border-bottom: 1px solid #eef2f0; white-space: nowrap; }
    .pr-list td { padding: 11px 16px; font-size: 13.5px; border-bottom: 1px solid #f2f6f4; vertical-align: middle; font-variant-numeric: tabular-nums; } .pr-list tbody tr:last-child td { border-bottom: 0; }
    .pr-list tbody tr { cursor: pointer; } .pr-list tbody tr:hover { background: #f8fbfa; } .pr-list td b { color: #0c2620; font-weight: 600; } .pr-list small { display: block; font-size: 12px; color: #7b8b85; }
    .pr-list .no { color: #a9b5b1; }

    /* 2026-12-27: lists that open, the pay card and the codes. */
    .pr-three { display: grid; gap: 18px; } @media (min-width: 1100px) { .pr-three { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    .pr-three > section { display: flex; flex-direction: column; }
    .pr-ic[disabled] { opacity: .4; cursor: not-allowed; background: #f1f4f3; color: #95a39e; }
    .pr-list .n { text-align: right; white-space: nowrap; } .pr-list.still tbody tr { cursor: default; } .pr-list .acts { display: flex; justify-content: flex-end; gap: 8px; }
    .pr-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; padding: 0 20px 16px; } .pr-stats div { padding: 11px 12px; border-radius: 14px; background: #f6f8f7; } .pr-stats span { display: flex; align-items: center; gap: 6px; font-size: 12px; color: #6b7c76; white-space: nowrap; }
    .pr-stats span::before { content: ''; width: 7px; height: 7px; border-radius: 9px; background: var(--dot, #cbd5d1); flex: none; } .pr-stats b { display: block; margin-top: 3px; font-size: 20px; line-height: 1.2; font-weight: 700; color: #0c2620; font-variant-numeric: tabular-nums; }
    .pr-month { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 6px; padding: 0 20px 14px; text-align: center; font-size: 13px; font-variant-numeric: tabular-nums; } .pr-month b { font-size: 11.5px; font-weight: 600; color: #95a39e; }
    .pr-month i { font-style: normal; height: 36px; display: grid; place-items: center; border-radius: 10px; background: #f6f8f7; color: #8b9893; }
    .pr-month .present { background: #dff3ee; color: #0f766e; font-weight: 600; } .pr-month .absent { background: #fde4e4; color: #dc2626; font-weight: 600; } .pr-month .half_day { background: #fff0d4; color: #b45309; font-weight: 600; } .pr-month .leave { background: #e4edfd; color: #2563eb; font-weight: 600; } .pr-month .holiday { background: #e9edeb; color: #55645f; }
    .pr-steps { display: flex; flex-wrap: wrap; gap: 8px 20px; } .pr-steps li { display: flex; align-items: center; gap: 8px; font-size: 13px; color: #6b7c76; } .pr-steps i { width: 22px; height: 22px; display: grid; place-items: center; border-radius: 99px; background: #e8f6f2; color: #0f766e; font-style: normal; font-size: 12px; font-weight: 700; } .pr-steps .on { color: #0c2620; font-weight: 600; } .pr-steps .on i { background: #0d9488; color: #fff; }
    .pr-otp { padding: 14px 16px; border: 1px solid #e3ebe8; border-radius: 16px; } .pr-otp.done { background: #f1faf7; border-color: #bfe7dd; }
    .pr-code { flex: 1; min-width: 0; height: 44px; border: 1px solid #d6dedb; border-radius: 12px; text-align: center; font-size: 18px; font-weight: 600; letter-spacing: .4em; } .pr-code:focus { outline: none; border-color: #0d9488; box-shadow: 0 0 0 3px rgba(13,148,136,.14); }
    .pr-file { display: flex; align-items: center; gap: 10px; height: 44px; padding: 0 14px; border: 1px dashed #b9cbc5; border-radius: 12px; font-size: 13.5px; color: #44544f; cursor: pointer; background: #fbfdfc; } .pr-file:hover { border-color: #0d9488; background: #f1faf7; } .pr-file:focus-within { outline: 2px solid #0d9488; outline-offset: 2px; } .pr-file svg { width: 17px; height: 17px; color: #0d9488; flex: none; } .pr-file span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .pr-plus { width: 40px; height: 40px; display: grid; place-items: center; border-radius: 99px; background: #0d9488; color: #fff; } .pr-plus:hover { background: #0f766e; } .pr-plus:disabled { opacity: .4; } .pr-plus svg { width: 20px; height: 20px; }

    /* One day's attendance: the figures in one line, then everyone, two to a row. */
    .pr-figs { display: grid; grid-template-columns: repeat(auto-fit, minmax(104px, 1fr)); padding: 4px 8px 14px; } .pr-figs div { padding: 2px 12px; min-width: 0; } .pr-figs div + div { border-left: 1px solid #eef2f0; }
    .pr-figs dt { display: flex; align-items: center; gap: 6px; font-size: 12.5px; color: #6b7c76; white-space: nowrap; } .pr-figs .pr-spot::before { content: ''; width: 7px; height: 7px; border-radius: 9px; background: var(--dot); flex: none; }
    .pr-figs dd { margin-top: 1px; font-size: 19px; line-height: 1.25; font-weight: 700; color: #0c2620; font-variant-numeric: tabular-nums; }
    @media (max-width: 640px) { .pr-figs { grid-template-columns: repeat(4, minmax(0, 1fr)); row-gap: 10px; } .pr-figs div { padding: 0 8px; } .pr-figs div:nth-child(4n + 1) { border-left: 0; } .pr-figs dt { font-size: 11.5px; gap: 4px; } }
    .pr-roll { min-width: 520px; display: grid; }
    .pr-roll .row { display: grid; grid-template-columns: 44px minmax(0, 1fr) 88px 84px 84px; align-items: center; width: 100%; padding: 10px 8px 10px 0; border-top: 1px solid #eef2f0; text-align: left; font-size: 13.5px; color: #44544f; font-variant-numeric: tabular-nums; }
    .pr-roll .row > span { padding: 0 6px; min-width: 0; } .pr-roll .row > span:first-child { padding-left: 20px; }
    .pr-roll .head { padding-block: 11px; background: #f8faf9; font-size: 12px; font-weight: 600; color: #7b8b85; } .pr-roll .second { display: none; }
    .pr-roll button.row:hover { background: #f8fbfa; } .pr-roll button.row:focus-visible { outline: 2px solid #0d9488; outline-offset: -2px; }
    .pr-roll b { font-weight: 600; color: #0c2620; } .pr-roll small { font-size: 12px; color: #7b8b85; } .pr-roll .no { color: #95a39e; } .pr-roll .bad { color: #dc2626; font-weight: 500; } .pr-roll .late { color: #b45309; } .pr-roll .still { display: none; }
    @media (min-width: 1200px) { .pr-roll.two { grid-template-columns: repeat(2, minmax(0, 1fr)); } .pr-roll.two .second, .pr-roll.two .still { display: grid; } .pr-roll.two > :nth-child(even) { border-left: 1px solid #e6ecea; } }

    /* Analytics: Highest Salaries, a line a person. */
    .pr-top { display: grid; grid-template-columns: 18px 36px minmax(0, 210px) minmax(0, 1fr) 96px; align-items: center; gap: 12px; width: 100%; padding: 11px 0; text-align: left; } .pr-top:focus-visible { outline: 2px solid #0d9488; outline-offset: 2px; }
    .pr-top .no { font-size: 13px; color: #95a39e; font-variant-numeric: tabular-nums; } .pr-top b, .pr-top small { display: block; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; } .pr-top b { font-size: 14px; font-weight: 600; color: #0c2620; } .pr-top small { font-size: 12px; color: #7b8b85; }
    .pr-top:hover .who b { color: #0f766e; } .pr-top .bar { height: 6px; border-radius: 99px; background: #eef3f1; overflow: hidden; } .pr-top .bar i { display: block; height: 100%; border-radius: 99px; background: #0d9488; } .pr-top .pay { text-align: right; font-variant-numeric: tabular-nums; }
    @media (max-width: 640px) { .pr-top { grid-template-columns: 14px 36px minmax(0, 1fr) auto; row-gap: 8px; } .pr-top .bar { grid-area: 2 / 3 / 3 / 5; } }

    /* The View's split: small round boxes. Add Documents: a line a document. */
    .pr-split .pr-row { grid-template-columns: minmax(0, 1fr) 112px 28px; } .pr-split .pr-in { height: 32px; min-height: 0; padding: 0 14px; border-radius: 999px; font-size: 13px; }
    .pr-docs .one { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; align-items: start; padding: 14px 0; } .pr-docs .one.many { grid-template-columns: repeat(2, minmax(0, 1fr)) 28px; } .pr-docs .one:first-child { padding-top: 0; } .pr-docs .one + .one { border-top: 1px solid #e6ecea; }
    .pr-docs .pr-in, .pr-docs .pr-file { height: 38px; min-height: 0; padding: 0 14px; border-radius: 999px; font-size: 13px; } .pr-docs .pr-x { margin-top: 5px; }
    @media (max-width: 480px) { .pr-docs .one { grid-template-columns: minmax(0, 1fr); } .pr-docs .one.many { grid-template-columns: minmax(0, 1fr) 28px; } .pr-docs .one.many > div { grid-column: 1; } .pr-docs .one.many > .pr-x { grid-area: 1 / 2; } }

    /* Label : value, no lines between. */
    .pr-says > div { display: grid; grid-template-columns: 128px 10px minmax(0, 1fr); gap: 10px; padding: 7px 0; font-size: 14px; } .pr-says > div::before { content: ':'; grid-area: 1 / 2; color: #95a39e; }
    .pr-says dt { grid-area: 1 / 1; color: #6b7c76; } .pr-says dd { grid-area: 1 / 3; font-weight: 600; color: #1d352d; overflow-wrap: anywhere; font-variant-numeric: tabular-nums; }

    /* The View panel: one white sheet, its parts apart by a line. */
    .pr-part { padding: 20px 24px; } .pr-part + .pr-part { border-top: 1px solid #e6ecea; } .pr-part > h3 { font-size: 15px; font-weight: 700; letter-spacing: -.015em; color: #0c2620; } .pr-part .pr-dl { padding: 6px 0 0; } .pr-part .pr-dl > div { border-top: 0; padding: 6px 0; }
    .pr-link { display: inline-flex; align-items: center; gap: 7px; padding: 8px 6px; font-size: 14px; font-weight: 600; color: #0f766e; } .pr-link:hover { text-decoration: underline; text-underline-offset: 3px; } .pr-link.del { color: #dc2626; } .pr-link svg { width: 17px; height: 17px; }

    .pr-none { padding: 44px 18px; text-align: center; font-size: 13.5px; color: #7b8b85; }
</style>
@endonce
