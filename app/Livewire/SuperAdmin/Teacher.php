<?php

namespace App\Livewire\SuperAdmin;

use App\Helpers\CityGetHelper;
use App\Models\Organization;
use App\Models\Teacher\TeacherDetail;
use App\Models\User;
use App\Services\ZeptoMailService;
use App\Support\LoginIdentifier;
use App\Support\Usernames;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use WireUi\Traits\WireUiActions;
use App\Support\NameOrder;

class Teacher extends Component
{
    use WireUiActions, WithFileUploads, WithPagination;
    use \App\Livewire\Concerns\SuperAdminSchoolExport;

    public int $totalSchools      = 0;
    public int $totalTeachers     = 0;
    public int $activeTeachers    = 0;
    public int $inactiveTeachers  = 0;

    public bool   $showViewModal  = false;
    public string $viewModalTitle = '';
    public array  $viewData       = [];
    public        $teacherImageUrl = null;

    public string $search             = '';
    public string $filterOrganization = '';
    public string $filterGender       = '';
    public string $filterStatus       = '';
    public int    $perPage            = 100;

    public $organizations = [];

    // ─── Add Teacher Panel ────────────────────────────────────────────────────
    public bool   $showAddPanel       = false;
    public string $addOrgId           = '';
    public string $addName            = '';
    public string $addEmail           = '';
    public string $addMobile          = '';
    public string $addDob             = '';
    public string $addGender          = '';
    public string $addEmployeeId      = '';
    public string $addDateOfJoining   = '';
    public string $addQualification   = '';
    public string $addAddress         = '';
    public string $addPincode         = '';
    public string $addEmergencyContact = '';
    public string $addState           = '';
    public string $addCity            = '';
    public        $addImage           = null;   // profile photo upload
    public        $addActive          = 0;      // Active (can log in) checkbox
    public        $addStates          = [];
    public        $addCities          = [];

    // ─── Delete Confirm ───────────────────────────────────────────────────────
    public bool $showDeleteConfirm = false;
    public      $deleteTargetId    = null;

    // ─── Edit Teacher Panel ───────────────────────────────────────────────────
    public bool   $showEditPanel          = false;
    public        $editDetailId           = null;
    public        $editUserId             = null;
    public string $editOrgId              = '';
    public string $editName               = '';
    public string $editEmail              = '';
    public string $editMobile             = '';
    public string $editDob                = '';
    public string $editGender             = '';
    public string $editEmployeeId         = '';
    public string $editDateOfJoining      = '';
    public string $editQualification      = '';
    public string $editAddress            = '';
    public string $editPincode            = '';
    public string $editEmergencyContact   = '';
    public string $editState              = '';
    public string $editCity               = '';
    public        $editImage              = null;   // new profile photo upload
    public        $editImageUrl           = null;   // existing photo
    public        $editActive             = 0;      // Active (can log in) checkbox
    public        $editStates             = [];
    public        $editCities             = [];

    protected $queryString = [
        'search'             => ['except' => '', 'history' => false],
        'filterOrganization' => ['except' => '', 'history' => false],
        'filterGender'       => ['except' => '', 'history' => false],
        'filterStatus'       => ['except' => '', 'history' => false],
    ];

    protected $listeners = ['onViewTeacherSuperAdmin' => 'viewTeacher', 'onDeleteTeacherSuperAdmin'];


    public function mount(): void
    {
        $this->organizations = Organization::orderBy('name')->get();
        $this->loadStats();
    }


    private function baseQuery()
    {
        return TeacherDetail::with(['user', 'user.organization', 'assignedSubjects.subject', 'assignedClasses'])
            ->when($this->filterOrganization, fn($q) => $q->whereHas('user', fn($q) => $q->where('organization_id', $this->filterOrganization)))
            ->when($this->search, fn($q) => $q->where(fn($q) => $q
                ->where('employee_id', 'like', "%{$this->search}%")
                ->orWhere('qualification', 'like', "%{$this->search}%")
                ->orWhereHas('user', fn($q) => $q
                    ->where('name', 'like', "%{$this->search}%")
                    ->orWhere('username', 'like', "%{$this->search}%")
                    ->orWhere('email', 'like', "%{$this->search}%")
                    ->orWhere('mobile_number', 'like', "%{$this->search}%")
                )
            ))
            ->when($this->filterGender, fn($q) => $q->whereHas('user', fn($q) => $q->where('gender', $this->filterGender)))
            ->when($this->filterStatus !== '', fn($q) => $q->whereHas('user', fn($q) => $q->where('is_active', $this->filterStatus)));
    }

    private function loadStats(): void
    {
        $this->totalSchools     = Organization::count();
        $this->totalTeachers    = $this->baseQuery()->count();
        $this->activeTeachers   = $this->baseQuery()->whereHas('user', fn($q) => $q->where('is_active', 1))->count();
        $this->inactiveTeachers = $this->baseQuery()->whereHas('user', fn($q) => $q->where('is_active', 0))->count();
    }


    public function updatedSearch(): void
    {
        $this->resetPage();
        $this->loadStats();
    }

    public function updatedFilterOrganization(): void
    {
        $this->resetPage();
        $this->loadStats();
    }

    public function updatedFilterGender(): void
    {
        $this->resetPage();
        $this->loadStats();
    }

    public function updatedFilterStatus(): void
    {
        $this->resetPage();
        $this->loadStats();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'filterOrganization', 'filterGender', 'filterStatus']);
        $this->resetPage();
        $this->loadStats();
    }

    // ─── View ─────────────────────────────────────────────────────────────────

    public function viewTeacher($id): void
    {
        $user = User::with([
            'teacherDetail',
            'teacherDetail.assignedSubjects.subject',
            'organization',
        ])->find($id);

        if (!$user) {
            $this->notification()->error('Teacher not found!');
            return;
        }

        $detail   = $user->teacherDetail ?? null;
        $subjects = $detail?->assignedSubjects?->count()
            ? $detail->assignedSubjects->pluck('subject.name')->filter()->implode(', ')
            : '—';

        $this->teacherImageUrl = $user->image ?? null;
        $this->viewModalTitle  = 'Teacher Details';
        $this->viewData        = [
            'user'        => $user,
            'detail'      => $detail,
            'subjects'    => $subjects,
            'school_name' => $user->organization?->name ?? '—',
        ];
        $this->showViewModal = true;
    }

    public function closeViewModal(): void
    {
        $this->showViewModal  = false;
        $this->viewData       = [];
        $this->viewModalTitle = '';
    }

    /**
     * Send Credentials (the view's footer): the WhatsApp welcome again, to
     * this teacher's mobile. Looked up through TeacherDetail so a super
     * admin limited to one school reaches only that school's teachers.
     */
    public function sendCredentials(): void
    {
        $userId = $this->viewData['user']->id ?? null;
        $user   = $userId && TeacherDetail::where('user_id', $userId)->exists() ? User::find($userId) : null;
        if (!$user) {
            $this->notification()->error('Teacher not found!');
            return;
        }

        $result = \App\Services\WelcomeWhatsApp::resend($user, 'teacher');
        $result['ok']
            ? $this->notification()->success('Credentials sent', $result['message'])
            : $this->notification()->error('Not sent', $result['message']);
    }

    // ─── Delete ───────────────────────────────────────────────────────────────

    public function onDeleteTeacherSuperAdmin($id): void
    {
        $this->deleteTargetId    = $id;
        $this->showDeleteConfirm = true;
    }

    public function cancelDelete(): void
    {
        $this->showDeleteConfirm = false;
        $this->deleteTargetId    = null;
    }

    public function doDeleteTeacher($id): void
    {
        $detail = TeacherDetail::find($id);
        if ($detail) {
            $user = User::find($detail->user_id);
            if ($user?->image) {
                Storage::disk('s3')->delete(parse_url($user->image, PHP_URL_PATH));
            }
            $detail->delete();
            $user?->delete();
            $this->showDeleteConfirm = false;
            $this->deleteTargetId    = null;
            $this->loadStats();
            $this->resetPage();
            $this->notification()->success('Teacher deleted successfully!');
        } else {
            $this->notification()->error('Teacher not found!');
        }
    }

    // ─── Edit Teacher Panel ────────────────────────────────────────────────────

    /** The view's Edit: the view closes and the teacher opens in the form. */
    public function editFromView($id): void
    {
        $this->closeViewModal();
        $this->openEditPanel($id);
    }

    public function openEditPanel($id): void
    {
        $detail = TeacherDetail::with(['user'])->find($id);
        if (!$detail) {
            $this->notification()->error('Teacher not found!');
            return;
        }

        $this->editStates = (new CityGetHelper())->getState();

        $this->editDetailId         = $detail->id;
        $this->editUserId           = $detail->user_id;
        $this->editOrgId            = (string) ($detail->organization_id ?? '');
        $this->editName             = $detail->user?->name ?? '';
        $this->editEmail            = $detail->user?->email ?? '';
        $this->editMobile           = $detail->user?->mobile_number ?? '';
        $this->editDob              = $detail->user?->dob ?? '';
        $this->editGender           = $detail->user?->gender ?? '';
        $this->editEmployeeId       = $detail->employee_id ?? '';
        $this->editDateOfJoining    = $detail->date_of_joining
            ? \Carbon\Carbon::parse($detail->date_of_joining)->format('Y-m-d')
            : '';
        $this->editQualification    = $detail->qualification ?? '';
        $this->editAddress          = $detail->address ?? '';
        $this->editState            = $detail->state ?? '';
        $this->editCity             = $detail->city ?? '';
        $this->editPincode          = $detail->pincode ?? '';
        $this->editEmergencyContact = $detail->emergency_contact ?? '';
        $this->editImage            = null;
        $this->editImageUrl         = $detail->user?->image;
        $this->editActive           = (int) ($detail->user?->is_active ?? 0);

        $this->editCities = $this->editState
            ? (new CityGetHelper())->cityGetByState($this->editState)
            : [];

        $this->resetValidation();
        $this->showEditPanel = true;
    }

    public function closeEditPanel(): void
    {
        $this->showEditPanel = false;
        $this->resetValidation();
    }

    public function updatedEditState(): void
    {
        $this->editCity   = '';
        $this->editCities = $this->editState
            ? (new CityGetHelper())->cityGetByState($this->editState)
            : [];
    }

    public function saveEditTeacher(): void
    {
        $this->editEmail = trim($this->editEmail);

        // Validation mirrors the admin Edit Teacher form exactly, plus the school select.
        $this->validate([
            'editOrgId'            => 'required|integer|exists:organizations,id',
            'editName'             => 'required|string|max:50|regex:/^[A-Za-z ]+$/',
            // Two teachers may share an address; the username tells them apart.
            'editEmail'            => 'nullable|email:rfc|max:191',
            'editMobile'           => 'required|digits:10',
            'editDob'              => 'required|date|before:today',
            'editGender'           => 'required|string|in:male,female,other',
            'editEmployeeId'       => 'required|string|max:20',
            'editDateOfJoining'    => 'required|date|before_or_equal:today',
            'editQualification'    => 'required|string|max:50',
            'editAddress'          => 'required|string|max:1000',
            'editPincode'          => 'required|digits:6',
            'editEmergencyContact' => 'required|digits:10',
            'editImage'            => 'nullable|image|max:1024', // 1 MB
        ], [
            'editName.regex'             => 'Name may contain only letters and spaces.',
            'editMobile.digits'          => 'Mobile number must be exactly 10 digits.',
            'editEmergencyContact.digits'=> 'Emergency contact must be exactly 10 digits.',
            'editPincode.digits'         => 'Pincode must be exactly 6 digits.',
            'editImage.max'              => 'Image must be 1 MB or smaller.',
        ]);

        if (LoginIdentifier::emailReserved($this->editEmail)) {
            $this->addError('editEmail', 'This email belongs to a school account. Please use a different one.');
            return;
        }
        // Each teacher's own Employee ID in their school (EmployeeIds).
        $this->editEmployeeId = trim((string) $this->editEmployeeId);
        if ($problem = \App\Support\EmployeeIds::problem((int) $this->editOrgId, $this->editEmployeeId, $this->editUserId ? (int) $this->editUserId : null)) {
            $this->addError('editEmployeeId', $problem);
            return;
        }

        $user     = User::find($this->editUserId);
        $oldEmail = $user?->email;
        // And the pre-edit mobile: a new number gets the WhatsApp too.
        $oldMobile = $user?->mobile_number;

        $userData = [
            'name'            => $this->editName,
            'email'           => $this->editEmail,
            'mobile_number'   => $this->editMobile,
            'dob'             => $this->editDob,
            'gender'          => $this->editGender,
            'is_active'       => (int) $this->editActive,
            'organization_id' => $this->editOrgId,
        ];
        // A teacher from before usernames gets one, so they can sign in.
        if ($user && !$user->username) {
            $userData['username'] = Usernames::suggest($this->editName, $this->editEmail, (int) $this->editOrgId);
        }

        if ($this->editImage) {
            if ($user?->image) {
                Storage::disk('s3')->delete(parse_url($user->image, PHP_URL_PATH));
            }
            $path = $this->editImage->store('admin/teachers/images', 's3');
            Storage::disk('s3')->setVisibility($path, 'public');
            $userData['image'] = Storage::disk('s3')->url($path);
        }

        // The profile as it was, so the teacher hears what changed.
        $push = app(\App\Services\TeacherPushNotifier::class);
        $before = $push->profileSnapshot((int) $this->editUserId);

        User::where('id', $this->editUserId)->update($userData);

        TeacherDetail::where('id', $this->editDetailId)->update([
            'organization_id'   => $this->editOrgId,
            'employee_id'       => $this->editEmployeeId,
            'date_of_joining'   => $this->editDateOfJoining,
            'qualification'     => $this->editQualification,
            'phone'             => $this->editMobile,
            'address'           => $this->editAddress,
            'city'              => $this->editCity ?: null,
            'state'             => $this->editState ?: null,
            'pincode'           => $this->editPincode,
            'emergency_contact' => $this->editEmergencyContact,
        ]);
        $push->profileSaved($before);

        // Mobile changed → the new number gets the WhatsApp too.
        if (\App\Services\WelcomeWhatsApp::numberChanged($oldMobile, $this->editMobile)) {
            \App\Services\WelcomeWhatsApp::teacher((int) $this->editUserId);
        }

        // Email changed → re-send credentials to the NEW address with the
        // SAME (unchanged) password, exactly like the admin module. Not for a
        // school on SMS: its logins go by SMS only (WelcomeSms).
        if ($oldEmail && $this->editEmail !== '' && strcasecmp($oldEmail, $this->editEmail) !== 0 && !\App\Services\WelcomeSms::on((int) $this->editOrgId)) {
            try {
                $templateKey = config('services.zeptomail.teacher_password_template_key');
                if ($templateKey) {
                    $fresh = User::find($this->editUserId);
                    ZeptoMailService::sendTemplate($templateKey, $this->editEmail, $this->editName, [
                        'password'      => $fresh?->plainPassword() ?? 'Use your existing password (unchanged)',
                        'email_address' => $this->editEmail,
                        'school_name'   => Organization::find($this->editOrgId)?->name ?? 'School',
                        'username'      => $this->editName,
                        'name'          => $this->editName,
                        'login_url'     => url('/login'),
                    ]);
                    Log::info('SuperAdmin: teacher updated-email credentials sent', ['email' => $this->editEmail]);
                }
            } catch (\Throwable $e) {
                Log::error('SuperAdmin: teacher updated-email credentials failed', ['email' => $this->editEmail, 'error' => $e->getMessage()]);
            }
        }

        $this->closeEditPanel();
        $this->loadStats();
        $this->resetPage();
        $this->notification()->success('Teacher updated successfully!');
    }

    // ─── Export (the school admin's export, for any school) ──────────────────

    /** Export opens the admin's "Export as…" box, the list's school already in it. */
    public function openExportPicker(): void
    {
        $this->resetErrorBag();
        $this->exportSchool     = (string) ($this->exportLockedSchool() ?: $this->filterOrganization);
        $this->showExportPicker = true;
    }

    public function updatedExportSchool(): void
    {
        $this->resetErrorBag('exportSchool');
    }

    /** Excel: the sheet the school's admin downloads (App\Support\TeacherExport). */
    public function exportTeachers()
    {
        if (!$org = $this->exportSchoolId()) {
            return null;
        }
        $this->showExportPicker = false;

        [$headings, $rows] = \App\Support\TeacherExport::data($org);
        $xlsx = \App\Support\TeacherExport::xlsx($headings, $rows);
        $name = 'teachers_' . $this->exportSchoolSlug($org) . '_' . now()->format('Y-m-d') . '.xlsx';

        return response()->streamDownload(fn () => print($xlsx), $name, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /** PDF: the list the school's admin downloads (App\Support\TeacherExport::listPdf). */
    public function exportTeachersPdf()
    {
        if (!$org = $this->exportSchoolId()) {
            return null;
        }
        $this->showExportPicker = false;

        $bytes = \App\Support\TeacherExport::listPdf($org);
        $name  = 'teachers_' . $this->exportSchoolSlug($org) . '_' . now()->format('Y-m-d') . '.pdf';

        return response()->streamDownload(fn () => print($bytes), $name, ['Content-Type' => 'application/pdf']);
    }

    // ─── Add Teacher Panel ────────────────────────────────────────────────────

    public function openAddPanel(): void
    {
        $this->addStates          = (new CityGetHelper())->getState();
        $this->addOrgId           = '';
        $this->addName            = '';
        $this->addEmail           = '';
        $this->addMobile          = '';
        $this->addDob             = '';
        $this->addGender          = '';
        $this->addEmployeeId      = '';
        $this->addDateOfJoining   = now()->format('Y-m-d');
        $this->addQualification   = '';
        $this->addAddress         = '';
        $this->addPincode         = '';
        $this->addEmergencyContact = '';
        $this->addState           = '';
        $this->addCity            = '';
        $this->addImage           = null;
        $this->addActive          = 0;
        $this->addCities          = [];
        $this->resetValidation();
        $this->showAddPanel       = true;
    }

    public function closeAddPanel(): void
    {
        $this->showAddPanel = false;
        $this->resetValidation();
    }

    public function updatedAddState(): void
    {
        $this->addCity   = '';
        $this->addCities = $this->addState
            ? (new CityGetHelper())->cityGetByState($this->addState)
            : [];
    }

    public function saveNewTeacher(): void
    {
        // Email is optional: a teacher signs in with the username.
        $this->addEmail = trim($this->addEmail);

        // Validation mirrors the admin Add Teacher form exactly, plus the school select.
        $this->validate([
            'addOrgId'            => 'required|integer|exists:organizations,id',
            'addName'             => 'required|string|max:50|regex:/^[A-Za-z ]+$/',
            'addEmail'            => 'nullable|email:rfc|max:191',
            'addMobile'           => 'required|digits:10',
            'addDob'              => 'required|date|before:today',
            'addGender'           => 'required|string|in:male,female,other',
            'addEmployeeId'       => 'required|string|max:20',
            'addDateOfJoining'    => 'required|date|before_or_equal:today',
            'addQualification'    => 'required|string|max:50',
            'addAddress'          => 'required|string|max:1000',
            'addPincode'          => 'required|digits:6',
            'addEmergencyContact' => 'required|digits:10',
            'addImage'            => 'nullable|image|max:1024', // 1 MB
        ], [
            'addName.regex'             => 'Name may contain only letters and spaces.',
            'addMobile.digits'          => 'Mobile number must be exactly 10 digits.',
            'addEmergencyContact.digits'=> 'Emergency contact must be exactly 10 digits.',
            'addPincode.digits'         => 'Pincode must be exactly 6 digits.',
            'addImage.max'              => 'Image must be 1 MB or smaller.',
        ]);

        // Teachers and students may share an address; a school account's is its own.
        if (LoginIdentifier::emailReserved($this->addEmail)) {
            $this->addError('addEmail', 'This email belongs to a school account. Please use a different one.');
            return;
        }
        // Each teacher's own Employee ID in their school (EmployeeIds).
        $this->addEmployeeId = trim((string) $this->addEmployeeId);
        if ($problem = \App\Support\EmployeeIds::problem((int) $this->addOrgId, $this->addEmployeeId)) {
            $this->addError('addEmployeeId', $problem);
            return;
        }

        $org           = Organization::findOrFail($this->addOrgId);
        $plainPassword = substr(str_shuffle('abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789@#$!'), 0, 10);

        $userData = [
            'name'            => $this->addName,
            'email'           => $this->addEmail,
            // What they sign in with — made from the name, free across every school.
            'username'        => Usernames::suggest($this->addName, $this->addEmail, (int) $this->addOrgId),
            'mobile_number'   => $this->addMobile,
            'dob'             => $this->addDob,
            'gender'          => $this->addGender,
            'role'            => 'teacher',
            'is_active'       => (int) $this->addActive,
            'organization_id' => $this->addOrgId,
            'password'        => Hash::make($plainPassword),
        ];
        if (Schema::hasColumn('users', 'password_plain')) {
            $userData['password_plain'] = \Illuminate\Support\Facades\Crypt::encryptString($plainPassword);
        }
        if ($this->addImage) {
            $path = $this->addImage->store('admin/teachers/images', 's3');
            Storage::disk('s3')->setVisibility($path, 'public');
            $userData['image'] = Storage::disk('s3')->url($path);
        }

        $user = User::create($userData);

        TeacherDetail::create([
            'user_id'           => $user->id,
            'organization_id'   => $this->addOrgId,
            'employee_id'       => $this->addEmployeeId,
            'date_of_joining'   => $this->addDateOfJoining,
            'qualification'     => $this->addQualification,
            'phone'             => $this->addMobile,
            'address'           => $this->addAddress,
            'city'              => $this->addCity ?: null,
            'state'             => $this->addState ?: null,
            'pincode'           => $this->addPincode,
            'emergency_contact' => $this->addEmergencyContact,
        ]);

        try {
            $templateKey = config('services.zeptomail.teacher_password_template_key');
            if (\App\Services\WelcomeSms::on((int) $org->id)) {
                // A school on SMS: no email — the SMS below is the welcome.
            } elseif ($this->addEmail === '') {
                // None given: nothing to send. WhatsApp below still goes.
            } elseif ($templateKey) {
                ZeptoMailService::sendTemplate($templateKey, $this->addEmail, $this->addName, [
                    'password'      => $plainPassword,
                    'email_address' => $this->addEmail,
                    'school_name'   => $org->name,
                    'username'      => $user->username ?: $this->addName,
                    'name'          => $this->addName,
                    'login_url'     => url('/login'),
                ]);
                Log::info('SuperAdmin: teacher welcome email sent', ['email' => $this->addEmail]);
            } else {
                Log::warning('ZEPTOMAIL_TEACHER_PASSWORD_TEMPLATE_KEY not configured — skipping welcome email.');
            }
        } catch (\Throwable $e) {
            Log::error('Teacher welcome email failed', ['email' => $this->addEmail, 'error' => $e->getMessage()]);
        }

        // And on WhatsApp: the username, and a link to the password and the app.
        \App\Services\WelcomeWhatsApp::teacher((int) $user->id);

        $this->closeAddPanel();
        $this->loadStats();
        $this->resetPage();
        $this->notification()->success('Teacher Added!', $this->addName . ' added to ' . $org->name . '.');
    }

    /**
     * The figures in the header, as on Fees and Students, for the list as
     * filtered: the schools, the teachers, the active and inactive ones with
     * their share, and those added over the last seven days (today included).
     *
     * @return list<array{0: string, 1: string, 2: string, 3: ?string}> label, figure, its colour, a note
     */
    private function headerStats(): array
    {
        $share = fn (int $n) => $this->totalTeachers > 0 ? round($n * 100 / $this->totalTeachers) . '%' : null;
        $week  = $this->baseQuery()->where('teacher_details.created_at', '>=', now()->startOfDay()->subDays(6))->count();

        return [
            ['Schools', number_format($this->totalSchools), 'text-gray-800', null],
            ['Teachers', number_format($this->totalTeachers), 'text-gray-800', null],
            ['Active', number_format($this->activeTeachers), 'text-emerald-600', $share($this->activeTeachers)],
            ['Inactive', number_format($this->inactiveTeachers), 'text-red-500', $share($this->inactiveTeachers)],
            ['This Week', '+' . number_format($week), 'text-blue-600', null],
        ];
    }

    public function render()
    {
        $teachers = $this->baseQuery()->tap(fn ($q) => NameOrder::teachers($q))->paginate($this->perPage);
        $stats    = $this->headerStats();

        // The Export box's schools.
        $exportSchools = $this->showExportPicker ? $this->exportSchools() : collect();

        return view('livewire.super-admin.teacher', compact('teachers', 'stats', 'exportSchools'));
    }
}