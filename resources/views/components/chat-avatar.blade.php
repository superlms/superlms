@props(['user', 'size' => 'w-10 h-10', 'text' => 'text-sm'])

{{-- A person's picture in Messages (App\Support\ChatPerson): the school's logo
     for its admin, a sub-admin's own photo or else the school's logo, the
     SuperLMS logo for the Super Admin — a logo whole on white, a photo filling
     the circle, the name's first letter when there is neither (or it does not load). --}}
@php
    $pic    = \App\Support\ChatPerson::avatar($user);
    $letter = mb_strtoupper(mb_substr(trim((string) $user->name), 0, 1)) ?: '?';
@endphp
<span {{ $attributes->class([$size, 'relative flex-shrink-0 rounded-full overflow-hidden flex items-center justify-center bg-gray-100 text-gray-500 font-semibold', $text]) }}>
    <span aria-hidden="true">{{ $letter }}</span>
    @if ($pic['url'])
        <img src="{{ $pic['url'] }}" alt="" loading="lazy" onerror="this.style.display='none'"
             class="absolute inset-0 w-full h-full rounded-full bg-white {{ $pic['logo'] ? 'object-contain p-[3px]' : 'object-cover' }}">
        <span class="absolute inset-0 rounded-full ring-1 ring-inset ring-gray-900/10"></span>
    @endif
</span>
