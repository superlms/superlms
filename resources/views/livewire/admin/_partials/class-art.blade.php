{{-- The drawings on the class, section and subject cards. $kind: class (its
     short name on a blackboard) | section (two students at a desk with its
     letter) | subject (a book in the subject's own colour and sign). $text. --}}
@php
    $text = trim((string) ($text ?? ''));
    if ($kind === 'class') {
        // "Class 10" → 10, "Nursery" → NUR, "UKG" → UKG.
        $short = preg_match('/\d+/', $text, $m) ? $m[0] : mb_strtoupper(mb_substr(preg_replace('/^class\s+/i', '', $text), 0, 3));
    } elseif ($kind === 'section') {
        $short = mb_strtoupper(mb_substr(trim(preg_replace('/^section\s+/i', '', $text)), 0, 2));
    }
@endphp
<svg viewBox="0 0 104 72" fill="none" aria-hidden="true">
    @if ($kind === 'class')
        <path d="M30 58l-7 12M76 58l7 12" stroke="#b7793f" stroke-width="4" stroke-linecap="round" />
        <rect x="14" y="4" width="78" height="54" rx="5" fill="#c98a4b" />
        <rect x="19" y="9" width="68" height="44" rx="2.5" fill="#1f6f5c" /><path d="M19 44L62 9h12L19 53z" fill="#fff" opacity=".06" />
        <text x="53" y="{{ mb_strlen($short) > 2 ? 38 : 41 }}" text-anchor="middle" font-family="'Plus Jakarta Sans', system-ui, sans-serif" font-size="{{ mb_strlen($short) > 2 ? 20 : 28 }}" font-weight="800" fill="#fff">{{ $short }}</text>
        <rect x="24" y="56" width="16" height="4" rx="1.5" fill="#fff" /><rect x="43" y="56" width="9" height="4" rx="1.5" fill="#ffd45e" />
        <rect x="68" y="60" width="26" height="5" rx="1.5" fill="{{ $ink ?? '#ef5b5b' }}" /><rect x="71" y="65" width="26" height="5" rx="1.5" fill="#3b82f6" />
    @elseif ($kind === 'section')
        <path d="M15 52c0-11 6-17 14-17s14 6 14 17z" fill="{{ $ink ?? '#3b82f6' }}" /><path d="M61 52c0-11 6-17 14-17s14 6 14 17z" fill="#f59e0b" />
        <circle cx="29" cy="24" r="10.5" fill="#f2c8a0" /><circle cx="75" cy="24" r="10.5" fill="#e8b68a" />
        <path d="M18 23c0-8 5-13 11-13s11 5 11 12c-5 0-9-2-11-5-2 4-6 6-11 6z" fill="#3b2a20" />
        <path d="M64 30c-3-13 2-21 11-21s14 8 11 21c-2-3-2-7-2-10-5 0-10-1-13-4-1 5-4 7-7 14z" fill="#2a1f1a" />
        <circle cx="25.5" cy="25.5" r="1.2" fill="#2b2b2b" /><circle cx="32.5" cy="25.5" r="1.2" fill="#2b2b2b" /><circle cx="71.5" cy="25.5" r="1.2" fill="#2b2b2b" /><circle cx="78.5" cy="25.5" r="1.2" fill="#2b2b2b" />
        <path d="M26.5 29.5c1.5 1.5 3.5 1.5 5 0M72.5 29.5c1.5 1.5 3.5 1.5 5 0" stroke="#9a4f3a" stroke-width="1.2" stroke-linecap="round" />
        <rect x="4" y="46" width="96" height="6" rx="2" fill="#d99a5b" /><path d="M9 52h86v20H9z" fill="#c98a4b" />
        <circle cx="52" cy="60" r="10" fill="#fff" /><text x="52" y="64.5" text-anchor="middle" font-family="'Plus Jakarta Sans', system-ui, sans-serif" font-size="12.5" font-weight="800" fill="#0f766e">{{ $short }}</text>
    @else
        @php $c = \App\Support\SubjectIcons::color($text); @endphp
        <g transform="rotate(-7 48 38)">
            <path d="M22 10a6 6 0 0 1 6-6h44v60H28a6 6 0 0 1-6-6z" fill="{{ $c }}" /><path d="M22 58a6 6 0 0 1 6-6h44v12H28a6 6 0 0 1-6-6z" fill="#fff" />
            <path d="M28 56h44M28 60h44" stroke="#d5dedb" stroke-width="1.2" /><path d="M29 4v48" stroke="#000" stroke-opacity=".16" stroke-width="2" />
            <path d="M22 58a6 6 0 0 1 6-6h44" stroke="{{ $c }}" stroke-width="2" /><path d="M28 64h44" stroke="{{ $c }}" stroke-width="2.5" />
            <svg x="36" y="14" width="29" height="29" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">{!! \App\Support\SubjectIcons::glyph($text) !!}</svg>
        </g>
        <g transform="rotate(22 88 44)"><rect x="84" y="18" width="7" height="38" rx="1.5" fill="#f7b500" /><rect x="84" y="14" width="7" height="7" rx="2" fill="#ef8a8a" /><path d="M84 56h7l-3.5 9z" fill="#f3d9b1" /><path d="M86.3 62l1.2 3 1.2-3z" fill="#2b2b2b" /></g>
    @endif
</svg>
