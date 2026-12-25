<?php

namespace App\Livewire\Admin;

use App\Helpers\CityGetHelper;
use App\Models\Teacher\TeacherDetail;
use App\Models\Teacher\AssignTeacherStandard;
use App\Models\Teacher\TeacherSubject;
use App\Models\Teacher\TeacherAttendance;
use App\Exports\TeachersExport;
use App\Support\AcademicYear;
use App\Support\PdfFonts;
use Barryvdh\DomPDF\Facade\Pdf;
use Maatwebsite\Excel\Facades\Excel;
use App\Models\Student\Standard;
use App\Models\Student\Section;
use App\Models\Admin\SchoolInfo;
use App\Models\Organization;
use App\Models\User;
use App\Support\LoginIdentifier;
use App\Support\PhotoCircle;
use App\Support\Usernames;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use WireUi\Traits\WireUiActions;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Support\NameOrder;

class Teacher extends Component
{
    use WireUiActions, WithFileUploads, WithPagination;

    /**
     * Shown inside another page — Payroll's Add → Teacher: only this page's
     * add form, open from the start, with no list behind it. The form, its
     * rules and what saving does are this component's own, so a teacher added
     * there is added exactly as here. Closing it tells the page that holds it
     * (teacherFormClosed); a save already announces itself (onTeacherAddUpdate).
     */
    public bool $formOnly = false;

    // ─── Edit state ──────────────────────────────────────────────────────
    public $teacherData = [];

    // ─── Export format chooser (Excel / PDF) ───────────────────────────
    public bool $showExportPicker = false;

    // ─── Form Fields ─────────────────────────────────────────────────────
    public $dob              = '';
    public $teacherName      = '';
    public $teacherEmail     = '';
    // What this teacher signs in with; emails are shared now, this is not.
    public $teacherUsername  = '';
    // Once it is typed in, the name stops suggesting one.
    public bool $usernameTyped = false;
    public $teacherMobile    = '';
    public $teacherGender    = '';
    public $teacherActive    = 1;   // new teachers start Active — uncheck to block login
    public $employeeId       = '';
    public $dateOfJoining    = '';
    public $qualification    = '';
    public $address          = '';
    public $pincode          = '';
    public $emergencyContact = '';

    // ─── Location ────────────────────────────────────────────────────────
    public $states        = [];
    public $cities        = [];
    public $selectedState = null;
    public $selectedCity  = null;

    // ─── Uploads ─────────────────────────────────────────────────────────
    public $teacherImage       = null;
    public $teacherDetailImage = null;
    public $teacherImageUrl    = null;

    // ─── Modal ───────────────────────────────────────────────────────────
    public $open          = false;
    public $openImage     = false;
    public $showViewModal = false;
    public $editId        = null;
    public $imagePath     = null;
    public $viewModalTitle = '';
    public $viewData       = [];

    // ─── Stats ───────────────────────────────────────────────────────────
    public $totalSchools     = 0;
    public $totalTeachers    = 0;
    public $activeTeachers   = 0;
    public $inactiveTeachers = 0;
    public $lastMonthJoining = 0;
    public $thisYearJoining  = 0;

    // ─── Custom delete overlay (replaces broken WireUI dialog) ──────────
    public bool $showDeleteConfirm = false;
    public $deleteTargetId         = null;

    // ─── Search & Filters ────────────────────────────────────────────────
    public string $search        = '';
    public string $filterGender  = '';
    public string $filterStatus  = '';
    public string $filterClass   = '';
    public string $filterSection = '';
    public int    $perPage       = 50;

    // ─── Filter dependencies ─────────────────────────────────────────────
    public $standards      = [];
    public $filterSections = [];

    protected $queryString = [
        'search'        => ['except' => '', 'history' => false],
        'filterGender'  => ['except' => '', 'history' => false],
        'filterStatus'  => ['except' => '', 'history' => false],
        'filterClass'   => ['except' => '', 'history' => false],
        'filterSection' => ['except' => '', 'history' => false],
    ];

    protected $listeners = [
        'onViewTeacherAdmin',
        'onEditTeacher',
        'onDeleteTeacher',
        'onImageClick',
    ];

    public function mount(bool $formOnly = false): void
    {
        $cityHelper       = new CityGetHelper();
        $this->states     = $cityHelper->getState();
        $this->standards  = Standard::where('organization_id', Auth::user()->organization_id)->inClassOrder()->get();
        $this->loadTeacherDashboardData();

        $this->formOnly = $formOnly;
        if ($formOnly) {
            $this->open = true;
        }
    }

    public function loadTeacherDashboardData(): void
    {
        $org = Auth::user()->organization_id;

        $this->totalTeachers = TeacherDetail::where('organization_id', $org)->count();

        $this->lastMonthJoining = TeacherDetail::where('organization_id', $org)
            ->where('date_of_joining', '>=', now()->subMonth())->count();

        $academicYearStart = now()->month >= 3
            ? now()->startOfYear()->addMonths(2)->startOfMonth()
            : now()->subYear()->startOfYear()->addMonths(2)->startOfMonth();
        $this->thisYearJoining = TeacherDetail::where('organization_id', $org)
            ->where('date_of_joining', '>=', $academicYearStart)->count();

        $this->totalSchools = SchoolInfo::where('organization_id', $org)->count();

        $this->activeTeachers = User::where('organization_id', $org)
            ->where('role', 'teacher')->where('is_active', 1)->count();

        $this->inactiveTeachers = User::where('organization_id', $org)
            ->where('role', 'teacher')->where('is_active', 0)->count();
    }

    // ─── Filter resets ───────────────────────────────────────────────────
    public function updatedSearch(): void
    {
        $this->resetPage();
    }
    public function updatedFilterGender(): void
    {
        $this->resetPage();
    }
    public function updatedFilterStatus(): void
    {
        $this->resetPage();
    }
    public function updatedFilterSection(): void
    {
        $this->resetPage();
    }

    public function updatedFilterClass(): void
    {
        $this->resetPage();
        $this->filterSection  = '';
        $this->filterSections = $this->filterClass
            ? Section::where('standard_id', $this->filterClass)->get()
            : [];
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'filterGender', 'filterStatus', 'filterClass', 'filterSection']);
        $this->filterSections = [];
        $this->resetPage();
    }

    // ─── Location ────────────────────────────────────────────────────────
    public function updatedSelectedState($value): void
    {
        $this->cities      = $value ? (new CityGetHelper())->cityGetByState($value) : [];
        $this->selectedCity = null;
    }

    // ─── Modal controls ──────────────────────────────────────────────────
    public function onAddTeacher(): void
    {
        $this->open = true;
    }

    public function closeModal(): void
    {
        $this->open = false;
        $this->resetForm();
        $this->dispatch('onUserAddUpdate');

        if ($this->formOnly) {
            $this->dispatch('teacherFormClosed');
        }
    }

    public function closeViewModal(): void
    {
        $this->showViewModal  = false;
        $this->viewData       = [];
        $this->viewModalTitle = '';
        $this->closePhotoViewer();
    }

    /** Send Credentials (the view's footer): the WhatsApp welcome again, to this teacher's mobile. */
    public function sendCredentials(): void
    {
        $userId = $this->viewData['user']->id ?? null;
        $user   = $userId ? User::where('organization_id', Auth::user()->organization_id)->find($userId) : null;
        if (!$user) {
            $this->notification()->error('Teacher not found!');
            return;
        }

        $result = \App\Services\WelcomeWhatsApp::resend($user, 'teacher');
        $result['ok']
            ? $this->notification()->success('Credentials sent', $result['message'])
            : $this->notification()->error('Not sent', $result['message']);
    }

    public function onImageClick($id): void
    {
        $this->imagePath = User::find($id)?->image;
        $this->openImage = true;
        // Whose photo it is, for Crop in the large view.
        $this->imageUserId = (int) $id;
        // The circle the lists show of it, where Profile opens.
        $this->imageCircle = PhotoCircle::keyed(PhotoCircle::of(User::find($id)));
    }

    // ─── The photo shown large from the list: cropped, and saved at once ───
    /** The teacher whose list photo is shown large. */
    public ?int $imageUserId = null;
    /** The photo editor's cut of it (x-admin.photo-editor). */
    public $listPhotoUpload = null;

    public function updatedListPhotoUpload(): void
    {
        $this->validate(
            ['listPhotoUpload' => 'image|max:1024'],
            ['listPhotoUpload.max' => 'Image must be 1 MB or smaller.', 'listPhotoUpload.image' => 'Please pick an image.']
        );

        $user = $this->imageUserId
            ? User::where('id', $this->imageUserId)->where('role', 'teacher')
                ->where('organization_id', Auth::user()->organization_id)->first()
            : null;
        if (!$user) {
            $this->listPhotoUpload = null;
            $this->notification()->error('Teacher not found!');
            return;
        }

        $path = $this->listPhotoUpload->store('admin/teachers/images', 's3');
        Storage::disk('s3')->setVisibility($path, 'public');
        $old = $user->image;
        $user->update(['image' => Storage::disk('s3')->url($path)]);
        // The uncut one goes only once the cut one is saved.
        if ($old) {
            Storage::disk('s3')->delete(ltrim((string) parse_url($old, PHP_URL_PATH), '/'));
        }

        $this->listPhotoUpload = null;
        $this->imagePath = $user->image;
        // A circle set on the uncut photo is not this one's.
        $this->imageCircle = null;
        $this->notification()->success('Photo updated', 'The cropped photo is saved.');
    }

    // ─── Profile on the large photo: the circle the lists show of it ───
    /** The circle set on the photo shown large ({x, y, w, h}), or null. */
    public ?array $imageCircle = null;

    /** Profile → Save (x-admin.photo-circle): the photo is left as it is. */
    public function saveListPhotoCircle($x, $y, $w, $h): void
    {
        $user = $this->imageUserId
            ? User::where('id', $this->imageUserId)->where('role', 'teacher')
                ->where('organization_id', Auth::user()->organization_id)->first()
            : null;
        if (!$user || !$user->image) {
            $this->notification()->error('Teacher not found!');
            return;
        }
        $rect = PhotoCircle::fromInput(compact('x', 'y', 'w', 'h'));
        if (!$rect) {
            $this->notification()->error('Please set the circle on the photo.');
            return;
        }

        PhotoCircle::store($user, $rect);
        $this->imageCircle = PhotoCircle::keyed(PhotoCircle::of($user));
        $this->notification()->success('Profile photo set', 'The list shows this circle of the photo.');
    }

    public function closeImage(): void
    {
        $this->openImage = false;
    }

    // ─── Save ────────────────────────────────────────────────────────────
    /** A new teacher's name offers a free username, until one is typed in. */
    public function updatedTeacherName(): void
    {
        if ($this->editId || $this->usernameTyped) {
            return;
        }

        $this->teacherUsername = Usernames::suggest($this->teacherName, null, (int) Auth::user()->organization_id);
    }

    public function updatedTeacherUsername(): void
    {
        $this->teacherUsername = Usernames::normalize($this->teacherUsername);
        $this->usernameTyped   = $this->teacherUsername !== '';
        $this->resetValidation('teacherUsername');
    }

    public function onSave(): void
    {
        // Email is optional: a teacher signs in with the username.
        $this->teacherEmail = trim((string) $this->teacherEmail);

        $rules = [
            'teacherName'      => 'required|string|max:50|regex:/^[A-Za-z ]+$/',
            'teacherEmail'     => 'nullable|email:rfc|max:191',
            'teacherUsername'  => ['required', 'string', 'regex:' . Usernames::REGEX],
            'teacherMobile'    => 'required|digits:10',
            'dob'              => 'required|date|before:today',
            'teacherGender'    => 'required|string|in:male,female,other',
            'employeeId'       => 'required|string|max:20',
            'dateOfJoining'    => 'nullable|date|before_or_equal:today',
            'qualification'    => 'required|string|max:50',
            'address'          => 'required|string|max:1000',
            'pincode'          => 'required|digits:6',
            'emergencyContact' => 'nullable|digits:10',
            'teacherImage'     => 'nullable|image|max:1024', // 1 MB
        ];

        $messages = [
            'teacherName.regex'       => 'Name may contain only letters and spaces.',
            'teacherName.max'         => 'Name may not be longer than 50 characters.',
            'employeeId.max'          => 'Employee ID may not be longer than 20 characters.',
            'qualification.max'       => 'Qualification may not be longer than 50 characters.',
            'teacherImage.max'        => 'Image must be 1 MB or smaller.',
            'teacherMobile.digits'    => 'Mobile number must be exactly 10 digits.',
            'emergencyContact.digits' => 'Emergency contact must be exactly 10 digits.',
            'pincode.digits'          => 'Pincode must be exactly 6 digits.',
            'teacherUsername.required' => 'Give this teacher a username to sign in with.',
            'teacherUsername.regex'    => Usernames::rulesLine(),
        ];

        // Two teachers may share an email — a department's address, a family's.
        // The username is what tells them apart, so that is what must be free.
        $this->teacherUsername = Usernames::normalize($this->teacherUsername);
        if ($problems = Usernames::problems($this->teacherUsername, $this->editId ?: null)) {
            $this->addError('teacherUsername', implode(' ', $problems));
            return;
        }
        if (LoginIdentifier::emailReserved($this->teacherEmail)) {
            $this->addError('teacherEmail', 'This email belongs to a school account. Please use a different one.');
            return;
        }

        $this->validate($rules, $messages);

        // Each teacher's own Employee ID in the school (EmployeeIds).
        $this->employeeId = trim((string) $this->employeeId);
        if ($problem = \App\Support\EmployeeIds::problem((int) Auth::user()->organization_id, $this->employeeId, $this->editId ? (int) $this->editId : null)) {
            $this->addError('employeeId', $problem);
            return;
        }

        try {
            $isEdit         = (bool) $this->editId;
            $plainPassword  = null;
            $teacher        = $isEdit ? User::findOrFail($this->editId) : new User();

            // Remember the pre-edit email so we can notify the teacher at their
            // NEW address when an admin changes it. Password is never touched here.
            $oldEmail       = $isEdit ? $teacher->email : null;
            // And the pre-edit mobile: a new number gets the WhatsApp too.
            $oldMobile      = $isEdit ? $teacher->mobile_number : null;

            // Build base user payload (only User-table columns!)
            // dob + gender are added below via direct property set IFF the
            // columns exist on the users table — lms:migrate adds them but
            // we guard against a DB that's never had that command run.
            $userData = [
                'name'            => $this->teacherName,
                'email'           => $this->teacherEmail,
                'username'        => $this->teacherUsername,
                'mobile_number'   => $this->teacherMobile,
                'role'            => 'teacher',
                'is_active'       => $this->teacherActive ?? 0,
                'organization_id' => Auth::user()->organization_id,
            ];

            if ($this->teacherImage) {
                if ($teacher->image) {
                    Storage::disk('s3')->delete(parse_url($teacher->image, PHP_URL_PATH));
                }
                $path = $this->teacherImage->store('admin/teachers/images', 's3');
                Storage::disk('s3')->setVisibility($path, 'public');
                $userData['image'] = Storage::disk('s3')->url($path);
            }

            if (!$isEdit) {
                $plainPassword       = substr(str_shuffle('abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789@#$!'), 0, 10);
                $userData['password'] = Hash::make($plainPassword);
                if (Schema::hasColumn('users', 'password_plain')) {
                    $userData['password_plain'] = \Illuminate\Support\Facades\Crypt::encryptString($plainPassword);
                }
            }

            $teacher->fill($userData);

            // dob/gender are added by `php artisan lms:migrate` — set them
            // only if those columns actually exist. Prevents
            // SQLSTATE[42S22] Unknown column 'dob' if migrate never ran.
            if (Schema::hasColumn('users', 'dob')) {
                $teacher->dob = $this->dob;
            }
            if (Schema::hasColumn('users', 'gender')) {
                $teacher->gender = $this->teacherGender;
            }

            // Atomic save — User row + TeacherDetail go together or not at all.
            // Wrapping them in one transaction means a mid-flow failure can't
            // leave an orphan User without its detail row, and lets several
            // admins on different devices create teachers concurrently without
            // half-written records. updateOrCreate is keyed on user_id so a
            // retried/concurrent save is idempotent rather than erroring.
            // attempts=5 → Laravel auto-retries the whole transaction on a
            // deadlock/lock-timeout, so many admins on different devices creating
            // teachers at the same instant all succeed without surfacing errors.
            DB::transaction(function () use ($teacher) {
                $teacher->save();

                // TeacherDetail upsert
                TeacherDetail::updateOrCreate(
                    ['user_id' => $teacher->id],
                    [
                        'organization_id'   => Auth::user()->organization_id,
                        'employee_id'       => $this->employeeId,
                        'date_of_joining'   => $this->dateOfJoining ?: null,
                        'qualification'     => $this->qualification,
                        'phone'             => $this->teacherMobile,
                        'address'           => $this->address,
                        'city'              => $this->selectedCity ?: null,
                        'state'             => $this->selectedState ?: null,
                        'pincode'           => $this->pincode,
                        'emergency_contact' => $this->emergencyContact ?: null,
                    ]
                );
            }, 5);

            // On WhatsApp too, on creation only: the username, and a link to
            // the password and the app. After the response, like the email.
            if (!$isEdit) {
                \App\Services\WelcomeWhatsApp::teacher((int) $teacher->id);
            }

            // Welcome email on creation only, after the response: the username
            // they sign in with and the password — no longer their email as the
            // login. See sendCredentialsMail().
            if (!$isEdit && $plainPassword) {
                $this->sendCredentialsMail($teacher, $plainPassword, 'welcome');
            }

            // Email changed on an edit → send updated credentials to the NEW
            // address. The password is unchanged — include the stored one when
            // known, otherwise tell them to keep using their existing one.
            // Mobile changed on an edit → the new number gets the WhatsApp
            // (username, and the link to the password and the app).
            if ($isEdit && \App\Services\WelcomeWhatsApp::numberChanged($oldMobile, $this->teacherMobile)) {
                \App\Services\WelcomeWhatsApp::teacher((int) $teacher->id);
            }

            if ($isEdit && $oldEmail && strcasecmp($oldEmail, $teacher->email) !== 0) {
                $this->sendCredentialsMail(
                    $teacher,
                    $teacher->plainPassword() ?? 'Use your existing password (unchanged)',
                    'updated-email'
                );
            }

            $this->notification()->success(
                $isEdit ? 'Teacher Updated Successfully!' : 'Teacher Created Successfully!'
            );

            // Clear any active search so the newly-added teacher's email doesn't auto-filter the list
            $this->search = '';
            $this->resetForm();

            $this->loadTeacherDashboardData();
            $this->resetPage();
            $this->dispatch('onTeacherAddUpdate');
        } catch (\Throwable $e) {
            $this->notification()->error('Error Saving Teacher', $e->getMessage());
            logger()->error('Teacher save error: ' . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
        }
    }

    // ─── View ────────────────────────────────────────────────────────────
    public function onViewTeacherAdmin($id): void
    {
        $detail = TeacherDetail::with('user')->find($id);

        if (!$detail || !$detail->user) {
            $this->notification()->error('Teacher not found!');
            return;
        }

        $assignments = AssignTeacherStandard::with(['standard', 'section'])
            ->where('teacher_detail_id', $detail->id)->get();

        $this->teacherImageUrl = $detail->user->image;
        $this->viewModalTitle  = 'Teacher Details';
        $this->viewData        = [
            'user'        => $detail->user,
            'detail'      => $detail,
            'assignments' => $assignments,
            'attendance'  => $this->teacherAttendanceSummary($detail->id),
        ];
        $this->showViewModal = true;
    }

    /**
     * The foot of the View panel: days present out of days marked, and the
     * percentage — counted as the export counts them (present = status 1).
     * "-" when nothing is marked yet, or when it can't be worked out.
     */
    private function teacherAttendanceSummary(int $teacherDetailId): string
    {
        try {
            $row = TeacherAttendance::where('teacher_detail_id', $teacherDetailId)
                ->selectRaw('COUNT(*) as total, SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as present')
                ->first();
            $total   = (int) ($row->total ?? 0);
            $present = (int) ($row->present ?? 0);
            if ($total === 0) {
                return '-';
            }
            $pct = rtrim(rtrim(number_format($present / $total * 100, 1), '0'), '.');

            return "{$present} / {$total} ({$pct}%)";
        } catch (\Throwable $e) {
            logger()->warning('Teacher view attendance summary failed: ' . $e->getMessage());
            return '-';
        }
    }

    /**
     * A teacher's sign-in details by email: their username and the password.
     * Teachers sign in with their username (the login refuses a teacher's
     * email), so the email no longer stands in as the login. Sent after the
     * response, like the WhatsApp. Our own mail (ZeptoMail, no template) goes
     * first so it says exactly that; should ZeptoMail refuse it, the teacher
     * password template goes instead, with the username where it had the email.
     */
    private function sendCredentialsMail(User $teacher, string $password, string $kind): void
    {
        // A school on SMS: its logins go by SMS only (WelcomeSms).
        if (!$teacher->email || \App\Services\WelcomeSms::on((int) $teacher->organization_id)) {
            return;
        }

        $schoolName = Organization::find(Auth::user()->organization_id)?->name ?? 'School';
        $username   = $teacher->username ?: $teacher->name;

        $payload = [
            'to_email'     => $teacher->email,
            'to_name'      => $teacher->name,
            'subject'      => $schoolName . ' - Your SuperLMS login details',
            'html'         => view('emails.teacher-credentials', [
                'schoolName' => $schoolName,
                'name'       => $teacher->name,
                'username'   => $username,
                'password'   => $password,
            ])->render(),
            'template_key' => config('services.zeptomail.teacher_password_template_key'),
            'merge'        => [
                'password'      => $password,
                'email_address' => $username,
                'school_name'   => $schoolName,
                'username'      => $username,
                'name'          => $teacher->name,
                'login_url'     => url('/login'),
            ],
        ];

        dispatch(function () use ($payload, $kind) {
            try {
                \App\Services\ZeptoMailService::sendRaw($payload['subject'], $payload['html'], $payload['to_email'], $payload['to_name']);
                logger()->info("Teacher {$kind} email sent (after-response) to: " . $payload['to_email']);
                return;
            } catch (\Throwable $e) {
                logger()->warning("Teacher {$kind} email failed for {$payload['to_email']}, trying the template: " . $e->getMessage());
            }

            if (!$payload['template_key']) {
                logger()->warning('ZEPTOMAIL_TEACHER_PASSWORD_TEMPLATE_KEY not configured — no ' . $kind . ' email for ' . $payload['to_email']);
                return;
            }

            try {
                \App\Services\ZeptoMailService::sendTemplate(
                    $payload['template_key'],
                    $payload['to_email'],
                    $payload['to_name'],
                    $payload['merge'],
                );
                logger()->info("Teacher {$kind} email (template) sent (after-response) to: " . $payload['to_email']);
            } catch (\Throwable $e) {
                logger()->error("Teacher {$kind} email (template) failed for {$payload['to_email']}: " . $e->getMessage());
            }
        })->afterResponse();
    }

    // ─── Photo, from the View panel ──────────────────────────────────────
    // The photo opens large; from there it can be changed or taken off.
    public bool $showPhotoViewer    = false;
    public bool $confirmPhotoRemove = false;
    public $viewPhotoUpload         = null;

    public function openPhotoViewer(): void
    {
        $this->confirmPhotoRemove = false;
        $this->showPhotoViewer    = true;
    }

    public function closePhotoViewer(): void
    {
        $this->showPhotoViewer    = false;
        $this->confirmPhotoRemove = false;
        $this->resetValidation('viewPhotoUpload');
    }

    /** The teacher open in the View panel, only if they are of this school. */
    private function viewedTeacher(): ?User
    {
        $id = $this->viewData['user']->id ?? null;

        return $id
            ? User::where('id', $id)->where('role', 'teacher')
                ->where('organization_id', Auth::user()->organization_id)->first()
            : null;
    }

    /** A new photo picked in the viewer is saved at once, in place of the old. */
    public function updatedViewPhotoUpload(): void
    {
        $this->validate(
            ['viewPhotoUpload' => 'image|max:1024'],
            ['viewPhotoUpload.max' => 'Image must be 1 MB or smaller.', 'viewPhotoUpload.image' => 'Please pick an image.']
        );

        $teacher = $this->viewedTeacher();
        if (!$teacher) {
            $this->notification()->error('Teacher not found!');
            return;
        }

        if ($teacher->image) {
            Storage::disk('s3')->delete(ltrim((string) parse_url($teacher->image, PHP_URL_PATH), '/'));
        }
        $path = $this->viewPhotoUpload->store('admin/teachers/images', 's3');
        Storage::disk('s3')->setVisibility($path, 'public');
        $teacher->update(['image' => Storage::disk('s3')->url($path)]);

        $this->viewPhotoUpload = null;
        $this->refreshViewedPhoto($teacher);
        $this->notification()->success('Photo updated', 'The new photo is saved.');
    }

    public function removeTeacherPhoto(): void
    {
        $teacher = $this->viewedTeacher();
        if (!$teacher) {
            $this->notification()->error('Teacher not found!');
            return;
        }

        if ($teacher->image) {
            Storage::disk('s3')->delete(ltrim((string) parse_url($teacher->image, PHP_URL_PATH), '/'));
        }
        $teacher->update(['image' => null]);

        $this->refreshViewedPhoto($teacher);
        $this->closePhotoViewer();
        $this->notification()->success('Photo removed', 'The teacher has no photo now.');
    }

    private function refreshViewedPhoto(User $teacher): void
    {
        $this->viewData['user'] = $teacher->fresh();
        if (isset($this->viewData['detail'])) {
            $this->viewData['detail']->setRelation('user', $this->viewData['user']);
        }
        $this->teacherImageUrl = $this->viewData['user']->image;
    }

    // ─── Edit ────────────────────────────────────────────────────────────
    public function onEditTeacher($id): void
    {
        $detail = TeacherDetail::find($id);
        if (!$detail) {
            abort(404);
        }

        $user = User::find($detail->user_id);
        if (!$user) {
            abort(404);
        }

        $this->teacherData      = $user->toArray();
        $this->editId           = $user->id;
        $this->teacherName      = (string) ($user->name ?? '');
        $this->teacherEmail     = (string) ($user->email ?? '');
        $this->teacherUsername  = (string) ($user->username ?? '');
        $this->usernameTyped    = $this->teacherUsername !== '';
        $this->teacherMobile    = (string) ($user->mobile_number ?? '');
        $this->teacherActive    = (int) ($user->is_active ?? 0);
        // dob/gender may be Carbon/null depending on whether lms:migrate added the columns
        $this->dob = $user->dob
            ? (is_string($user->dob) ? \Carbon\Carbon::parse($user->dob)->format('Y-m-d') : $user->dob->format('Y-m-d'))
            : '';
        $this->teacherGender    = (string) ($user->gender ?? '');
        $this->employeeId       = (string) ($detail->employee_id ?? '');
        $this->dateOfJoining    = $detail->date_of_joining ? $detail->date_of_joining->format('Y-m-d') : '';
        $this->qualification    = (string) ($detail->qualification ?? '');
        $this->address          = (string) ($detail->address ?? '');
        $this->selectedState    = $detail->state ?: null;
        $this->selectedCity     = $detail->city ?: null;
        $this->pincode          = (string) ($detail->pincode ?? '');
        $this->emergencyContact = (string) ($detail->emergency_contact ?? '');
        $this->teacherImageUrl  = $user->image;

        // Pre-load cities for the selected state so the City dropdown is populated
        if ($this->selectedState) {
            $this->cities = (new CityGetHelper())->cityGetByState($this->selectedState);
        }

        if ($this->selectedState) {
            $this->cities = (new CityGetHelper())->cityGetByState($this->selectedState);
        }

        $this->open = true;
        $this->dispatch('onUserAddUpdate');
    }

    // ─── Delete (custom overlay — replaces broken WireUI dialog) ────────
    public function onDeleteTeacher($id): void
    {
        $this->deleteTargetId    = $id;
        $this->showDeleteConfirm = true;
    }

    public function cancelDelete(): void
    {
        $this->showDeleteConfirm = false;
        $this->deleteTargetId    = null;
    }

    public function confirmDelete(): void
    {
        $detail = TeacherDetail::find($this->deleteTargetId);

        if ($detail) {
            AssignTeacherStandard::where('teacher_detail_id', $detail->id)->delete();
            $user = User::find($detail->user_id);
            if ($user && $user->image) {
                Storage::disk('s3')->delete(parse_url($user->image, PHP_URL_PATH));
            }
            $detail->delete();
            $user?->delete();
            $this->notification()->success('Teacher Deleted Successfully!');
            $this->loadTeacherDashboardData();
            $this->resetPage();
            $this->dispatch('onUserAddUpdate');
        } else {
            $this->notification()->error('Teacher not found!');
        }

        $this->showDeleteConfirm = false;
        $this->deleteTargetId    = null;
    }

    // Keep alias for any legacy callers
    public function doDeleteTeacher($id = null): void
    {
        if ($id) $this->deleteTargetId = $id;
        $this->confirmDelete();
    }

    // ─── Export ──────────────────────────────────────────────────────────
    /**
     * Export teachers as an Excel (.xlsx) file. Each row carries the full form
     * data plus overall attendance, the subjects the teacher is assigned to
     * (with class/section) and bank details. Missing values are shown as a dash.
     */
    public function openExportPicker(): void  { $this->showExportPicker = true; }
    public function closeExportPicker(): void { $this->showExportPicker = false; }

    public function exportTeachers(): StreamedResponse
    {
        $this->showExportPicker = false;

        $org = Auth::user()->organization_id;

        [$headings, $rows] = $this->teacherExportData($org);

        $stamp = now()->format('Y-m-d');

        // Excel (.xlsx).
        $xlsx = Excel::raw(new TeachersExport($headings, $rows), \Maatwebsite\Excel\Excel::XLSX);

        return response()->streamDownload(function () use ($xlsx) {
            echo $xlsx;
        }, "teachers_{$stamp}.xlsx", [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Export teachers as a PDF in the Students PDF's layout: up to ten to an
     * A4 landscape page, one row each — serial number, photo in a small
     * circle, then cells of four fields (every Add Teacher field, bank
     * details, class-teacher duty, subjects, overall attendance) — without
     * the month-by-month attendance (App\Support\TeacherExport::listPdf).
     */
    public function exportTeachersPdf(): StreamedResponse
    {
        $this->showExportPicker = false;

        $bytes = \App\Support\TeacherExport::listPdf((int) Auth::user()->organization_id);

        $stamp = now()->format('Y-m-d');
        return response()->streamDownload(fn () => print($bytes), "teachers_{$stamp}.pdf", [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /**
     * Render a landscape export PDF with our bundled fonts; falls back to
     * default fonts if the dompdf font cache can't be written.
     */
    protected function renderExportPdf(string $view, array $data): string
    {
        $fontCache = storage_path('fonts');
        if (!is_dir($fontCache)) {
            @mkdir($fontCache, 0775, true);
        }

        $render = function (string $fontCss) use ($view, $data, $fontCache): string {
            return Pdf::loadView($view, $data + compact('fontCss'))
                ->setPaper('a4', 'landscape')
                ->setOption('dpi', 130)
                ->setOption('isHtml5ParserEnabled', true)
                ->setOption('isRemoteEnabled', true)
                ->setOption('isFontSubsettingEnabled', true)
                ->setOption('fontDir', $fontCache)
                ->setOption('fontCache', $fontCache)
                ->setOption('defaultFont', 'DejaVu Sans')
                ->output();
        };

        try {
            return $render(PdfFonts::faceCss());
        } catch (\Throwable $e) {
            logger()->warning('Export PDF custom-font render failed, using fallback: ' . $e->getMessage());
            return $render('');
        }
    }

    /**
     * Build the export dataset. Returns [$headings, $flatRows, $records]:
     *   - $flatRows - one associative row per teacher (keys are the column
     *                 headings) for the spreadsheet. Carries every Add Teacher
     *                 form field, bank details, the class they are class-teacher
     *                 of, the subjects they teach, and attendance for each month
     *                 of the running session.
     *   - $records  - the same data reshaped into PDF record cards.
     * Anything unavailable becomes "-".
     */
    private function teacherExportData(int $org): array
    {
        $teachers = TeacherDetail::with(['user', 'assignedClasses'])
            ->where('organization_id', $org)
            ->tap(fn ($q) => NameOrder::teachers($q))
            ->get();

        $ids = $teachers->pluck('id')->all();

        // Teacher bank columns only exist if `lms:migrate` ever added them.
        $hasBank = Schema::hasColumn('teacher_details', 'bank_name');
        $dash    = fn ($v) => ($v === null || $v === '') ? '-' : $v;

        $months      = AcademicYear::months();
        $sessionFrom = AcademicYear::start();
        $sessionTo   = AcademicYear::end();
        $session     = AcademicYear::label();

        // Attendance month by month, in one aggregate rather than per teacher.
        $monthly = TeacherAttendance::whereIn('teacher_detail_id', $ids)
            ->whereBetween('attendance_date', [$sessionFrom, $sessionTo])
            ->selectRaw("teacher_detail_id, DATE_FORMAT(attendance_date, '%Y-%m') as ym,
                         COUNT(*) as total, SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as present")
            ->groupBy('teacher_detail_id', 'ym')
            ->get()
            ->groupBy('teacher_detail_id');

        // Lifetime attendance totals.
        $overall = TeacherAttendance::whereIn('teacher_detail_id', $ids)
            ->selectRaw('teacher_detail_id, COUNT(*) as total, SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as present')
            ->groupBy('teacher_detail_id')
            ->get()
            ->keyBy('teacher_detail_id');

        // Subjects taught, one query for everyone.
        $subjectsByTeacher = TeacherSubject::with(['subject:id,name', 'standard:id,name', 'section:id,name'])
            ->whereIn('teacher_detail_id', $ids)
            ->get()
            ->groupBy('teacher_detail_id');

        $rows    = [];
        $records = [];

        foreach ($teachers as $i => $t) {
            $u = $t->user;

            $att      = $overall->get($t->id);
            $attTotal = (int) ($att->total ?? 0);
            $attPres  = (int) ($att->present ?? 0);
            $attStr   = $attTotal > 0 ? "{$attPres} / {$attTotal}" : '-';
            $attPct   = $attTotal > 0 ? round($attPres / $attTotal * 100, 1) . '%' : '-';

            // Month cells read "present/total"; a month with nothing marked is a dash.
            $byMonth    = ($monthly->get($t->id) ?? collect())->keyBy('ym');
            $monthCells = [];
            foreach ($months as $m) {
                $mRow = $byMonth->get($m['key']);
                $monthCells[$m['label']] = $mRow
                    ? ((int) $mRow->present) . '/' . ((int) $mRow->total)
                    : '-';
            }

            // Class-teacher duty - "5 - A", several joined by a comma.
            $classTeacherOf = $t->assignedClasses
                ->map(function ($a) {
                    $cls = $a->standard?->name;
                    if (!$cls) return null;
                    return $a->section?->name ? $cls . ' - ' . $a->section->name : $cls;
                })
                ->filter()
                ->unique()
                ->implode(', ');

            $subjects = ($subjectsByTeacher->get($t->id) ?? collect())
                ->map(function ($ts) {
                    $sub = $ts->subject?->name ?? 'Subject';
                    $cls = trim(($ts->standard?->name ?? '') . ($ts->section ? ' - ' . $ts->section->name : ''));
                    return $cls !== '' ? "{$sub} ({$cls})" : $sub;
                })
                ->unique()
                ->implode('; ');

            $dob = $u?->dob;
            if ($dob instanceof \Carbon\Carbon) $dob = $dob->format('d-m-Y');
            $doj = $t->date_of_joining;
            if ($doj instanceof \Carbon\Carbon) $doj = $doj->format('d-m-Y');

            $status = ($u?->is_active ? 'Active' : 'Inactive');

            // Spreadsheet row: every value gets its own column.
            $row = [
                'S.No'                  => $i + 1,
                'Employee ID'           => $dash($t->employee_id),
                'Username'              => $dash($u?->username),
                'Full Name'             => $dash($u?->name),
                'Email'                 => $dash($u?->email),
                'Mobile'                => $dash($u?->mobile_number),
                'Gender'                => $dash($u?->gender ? ucfirst($u->gender) : null),
                'Date of Birth'         => $dash($dob),
                'Date of Joining'       => $dash($doj),
                'Qualification'         => $dash($t->qualification),
                'Emergency Contact'     => $dash($t->emergency_contact),
                'Address'               => $dash($t->address),
                'City'                  => $dash($t->city),
                'State'                 => $dash($t->state),
                'Pincode'               => $dash($t->pincode),
                'Class Teacher Of'      => $dash($classTeacherOf),
                'Subjects (with Class)' => $dash($subjects),
                'Status'                => $status,
                'Bank Name'             => $dash($hasBank ? $t->bank_name : null),
                'Bank Account No'       => $dash($hasBank ? $t->bank_account_no : null),
                'Bank IFSC'             => $dash($hasBank ? $t->bank_ifsc : null),
                'Bank Branch'           => $dash($hasBank ? $t->bank_branch : null),
                'Account Holder'        => $dash($hasBank ? $t->bank_holder_name : null),
                'Attendance (P/Total)'  => $attStr,
                'Attendance %'          => $attPct,
            ];
            foreach ($monthCells as $label => $value) {
                $row[$label . " {$session}"] = $value;
            }

            $rows[] = $row;

            // PDF card: 21 fields in three rows of seven, months in a strip below.
            $records[] = [
                'no'    => $i + 1,
                'title' => $u?->name ?: '-',
                'badge' => trim(($t->employee_id ? $t->employee_id . ' - ' : '') . $status),
                'fields' => [
                    'Email'             => $dash($u?->email),
                    'Mobile'            => $dash($u?->mobile_number),
                    'Gender'            => $dash($u?->gender ? ucfirst($u->gender) : null),
                    'Date of Birth'     => $dash($dob),
                    'Date of Joining'   => $dash($doj),
                    'Qualification'     => $dash($t->qualification),
                    'Emergency Contact' => $dash($t->emergency_contact),

                    'Class Teacher Of'  => $dash($classTeacherOf),
                    'Subjects'          => $dash($subjects),
                    'Address'           => $dash($t->address),
                    'City'              => $dash($t->city),
                    'State'             => $dash($t->state),
                    'Pincode'           => $dash($t->pincode),
                    'Attendance'        => $attTotal > 0 ? "{$attStr}  ({$attPct})" : '-',

                    'Bank Name'         => $dash($hasBank ? $t->bank_name : null),
                    'Bank Account No'   => $dash($hasBank ? $t->bank_account_no : null),
                    'Bank IFSC'         => $dash($hasBank ? $t->bank_ifsc : null),
                    'Bank Branch'       => $dash($hasBank ? $t->bank_branch : null),
                    'Account Holder'    => $dash($hasBank ? $t->bank_holder_name : null),
                    'Employee ID'       => $dash($t->employee_id),
                    'Session'           => $session,
                ],
                'strip' => [
                    'label' => "Attendance {$session}",
                    'cells' => $monthCells,
                ],
            ];
        }

        $headings = $rows ? array_keys($rows[0]) : ['S.No'];

        return [$headings, $rows, $records];
    }

    // ─── Reset ───────────────────────────────────────────────────────────
    protected function resetFormFields(): void
    {
        $this->reset([
            'teacherData',
            'dob',
            'editId',
            'selectedState',
            'selectedCity',
            'teacherName',
            'teacherEmail',
            'teacherUsername',
            'teacherMobile',
            'teacherGender',
            'employeeId',
            'dateOfJoining',
            'qualification',
            'address',
            'pincode',
            'emergencyContact',
            'teacherActive',
            'usernameTyped',
            'teacherImage',
            'teacherImageUrl',
        ]);
        $this->resetErrorBag();
    }

    protected function resetForm(): void
    {
        $this->resetFormFields();
        $this->open = false;
    }

    // ─── Render ──────────────────────────────────────────────────────────
    public function render()
    {
        // Inside Payroll: the form alone, no list to load.
        if ($this->formOnly) {
            return view('livewire.admin.teacher-form-only');
        }

        $org = Auth::user()->organization_id;

        $teachers = TeacherDetail::with(['user', 'assignedClasses'])
            ->where('organization_id', $org)
            ->when($this->search, fn($q) => $q->where(
                fn($q) => $q
                    ->where('employee_id', 'like', "%{$this->search}%")
                    ->orWhere('phone', 'like', "%{$this->search}%")
                    ->orWhereHas(
                        'user',
                        fn($q) => $q
                            ->where('name', 'like', "%{$this->search}%")
                            ->orWhere('email', 'like', "%{$this->search}%")
                    )
            ))
            ->when($this->filterGender, fn($q) => $q->whereHas(
                'user',
                fn($q) => $q->where('gender', $this->filterGender)
            ))
            ->when($this->filterStatus !== '', fn($q) => $q->whereHas(
                'user',
                fn($q) => $q->where('is_active', $this->filterStatus)
            ))
            ->when($this->filterClass, function ($q) {
                $teacherIds = AssignTeacherStandard::where('standard_id', $this->filterClass)
                    ->when($this->filterSection, fn($q) => $q->where('section_id', $this->filterSection))
                    ->pluck('teacher_detail_id');
                $q->whereIn('id', $teacherIds);
            })
            ->tap(fn ($q) => NameOrder::teachers($q))
            ->paginate($this->perPage);

        return view('livewire.admin.teacher', compact('teachers'));
    }
}
