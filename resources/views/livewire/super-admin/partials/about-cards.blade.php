{{-- About App's core team, social links and documents as small plain cards,
     the same in the view and in the edit tab (user's ask, 2026-12-27).
     $kind  — team | social | document
     $items — the entries
     $edit  — true in the edit tab: pen and bin on every card --}}
@php
    $edit = $edit ?? false;
    [$open, $remove] = [
        'team'     => ['openTeamModal', 'removeTeamMember'],
        'social'   => ['openSocialModal', 'removeSocialMedia'],
        'document' => ['openDocumentModal', 'removeDocument'],
    ][$kind];
    $icon = fn (string $d) => '<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="' . $d . '" /></svg>';
    $eye  = $icon('M15 12a3 3 0 11-6 0 3 3 0 016 0zM2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z');
    $pen  = $icon('M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z');
    $bin  = $icon('M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16');
@endphp
<div class="p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 2xl:grid-cols-4 gap-3">
    @foreach ($items as $i => $item)
        @php
            $name = match ($kind) {
                'team'     => $item['name'] ?? '',
                'social'   => $item['platform'] ?? 'Link',
                'document' => $item['title'] ?? 'Document',
            };
            $line = match ($kind) {
                'team'     => $item['position'] ?? '',
                'social'   => $item['url'] ?? '',
                'document' => strtoupper($item['file_type'] ?? 'FILE') . (! empty($item['file_size']) ? ' · ' . number_format($item['file_size'] / 1024, 0) . ' KB' : ''),
            };
            $link = match ($kind) {
                'team'     => $item['link'] ?? '',
                'social'   => $item['url'] ?? '',
                'document' => $item['file_path'] ?? '',
            };
            $linkTitle = ['team' => 'View Profile', 'social' => 'Open', 'document' => 'View'][$kind];
        @endphp
        <div class="flex items-center gap-3 min-w-0 p-3 rounded-xl border border-gray-200 bg-white" wire:key="about-{{ $edit ? 'edit' : 'view' }}-{{ $kind }}-{{ $i }}">
            @if ($kind === 'team')
                @if (! empty($item['image']))
                    <img src="{{ $item['image'] }}" alt="" class="w-10 h-10 rounded-full object-cover border border-gray-200 flex-shrink-0">
                @else
                    <span class="w-10 h-10 rounded-full bg-gray-100 text-gray-600 text-sm font-semibold flex items-center justify-center flex-shrink-0">{{ mb_strtoupper(mb_substr($name ?: 'M', 0, 1)) }}</span>
                @endif
            @elseif ($kind === 'social')
                <span class="w-10 h-10 p-2 rounded-lg bg-gray-50 flex items-center justify-center flex-shrink-0">
                    @if (! empty($item['icon']))
                        <img src="{{ $item['icon'] }}" alt="" class="w-full h-full object-contain">
                    @else
                        <x-social-platform-icon :platform="$item['platform'] ?? ''" class="w-full h-full block" />
                    @endif
                </span>
            @else
                <span class="w-10 h-10 rounded-lg {{ strtolower($item['file_type'] ?? '') === 'pdf' ? 'bg-red-50 text-red-600' : 'bg-gray-100 text-gray-600' }} flex items-center justify-center flex-shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" /></svg>
                </span>
            @endif

            <div class="min-w-0 flex-1">
                <p class="text-sm font-semibold text-gray-900 truncate {{ $kind === 'social' ? 'capitalize' : '' }}" title="{{ $name }}">{{ $name }}</p>
                @if ($line !== '')
                    <p class="text-xs text-gray-500 truncate" title="{{ $line }}">{{ $line }}</p>
                @endif
                @if ($kind === 'team' && ! empty($item['description']))
                    <p class="text-xs text-gray-400 truncate" title="{{ $item['description'] }}">{{ $item['description'] }}</p>
                @endif
            </div>

            <div class="flex items-center flex-shrink-0">
                @if ($link)
                    <a href="{{ $link }}" target="_blank" rel="noopener noreferrer" title="{{ $linkTitle }}" aria-label="{{ $linkTitle }}: {{ $name }}"
                        class="p-1.5 text-blue-600 hover:bg-blue-50 rounded-lg transition-colors">{!! $eye !!}</a>
                @endif
                @if ($edit)
                    <button type="button" wire:click="{{ $open }}({{ $i }})" title="Edit" class="p-1.5 text-amber-600 hover:bg-amber-50 rounded-lg transition-colors">{!! $pen !!}</button>
                    <button type="button" wire:click="{{ $remove }}({{ $i }})" title="Delete" class="p-1.5 text-red-600 hover:bg-red-50 rounded-lg transition-colors">{!! $bin !!}</button>
                @endif
            </div>
        </div>
    @endforeach
</div>
