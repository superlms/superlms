{{-- The Classes page's cards (.sc-*), shared with Transport's route cards. --}}
@once
<style>
    .sc-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: 14px; }
    @media (min-width: 640px)  { .sc-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (min-width: 1024px) { .sc-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    @media (min-width: 1280px) { .sc-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
    .sc-card { display: flex; flex-direction: column; min-width: 0; border-radius: 18px; background: #fff; overflow: hidden;
        font-family: 'Geist', 'Segoe UI', system-ui, sans-serif; border: 1px solid #e9eeec;
        box-shadow: 0 1px 2px rgba(12,38,32,.04), 0 12px 26px -22px rgba(12,38,32,.35); transition: transform .25s cubic-bezier(.2,.7,.2,1), box-shadow .25s, border-color .25s; }
    .sc-card.go { cursor: pointer; }
    .sc-card:hover { transform: translateY(-2px); border-color: #d8f3ec; box-shadow: 0 22px 38px -24px rgba(12,38,32,.42); }
    .sc-head { display: flex; align-items: flex-start; gap: 10px; padding: 14px 14px 0; min-width: 0; }
    .sc-no { flex: none; min-width: 34px; height: 34px; padding: 0 6px; border-radius: 10px; background: #effaf7; color: #0f766e;
        font-size: 12.5px; font-weight: 700; display: flex; align-items: center; justify-content: center; font-variant-numeric: tabular-nums; }
    .sc-head > svg, .sc-head > img, .sc-head > span:not(.sc-no) { flex: none; }
    .sc-name { flex: 1 1 auto; min-width: 0; }
    .sc-name h3 { font-family: 'Plus Jakarta Sans', 'Geist', system-ui, sans-serif; font-size: 15px; font-weight: 800; letter-spacing: -.025em;
        line-height: 1.25; color: #0c2620; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sc-name p { margin-top: 2px; font-size: 11.5px; line-height: 1.3; color: #6b7c76; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sc-meta { flex: none; max-width: 46%; text-align: right; font-size: 11px; line-height: 1.45; color: #8b9893; padding-top: 1px; }
    .sc-meta p { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .sc-meta b { color: #2b433b; font-weight: 600; font-variant-numeric: tabular-nums; }
    .sc-info { padding: 11px 14px 13px; font-size: 12.5px; line-height: 1.5; color: #6b7c76; }
    .sc-info p { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sc-info b { color: #2b433b; font-weight: 600; }
    /* The full-width line, then the round buttons. Since 2026-11-27
       (user's ask) every one in the arrow's teal, light — a pale teal
       circle, the icon in teal — and a touch bolder under the pointer
       (a deeper circle, a thicker line). */
    .sc-acts { display: flex; align-items: center; gap: 6px; padding: 10px 12px 11px 14px; margin-top: auto; border-top: 1px solid #eef1f0; }
    .sc-acts .sc-dot { width: 8px; height: 8px; border-radius: 999px; margin-right: 4px; flex: none; }
    .sc-btn { width: 32px; height: 32px; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; flex: none;
        background: #e8f6f2; color: #0f766e; transition: background-color .2s, color .2s, transform .2s; }
    .sc-btn svg { width: 16px; height: 16px; }
    .sc-btn svg, .sc-btn svg path { stroke-width: 2px; transition: stroke-width .15s; }
    .sc-btn:hover { background: #cfeee6; color: #0b5f58; transform: translateY(-1px); }
    .sc-btn:hover svg, .sc-btn:hover svg path { stroke-width: 2.6px; }
    .sc-btn:focus-visible { outline: 2px solid #b1e6db; outline-offset: 2px; }
    .sc-go { margin-left: auto; } .sc-go:hover { transform: translateX(2px); }
</style>
@endonce
