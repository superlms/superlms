{{-- The drawings on the cards of Lists and More (2026-12-25), in the hand of
     Transport's vehicles and the class cards. $art: which drawing. --}}
@php
    // A sheet of paper; ruled lines; a person's head and shoulders; a pencil.
    $sheet = fn (int $x = 26, int $y = 4, int $w = 46, int $h = 62) => '<rect x="' . $x . '" y="' . $y . '" width="' . $w . '" height="' . $h . '" rx="5" fill="#fff" stroke="#d5e0dc"/>';
    $lines = fn (int $x, int $w, array $ys) => implode('', array_map(fn ($y) => '<rect x="' . $x . '" y="' . $y . '" width="' . $w . '" height="3" rx="1.5" fill="#d5dedb"/>', $ys));
    $who   = fn (int $x, int $y, string $shirt, string $hair = '#3b2a20', float $s = 1) => '<g transform="translate(' . $x . ' ' . $y . ') scale(' . $s . ')"><path d="M-15 32c0-12 6-18 15-18s15 6 15 18z" fill="' . $shirt . '"/><circle r="11" fill="#f2c8a0"/><path d="M-11.5-1c0-8 5-12 11.5-12s11.5 5 11.5 12c-5 0-9-2-11.5-5-2 4-6 5-11.5 5z" fill="' . $hair . '"/><circle cx="-3.5" cy="1.5" r="1.2" fill="#2b2b2b"/><circle cx="3.5" cy="1.5" r="1.2" fill="#2b2b2b"/><path d="M-2.5 5.500c1.5 1.5 3.5 1.5 5 0" stroke="#9a4f3a" stroke-width="1.2" stroke-linecap="round"/></g>';
    $pen   = '<g transform="rotate(32 84 44)"><rect x="80" y="18" width="7" height="36" rx="1.5" fill="#f7b500"/><rect x="80" y="14" width="7" height="7" rx="2" fill="#ef8a8a"/><path d="M80 54h7l-3.5 9z" fill="#f3d9b1"/><path d="M82.3 60l1.2 3 1.2-3z" fill="#2b2b2b"/></g>';
    $tick  = fn (int $x, int $y, string $c = '#0d9488', int $r = 5) => '<circle cx="' . $x . '" cy="' . $y . '" r="' . $r . '" fill="' . $c . '"/><path d="M' . ($x - 2.2) . ' ' . $y . 'l1.7 1.8 3-3.6" stroke="#fff" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>';
@endphp
<svg viewBox="0 0 104 72" fill="none" aria-hidden="true">
    @switch($art)
        @case('students')
            {!! $who(32, 32, '#f59e0b', '#2a1f1a', .9) !!}{!! $who(74, 32, '#3b82f6', '#3b2a20', .9) !!}
            {!! $who(53, 34, '#0d9488') !!}
            <path d="M53 12l19 7-19 7-19-7z" fill="#0c2620" /><path d="M70 20v9" stroke="#f7b500" stroke-width="2" stroke-linecap="round" /><circle cx="70" cy="30" r="2" fill="#f7b500" />
            <path d="M8 68h90" stroke="#0c2620" stroke-opacity=".12" stroke-width="3" stroke-linecap="round" />
            @break

        @case('teachers')
            <rect x="36" y="4" width="62" height="46" rx="4" fill="#c98a4b" /><rect x="40" y="8" width="54" height="38" rx="2" fill="#1f6f5c" />
            <path d="M58 18h26M58 26h18M58 34h22" stroke="#fff" stroke-width="2.5" stroke-linecap="round" opacity=".85" />
            {!! $who(26, 36, '#6d5bd0', '#2a1f1a', 1.05) !!}
            <path d="M40 46l14-14" stroke="#8a5a2b" stroke-width="2.5" stroke-linecap="round" />
            @break

        @case('receipt')
            <path d="M28 5h44v60l-5.5-4-5.5 4-5.5-4-5.5 4-5.5-4-5.5 4-5.5-4-5.5 4z" fill="#fff" stroke="#cfe3dc" />
            <text x="50" y="25" text-anchor="middle" font-family="system-ui, sans-serif" font-size="17" font-weight="800" fill="#0f766e">₹</text>
            {!! $lines(35, 30, [32, 39]) !!}{!! $lines(35, 18, [46]) !!}
            <ellipse cx="82" cy="61" rx="14" ry="5" fill="#d99a00" /><ellipse cx="82" cy="56" rx="14" ry="5" fill="#f7b500" /><ellipse cx="82" cy="51" rx="14" ry="5" fill="#d99a00" /><ellipse cx="82" cy="47" rx="14" ry="5" fill="#ffd45e" />
            @break

        @case('due')
            {!! $sheet(22, 4, 48, 62) !!}
            <rect x="29" y="11" width="22" height="5" rx="2.5" fill="#ef5b5b" />{!! $lines(29, 34, [23, 31]) !!}{!! $lines(29, 20, [39]) !!}
            <rect x="29" y="50" width="34" height="9" rx="3" fill="#ffe3e1" /><rect x="29" y="50" width="13" height="9" rx="3" fill="#ef5b5b" />
            <circle cx="78" cy="46" r="17" fill="#fff" stroke="#ef5b5b" stroke-width="4" /><path d="M78 36v10l7 5" stroke="#0c2620" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
            @break

        @case('exam')
            {!! $sheet(22, 4, 48, 62) !!}
            <rect x="29" y="11" width="24" height="5" rx="2.5" fill="#7c5cd6" />
            {!! $tick(33, 27, '#7c5cd6', 4) !!}{!! $tick(33, 40, '#7c5cd6', 4) !!}{!! $tick(33, 53, '#7c5cd6', 4) !!}{!! $lines(41, 22, [26, 39, 52]) !!}
            {!! $pen !!}
            @break

        @case('performance')
            <rect x="12" y="6" width="80" height="58" rx="6" fill="#fff" stroke="#f0d3da" /><path d="M20 56h64" stroke="#d5dedb" stroke-width="2" stroke-linecap="round" />
            <rect x="24" y="40" width="10" height="16" rx="2.5" fill="#f9a8b8" /><rect x="40" y="31" width="10" height="25" rx="2.5" fill="#f47590" /><rect x="56" y="36" width="10" height="20" rx="2.5" fill="#f9a8b8" /><rect x="72" y="21" width="10" height="35" rx="2.5" fill="#e23d63" />
            <path d="M27 29l17-10 17 6 17-13" stroke="#0c2620" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" /><circle cx="78" cy="12" r="3.5" fill="#f7b500" />
            @break

        @case('attendance')
            <rect x="18" y="9" width="62" height="56" rx="6" fill="#fff" stroke="#cfe3dc" /><path d="M18 15a6 6 0 0 1 6-6h50a6 6 0 0 1 6 6v8H18z" fill="#0d9488" />
            <path d="M33 4v10M65 4v10" stroke="#0c2620" stroke-width="3.5" stroke-linecap="round" />
            @foreach ([30, 42, 54] as $r => $y)
                @foreach ([25, 38, 51, 64] as $c => $x)
                    <rect x="{{ $x }}" y="{{ $y }}" width="9" height="8" rx="2" fill="{{ $r * 4 + $c === 6 ? '#ef8a8a' : ($r * 4 + $c > 8 ? '#e6ecea' : '#9adccf') }}" />
                @endforeach
            @endforeach
            {!! $tick(83, 54, '#22a06b', 12) !!}
            @break

        @case('id_card')
            <path d="M40 0l12 14L64 0" stroke="#0891b2" stroke-width="5" stroke-linejoin="round" /><rect x="46" y="11" width="12" height="7" rx="2" fill="#94a3a0" />
            <rect x="16" y="17" width="72" height="49" rx="6" fill="#fff" stroke="#c5e3ea" /><path d="M16 23a6 6 0 0 1 6-6h60a6 6 0 0 1 6 6v5H16z" fill="#0891b2" />
            <rect x="22" y="33" width="24" height="27" rx="3" fill="#dff4f9" /><circle cx="34" cy="42" r="5.5" fill="#f2c8a0" /><path d="M28.5 41c0-5 2-7 5.5-7s5.5 2 5.5 7c-4 0-5-2-6-3-1 2-3 3-5 3z" fill="#3b2a20" /><path d="M25 60c0-7 4-10 9-10s9 3 9 10z" fill="#0891b2" />
            {!! $lines(52, 28, [35]) !!}{!! $lines(52, 20, [42]) !!}<path d="M53 51v8M57 51v8M60 51v8M65 51v8M68 51v8M73 51v8M77 51v8" stroke="#0c2620" stroke-width="1.8" />
            @break

        @case('admit_card')
            <g transform="rotate(-6 52 38)">
                <path d="M12 18a5 5 0 0 1 5-5h70a5 5 0 0 1 5 5v10a8 8 0 0 0 0 16v10a5 5 0 0 1-5 5H17a5 5 0 0 1-5-5V44a8 8 0 0 0 0-16z" fill="#f98b3c" />
                <rect x="24" y="19" width="40" height="34" rx="3" fill="#fff" /><path d="M71 18v36" stroke="#fff" stroke-width="2" stroke-dasharray="3 4" />
                <circle cx="33" cy="30" r="5" fill="#f2c8a0" /><path d="M26 45c0-6 3-9 7-9s7 3 7 9z" fill="#3b82f6" />{!! $lines(44, 15, [26, 33]) !!}{!! $lines(44, 10, [40]) !!}
            </g>
            @break

        @case('report_card')
            {!! $sheet(22, 4, 50, 62) !!}
            <rect x="22" y="4" width="50" height="13" rx="5" fill="#db2777" /><rect x="29" y="9" width="22" height="3.5" rx="1.7" fill="#fff" />
            @foreach ([24, 34, 44, 54] as $i => $y)
                <rect x="29" y="{{ $y }}" width="14" height="3" rx="1.5" fill="#d5dedb" /><rect x="47" y="{{ $y }}" width="{{ [18, 13, 16, 10][$i] }}" height="3" rx="1.5" fill="#f29cc4" />
            @endforeach
            <path d="M74 50l-5 19 10-5 10 5-5-19z" fill="#d99a00" /><circle cx="79" cy="42" r="14" fill="#f7b500" /><text x="79" y="47" text-anchor="middle" font-family="system-ui, sans-serif" font-size="13" font-weight="800" fill="#fff">A+</text>
            @break

        @case('messaging')
            <path d="M12 14a8 8 0 0 1 8-8h42a8 8 0 0 1 8 8v18a8 8 0 0 1-8 8H32L20 50V40a8 8 0 0 1-8-8z" fill="#22b573" />
            <path d="M22 17h34M22 25h24" stroke="#fff" stroke-width="3" stroke-linecap="round" />
            <path d="M46 36a7 7 0 0 1 7-7h34a7 7 0 0 1 7 7v16a7 7 0 0 1-7 7v9L76 59H53a7 7 0 0 1-7-7z" fill="#fff" stroke="#cfe3dc" />
            <circle cx="60" cy="44" r="3" fill="#22b573" /><circle cx="70" cy="44" r="3" fill="#22b573" /><circle cx="80" cy="44" r="3" fill="#22b573" />
            @break

        @case('push')
            <path d="M34 44l5 20h10l-5-19z" fill="#1d4fb8" /><path d="M18 26h20v20H18a8 8 0 0 1-8-8v-4a8 8 0 0 1 8-8z" fill="#fff" stroke="#c4d7f7" />
            <path d="M38 26L72 8v56L38 46z" fill="#3b82f6" /><rect x="70" y="5" width="7" height="62" rx="3.5" fill="#1d4fb8" />
            <path d="M84 26l9-6M85 36h11M84 46l9 6" stroke="#f7b500" stroke-width="3.5" stroke-linecap="round" />
            @break

        @case('reception')
            <circle cx="24" cy="15" r="9" fill="#fff" stroke="#b9a6ee" stroke-width="2.5" /><path d="M24 10v5l3 2" stroke="#0c2620" stroke-width="2" stroke-linecap="round" />
            {!! $who(56, 24, '#7c5cd6', '#2a1f1a') !!}
            <rect x="8" y="42" width="88" height="7" rx="3" fill="#d99a5b" /><path d="M13 49h78v20H13z" fill="#c98a4b" /><path d="M39 49v20M65 49v20" stroke="#b7793f" stroke-width="2" />
            <path d="M76 42c0-5 3-7 6-7s6 2 6 7z" fill="#f7b500" /><circle cx="82" cy="34" r="2" fill="#d99a00" />
            @break

        @case('gatepass')
            <path d="M44 68V16a4 4 0 0 1 4-4h36a4 4 0 0 1 4 4v52z" fill="#c98a4b" /><path d="M49 68V17h34v51z" fill="#fff4d1" /><path d="M49 17l22 7v44H49z" fill="#e0a45f" /><circle cx="66" cy="46" r="2.2" fill="#6b4a24" />
            <g transform="rotate(-8 30 40)"><rect x="8" y="24" width="44" height="30" rx="4" fill="#fff" stroke="#ecd9a4" /><rect x="8" y="24" width="44" height="8" rx="4" fill="#d97706" />{!! $lines(14, 20, [38, 45]) !!}</g>
            {!! $tick(44, 50, '#22a06b', 7) !!}
            @break

        @case('users')
            {!! $who(28, 30, '#ef8354', '#2a1f1a', .95) !!}{!! $who(56, 28, '#0d9488', '#3b2a20', 1.05) !!}
            <path d="M82 28l14 5v11c0 10-6 16-14 20-8-4-14-10-14-20V33z" fill="#3b82f6" stroke="#fff" stroke-width="2.5" /><path d="M76 46l4.5 4.5 8-9" stroke="#fff" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round" />
            <path d="M10 64h54" stroke="#0c2620" stroke-opacity=".12" stroke-width="3" stroke-linecap="round" />
            @break

        @case('boards')
            <path d="M52 8l42 15-42 15-42-15z" fill="#0c2620" /><path d="M28 32v16c0 7 11 12 24 12s24-5 24-12V32L52 41z" fill="#24443b" />
            <path d="M86 27v20" stroke="#f7b500" stroke-width="3" stroke-linecap="round" /><path d="M82 47h8l2 12H80z" fill="#f7b500" /><circle cx="52" cy="23" r="3" fill="#f7b500" />
            @break

        @case('admissions')
            {!! $sheet(18, 4, 52, 62) !!}
            <rect x="25" y="12" width="16" height="19" rx="2.5" fill="#dcf5f0" /><circle cx="33" cy="19" r="4" fill="#f2c8a0" /><path d="M27 31c0-5 2-7 6-7s6 2 6 7z" fill="#0d9488" />
            {!! $lines(46, 17, [14, 21, 28]) !!}{!! $lines(25, 38, [38, 46]) !!}{!! $lines(25, 22, [54]) !!}
            <circle cx="79" cy="50" r="14" fill="#0d9488" /><path d="M79 43v14M72 50h14" stroke="#fff" stroke-width="3.5" stroke-linecap="round" />
            @break

        @case('website')
            <rect x="8" y="8" width="78" height="52" rx="6" fill="#fff" stroke="#c4d7f7" /><path d="M8 14a6 6 0 0 1 6-6h66a6 6 0 0 1 6 6v5H8z" fill="#3b82f6" />
            <circle cx="16" cy="13.5" r="2" fill="#fff" /><circle cx="23" cy="13.5" r="2" fill="#fff" opacity=".7" /><rect x="15" y="26" width="34" height="18" rx="3" fill="#dbe8fe" /><path d="M15 44l10-10 7 6 6-4 11 8z" fill="#7fb0fb" />{!! $lines(55, 22, [27, 34]) !!}{!! $lines(15, 28, [50]) !!}
            <circle cx="80" cy="51" r="16" fill="#14a698" stroke="#fff" stroke-width="2.5" /><path d="M64.5 51h31M80 35.500c-9 9-9 22 0 31M80 35.500c9 9 9 22 0 31" stroke="#fff" stroke-width="1.8" />
            @break

        @case('exam_copy')
            <g transform="rotate(8 62 38)"><rect x="42" y="8" width="42" height="56" rx="4" fill="#cbbcf5" /></g>
            <rect x="24" y="5" width="46" height="61" rx="4" fill="#fff" stroke="#d9cffa" /><path d="M33 5v61" stroke="#f3a5a5" stroke-width="1.5" />
            {!! $lines(38, 26, [16, 24, 32, 40]) !!}{!! $lines(38, 16, [48]) !!}
            <circle cx="66" cy="54" r="12" fill="#fff" stroke="#e5484d" stroke-width="2.5" /><text x="66" y="58.5" text-anchor="middle" font-family="system-ui, sans-serif" font-size="12" font-weight="800" fill="#e5484d">92</text>
            @break

        @case('complaints')
            {!! $sheet(20, 8, 50, 58) !!}<rect x="34" y="3" width="22" height="10" rx="4" fill="#c2410c" />
            {!! $lines(28, 34, [22, 30, 38]) !!}{!! $lines(28, 20, [46]) !!}
            <path d="M78 28l19 34a3 3 0 0 1-3 4H62a3 3 0 0 1-3-4z" fill="#f98b3c" stroke="#fff" stroke-width="2.5" stroke-linejoin="round" /><path d="M78 40v12" stroke="#fff" stroke-width="4" stroke-linecap="round" /><circle cx="78" cy="59" r="2.3" fill="#fff" />
            @break

        @case('contact')
            {!! $who(40, 34, '#4d7c0f', '#2a1f1a', 1.15) !!}
            <path d="M26 34c0-11 5-17 14-17s14 6 14 17" stroke="#0c2620" stroke-width="3" /><rect x="22" y="31" width="7" height="12" rx="3.5" fill="#0c2620" /><rect x="51" y="31" width="7" height="12" rx="3.5" fill="#0c2620" /><path d="M54 43c0 5-4 7-10 7" stroke="#0c2620" stroke-width="2.2" stroke-linecap="round" />
            <path d="M62 10a6 6 0 0 1 6-6h22a6 6 0 0 1 6 6v12a6 6 0 0 1-6 6H74l-8 7v-7a6 6 0 0 1-4-6z" fill="#8fc25a" /><circle cx="72" cy="16" r="2.3" fill="#fff" /><circle cx="79" cy="16" r="2.3" fill="#fff" /><circle cx="86" cy="16" r="2.3" fill="#fff" />
            @break

        @case('setting')
            @foreach (range(0, 7) as $k)<rect x="37" y="5" width="12" height="58" rx="4" fill="#64837a" transform="rotate({{ $k * 45 }} 43 34)" />@endforeach
            <circle cx="43" cy="34" r="21" fill="#7fa096" /><circle cx="43" cy="34" r="9.5" fill="#fff" />
            @foreach (range(0, 5) as $k)<rect x="78" y="36" width="8" height="32" rx="3" fill="#d99a00" transform="rotate({{ $k * 60 }} 82 52)" />@endforeach
            <circle cx="82" cy="52" r="12" fill="#f7b500" /><circle cx="82" cy="52" r="5" fill="#fff" />
            @break

        @case('rules')
            <rect x="22" y="8" width="52" height="59" rx="6" fill="#c98a4b" /><rect x="27" y="14" width="42" height="48" rx="3" fill="#fff" /><rect x="37" y="3" width="22" height="11" rx="4" fill="#64837a" />
            {!! $tick(34, 25, '#0d9488', 4) !!}{!! $tick(34, 38, '#0d9488', 4) !!}{!! $tick(34, 51, '#0d9488', 4) !!}{!! $lines(42, 21, [24, 37, 50]) !!}
            {!! $pen !!}
            @break

        @case('about_app')
            <rect x="32" y="3" width="38" height="66" rx="8" fill="#0c2620" /><rect x="35" y="8" width="32" height="56" rx="4" fill="#e1edff" /><rect x="46" y="5" width="10" height="1.8" rx=".9" fill="#64837a" />
            @foreach ([['#0d9488', '#f59e0b'], ['#3b82f6', '#ef5b5b'], ['#7c5cd6', '#22b573']] as $r => $pair)
                @foreach ($pair as $c => $fill)<rect x="{{ 39 + $c * 13 }}" y="{{ 14 + $r * 13 }}" width="10" height="10" rx="3" fill="{{ $fill }}" />@endforeach
            @endforeach
            <rect x="39" y="55" width="24" height="4" rx="2" fill="#a9c6f5" />
            <circle cx="77" cy="48" r="13" fill="#3b82f6" stroke="#fff" stroke-width="2.5" /><circle cx="77" cy="42.5" r="1.9" fill="#fff" /><path d="M77 47v7" stroke="#fff" stroke-width="3.2" stroke-linecap="round" />
            @break

        @case('rate')
            <path d="M52 3l9.5 19.5 21.5 3-15.5 15 3.8 21.500L52 51.7 32.7 62l3.8-21.500L21 25.500l21.5-3z" fill="#f7b500" /><path d="M52 3v48.700L32.7 62l3.8-21.500L21 25.500l21.5-3z" fill="#ffd45e" />
            <path d="M14 44l2.6 5.4 6 .8-4.4 4.2 1 6-5.2-2.900L8.8 60.400l1-6-4.4-4.2 6-.8zM90 44l2.6 5.4 6 .8-4.4 4.2 1 6-5.2-2.9-5.2 2.9 1-6-4.4-4.2 6-.8z" fill="#fbcf57" />
            @break

        @case('terms')
            {!! $sheet(22, 4, 50, 62) !!}<rect x="29" y="11" width="24" height="5" rx="2.5" fill="#c2410c" />{!! $lines(29, 36, [23, 30, 37]) !!}
            <path d="M29 55c4-8 7-8 7-2s4 4 6 0 4-3 5 0 4 2 8 0" stroke="#2563eb" stroke-width="2.2" stroke-linecap="round" />
            {!! $pen !!}
            @break

        @case('privacy')
            <path d="M52 3l30 9v22c0 17-12 28-30 36C34 62 22 51 22 34V12z" fill="#4d9a56" /><path d="M52 3v67C34 62 22 51 22 34V12z" fill="#64b06c" />
            <path d="M43 32v-5c0-6 4-10 9-10s9 4 9 10v5" stroke="#fff" stroke-width="4" /><rect x="38" y="31" width="28" height="21" rx="4" fill="#fff" /><circle cx="52" cy="39.5" r="3" fill="#4d9a56" /><path d="M52 40v6" stroke="#4d9a56" stroke-width="2.6" stroke-linecap="round" />
            @break

        @case('terms_of_use')
            <path d="M52 16C42 8 26 7 10 10v50c16-3 32-2 42 6 10-8 26-9 42-6V10C78 7 62 8 52 16z" fill="#0f766e" />
            <path d="M52 15C42 8 28 7 14 9v47c14-2 28-1 38 6z" fill="#fff" /><path d="M52 15c10-7 24-8 38-6v47c-14-2-28-1-38 6z" fill="#f1f7f5" />
            {!! $lines(21, 23, [19, 27, 35]) !!}{!! $lines(21, 15, [43]) !!}{!! $lines(60, 23, [19, 27, 35]) !!}<path d="M74 7h9v24l-4.5-4-4.5 4z" fill="#ef5b5b" />
            @break

        @case('iti')
            <g transform="rotate(45 52 36)"><path d="M47 24h10v40a5 5 0 0 1-10 0z" fill="#64837a" /><path d="M40 4v13l7 7h10l7-7V4l-7 5v7H47V9z" fill="#7fa096" /></g>
            <g transform="rotate(-45 52 36)"><rect x="49" y="4" width="6" height="30" rx="1.5" fill="#b9c8c3" /><rect x="45.5" y="32" width="13" height="34" rx="5" fill="#f98b3c" /><path d="M50 38v22M54 38v22" stroke="#c2410c" stroke-width="1.5" stroke-linecap="round" /></g>
            @break

        @default
            {!! $sheet() !!}{!! $lines(33, 32, [14, 23, 32, 41]) !!}{!! $lines(33, 18, [50]) !!}
    @endswitch
</svg>
