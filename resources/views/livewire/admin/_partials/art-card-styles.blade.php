{{-- Cards with a drawing on top (.tc-*): Transport's routes and drivers (.dc-*), Exams (.ec-*). On the Classes page's .sc-* cards. --}}
@include('livewire.admin._partials.class-card-styles')
@once
<style>
    .tc-art { position: relative; height: 118px; display: flex; align-items: flex-end; justify-content: center; padding: 0 14px; background: linear-gradient(180deg, var(--tc, #effaf7), #fff); }
    .tc-art::after { content: ''; position: absolute; left: 0; right: 0; bottom: 6px; border-top: 2px dashed #d7e2de; }
    .tc-art svg { position: relative; z-index: 1; height: 98px; width: auto; max-width: 100%; transition: transform .45s cubic-bezier(.2,.7,.2,1); }
    .sc-card:hover .tc-art svg { transform: translateX(6px); }
    .tc-chip { position: absolute; top: 10px; left: 12px; z-index: 2; padding: 2px 9px; border-radius: 999px; background: #fff; font-size: 11px; font-weight: 600; line-height: 1.6; color: #2b433b; box-shadow: 0 1px 3px rgba(12,38,32,.12); }
    .tc-off .tc-art svg { filter: grayscale(1); opacity: .55; }
    .tc-fare { flex: none; text-align: right; font-size: 11px; line-height: 1.35; color: #8b9893; white-space: nowrap; }
    .tc-fare b { font-size: 15px; font-weight: 700; color: #0f766e; font-variant-numeric: tabular-nums; }
    .tc-driver { display: flex; align-items: center; gap: 9px; padding: 11px 14px 0; min-width: 0; }
    .tc-driver img, .tc-driver .tc-face { width: 32px; height: 32px; border-radius: 999px; flex: none; object-fit: cover; }
    .tc-driver img { cursor: zoom-in; }
    .tc-driver .tc-face { display: flex; align-items: center; justify-content: center; background: #effaf7; color: #0f766e; font-size: 12.5px; font-weight: 700; }
    .tc-driver p { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; font-size: 11.5px; line-height: 1.4; color: #6b7c76; }
    .tc-driver p.tc-dn { font-size: 13px; font-weight: 600; color: #2b433b; }
    .tc-times { display: grid; grid-template-columns: 1fr 1fr; margin: 11px 14px 0; border-radius: 11px; background: #f6faf9; font-size: 11px; color: #8b9893; }
    .tc-times > div { padding: 7px 11px; } .tc-times > div + div { border-left: 1px solid #e9eeec; }
    .tc-times b { display: block; font-size: 13px; font-weight: 600; color: #2b433b; font-variant-numeric: tabular-nums; }
    .tc-seats { padding: 10px 14px 13px; font-size: 12px; color: #6b7c76; } .tc-seats b { color: #2b433b; font-weight: 600; }
    .tc-bar { margin-top: 6px; height: 5px; border-radius: 999px; background: #eef1f0; overflow: hidden; } .tc-bar i { display: block; height: 100%; border-radius: 999px; background: #0d9488; }
    .tc-bar.full i { background: #f59e0b; }
    .tc-dotbtn { width: 24px; height: 24px; margin-left: -6px; border-radius: 999px; display: inline-flex; align-items: center; justify-content: center; } .tc-dotbtn:hover { background: #eef1f0; } .sc-acts .tc-dotbtn .sc-dot { margin: 0; }
    /* Drivers: the photo over the drawing's foot. */
    .dc-art { height: 96px; } .dc-art svg { height: 80px; margin-left: auto; }
    .dc-face { position: relative; z-index: 2; width: 58px; height: 58px; margin: -36px 0 0 14px; border-radius: 999px; border: 3px solid #fff; background: #effaf7; overflow: hidden; box-shadow: 0 4px 12px -4px rgba(12,38,32,.3); }
    .dc-face img { width: 100%; height: 100%; object-fit: cover; cursor: zoom-in; }
    .dc-face span { width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; font-size: 20px; font-weight: 700; color: #0f766e; }
    .dc-routes { display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
    /* Exams: the first day on a calendar leaf. */
    .ec-art::after { display: none; } .ec-art { align-items: flex-end; } .ec-art svg { height: 106px; margin-bottom: -4px; }
    .ec-day { position: absolute; top: 12px; left: 14px; width: 46px; border-radius: 11px; overflow: hidden; background: #fff; text-align: center; font-size: 19px; font-weight: 800; line-height: 1.55; color: #0c2620; font-variant-numeric: tabular-nums; box-shadow: 0 3px 10px -3px rgba(12,38,32,.25); }
    .ec-day i { display: block; font-style: normal; font-size: 10px; font-weight: 700; line-height: 1.7; letter-spacing: .06em; text-transform: uppercase; color: #fff; background: var(--ink, #0f766e); }
    .ec-status { flex: none; font-size: 12.5px; font-weight: 600; line-height: 1.5; } .ec-status:hover { text-decoration: underline; }
    @media (prefers-reduced-motion: reduce) { .tc-art svg { transition: none; } .sc-card:hover .tc-art svg { transform: none; } }
</style>
@endonce
