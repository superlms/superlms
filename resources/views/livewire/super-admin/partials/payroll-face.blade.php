@php $faceOf = $of; @endphp
@if ($faceOf->photo)<img class="pr-face {{ $size ?? '' }}" src="{{ $faceOf->photo }}" alt="">@else<span class="pr-face {{ $size ?? '' }}" aria-hidden="true">{{ mb_strtoupper(mb_substr($faceOf->name, 0, 1)) }}</span>@endif
