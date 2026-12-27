{{-- Payroll → Documents: everyone in a list (2026-12-27) with how many papers
     are kept for them; View, Add and Edit each open a slide-in. The files are
     private to the Super Admin and open through a signed link. --}}
@include('livewire.super-admin.partials.payroll-styles')
<div class="pr pr-card overflow-hidden">
    @if ($docList->isEmpty())
        <p class="pr-none">No employees found</p>
    @else
        <div class="pr-list">
            <table>
                <thead><tr><th>Employee</th><th>Mobile</th><th>Documents</th><th>Last added</th><th class="n">Actions</th></tr></thead>
                <tbody>
                    @foreach ($docList as $p)
                        @php $c = $docCounts[$p->id] ?? null; $n = (int) ($c->n ?? 0); @endphp
                        <tr wire:key="doc-emp-{{ $p->id }}" wire:click="openDocPanel({{ $p->id }})">
                            <td><div class="flex items-center gap-3">
                                @include('livewire.super-admin.partials.payroll-face', ['of' => $p, 'size' => 'sm'])
                                <div class="min-w-0"><b>{{ $p->name }}</b> <small>{{ $payRole($p) }}</small></div>
                            </div></td>
                            <td>{{ $p->mobile ?: '—' }}</td>
                            <td><span class="pr-tag {{ $n ? 'ok' : '' }}">{{ $n ? $n . ($n === 1 ? ' document' : ' documents') : 'None yet' }}</span></td>
                            <td>{{ $n ? \Carbon\Carbon::parse($c->last)->format('d M Y') : '—' }}</td>
                            <td><div class="acts">
                                <button type="button" class="pr-ic" wire:click.stop="openDocPanel({{ $p->id }})" title="View documents" aria-label="View {{ $p->name }}'s documents"><x-icon name="eye" /></button>
                                <button type="button" class="pr-ic" wire:click.stop="openDocPanel({{ $p->id }}, 'add')" title="Add documents" aria-label="Add documents for {{ $p->name }}"><x-icon name="plus" /></button>
                            </div></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

@if ($docPanel !== '' && $docEmp)
    <div class="pr fixed inset-x-0 bottom-0 top-16 z-50 overflow-hidden" x-data="{ busy: 0 }" @keydown.escape.window="$wire.closeDocPanel()"
        x-on:livewire-upload-start="busy++" x-on:livewire-upload-finish="busy = Math.max(0, busy - 1)" x-on:livewire-upload-error="busy = Math.max(0, busy - 1)" x-on:livewire-upload-cancel="busy = Math.max(0, busy - 1)"
        wire:key="staff-doc-{{ $docPanel }}-{{ $docEmp->id }}-{{ $editDocId }}">
        <div class="absolute inset-0 bg-black/[0.06] backdrop-blur-[1.5px]" wire:click="closeDocPanel"></div>
        <div class="absolute top-0 right-0 bottom-0 w-full max-w-xl bg-white shadow-2xl flex flex-col">
            <div class="flex items-center gap-3 px-6 py-4 border-b border-gray-200 flex-shrink-0">
                @include('livewire.super-admin.partials.payroll-face', ['of' => $docEmp, 'size' => 'sm'])
                <div class="min-w-0 flex-1">
                    <h2 class="text-lg font-semibold text-gray-900">{{ ['view' => 'Documents', 'add' => 'Add Documents', 'edit' => 'Edit Document'][$docPanel] ?? 'Documents' }}</h2>
                    <p class="text-xs text-gray-500 mt-0.5 truncate">{{ $docEmp->name }}</p>
                </div>
                <button type="button" wire:click="closeDocPanel" aria-label="Close" class="w-8 h-8 flex items-center justify-center rounded-md text-gray-400 hover:text-gray-700 hover:bg-gray-100"><x-icon name="x-mark" class="w-5 h-5" /></button>
            </div>

            <div class="flex-1 overflow-y-auto overflow-x-hidden px-6 py-5">
                @if ($docPanel === 'add')
                    <div class="space-y-4">
                        @foreach ($docRows as $i => $row)
                            @php $rowFile = $docRowFiles[$row['id']] ?? null; $f = 'docRowFiles.' . $row['id']; @endphp
                            <div class="pr-otp space-y-3" wire:key="doc-row-{{ $row['id'] }}">
                                <div class="flex items-center justify-between"><span class="text-[13px] font-semibold" style="color:#0c2620">Document {{ $loop->iteration }}</span>
                                    @if (count($docRows) > 1)<button type="button" class="pr-x" wire:click="removeDocRow({{ $row['id'] }})" title="Remove" aria-label="Remove document {{ $loop->iteration }}"><x-icon name="x-mark" /></button>@endif</div>
                                <div>
                                    <label for="doc-title-{{ $row['id'] }}" class="block text-sm font-medium text-gray-700 mb-1.5">Title <span class="text-red-500">*</span></label>
                                    <input id="doc-title-{{ $row['id'] }}" type="text" maxlength="255" wire:model="docRows.{{ $i }}.title" placeholder="e.g. Aadhaar Card" class="pr-in" style="height: 42px">
                                    @error("docRows.$i.title")<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                                </div>
                                <div>
                                    <span class="block text-sm font-medium text-gray-700 mb-1.5">Document <span class="text-red-500">*</span></span>
                                    <label class="pr-file"><x-icon name="arrow-up-tray" />
                                        <span wire:loading.remove wire:target="{{ $f }}">{{ $rowFile ? $rowFile->getClientOriginalName() : 'Choose a file (up to 5 MB)' }}</span>
                                        <span wire:loading wire:target="{{ $f }}">Uploading…</span>
                                        <input type="file" class="sr-only" wire:model="{{ $f }}"></label>
                                    @error($f)<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                                </div>
                            </div>
                        @endforeach
                        @error('docRows')<p class="text-sm text-red-500">{{ $message }}</p>@enderror
                        <div class="flex flex-col items-center gap-1.5 pt-1">
                            <button type="button" class="pr-plus" wire:click="addDocRow" @disabled(count($docRows) >= 20) title="Add another document" aria-label="Add another document"><x-icon name="plus" /></button>
                            <span class="text-xs" style="color:#6b7c76">Add another document</span>
                        </div>
                    </div>
                @elseif ($docPanel === 'edit')
                    @php $now = $docs->firstWhere('id', $editDocId); @endphp
                    <div class="space-y-4">
                        <div>
                            <label for="doc-edit-title" class="block text-sm font-medium text-gray-700 mb-1.5">Title <span class="text-red-500">*</span></label>
                            <input id="doc-edit-title" type="text" maxlength="255" wire:model="editDocTitle" class="pr-in" style="height: 42px">
                            @error('editDocTitle')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                        <div>
                            <span class="block text-sm font-medium text-gray-700 mb-1.5">Document</span>
                            <label class="pr-file"><x-icon name="arrow-up-tray" />
                                <span wire:loading.remove wire:target="editDocFile">{{ $editDocFile ? $editDocFile->getClientOriginalName() : ($now?->file_name ?: 'Choose a file') }}</span>
                                <span wire:loading wire:target="editDocFile">Uploading…</span>
                                <input type="file" class="sr-only" wire:model="editDocFile"></label>
                            <p class="mt-1 text-xs text-gray-500">{{ $editDocFile ? 'Takes the place of the file kept now.' : 'Click to put another file in its place (up to 5 MB).' }}</p>
                            @error('editDocFile')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
                        </div>
                    </div>
                @else
                    <ul class="divide-y divide-gray-100">
                        @forelse ($docs as $doc)
                            @php $open = $doc->openUrl(); $ext = $doc->extension(); @endphp
                            <li class="flex items-center gap-3 py-3" wire:key="staff-doc-{{ $doc->id }}">
                                <span class="w-11 h-11 flex-none rounded-xl overflow-hidden grid place-items-center text-[10.5px] font-bold" style="background:#effaf7;color:#0f766e">@if ($open && in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true))<img src="{{ $open }}" alt="" loading="lazy" class="w-full h-full object-cover">@else{{ strtoupper(mb_substr($ext ?: 'file', 0, 4)) }}@endif</span>
                                <div class="min-w-0 flex-1"><p class="text-sm font-semibold truncate" style="color:#0c2620" title="{{ $doc->title }}">{{ $doc->title }}</p><p class="text-xs" style="color:#6b7c76">{{ $doc->created_at?->format('d M Y') }} · {{ $doc->readableSize() }}</p></div>
                                <div class="flex items-center gap-1.5 flex-none">
                                    @if ($open)<a class="pr-ic" href="{{ $open }}" target="_blank" rel="noopener" title="Open" aria-label="Open {{ $doc->title }}"><x-icon name="eye" /></a>@endif
                                    <button type="button" class="pr-ic" wire:click="downloadStaffDoc({{ $doc->id }})" title="Download" aria-label="Download {{ $doc->title }}"><x-icon name="arrow-down-tray" /></button>
                                    <button type="button" class="pr-ic" wire:click="editStaffDoc({{ $doc->id }})" title="Edit" aria-label="Edit {{ $doc->title }}"><x-icon name="pencil-square" /></button>
                                    <button type="button" class="pr-ic del" wire:click="deleteStaffDoc({{ $doc->id }})" wire:confirm="Delete {{ $doc->title }}? The file cannot be brought back." title="Delete" aria-label="Delete {{ $doc->title }}"><x-icon name="trash" /></button>
                                </div>
                            </li>
                        @empty
                            <li class="pr-none">Nothing kept for {{ $docEmp->name }} yet.</li>
                        @endforelse
                    </ul>
                @endif
            </div>

            <div class="px-6 py-3.5 border-t border-gray-200 flex items-center justify-end gap-2 flex-shrink-0">
                @if ($docPanel === 'view')
                    <button type="button" class="pr-btn" wire:click="openDocPanel({{ $docEmp->id }}, 'add')"><x-icon name="plus" /> Add Documents</button>
                @else
                    @php $do = $docPanel === 'add' ? 'saveStaffDocs' : 'saveStaffDoc'; @endphp
                    <button type="button" wire:click="openDocPanel({{ $docEmp->id }})" class="px-4 py-2 text-sm font-medium text-gray-600 hover:text-gray-800 rounded-lg">Cancel</button>
                    <button type="button" class="pr-btn disabled:opacity-60" wire:click="{{ $do }}" wire:loading.attr="disabled" wire:target="{{ $do }}" x-bind:disabled="busy > 0">
                        <span wire:loading.remove wire:target="{{ $do }}">{{ $docPanel === 'add' ? 'Save Documents' : 'Save' }}</span><span wire:loading wire:target="{{ $do }}">Saving…</span></button>
                @endif
            </div>
        </div>
    </div>
@endif
