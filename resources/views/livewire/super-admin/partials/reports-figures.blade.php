{{-- Reports: a section's own figures in one card, each against the same days
     of the month before.

     $title, $sub, $figs = [[label, figure now, figure before (null = not
     compared), fn to say it, optional line under it], …], $versus ("1–27 Nov") --}}
<div class="sa-card p-5 min-w-0">
    <h3 class="sa-card-title">{{ $title }}</h3>
    <p class="sa-card-sub">{{ $sub }}</p>
    <dl class="rp-figs">
        @foreach ($figs as $fig)
            @php
                [$name, $is, $was, $say] = $fig;
                $pct = $was === null ? null : ($was > 0 ? (int) round(($is - $was) / $was * 100) : ($is > 0 ? 'New' : 0));
                $dir = $pct === 'New' || $pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'flat');
            @endphp
            <div>
                <dt>{{ $name }}</dt>
                <dd>{{ $say($is) }}
                    @if ($pct !== null && ($is || $was)) <span class="an-delta {{ $dir }}">{{ $pct === 'New' ? 'New' : ($pct > 0 ? '+' : '') . $pct . '%' }}</span>@endif
                </dd>
                <p>{{ $was === null ? ($fig[4] ?? '') : $say($was) . ' in ' . $versus }}</p>
            </div>
        @endforeach
    </dl>
</div>
