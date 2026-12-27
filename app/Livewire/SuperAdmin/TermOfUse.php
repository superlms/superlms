<?php

namespace App\Livewire\SuperAdmin;

use App\Livewire\SuperAdmin\Concerns\SavesOnlyChanges;
use Livewire\Attributes\Url;
use Livewire\Component;
use App\Models\TermOfUse as TermOfUseModel;
use WireUi\Traits\WireUiActions;

class TermOfUse extends Component
{
    use SavesOnlyChanges, WireUiActions;

    public $termOfUse;

    public $sections     = [];
    public $last_updated = '';
    // A tab switch is one step for the header's Back.
    #[Url(history: true, except: 'view')]
    public $activeTab    = 'view';
    public $pendingDeleteSectionIndex = null;

    protected $rules = [
        'sections.*.head' => 'required|string|max:255',
        'sections.*.desc' => 'required|string',
        'last_updated'    => 'nullable|date',
    ];

    protected $messages = [
        'sections.*.head.required' => 'Section heading is required.',
        'sections.*.desc.required' => 'Section description is required.',
    ];

    public function mount(): void
    {
        $this->loadData();
    }

    private function loadData(): void
    {
        $this->termOfUse = TermOfUseModel::first();

        if ($this->termOfUse) {
            $metadata       = $this->termOfUse->metadata ?? [];
            $this->sections = $metadata['sections'] ?? [['head' => '', 'desc' => '']];
            $this->last_updated = $this->termOfUse->last_updated
                ? $this->termOfUse->last_updated->format('Y-m-d')
                : now()->format('Y-m-d');
        } else {
            $this->sections     = [['head' => '', 'desc' => '']];
            $this->last_updated = now()->format('Y-m-d');
        }
    }

    public function switchTab(string $tab): void
    {
        if ($tab === 'edit') {
            $this->loadData();
        }

        $this->activeTab = $tab;
    }

    public function addSection(): void
    {
        $this->sections[] = ['head' => '', 'desc' => ''];
    }

    public function confirmRemoveSection(int $index): void
    {
        $this->pendingDeleteSectionIndex = $index;
    }

    public function executeRemoveSection(): void
    {
        if ($this->pendingDeleteSectionIndex !== null && count($this->sections) > 1) {
            unset($this->sections[$this->pendingDeleteSectionIndex]);
            $this->sections = array_values($this->sections);
        }
        $this->pendingDeleteSectionIndex = null;
    }

    public function cancelRemoveSection(): void
    {
        $this->pendingDeleteSectionIndex = null;
    }

    public function removeSection(int $index): void
    {
        $this->confirmRemoveSection($index);
    }


    /** What is saved now (SavesOnlyChanges) — as loadData() puts it on the page. */
    public function savedValues(): array
    {
        return ['sections' => $this->termOfUse?->metadata['sections'] ?? [['head' => '', 'desc' => '']]];
    }

    public function save(): void
    {
        // Nothing changed: nothing to save, and the date stays as it was.
        if ($this->termOfUse && ! $this->hasChanges()) {
            $this->activeTab = 'view';

            return;
        }

        $this->validate();

        // Stamp the current date automatically on every save/update.
        $this->last_updated = now()->format('Y-m-d');

        $data = [
            'metadata'     => ['sections' => $this->sections],
            'last_updated' => $this->last_updated,
        ];

        if ($this->termOfUse) {
            $this->termOfUse->update($data);
        } else {
            $this->termOfUse = TermOfUseModel::create($data);
        }

        $this->notification()->success('Saved', 'Terms of Use saved successfully!');
        $this->activeTab = 'view';
    }

    public function render()
    {
        return view('livewire.super-admin.term-of-use');
    }
}