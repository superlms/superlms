<?php

namespace App\Livewire\SuperAdmin;

use App\Livewire\SuperAdmin\Concerns\SavesOnlyChanges;
use App\Models\AboutApp as AboutAppModel;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;
use WireUi\Traits\WireUiActions;

class AboutApp extends Component
{
    use SavesOnlyChanges { hasChanges as private valuesChanged; }
    use WithFileUploads, WireUiActions;

    // A tab switch is one step for the header's Back.
    #[Url(history: true, except: 'view')]
    public string $activeTab = 'view';

    public $aboutApp;
    public $heading      = '';
    public $sub_heading  = '';
    public $content      = [];
    public $logo;
    public $logoPreview  = null;
    public $company_name = '';
    public $company_cin  = '';
    public $contact_details = [];
    public $address      = '';
    public $core_team    = [];
    public $social_media = [];
    public $documents    = [];

    // ─── Contact Modal ────────────────────────────────────────────────────────
    public bool  $showContactModal = false;
    public array $newContact       = [];
    public       $editContactIndex = null;

    // ─── Team Modal ───────────────────────────────────────────────────────────
    public bool  $showTeamModal       = false;
    public array $newTeamMember       = [];
    public       $newTeamMemberImage;
    public       $editTeamIndex       = null;

    // ─── Social Modal ─────────────────────────────────────────────────────────
    public bool  $showSocialModal    = false;
    public array $newSocialMedia     = [];
    public       $newSocialMediaIcon;
    public       $editSocialIndex    = null;

    // ─── Document Modal ───────────────────────────────────────────────────────
    public bool  $showDocumentModal = false;
    public array $newDocument       = [];
    public       $newDocumentFile;
    public       $editDocumentIndex = null;

    // ─── Delete Confirmations ─────────────────────────────────────────────────
    public $pendingDeleteContentIndex  = null;
    public $pendingDeleteContactIndex  = null;
    public $pendingDeleteTeamIndex     = null;
    public $pendingDeleteSocialIndex   = null;
    public $pendingDeleteDocumentIndex = null;

    protected $rules = [
        'heading'                     => 'required|string|max:255',
        'sub_heading'                 => 'nullable|string|max:500',
        'content.*.title'             => 'nullable|string|max:255',
        'content.*.description'       => 'nullable|string',
        'logo'                        => 'nullable|image|max:2048',
        'company_name'                => 'nullable|string|max:255',
        'company_cin'                 => 'nullable|string|max:50',
        'address'                     => 'nullable|string|max:500',
        'newTeamMemberImage'          => 'nullable|image|max:2048',
        'newSocialMediaIcon'          => 'nullable|image|max:1024',
    ];

    public function mount(): void
    {
        $this->aboutApp = AboutAppModel::first();

        if ($this->aboutApp) {
            $this->heading         = $this->aboutApp->heading;
            $this->sub_heading     = $this->aboutApp->sub_heading;
            $this->content         = $this->aboutApp->content ?? [];
            $this->logoPreview     = $this->aboutApp->logo;
            $this->company_name    = $this->aboutApp->company_name ?? '';
            $this->company_cin     = $this->aboutApp->company_cin ?? '';
            $this->contact_details = $this->aboutApp->contact_details ?? [];
            $this->address         = $this->aboutApp->address ?? '';
            $this->core_team       = $this->aboutApp->core_team ?? [];
            $this->social_media    = $this->aboutApp->social_media ?? [];
            $this->documents       = $this->aboutApp->documents ?? [];
        } else {
            $this->content = [['title' => '', 'description' => '']];
        }
    }

    public function setTab(string $tab): void
    {
        $this->activeTab = $tab;

        // Reload data from DB when switching tabs so view/edit always shows fresh data
        if ($tab === 'edit') {
            $this->mount();
        } elseif ($tab === 'view') {
            $this->aboutApp = AboutAppModel::first();
        }
    }

    // ─── Content Sections ─────────────────────────────────────────────────────

    public function addContentSection(): void
    {
        $this->content[] = ['title' => '', 'description' => ''];
    }

    public function removeContentSection($index): void
    {
        $this->pendingDeleteContentIndex = $index;
    }

    public function executeRemoveContentSection(): void
    {
        if ($this->pendingDeleteContentIndex !== null && count($this->content) > 1) {
            unset($this->content[$this->pendingDeleteContentIndex]);
            $this->content = array_values($this->content);
        }
        $this->pendingDeleteContentIndex = null;
    }

    public function cancelRemoveContentSection(): void
    {
        $this->pendingDeleteContentIndex = null;
    }

    // ─── Contact ──────────────────────────────────────────────────────────────

    public function openContactModal($index = null): void
    {
        $this->editContactIndex = $index;
        $this->newContact = $index !== null
            ? $this->contact_details[$index]
            : ['type' => '', 'value' => ''];
        $this->showContactModal = true;
    }

    public function closeContactModal(): void
    {
        $this->showContactModal  = false;
        $this->editContactIndex  = null;
        $this->newContact        = [];
    }

    public function saveContact(): void
    {
        $this->validate([
            'newContact.type'  => 'required|string|max:100',
            'newContact.value' => 'required|string|max:255',
        ]);

        if ($this->editContactIndex !== null) {
            $this->contact_details[$this->editContactIndex] = $this->newContact;
        } else {
            $this->contact_details[] = $this->newContact;
        }

        $editing = $this->editContactIndex !== null;
        $this->closeContactModal();
        $this->notification()->success($editing ? 'Contact updated!' : 'Contact added!');
    }

    public function removeContact($index): void
    {
        $this->pendingDeleteContactIndex = $index;
    }

    public function executeRemoveContact(): void
    {
        if ($this->pendingDeleteContactIndex !== null) {
            unset($this->contact_details[$this->pendingDeleteContactIndex]);
            $this->contact_details = array_values($this->contact_details);
            $this->notification()->success('Contact removed!');
        }
        $this->pendingDeleteContactIndex = null;
    }

    public function cancelRemoveContact(): void
    {
        $this->pendingDeleteContactIndex = null;
    }

    // ─── Team ─────────────────────────────────────────────────────────────────

    public function openTeamModal($index = null): void
    {
        $this->editTeamIndex    = $index;
        $this->newTeamMember    = $index !== null
            ? $this->core_team[$index]
            : ['name' => '', 'position' => '', 'description' => '', 'link' => ''];
        $this->newTeamMemberImage = null;
        $this->showTeamModal    = true;
    }

    public function closeTeamModal(): void
    {
        $this->showTeamModal      = false;
        $this->editTeamIndex      = null;
        $this->newTeamMember      = [];
        $this->newTeamMemberImage = null;
    }

    public function saveTeamMember(): void
    {
        $this->validate([
            'newTeamMember.name'     => 'required|string|max:255',
            'newTeamMember.position' => 'required|string|max:255',
            'newTeamMember.description' => 'nullable|string',
            'newTeamMember.link'     => 'nullable|string|max:255',
            'newTeamMemberImage'     => 'nullable|image|max:2048',
        ]);

        $member = $this->newTeamMember;

        // Accept profile links without an explicit scheme — normalize to https://
        if (!empty($member['link'])) {
            $member['link'] = $this->normalizeUrl($member['link']);
        }

        // Upload new image if provided
        if ($this->newTeamMemberImage) {
            // Delete old image if editing
            if ($this->editTeamIndex !== null && !empty($this->core_team[$this->editTeamIndex]['image'])) {
                $this->dropFile($this->core_team[$this->editTeamIndex]['image']);
            }
            $path = $this->newTeamMemberImage->store('superadmin/team-members', 's3');
            Storage::disk('s3')->setVisibility($path, 'public');
            $member['image'] = Storage::disk('s3')->url($path);
        } elseif ($this->editTeamIndex !== null) {
            // Keep existing image
            $member['image'] = $this->core_team[$this->editTeamIndex]['image'] ?? null;
        }

        if ($this->editTeamIndex !== null) {
            $this->core_team[$this->editTeamIndex] = $member;
        } else {
            $this->core_team[] = $member;
        }

        $editing = $this->editTeamIndex !== null;
        $this->closeTeamModal();
        $this->notification()->success($editing ? 'Team member updated!' : 'Team member added!');
    }

    public function removeTeamMember($index): void
    {
        $this->pendingDeleteTeamIndex = $index;
    }

    public function executeRemoveTeamMember(): void
    {
        if ($this->pendingDeleteTeamIndex !== null) {
            if (!empty($this->core_team[$this->pendingDeleteTeamIndex]['image'])) {
                $this->dropFile($this->core_team[$this->pendingDeleteTeamIndex]['image']);
            }
            unset($this->core_team[$this->pendingDeleteTeamIndex]);
            $this->core_team = array_values($this->core_team);
            $this->notification()->success('Team member removed!');
        }
        $this->pendingDeleteTeamIndex = null;
    }

    public function cancelRemoveTeamMember(): void
    {
        $this->pendingDeleteTeamIndex = null;
    }

    // ─── Social Media ─────────────────────────────────────────────────────────

    public function openSocialModal($index = null): void
    {
        $this->editSocialIndex   = $index;
        $this->newSocialMedia    = $index !== null
            ? $this->social_media[$index]
            : ['platform' => '', 'url' => ''];
        $this->newSocialMediaIcon = null;
        $this->showSocialModal   = true;
    }

    public function closeSocialModal(): void
    {
        $this->showSocialModal   = false;
        $this->editSocialIndex   = null;
        $this->newSocialMedia    = [];
        $this->newSocialMediaIcon = null;
    }

    public function saveSocialMedia(): void
    {
        $this->validate([
            'newSocialMedia.platform' => 'required|string|max:100',
            'newSocialMedia.url'      => 'required|string|max:255',
            'newSocialMediaIcon'      => 'nullable|image|max:1024',
        ]);

        $social = $this->newSocialMedia;

        // Accept any URL — normalize so links without http(s) still work
        $social['url'] = $this->normalizeUrl($social['url']);

        if ($this->newSocialMediaIcon) {
            $path = $this->newSocialMediaIcon->store('superadmin/social-media/icons', 's3');
            Storage::disk('s3')->setVisibility($path, 'public');
            $social['icon'] = Storage::disk('s3')->url($path);
        } elseif ($this->editSocialIndex !== null) {
            $social['icon'] = $this->social_media[$this->editSocialIndex]['icon'] ?? null;
        }

        if ($this->editSocialIndex !== null) {
            $this->social_media[$this->editSocialIndex] = $social;
        } else {
            $this->social_media[] = $social;
        }

        $editing = $this->editSocialIndex !== null;
        $this->closeSocialModal();
        $this->notification()->success($editing ? 'Social media updated!' : 'Social media added!');
    }

    public function removeSocialMedia($index): void
    {
        $this->pendingDeleteSocialIndex = $index;
    }

    public function executeRemoveSocialMedia(): void
    {
        if ($this->pendingDeleteSocialIndex !== null) {
            unset($this->social_media[$this->pendingDeleteSocialIndex]);
            $this->social_media = array_values($this->social_media);
            $this->notification()->success('Social media removed!');
        }
        $this->pendingDeleteSocialIndex = null;
    }

    public function cancelRemoveSocialMedia(): void
    {
        $this->pendingDeleteSocialIndex = null;
    }

    // ─── Documents ────────────────────────────────────────────────────────────

    public function openDocumentModal($index = null): void
    {
        $this->editDocumentIndex = $index;
        $this->newDocument = $index !== null
            ? $this->documents[$index]
            : ['title' => ''];
        $this->newDocumentFile = null;
        $this->showDocumentModal = true;
    }

    public function closeDocumentModal(): void
    {
        $this->showDocumentModal = false;
        $this->editDocumentIndex = null;
        $this->newDocument = [];
        $this->newDocumentFile = null;
    }

    public function saveDocument(): void
    {
        $this->validate([
            'newDocument.title' => 'required|string|max:255',
            'newDocumentFile'   => $this->editDocumentIndex !== null
                ? 'nullable|file|mimes:pdf,doc,docx|max:2048'
                : 'required|file|mimes:pdf,doc,docx|max:2048',
        ], [], [
            'newDocument.title' => 'Document title',
            'newDocumentFile'   => 'Document file',
        ]);

        $doc = $this->newDocument;

        if ($this->newDocumentFile) {
            // Delete old file if editing
            if ($this->editDocumentIndex !== null && !empty($this->documents[$this->editDocumentIndex]['file_path'])) {
                $this->dropFile($this->documents[$this->editDocumentIndex]['file_path']);
            }
            $extension = $this->newDocumentFile->getClientOriginalExtension();
            $path = $this->newDocumentFile->store('superadmin/app/documents', 's3');
            Storage::disk('s3')->setVisibility($path, 'public');
            $doc['file_path'] = Storage::disk('s3')->url($path);
            $doc['file_type'] = strtoupper($extension);
            $doc['file_size'] = $this->newDocumentFile->getSize();
        } elseif ($this->editDocumentIndex !== null) {
            $doc['file_path'] = $this->documents[$this->editDocumentIndex]['file_path'] ?? null;
            $doc['file_type'] = $this->documents[$this->editDocumentIndex]['file_type'] ?? null;
            $doc['file_size'] = $this->documents[$this->editDocumentIndex]['file_size'] ?? null;
        }

        if ($this->editDocumentIndex !== null) {
            $this->documents[$this->editDocumentIndex] = $doc;
        } else {
            $this->documents[] = $doc;
        }

        $editing = $this->editDocumentIndex !== null;
        $this->closeDocumentModal();
        $this->notification()->success($editing ? 'Document updated!' : 'Document added!');
    }

    public function removeDocument($index): void
    {
        $this->pendingDeleteDocumentIndex = $index;
    }

    public function executeRemoveDocument(): void
    {
        if ($this->pendingDeleteDocumentIndex !== null) {
            if (!empty($this->documents[$this->pendingDeleteDocumentIndex]['file_path'])) {
                $this->dropFile($this->documents[$this->pendingDeleteDocumentIndex]['file_path']);
            }
            unset($this->documents[$this->pendingDeleteDocumentIndex]);
            $this->documents = array_values($this->documents);
            $this->notification()->success('Document removed!');
        }
        $this->pendingDeleteDocumentIndex = null;
    }

    public function cancelRemoveDocument(): void
    {
        $this->pendingDeleteDocumentIndex = null;
    }

    // ─── Save ─────────────────────────────────────────────────────────────────

    /** What is saved now (SavesOnlyChanges) — as mount() puts it on the page. */
    public function savedValues(): array
    {
        $saved = $this->aboutApp;

        return [
            'heading'         => $saved?->heading,
            'sub_heading'     => $saved?->sub_heading,
            'content'         => $saved ? ($saved->content ?? []) : [['title' => '', 'description' => '']],
            'company_name'    => $saved?->company_name,
            'company_cin'     => $saved?->company_cin,
            'contact_details' => $saved?->contact_details ?? [],
            'address'         => $saved?->address,
            'core_team'       => $saved?->core_team ?? [],
            'social_media'    => $saved?->social_media ?? [],
            'documents'       => $saved?->documents ?? [],
        ];
    }

    /** A picked logo is a change too. */
    public function hasChanges(): bool
    {
        return $this->logo || $this->valuesChanged();
    }

    /** The photos and documents of a team and a document list. */
    private static function files(?array $team, ?array $documents): array
    {
        return array_values(array_filter([...array_column($team ?? [], 'image'), ...array_column($documents ?? [], 'file_path')]));
    }

    private function deleteFile(string $url): void
    {
        Storage::disk('s3')->delete(ltrim(parse_url($url, PHP_URL_PATH), '/'));
    }

    /**
     * A photo or document taken off the page. One that is saved goes only
     * with Save — else Cancel would leave the live page with a dead file.
     */
    private function dropFile(string $url): void
    {
        if (! in_array($url, self::files($this->aboutApp?->core_team, $this->aboutApp?->documents), true)) {
            $this->deleteFile($url);
        }
    }

    public function save(): void
    {
        // Nothing changed: nothing to save.
        if ($this->aboutApp && ! $this->hasChanges()) {
            $this->activeTab = 'view';

            return;
        }

        $this->validate([
            'heading'     => 'required|string|max:255',
            'sub_heading'  => 'nullable|string|max:500',
            'logo'         => 'nullable|image|max:2048',
            'company_name' => 'nullable|string|max:255',
            'company_cin'  => 'nullable|string|max:50',
            'address'      => 'nullable|string|max:500',
        ]);

        try {
            $data = [
                'heading'         => $this->heading,
                'sub_heading'     => $this->sub_heading,
                'content'         => $this->content,
                'company_name'    => $this->company_name ?: null,
                'company_cin'     => $this->company_cin ?: null,
                'contact_details' => $this->contact_details,
                'address'         => $this->address,
                'core_team'       => $this->core_team,
                'social_media'    => $this->social_media,
                'documents'       => $this->documents,
            ];

            if ($this->logo) {
                if ($this->aboutApp?->logo) {
                    Storage::disk('s3')->delete(
                        ltrim(parse_url($this->aboutApp->logo, PHP_URL_PATH), '/')
                    );
                }
                $path = $this->logo->store('superadmin/app/logos', 's3');
                Storage::disk('s3')->setVisibility($path, 'public');
                $data['logo']     = Storage::disk('s3')->url($path);
                $this->logoPreview = $data['logo'];
            }

            $before = self::files($this->aboutApp?->core_team, $this->aboutApp?->documents);

            if ($this->aboutApp) {
                $this->aboutApp->update($data);
            } else {
                $this->aboutApp = AboutAppModel::create($data);
            }

            // Files no longer on the saved page.
            foreach (array_diff($before, self::files($this->core_team, $this->documents)) as $url) {
                $this->deleteFile($url);
            }

            $this->notification()->success('About App saved successfully!');
            $this->activeTab = 'view';
        } catch (\Exception $e) {
            $this->notification()->error('Error saving: ' . $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.super-admin.about-app');
    }

    /**
     * Normalize a user-entered URL so links without a scheme still work.
     * Examples:
     *   "instagram.com/foo"   → "https://instagram.com/foo"
     *   "www.linkedin.com/x"  → "https://www.linkedin.com/x"
     *   "http://foo.com"      → "http://foo.com" (untouched)
     *   "mailto:x@y.com"      → "mailto:x@y.com" (untouched)
     */
    private function normalizeUrl(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '') {
            return null;
        }

        // Already has a scheme like http(s):, mailto:, tel:, ftp:, etc.
        if (preg_match('#^[a-z][a-z0-9+\-.]*:#i', $url)) {
            return $url;
        }

        return 'https://' . ltrim($url, '/');
    }
}
