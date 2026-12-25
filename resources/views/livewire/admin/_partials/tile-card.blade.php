{{-- The inside of a card that opens something — Lists' types and More's screens
     (2026-12-25) — in the look of Transport's cards: the name beside its
     drawing on a tinted top, then the line with the arrow. The caller draws the
     .sc-card itself (a link or a button) and includes class-card-styles.
     $title, $art, $tint, $note (beside the arrow), $text (above it, optional). --}}
<span class="sc-top" style="--tc: {{ $tint }}">
    <span class="sc-name"><h3 title="{{ $title }}">{{ $title }}</h3></span>
    @if ($art === 'bus')
        @include('livewire.admin._partials.vehicle-art', ['type' => 'Bus'])
    @else
        @include('livewire.admin._partials.tile-art', ['art' => $art])
    @endif
</span>
@if (!empty($text))
    <span class="sc-info sc-two">{{ $text }}</span>
@endif
<span class="sc-acts sc-open">
    <span class="sc-note" title="{{ $note }}">{{ $note }}</span>
    <span class="sc-btn sc-go" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6" /></svg></span>
</span>
