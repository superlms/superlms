{{-- School Admin → More in the Quick Links look (user's ask of 2026-11-25,
     livewire.super-admin.partials.home-skin, sk-ql): one 60px header row —
     the title, the search (filters the tiles as you type; Enter opens the
     first) and the time with the date under it. Every screen is a card in the
     look of Transport's (2026-12-25): its drawing, what it is for, the arrow. --}}
<div class="sa-skin sk-full sk-ql flex flex-col" data-no-empty-art x-data="{ q: '' }">
    @include('livewire.super-admin.partials.home-skin')
    @include('livewire.admin._partials.class-card-styles')
    <style>
        /* On a wide screen every row is filled edge to edge, however many cards
           the school has (More::perRow, 2026-12-25): each card is one part of
           its row's --cols. A search, or a narrow screen, uses the plain grid. */
        @media (min-width: 1280px) {
            /* A touch lower than Transport's, so five rows fit a laptop without a scroll. */
            .more-card .sc-top { height: 55px; } .more-card .sc-top > svg { height: 47px; } .more-card .sc-acts { padding-top: 4px; padding-bottom: 5px; }
            .more-tiles:not(.is-filtering) { display: flex; flex-wrap: wrap; }
            .more-tiles:not(.is-filtering) > .sc-card { flex: 1 1 calc((100% - (var(--cols) - 1) * 12px) / var(--cols) - 1px); width: auto; }
        }
    </style>

    {{-- ─── Header row ─── --}}
    <div class="sk-head">
        <div class="sk-title">
            <h1>More</h1>
        </div>

        <label class="sk-search">
            <x-icon name="magnifying-glass" />
            <span class="sr-only">Search</span>
            <input type="text" x-model="q" placeholder="Search..." autocomplete="off"
                x-on:keydown.escape="q = ''"
                x-on:keydown.enter.prevent="const t = [...$root.querySelectorAll('.more-card')].find(el => el.style.display !== 'none'); if (t) t.click()">
            <button type="button" x-show="q" x-on:click="q = ''" style="display: none" aria-label="Clear"><x-icon name="x-mark" class="w-3.5 h-3.5" /></button>
        </label>

        <div class="sk-right">
            @include('livewire.super-admin.partials.ql-clock')
        </div>
    </div>

    {{-- ─── The tiles ─── --}}
    <div class="sk-body flex-1 min-h-0 flex flex-col">
        <div class="sk-panel flex-1 min-h-0">
            <div class="sc-grid more-tiles" :class="q && 'is-filtering'">
                @foreach ($items as $item)
                    <a href="{{ route($item['route'], ['organization' => $organization]) }}" wire:key="more-{{ $item['route'] }}" class="sc-card go more-card" style="--cols: {{ $item['cols'] ?? 4 }}"
                        x-show="!q || {{ \Illuminate\Support\Js::from(mb_strtolower($item['title'])) }}.includes(q.trim().toLowerCase())">
                        @include('livewire.admin._partials.tile-card', ['title' => $item['title'], 'art' => $item['art'] ?? 'sheet', 'tint' => $item['tint'] ?? '#eef4f2', 'note' => $item['desc'] ?? 'Open'])
                    </a>
                @endforeach
            </div>
            <p class="sk-empty" x-show="q && ![...$root.querySelectorAll('.more-card h3')].some(el => el.textContent.toLowerCase().includes(q.trim().toLowerCase()))" style="display: none">
                Nothing found for “<span x-text="q"></span>”
            </p>
            {{-- Every tile is a module (config/modules.php): a school given none of them. --}}
            @if (empty($items))
                <p class="sk-empty">Nothing here for your school yet.</p>
            @endif
        </div>
    </div>
</div>
