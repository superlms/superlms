<?php

namespace App\Livewire\Concerns;

/**
 * Super Admin → Students / Teachers → Import: the import takes the list's
 * place on the same page (App\Livewire\SuperAdmin\DataImport), so whoever may
 * open the list may import into it, and no one else.
 */
trait OpensDataImport
{
    public bool $showImport = false;

    public function openImport(): void
    {
        $this->showImport = true;
    }

    /** Back to the list, with the people just added in it. */
    public function closeImport(): void
    {
        $this->showImport = false;
        $this->loadStats();
        $this->resetPage();
    }
}
