{{-- Payroll → Documents (2026-12-26): everyone with how many are kept; one
     person's documents, each under its title, private to the Super Admin. --}}
@include('livewire.super-admin.partials.payroll-styles')
<div class="pr space-y-4">
@if (!$docEmp)
    <div class="pr-grid">
        @forelse ($docPeople as $p)
            @php $n = (int) ($docCounts[$p->id]->n ?? 0); @endphp
            <button type="button" class="pr-card pr-mon" wire:key="doc-emp-{{ $p->id }}" wire:click="$set('docEmpId', '{{ $p->id }}')" aria-label="Open {{ $p->name }}'s documents">
                <div class="flex items-center gap-3">
                    @include('livewire.super-admin.partials.payroll-face', ['of' => $p, 'size' => 'md'])
                    <div class="min-w-0"><h4 class="truncate">{{ $p->name }}</h4><small class="block truncate">{{ $payRole($p) }}</small></div>
                </div>
                <p class="big">{{ $n }}</p>
                <p class="line">{{ $n === 1 ? 'document' : 'documents' }}@if ($n) · last added {{ \Carbon\Carbon::parse($docCounts[$p->id]->last)->format('d M Y') }}@endif</p>
            </button>
        @empty
            <p class="pr-none">No employees found</p>
        @endforelse
    </div>
@else
    <div class="flex flex-wrap items-center gap-3">
        <button type="button" class="pr-ic" wire:click="$set('docEmpId', '')" title="Everyone" aria-label="Everyone"><x-icon name="arrow-left" /></button>
        @include('livewire.super-admin.partials.payroll-face', ['of' => $docEmp, 'size' => 'md'])
        <div class="min-w-0 flex-1"><h2 class="text-lg font-bold leading-tight truncate" style="color:#0c2620">{{ $docEmp->name }}</h2><p class="text-[13px]" style="color:#6b7c76">{{ $docs->count() }} {{ $docs->count() === 1 ? 'document' : 'documents' }}</p></div>
        <button type="button" class="pr-btn" wire:click="openDocPanel"><x-icon name="plus" /> Add Documents</button>
    </div>
    @if ($docs->isEmpty())
        <div class="pr-card pr-none">Nothing kept for {{ $docEmp->name }} yet. Add the Aadhaar, PAN, offer letter and the rest, each with its title.</div>
    @else
        <div class="pr-grid">
            @foreach ($docs as $doc)
                @php $open = $doc->openUrl(); $ext = $doc->extension(); @endphp
                <article class="pr-card pr-doc" wire:key="staff-doc-{{ $doc->id }}">
                    <div class="pic">@if ($open && in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true))<img src="{{ $open }}" alt="" loading="lazy">@else{{ strtoupper($ext ?: 'file') }}@endif</div>
                    @if ($renameDocId === $doc->id)
                        <form class="flex gap-2 px-3 pt-3" wire:submit="saveRenameDoc"><input type="text" maxlength="255" wire:model="renameDocTitle" class="pr-in" aria-label="Title"><button type="submit" class="pr-btn">Save</button></form>
                        @error('renameDocTitle')<p class="text-red-500">{{ $message }}</p>@enderror
                    @else
                        <h4>{{ $doc->title }}</h4>
                    @endif
                    <p>{{ $doc->created_at?->format('d M Y') }} · {{ $doc->readableSize() }}</p>
                    <div class="acts">
                        @if ($open)<a class="pr-ic" href="{{ $open }}" target="_blank" rel="noopener" title="Open" aria-label="Open {{ $doc->title }}"><x-icon name="eye" /></a>@endif
                        <button type="button" class="pr-ic" wire:click="downloadStaffDoc({{ $doc->id }})" title="Download" aria-label="Download {{ $doc->title }}"><x-icon name="arrow-down-tray" /></button>
                        <button type="button" class="pr-ic" wire:click="startRenameDoc({{ $doc->id }})" title="Change title" aria-label="Change title of {{ $doc->title }}"><x-icon name="pencil-square" /></button>
                        <button type="button" class="pr-ic del" wire:click="deleteStaffDoc({{ $doc->id }})" wire:confirm="Delete {{ $doc->title }}? The file cannot be brought back." title="Delete" aria-label="Delete {{ $doc->title }}"><x-icon name="trash" /></button>
                    </div>
                </article>
            @endforeach
        </div>
    @endif

    @if ($showDocPanel)
        <div class="fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden" x-data="{ busy: 0 }" @keydown.escape.window="$wire.closeDocPanel()" x-on:doc-uploading="busy = $event.detail" wire:key="staff-doc-panel">
            <div class="absolute inset-0 bg-black/[0.06] backdrop-blur-[1.5px]" wire:click="closeDocPanel"></div>
            <div class="absolute top-0 right-0 bottom-0 w-full max-w-xl bg-white shadow-2xl flex flex-col">
                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0">
                    <div><h2 class="text-lg font-semibold text-gray-900">Add Documents</h2><p class="text-xs text-gray-500 mt-0.5">{{ $docEmp->name }}</p></div>
                    <button type="button" wire:click="closeDocPanel" aria-label="Close" class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100"><x-icon name="x-mark" class="w-5 h-5" /></button>
                </div>
                <div class="flex-1 overflow-y-auto px-6 py-6">@include('livewire.partials.many-documents-picker')</div>
                <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-end gap-2 flex-shrink-0">
                    <button type="button" wire:click="closeDocPanel" class="px-4 py-2 text-sm font-medium text-gray-600 hover:text-gray-800 rounded-lg">Cancel</button>
                    <button type="button" class="pr-btn disabled:opacity-60" wire:click="saveStaffDocs" wire:loading.attr="disabled" wire:target="saveStaffDocs" x-bind:disabled="busy > 0">Save</button>
                </div>
            </div>
        </div>
    @endif
@endif
</div>
