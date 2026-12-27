{{-- Reports: a list in a card, its columns in line under their heads.

     $title, $sub, $heads = [[label, 'num' | ''], …], $lines (rows of cells;
     a cell is text, or ['tag' => text, 'tone' => an-tag's]), $empty,
     $more (a link, or null), $min (px the table never goes under) --}}
<div class="sa-card min-w-0 overflow-hidden rp-tall">
    <div class="px-5 pt-5 pb-4 flex items-start justify-between gap-3">
        <div class="min-w-0">
            <h3 class="sa-card-title">{{ $title }}</h3>
            <p class="sa-card-sub">{{ $sub }}</p>
        </div>
        @if (!empty($more))
            <a href="{{ $more }}" class="text-xs font-semibold text-teal-700 hover:text-teal-900 whitespace-nowrap">Open →</a>
        @endif
    </div>
    @if (count($lines))
        <div class="overflow-x-auto border-t border-gray-100">
            <table class="sk-table rp-table" style="min-width: {{ $min ?? 760 }}px">
                <thead><tr>@foreach ($heads as [$head, $kind])<th class="{{ $kind }}">{{ $head }}</th> @endforeach</tr></thead>
                <tbody>
                    @foreach ($lines as $line)
                        <tr>
                            @foreach (array_values($line) as $i => $cell)
                                <td class="{{ $heads[$i][1] }}">@if (is_array($cell))<span class="an-tag {{ $cell['tone'] }}">{{ $cell['tag'] }}</span>@else<span class="rp-cut" title="{{ $cell }}">{{ $cell }}</span>@endif</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="px-5 pt-2 pb-10 text-center text-sm text-gray-400">{{ $empty }}</p>
    @endif
</div>
