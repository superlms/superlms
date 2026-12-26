{{-- The small cards of Classes, Sections, Subjects, Transport's Routes and
     Drivers, Exams and Lists (2026-12-25): four to a row, and low enough that a
     1366 × 768 laptop shows three rows of classes, or two of the others,
     without a scroll. A tinted top with the name on the left and a drawing on
     the right (.sc-top — the theme's own light teal on every card), the details, then the actions. --}}
@once
<style>
    .sc-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; }
    @media (min-width: 640px)  { .sc-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media (min-width: 1024px) { .sc-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    @media (min-width: 1280px) { .sc-grid { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
    .sc-card { display: flex; flex-direction: column; min-width: 0; border-radius: 16px; background: #fff; overflow: hidden;
        font-family: 'Geist', 'Segoe UI', system-ui, sans-serif; border: 1px solid #e9eeec;
        box-shadow: 0 1px 2px rgba(12,38,32,.04), 0 12px 26px -22px rgba(12,38,32,.35); transition: transform .25s cubic-bezier(.2,.7,.2,1), box-shadow .25s, border-color .25s; }
    .sc-card.go { cursor: pointer; }
    .sc-card:hover { transform: translateY(-2px); border-color: #d8f3ec; box-shadow: 0 22px 38px -24px rgba(12,38,32,.42); }

    .sc-top { display: flex; align-items: center; gap: 8px; height: 62px; padding: 0 9px 0 12px; min-width: 0; flex: none; background: linear-gradient(100deg, #fff 10%, #effaf7 78%); }
    .sc-top > svg { flex: none; height: 52px; width: auto; align-self: flex-end; margin-bottom: 3px; transition: transform .4s cubic-bezier(.2,.7,.2,1); }
    /* Transport's routes and drivers: a smaller vehicle, more room for the name (2026-12-26). */
    .sc-top.sc-veh > svg { height: 36px; align-self: center; margin-bottom: 0; }
    .sc-card:hover .sc-top > svg { transform: translateX(-3px); }
    .sc-off .sc-top > svg { filter: grayscale(1); opacity: .55; }
    .sc-no { flex: none; min-width: 26px; height: 26px; padding: 0 5px; border-radius: 8px; background: #effaf7; color: #0f766e;
        font-size: 11.5px; font-weight: 700; display: flex; align-items: center; justify-content: center; font-variant-numeric: tabular-nums; }
    .sc-face { flex: none; width: 40px; height: 40px; border-radius: 999px; border: 2px solid #fff; background: #effaf7; color: #0f766e; font-size: 15px; font-weight: 700;
        display: flex; align-items: center; justify-content: center; object-fit: cover; box-shadow: 0 3px 9px -3px rgba(12,38,32,.3); }
    img.sc-face { cursor: zoom-in; } .sc-face.sm { width: 28px; height: 28px; font-size: 11.5px; box-shadow: none; }
    .sc-name { flex: 1 1 auto; min-width: 0; }
    .sc-name h3 { font-family: 'Plus Jakarta Sans', 'Geist', system-ui, sans-serif; font-size: 15.5px; font-weight: 800; letter-spacing: -.025em;
        line-height: 1.2; color: #0c2620; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: break-word; }
    .sc-name p { margin-top: 2px; font-size: 11px; line-height: 1.3; color: #6b7c76; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }

    .sc-info { padding: 7px 12px 8px; font-size: 12px; line-height: 17px; color: #6b7c76; }
    .sc-info p, .sc-meta p { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; min-width: 0; }
    .sc-info b { color: #2b433b; font-weight: 600; font-variant-numeric: tabular-nums; }
    .sc-meta { display: flex; justify-content: space-between; gap: 10px; } .sc-meta p:last-child { flex: none; }

    /* The driver of a route: the face, the name over the vehicle number and mobile. */
    .sc-who { display: flex; align-items: center; gap: 8px; padding: 6px 12px 0; min-width: 0; }
    .sc-who p { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 11px; line-height: 14px; color: #6b7c76; }
    .sc-who p.n { font-size: 12.5px; line-height: 16px; font-weight: 600; color: #2b433b; }
    /* Two or three figures side by side. */
    .sc-figs { display: flex; margin: 7px 12px 0; border-radius: 9px; background: #f6faf9; font-size: 10.5px; line-height: 14px; color: #8b9893; }
    .sc-figs > div { flex: 1 1 0; min-width: 0; padding: 4px 9px 5px; white-space: nowrap; } .sc-figs > div + div { border-left: 1px solid #e9eeec; }
    .sc-figs b { display: block; font-size: 12.5px; line-height: 16px; font-weight: 600; color: #2b433b; font-variant-numeric: tabular-nums; overflow: hidden; text-overflow: ellipsis; }
    .sc-bar { margin-top: 5px; height: 4px; border-radius: 999px; background: #eef1f0; overflow: hidden; } .sc-bar i { display: block; height: 100%; border-radius: 999px; background: #0d9488; }
    .sc-bar.full i { background: #f59e0b; }

    /* The line, then the round buttons in the arrow's teal, a touch bolder under the pointer (2026-11-27). */
    .sc-acts { display: flex; align-items: center; gap: 6px; padding: 5px 10px 6px 12px; margin-top: auto; border-top: 1px solid #eef1f0; cursor: default; }
    .sc-dot { width: 8px; height: 8px; border-radius: 999px; margin-right: 4px; flex: none; }
    .sc-dotbtn { width: 24px; height: 24px; margin-left: -8px; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; } .sc-dotbtn:hover { background: #eef1f0; } .sc-dotbtn .sc-dot { margin: 0; }
    .sc-btn { width: 28px; height: 28px; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; flex: none;
        background: #e8f6f2; color: #0f766e; transition: background-color .2s, color .2s, transform .2s; }
    .sc-btn svg { width: 14.5px; height: 14.5px; }
    .sc-btn svg, .sc-btn svg path { stroke-width: 2px; transition: stroke-width .15s; }
    .sc-btn:hover { background: #cfeee6; color: #0b5f58; transform: translateY(-1px); }
    .sc-btn:hover svg, .sc-btn:hover svg path { stroke-width: 2.6px; }
    .sc-btn:focus-visible { outline: 2px solid #b1e6db; outline-offset: 2px; }
    .sc-go { margin-left: auto; } .sc-go:hover { transform: translateX(2px); }
    .sc-status { margin-left: auto; font-size: 12px; font-weight: 600; } .sc-status:hover { text-decoration: underline; }
    /* The riders on a route's card: a link in the text's own look. */
    .sc-link { font: inherit; color: #0f766e; cursor: pointer; } .sc-link b { color: inherit; } .sc-link:hover { text-decoration: underline; text-underline-offset: 2px; }
    .sc-link:focus-visible { outline: 2px solid #b1e6db; outline-offset: 2px; border-radius: 4px; }
    /* A card that is itself one link or button (tile-card: Lists). */
    a.sc-card, button.sc-card { width: 100%; text-align: left; text-decoration: none; padding: 0; cursor: pointer; }
    a.sc-card:focus-visible, button.sc-card:focus-visible { outline: 2px solid #0d9488; outline-offset: 2px; }
    .sc-two { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; min-height: 34px; box-sizing: content-box; padding-bottom: 0; margin-bottom: 8px; }
    .sc-open { cursor: inherit; } .sc-note { flex: 1 1 auto; min-width: 0; font-size: 12px; line-height: 17px; color: #6b7c76; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .sc-card:hover .sc-open .sc-go { background: #0d9488; color: #fff; transform: translateX(2px); }
    @media (pointer: coarse) { .sc-btn { width: 34px; height: 34px; } .sc-dotbtn { width: 32px; height: 32px; } }
    @media (prefers-reduced-motion: reduce) { .sc-top > svg { transition: none; } .sc-card:hover .sc-top > svg { transform: none; } }
</style>
@endonce
