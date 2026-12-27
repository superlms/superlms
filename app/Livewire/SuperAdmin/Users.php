<?php

namespace App\Livewire\SuperAdmin;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use WireUi\Traits\WireUiActions;

class Users extends Component
{
    use WireUiActions, WithFileUploads, WithPagination;

    // ─── Slide-in panel state ────────────────────────────────────────────
    public bool $showPanel = false;
    public int  $step      = 1;          // 1 = personal details, 2 = permissions
    public ?int $editId    = null;

    // ─── Personal details ────────────────────────────────────────────────
    public $fullName          = '';
    public $email             = '';
    public $mobile            = '';
    public $alternativeMobile = '';
    public $address           = '';
    public $dob               = '';
    public $dateOfJoining     = '';
    public $gender            = '';
    public $isActive          = 1;

    // ─── Image upload ────────────────────────────────────────────────────
    public $image    = null;   // new upload
    public $imageUrl = null;   // existing url (edit)

    // ─── Permissions ─────────────────────────────────────────────────────
    public array $permissions = [];

    // Organization scope: '' = all organizations, otherwise an organization id
    public $allowedOrgId = '';

    /**
     * Ask AI (2026-12-23): the areas this user's Ask AI may CHANGE, after the
     * user approves each change on its review card. None (the default) = it
     * only reads.
     *
     * @var array<int,string>
     */
    public array $aiWriteModules = [];

    // ─── View panel ──────────────────────────────────────────────────────
    public bool $showViewPanel = false;
    public array $viewData      = [];

    // ─── Delete overlay ──────────────────────────────────────────────────
    public bool $showDeleteConfirm = false;
    public ?int $deleteTargetId    = null;

    // ─── Search ──────────────────────────────────────────────────────────
    public string $search       = '';
    public string $filterStatus = '';
    public string $filterOrg    = '';

    protected $queryString = [
        'search'       => ['except' => '', 'history' => false],
        'filterStatus' => ['except' => '', 'history' => false],
        'filterOrg'    => ['except' => '', 'history' => false],
    ];

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage();
    }

    public function updatedFilterOrg(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'filterStatus', 'filterOrg']);
        $this->resetPage();
    }

    /**
     * The catalog of super-admin functionalities that can be granted, derived
     * from the super-admin menu (excluding this Users screen itself and Push
     * Notification, which is never delegable to sub-super-admin users).
     *
     * @return array<string,string>  [routeName => title]
     */
    public function permissionCatalog(): array
    {
        return collect(config('menu.super-admin', []))
            ->reject(fn($i) => in_array($i['link'] ?? '', [
                'super-admin.users',
                'super-admin.push-notification',
            ], true))
            ->mapWithKeys(fn($i) => [$i['link'] => $i['title']])
            ->all();
    }

    /** @return array<string,string> [module => title] for Ask AI's write access */
    public function aiWriteCatalog(): array
    {
        return \App\Services\Gemini\LmsAccess::writeCatalog();
    }

    /** False until the migration that adds the column has run. */
    protected function aiWriteStored(): bool
    {
        return \Illuminate\Support\Facades\Schema::hasColumn('users', 'ai_write_modules');
    }

    public function selectAllAiWrite(): void
    {
        $this->aiWriteModules = array_keys($this->aiWriteCatalog());
    }

    public function clearAiWrite(): void
    {
        $this->aiWriteModules = [];
    }

    // ─── Panel controls ──────────────────────────────────────────────────
    public function openCreate(): void
    {
        $this->resetForm();
        $this->step      = 1;
        $this->showPanel = true;
    }

    public function nextStep(): void
    {
        $this->validateStepOne();
        $this->step = 2;
    }

    public function backStep(): void
    {
        $this->step = 1;
    }

    public function closePanel(): void
    {
        $this->showPanel = false;
        $this->resetForm();
    }

    protected function validateStepOne(): void
    {
        // A pasted address can carry a non-breaking space the email rule lets
        // through — saved like that, the login can't find it and no mail goes.
        $this->email = User::cleanEmail($this->email);

        $rules = [
            'fullName'          => 'required|string|max:255',
            'email'             => 'required|email|max:191',
            'mobile'            => 'required|digits:10',
            'alternativeMobile' => 'nullable|digits:10',
            'address'           => 'nullable|string|max:500',
            'dob'               => 'nullable|date|before:today',
            'dateOfJoining'     => 'nullable|date|before_or_equal:today',
            'gender'            => 'required|in:male,female,other',
            'image'             => 'nullable|image|max:2048',
        ];

        if ($this->editId) {
            $rules['email'] .= '|unique:users,email,' . $this->editId;
        } else {
            $rules['email'] .= '|unique:users,email';
        }

        $this->validate($rules, [
            'mobile.digits'            => 'Mobile number must be exactly 10 digits.',
            'alternativeMobile.digits' => 'Alternative mobile must be exactly 10 digits.',
        ]);
    }

    // ─── Save ────────────────────────────────────────────────────────────
    public function save(): void
    {
        // Re-validate personal details (guards against skipping the step).
        // If it fails, jump back to step 1 so the errors are visible.
        try {
            $this->validateStepOne();
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->step = 1;
            throw $e;
        }

        if (empty($this->permissions)) {
            $this->notification()->error('Select Access', 'Grant at least one functionality to this user.');
            return;
        }

        // Organization scope must be "all" or a real organization
        $this->validate([
            'allowedOrgId' => 'nullable|exists:organizations,id',
        ], [], ['allowedOrgId' => 'organization']);

        // Only allow permissions that exist in the catalog
        $allowed = array_keys($this->permissionCatalog());
        $grants  = array_values(array_intersect($allowed, $this->permissions));

        try {
            $isEdit        = (bool) $this->editId;
            $plainPassword = null;
            $user          = $isEdit ? User::findOrFail($this->editId) : new User();
            $oldEmail      = $isEdit ? $user->email : null;

            if ($this->image) {
                if ($user->image) {
                    Storage::disk('s3')->delete(parse_url($user->image, PHP_URL_PATH));
                }
                $path = $this->image->store('super-admin/users/images', 's3');
                Storage::disk('s3')->setVisibility($path, 'public');
                $user->image = Storage::disk('s3')->url($path);
            }

            $user->name                    = $this->fullName;
            $user->email                   = $this->email;
            $user->mobile_number           = $this->mobile;
            $user->alternative_mobile      = $this->alternativeMobile ?: null;
            $user->address                 = $this->address ?: null;
            $user->dob                     = $this->dob ?: null;
            $user->gender                  = $this->gender;
            $user->date_of_joining         = $this->dateOfJoining ?: null;
            $user->role                    = 'sub-super-admin';
            $user->is_active               = (int) $this->isActive;
            $user->organization_id         = 0; // column is NOT NULL with default 0
            $user->allowed_organization_id = $this->allowedOrgId ?: null; // null = all organizations
            $user->permissions             = $grants;

            if ($this->aiWriteStored()) {
                $user->ai_write_modules = array_values(array_intersect(
                    array_keys($this->aiWriteCatalog()),
                    $this->aiWriteModules,
                ));
            }

            if (!$isEdit) {
                $plainPassword  = substr(str_shuffle('abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789@#$!'), 0, 10);
                $user->password = Hash::make($plainPassword);
                $user->rememberPlainPassword($plainPassword);
            }

            $user->save();

            // Send credentials on creation — never blocks the save
            $mailed = null;
            if (!$isEdit && $plainPassword) {
                $mailed = $this->sendCredentialsEmail($user, $plainPassword);
            }

            // Email changed on an edit → re-send credentials to the NEW address
            // with the SAME (unchanged) password.
            if ($isEdit && $oldEmail && strcasecmp($oldEmail, $user->email) !== 0) {
                $mailed = $this->sendCredentialsEmail($user, $user->plainPassword() ?? 'Use your existing password (unchanged)');
            }

            if ($mailed === false) {
                // Saved, but no mail went out — say so rather than claim it did.
                $this->notification()->warning(
                    $isEdit ? 'User Updated' : 'User Created',
                    'The credentials email to ' . $user->email . ' could not be sent. They can set a password with "Forgot password?" on the Super Admin login.'
                );
            } else {
                $this->notification()->success(
                    $isEdit ? 'User Updated' : 'User Created',
                    $isEdit ? 'Sub super-admin updated successfully.' : 'Sub super-admin created and credentials emailed.'
                );
            }

            $this->closePanel();
            // Clear any leftover list filter so the saved user is visible
            // (the search box used to pick up the new user's email).
            $this->reset(['search', 'filterStatus', 'filterOrg']);
            $this->resetPage();
        } catch (\Throwable $e) {
            $this->notification()->error('Error Saving User', $e->getMessage());
            logger()->error('Sub super-admin save error: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
        }
    }

    /**
     * Mail the sign-in details. The sub super-admin template goes first; if
     * ZeptoMail refuses it (template gone, out of credit, …) the shared
     * password template is tried, and then the app's own mailer when a real
     * one is configured. True once one of them has sent it.
     */
    protected function sendCredentialsEmail(User $user, string $plainPassword): bool
    {
        $templateKeys = array_values(array_unique(array_filter([
            config('services.zeptomail.sub_super_admin_password_template_key'),
            config('services.zeptomail.teacher_password_template_key'),
        ])));

        foreach ($templateKeys as $templateKey) {
            try {
                \App\Services\ZeptoMailService::sendTemplate(
                    $templateKey,
                    $user->email,
                    $user->name,
                    [
                        'password'      => $plainPassword,
                        'email_address' => $user->email,
                        'school_name'   => 'SUPERLMS',
                        'username'      => $user->name,
                        'name'          => $user->name,
                        'login_url'     => route('super-admin.login'),
                    ]
                );
                logger()->info('Sub super-admin credentials emailed to: ' . $user->email);
                return true;
            } catch (\Throwable $e) {
                logger()->error('Sub super-admin credentials email failed for ' . $user->email . ' (template ' . $templateKey . '): ' . $e->getMessage());
            }
        }

        if (!$templateKeys) {
            logger()->warning('No password template key configured — trying the app mailer for the sub super-admin credentials email.');
        }

        // The 'log'/'array' mailers "succeed" without delivering anything.
        if (in_array(config('mail.default'), ['log', 'array', null, ''], true)) {
            return false;
        }

        try {
            \Illuminate\Support\Facades\Mail::to($user->email)->send(new \App\Mail\SubSuperAdminCredentialsMail(
                (string) $user->name,
                (string) $user->email,
                $plainPassword,
                route('super-admin.login'),
                route('super-admin.forgot-password'),
            ));
            logger()->info('Sub super-admin credentials emailed (app mailer) to: ' . $user->email);
            return true;
        } catch (\Throwable $e) {
            logger()->error('Sub super-admin credentials email (app mailer) failed for ' . $user->email . ': ' . $e->getMessage());
            return false;
        }
    }

    // ─── Edit ────────────────────────────────────────────────────────────
    public function edit(int $id): void
    {
        $user = User::where('role', 'sub-super-admin')->find($id);
        if (!$user) {
            $this->notification()->error('Not found', 'User not found.');
            return;
        }

        $this->editId            = $user->id;
        $this->fullName          = (string) ($user->name ?? '');
        $this->email             = (string) ($user->email ?? '');
        $this->mobile            = (string) ($user->mobile_number ?? '');
        $this->alternativeMobile = (string) ($user->alternative_mobile ?? '');
        $this->address           = (string) ($user->address ?? '');
        $this->dob               = $user->dob ? \Carbon\Carbon::parse($user->dob)->format('Y-m-d') : '';
        $this->dateOfJoining     = $user->date_of_joining ? \Carbon\Carbon::parse($user->date_of_joining)->format('Y-m-d') : '';
        $this->gender            = (string) ($user->gender ?? '');
        $this->isActive          = (int) ($user->is_active ?? 0);
        $this->imageUrl          = $user->image;
        $this->image             = null;
        $this->permissions       = (array) $user->permissions;
        $this->allowedOrgId      = $user->allowed_organization_id ? (string) $user->allowed_organization_id : '';
        $this->aiWriteModules    = array_values((array) ($user->ai_write_modules ?? []));

        $this->step      = 1;
        $this->showPanel = true;
    }

    // ─── View ────────────────────────────────────────────────────────────
    public function view(int $id): void
    {
        $user = User::where('role', 'sub-super-admin')->find($id);
        if (!$user) {
            $this->notification()->error('Not found', 'User not found.');
            return;
        }

        $catalog = $this->permissionCatalog();
        $this->viewData = [
            'id'                 => $user->id,
            'name'               => $user->name,
            'email'              => $user->email,
            'mobile'             => $user->mobile_number,
            'alternative_mobile' => $user->alternative_mobile,
            'address'            => $user->address,
            'dob'                => $user->dob ? \Carbon\Carbon::parse($user->dob)->format('d M Y') : '—',
            'date_of_joining'    => $user->date_of_joining ? \Carbon\Carbon::parse($user->date_of_joining)->format('d M Y') : '—',
            'gender'             => $user->gender,
            'is_active'          => (bool) $user->is_active,
            'image'              => $user->image,
            'last_login_at'      => $user->last_login_at ? $user->last_login_at->format('d M Y, h:i A') : 'Never',
            'organization'       => $user->allowed_organization_id
                ? (\App\Models\Organization::find($user->allowed_organization_id)?->name ?? 'Organization #' . $user->allowed_organization_id)
                : 'All Organizations',
            'permissions'        => collect((array) $user->permissions)
                ->map(fn($p) => $catalog[$p] ?? $p)
                ->all(),
            'ai_write'           => collect((array) ($user->ai_write_modules ?? []))
                ->map(fn($m) => $this->aiWriteCatalog()[$m] ?? null)
                ->filter()
                ->values()
                ->all(),
        ];
        $this->showViewPanel = true;
    }

    /** The view's Edit: the view closes and the user opens in the form. */
    public function editFromView(int $id): void
    {
        $this->closeViewPanel();
        $this->edit($id);
    }

    public function closeViewPanel(): void
    {
        $this->showViewPanel = false;
        $this->viewData      = [];
    }

    // ─── Toggle status ───────────────────────────────────────────────────
    public function toggleStatus(int $id): void
    {
        $user = User::where('role', 'sub-super-admin')->find($id);
        if ($user) {
            $user->is_active = $user->is_active ? 0 : 1;
            $user->save();
            $this->notification()->success('Status Updated', $user->is_active ? 'User activated.' : 'User deactivated.');
        }
    }

    // ─── Delete ──────────────────────────────────────────────────────────
    public function confirmDeletePrompt(int $id): void
    {
        $this->deleteTargetId    = $id;
        $this->showDeleteConfirm = true;
    }

    public function cancelDelete(): void
    {
        $this->deleteTargetId    = null;
        $this->showDeleteConfirm = false;
    }

    public function executeDelete(): void
    {
        $user = User::where('role', 'sub-super-admin')->find($this->deleteTargetId);
        if ($user) {
            if ($user->image) {
                Storage::disk('s3')->delete(parse_url($user->image, PHP_URL_PATH));
            }
            $user->delete();
            $this->notification()->success('User Deleted', 'Sub super-admin removed successfully.');
        }
        $this->deleteTargetId    = null;
        $this->showDeleteConfirm = false;
        $this->resetPage();
    }

    // ─── Permission bulk select ──────────────────────────────────────────
    public function selectAllPermissions(): void
    {
        $this->permissions = array_keys($this->permissionCatalog());
    }

    public function deselectAllPermissions(): void
    {
        $this->permissions = [];
    }

    // ─── Reset ───────────────────────────────────────────────────────────
    protected function resetForm(): void
    {
        $this->reset([
            'editId', 'fullName', 'email', 'mobile', 'alternativeMobile', 'address',
            'dob', 'dateOfJoining', 'gender', 'image', 'imageUrl', 'permissions',
            'allowedOrgId', 'aiWriteModules',
        ]);
        $this->isActive = 1;
        $this->step     = 1;
        $this->resetValidation();
    }

    // ─── Render ──────────────────────────────────────────────────────────
    public function render()
    {
        $users = User::where('role', 'sub-super-admin')
            ->when($this->search, fn($q) => $q->where(fn($q) => $q
                ->where('name', 'like', "%{$this->search}%")
                ->orWhere('email', 'like', "%{$this->search}%")
                ->orWhere('mobile_number', 'like', "%{$this->search}%")))
            ->when($this->filterStatus !== '', fn($q) => $q->where('is_active', $this->filterStatus))
            ->when($this->filterOrg !== '', fn($q) => $q->where('allowed_organization_id', $this->filterOrg))
            ->latest()
            ->paginate(12);   // cards: whole rows of 2, 3, 4 or 6

        $analytics = [
            'total'    => User::where('role', 'sub-super-admin')->count(),
            'active'   => User::where('role', 'sub-super-admin')->where('is_active', 1)->count(),
            'inactive' => User::where('role', 'sub-super-admin')->where('is_active', 0)->count(),
        ];

        return view('livewire.super-admin.users', [
            'users'         => $users,
            'analytics'     => $analytics,
            'catalog'       => $this->permissionCatalog(),
            'organizations' => \App\Models\Organization::orderBy('name')->get(['id', 'name']),
        ]);
    }
}
