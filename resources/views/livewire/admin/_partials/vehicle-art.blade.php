{{-- A side-view drawing of a vehicle for the Transport cards. $type: Bus | Mini Bus | Van | Auto | Car | anything else.
     Every vehicle in the platform's own teal (2026-12-26); the shape tells them apart. --}}
@php
    $wheel = fn (float $x, float $r = 10) => '<circle cx="' . $x . '" cy="84" r="' . $r . '" fill="#1f2d2a"/><circle cx="' . $x . '" cy="84" r="' . ($r * .45) . '" fill="#dbe5e2"/>';
    $win   = fn (float $x, float $y, float $w, float $h) => '<rect x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . $h . '" rx="3.5" fill="#e3f6f1"/><path d="M' . ($x + 3) . ' ' . ($y + $h) . 'l8 -' . $h . 'h5l-8 ' . $h . 'z" fill="#fff" opacity=".65"/>';
@endphp
<svg viewBox="18 8 188 90" fill="none" role="img" aria-label="{{ $type ?: 'Vehicle' }}">
    <ellipse cx="110" cy="94" rx="92" ry="4" fill="#0c2620" opacity=".09" />
    @switch($type)
        @case('Bus')
            <path d="M22 26a12 12 0 0 1 12-12h140c14 0 20 8 22 20l4 26v20a4 4 0 0 1-4 4H26a4 4 0 0 1-4-4z" fill="#0d9488" />
            <path d="M22 60h178v5H22z" fill="#fff" opacity=".85" />
            <path d="M34 14h140c5 0 9 1 12 4H25c2-3 5-4 9-4z" fill="#fff" opacity=".35" />
            {!! $win(31, 26, 24, 24) !!}{!! $win(60, 26, 24, 24) !!}{!! $win(89, 26, 24, 24) !!}{!! $win(118, 26, 24, 24) !!}
            <rect x="148" y="24" width="20" height="58" rx="3" fill="#0f766e" />
            <rect x="151" y="28" width="14" height="28" rx="2.5" fill="#e3f6f1" />
            <path d="M174 26h10c5 0 7 4 8 9l3 17h-21z" fill="#e3f6f1" />
            <rect x="193" y="70" width="8" height="6" rx="2" fill="#ccf0e8" />
            <rect x="20" y="70" width="5" height="8" rx="2" fill="#0b5f58" />
            {!! $wheel(56, 11) !!}{!! $wheel(182, 11) !!}
            @break

        @case('Mini Bus')
            <path d="M38 32a12 12 0 0 1 12-12h98c14 0 20 6 26 18l10 18c4 2 6 5 6 10v14a4 4 0 0 1-4 4H42a4 4 0 0 1-4-4z" fill="#0d9488" />
            <path d="M38 62h151l1 5H38z" fill="#fff" opacity=".85" />
            <path d="M50 20h98c6 0 10 1 14 4H41c2-3 5-4 9-4z" fill="#fff" opacity=".3" />
            {!! $win(46, 31, 25, 21) !!}{!! $win(76, 31, 25, 21) !!}
            <rect x="107" y="29" width="23" height="53" rx="3" fill="#0f766e" />
            <rect x="110.5" y="33" width="16" height="22" rx="2.5" fill="#e3f6f1" />
            <path d="M136 31h14c7 0 11 4 14 10l7 13h-35z" fill="#e3f6f1" />
            <rect x="183" y="69" width="8" height="6" rx="2" fill="#ccf0e8" />
            <rect x="36" y="70" width="5" height="8" rx="2" fill="#0b5f58" />
            {!! $wheel(68) !!}{!! $wheel(162) !!}
            @break

        @case('Van')
            <path d="M44 38a10 10 0 0 1 10-10h78c9 0 14 4 19 11l12 17 16 4c6 2 9 5 9 11v9a4 4 0 0 1-4 4H48a4 4 0 0 1-4-4z" fill="#0d9488" />
            <path d="M44 66h144v4H44z" fill="#fff" opacity=".75" />
            {!! $win(52, 37, 30, 20) !!}{!! $win(88, 37, 26, 20) !!}
            <path d="M120 37h11c6 0 9 2 12 7l9 13h-32z" fill="#e3f6f1" />
            <path d="M85 32v50M117 32v50" stroke="#0f766e" stroke-width="1.5" />
            <rect x="105" y="61" width="8" height="2.5" rx="1" fill="#0b5f58" />
            <rect x="181" y="72" width="8" height="5" rx="2" fill="#ccf0e8" />
            <rect x="42" y="70" width="5" height="8" rx="2" fill="#0b5f58" />
            {!! $wheel(72) !!}{!! $wheel(160) !!}
            @break

        @case('Auto')
            <path d="M64 46h7v26h-7zM111 46h5v26h-5z" fill="#0b5f58" />
            <path d="M121 28c10 0 15 5 19 15l6 17h-25z" fill="#e3f6f1" />
            <path d="M76 52h24a4 4 0 0 1 4 4v6H72v-6a4 4 0 0 1 4-4z" fill="#134e48" />
            <path d="M58 60h56v12h12c2-9 6-14 12-16l8-2c8 3 13 12 15 22v4a4 4 0 0 1-4 4H64a6 6 0 0 1-6-6z" fill="#0d9488" />
            <path d="M62 47c1-19 11-29 26-29h32c13 0 20 7 25 20l1 5h-6c-3-8-7-12-17-12l-3 16z" fill="#0f766e" />
            <circle cx="156" cy="68" r="4" fill="#ccf0e8" />
            <rect x="56" y="66" width="5" height="7" rx="2" fill="#0b5f58" />
            {!! $wheel(80, 9) !!}{!! $wheel(150, 9) !!}
            @break

        @case('Car')
            <path d="M36 66c0-6 4-9 10-10l16-3 18-17c4-4 8-6 14-6h28c7 0 12 2 17 7l16 16 20 4c7 2 11 6 11 13v8a4 4 0 0 1-4 4H40a4 4 0 0 1-4-4z" fill="#0d9488" />
            <path d="M76 53l13-12c2-2 5-4 8-4h9v16zM112 37h10c5 0 8 1 11 4l11 12h-32z" fill="#e3f6f1" />
            <path d="M109 38v42" stroke="#0f766e" stroke-width="1.5" />
            <rect x="97" y="58" width="8" height="2.5" rx="1" fill="#0b5f58" /><rect x="134" y="58" width="8" height="2.5" rx="1" fill="#0b5f58" />
            <rect x="178" y="62" width="8" height="5" rx="2" fill="#ccf0e8" />
            <rect x="35" y="64" width="6" height="7" rx="2" fill="#0b5f58" />
            {!! $wheel(68) !!}{!! $wheel(158) !!}
            @break

        @default
            <path d="M40 34a8 8 0 0 1 8-8h76a6 6 0 0 1 6 6v52H44a4 4 0 0 1-4-4z" fill="#0d9488" />
            <path d="M130 42h22c6 0 9 2 12 7l9 14c5 1 8 5 8 10v7a4 4 0 0 1-4 4h-47z" fill="#0f766e" />
            <path d="M137 49h14c4 0 6 1 8 4l6 10h-28z" fill="#e3f6f1" />
            <path d="M40 66h90v4H40z" fill="#fff" opacity=".6" />
            <rect x="174" y="72" width="8" height="5" rx="2" fill="#ccf0e8" />
            {!! $wheel(68) !!}{!! $wheel(154) !!}
    @endswitch
</svg>
