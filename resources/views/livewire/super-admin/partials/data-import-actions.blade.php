{{-- The check screen's Remove file and Import (App\Livewire\SuperAdmin\DataImport): in its
     header, or on a school's Import page above the check. --}}
<div class="flex items-center gap-2 flex-shrink-0">
    {{-- Not on a phone: there the title needs the room. --}}
    <div class="hidden sm:block">
        <button type="button" wire:click="discard({{ $import->id }})" wire:confirm="Remove this file? Nobody has been added from the rows still in it." class="{{ $plain }}">Remove file</button>
    </div>
    <button type="button" wire:click="ask" wire:loading.attr="disabled" @disabled($counts['ready'] === 0) class="{{ $blue }}">
        Import {{ number_format($counts['ready']) }}<span class="hidden sm:inline"> {{ $counts['ready'] === 1 ? $one : $many }}</span>
    </button>
</div>
