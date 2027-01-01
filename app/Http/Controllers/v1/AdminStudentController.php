<?php

namespace App\Http\Controllers\v1;

use App\Models\Admin\Transportation;
use App\Models\Organization;
use App\Models\Student\Section;
use App\Models\Student\Standard;
use App\Models\Student\StudentDetail;
use App\Models\User;
use App\Support\LoginIdentifier;
use App\Support\PhotoCircle;
use App\Support\PhotoCrop;
use App\Support\StudentDuplicates;
use App\Support\StudentNumbers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * School-admin Students module for the mobile app.
 *
 * Mirrors app/Livewire/Admin/Student.php — listing with filters/stats, full
 * profile CRUD, auto-generated admission_no / roll_no, board derived from the
 * chosen class, and transport-route sync. Org-scoped, role-gated.
 *
 * A class teacher works the same screen for their own class through
 * Teacher\StudentController, which extends this one and narrows it with
 * guard(), restrict() and mayTouch().
 */
class AdminStudentController extends ApiController
{
    private const ADMIN_ROLES = ['admin', 'sub-admin'];

    protected function guard(): array
    {
        [$user, $err] = $this->authUser();
        if ($err) return [null, $err];
        if ($err = $this->requireRole(self::ADMIN_ROLES)) return [null, $err];
        if (!$user->organization_id) {
            return [null, $this->error('No organization assigned to this account.', 403)];
        }
        return [$user, null];
    }

    // ════════════ WHAT THIS ACCOUNT MAY TOUCH ════════════

    /** Narrow a students query; an admin sees the whole school. */
    protected function restrict($query)
    {
        return $query;
    }

    /** May this account keep a student in this class and section? */
    protected function mayTouch(?int $standardId, ?int $sectionId): bool
    {
        return true;
    }

    // ══════════════════════════ LIST + STATS ══════════════════════════

    protected function shapeRow(StudentDetail $d): array
    {
        return [
            'id'           => $d->id,
            'user_id'      => $d->user_id,
            'full_name'    => $d->full_name,
            'email'        => $d->user->email ?? $d->email,
            'phone'        => $d->phone,
            'gender'       => $d->gender,
            'admission_no' => $d->admission_no,
            'roll_no'      => $d->roll_no,
            'standard_id'  => $d->standard_id,
            'class'        => $d->standard->name ?? null,
            'section_id'   => $d->section_id,
            'section'      => $d->section->name ?? null,
            'image'        => $d->user->image ?? null,
            'is_active'    => (bool) ($d->user->is_active ?? false),
            // The circle the lists show, when one is set on this photo (Profile).
            'photo_circle' => PhotoCircle::keyed(PhotoCircle::of($d->user)),
        ];
    }

    /** GET /admin/students */
    public function index(Request $request)
    {
        [$user, $err] = $this->guard();
        if ($err) return $err;
        $orgId = $user->organization_id;

        $query = $this->restrict(StudentDetail::with(['user', 'standard', 'section'])
            ->whereHas('user', fn ($q) => $q->where('organization_id', $orgId)))
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($q) => $q
                ->where('full_name', 'like', "%{$request->search}%")
                ->orWhere('admission_no', 'like', "%{$request->search}%")
                ->orWhere('roll_no', 'like', "%{$request->search}%")
                ->orWhere('phone', 'like', "%{$request->search}%")
                ->orWhereHas('user', fn ($q) => $q->where('email', 'like', "%{$request->search}%"))))
            ->when($request->filled('class'), fn ($q) => $q->where('standard_id', $request->class))
            ->when($request->filled('section'), fn ($q) => $q->where('section_id', $request->section))
            ->when($request->filled('gender'), fn ($q) => $q->where('gender', $request->gender))
            ->when($request->filled('status') && $request->status !== '',
                fn ($q) => $q->whereHas('user', fn ($q) => $q->where('is_active', $request->status)));

        switch ($request->input('sort', 'name_asc')) {
            case 'admission_no':
                $query->orderByRaw('CAST(admission_no AS UNSIGNED) ASC')->orderBy('admission_no');
                break;
            case 'roll_no':
                $query->orderByRaw('CAST(roll_no AS UNSIGNED) ASC')->orderBy('roll_no');
                break;
            default:
                $query->orderBy('full_name');
        }

        $perPage  = (int) $request->input('per_page', 50);
        $paginator = $query->paginate($perPage);

        return $this->success([
            'students'   => collect($paginator->items())->map(fn ($d) => $this->shapeRow($d)),
            'pagination' => $this->paginationMeta($paginator),
            'stats'      => $this->stats($orgId),
        ], 'Students fetched.');
    }

    protected function stats(int $orgId): array
    {
        $base = fn () => $this->restrict(StudentDetail::where('organization_id', $orgId));

        $s = $base()->selectRaw('
            COUNT(*) as total,
            SUM(CASE WHEN YEAR(created_at) = ? THEN 1 ELSE 0 END) as this_year,
            SUM(CASE WHEN created_at >= ? THEN 1 ELSE 0 END) as last_month
        ', [now()->year, now()->subMonth()])->first();

        return [
            'total'      => (int) ($s->total ?? 0),
            'this_year'  => (int) ($s->this_year ?? 0),
            'last_month' => (int) ($s->last_month ?? 0),
            'active'     => $base()->whereHas('user', fn ($q) => $q->where('is_active', true))->count(),
        ];
    }

    // ══════════════════════════ LOOKUPS ══════════════════════════

    /** GET /admin/students/lookups — classes, sections (optionally by class), transport routes. */
    public function lookups(Request $request)
    {
        [$user, $err] = $this->guard();
        if ($err) return $err;
        $orgId = $user->organization_id;

        $classes = Standard::where('organization_id', $orgId)->orderBy('order')->orderBy('id')
            ->get(['id', 'name', 'code', 'board']);

        $sections = $request->filled('standard_id')
            ? Section::where('standard_id', $request->standard_id)->orderBy('id')->get(['id', 'name', 'code', 'standard_id'])
            : Section::whereHas('standard', fn ($q) => $q->where('organization_id', $orgId))
                ->orderBy('id')->get(['id', 'name', 'code', 'standard_id']);

        $routes = Transportation::where('organization_id', $orgId)->where('is_active', true)
            ->orderBy('route_name')->get(['id', 'route_name', 'monthly_fee']);

        // How many students each class and section has, for the app's class and
        // section lists.
        $counts = $this->restrict(StudentDetail::where('organization_id', $orgId))
            ->selectRaw('standard_id, section_id, COUNT(*) as n')
            ->groupBy('standard_id', 'section_id')
            ->get();
        $byClass   = $counts->groupBy('standard_id')->map(fn ($g) => (int) $g->sum('n'));
        $bySection = $counts->groupBy('section_id')->map(fn ($g) => (int) $g->sum('n'));

        return $this->success([
            'classes'   => $classes->map(fn ($c) => $c->toArray() + ['students' => $byClass[$c->id] ?? 0])->values(),
            'sections'  => $sections->map(fn ($x) => $x->toArray() + ['students' => $bySection[$x->id] ?? 0])->values(),
            'routes'    => $routes,
        ], 'Student lookups fetched.');
    }

    // ══════════════════════════ VIEW ══════════════════════════

    /** GET /admin/students/{id} */
    public function show($id)
    {
        [$user, $err] = $this->guard();
        if ($err) return $err;

        $d = StudentDetail::with(['user', 'standard', 'section', 'transportations'])
            ->where('organization_id', $user->organization_id)->find($id);
        if (!$d || !$d->user || !$this->mayTouch($d->standard_id, $d->section_id)) {
            return $this->error('Student not found.', 404);
        }

        $route = $d->transportations->first();

        return $this->success([
            'id'                => $d->id,
            'user_id'           => $d->user_id,
            'full_name'         => $d->full_name,
            'email'             => $d->user->email ?? $d->email,
            'phone'             => $d->phone,
            'gender'            => $d->gender,
            'dob'               => optional($d->dob)->format('Y-m-d'),
            'religion'          => $d->religion,
            'father_name'       => $d->father_name,
            'mother_name'       => $d->mother_name,
            'admission_no'      => $d->admission_no,
            'roll_no'           => $d->roll_no,
            'date_of_admission' => optional($d->date_of_admission)->format('Y-m-d'),
            'board'             => $d->board,
            'aadhar_no'         => $d->aadhar_no,
            'appar_id'          => $d->appar_id,
            'registration_number' => $d->registration_number,
            'pen_no'            => $d->pen_no,
            'standard_id'       => $d->standard_id,
            'class'             => $d->standard->name ?? null,
            'section_id'        => $d->section_id,
            'section'           => $d->section->name ?? null,
            // The one address; the permanent one goes along for apps that still show both.
            'address'           => $d->address,
            'local_address'     => $d->local_address,
            'permanent_address' => $d->permanent_address,
            'state'             => $d->state,
            'city'              => $d->city,
            'pincode'           => $d->pincode,
            'image'             => $d->user->image ?? null,
            'is_active'         => (bool) ($d->user->is_active ?? false),
            'transportation_required' => (bool) $d->transportation_required,
            'route_id'          => $route?->id,
            'route_name'        => $route?->route_name,
        ], 'Student fetched.');
    }

    // ══════════════════════════ CREATE / UPDATE ══════════════════════════

    private function rules(bool $isEdit, $transportRequired): array
    {
        return [
            'name'            => 'required|string|max:255',
            // Optional: a student signs in with the admission number.
            'email'           => 'nullable|email|max:50',
            'mobile'          => 'required|string|digits:10',
            'dob'             => 'required|date|before:today',
            'gender'          => 'required|string|in:male,female,other',
            'standard_id'     => 'required|integer|exists:standards,id',
            'section_id'      => 'required|integer|exists:sections,id',
            'father_name'     => 'required|string|max:255',
            'mother_name'     => 'nullable|string|max:255',
            'date_of_admission' => 'nullable|date|before_or_equal:today',
            'aadhar_no'       => 'nullable|digits:12',
            'pincode'         => 'nullable|digits:6',
            'religion'        => 'nullable|string|max:100',
            'local_address'   => 'nullable|string',
            'permanent_address' => 'nullable|string',
            // The one address of newer apps, in place of the two above.
            'address'         => 'nullable|string|max:250',
            'state'           => 'nullable|string|max:100',
            'city'            => 'nullable|string|max:100',
            'appar_id'        => 'nullable|string',
            'registration_number' => 'nullable|string',
            'pen_no'          => 'nullable|string|max:30',
            'is_active'       => 'nullable|boolean',
            'transportation_required' => 'nullable|boolean',
            'route_id'        => $transportRequired ? 'required|integer|exists:transportations,id' : 'nullable',
            'image'           => 'nullable|image|max:2048',
        ];
    }

    /** POST /admin/students (multipart) */
    public function store(Request $request)
    {
        [$user, $err] = $this->guard();
        if ($err) return $err;
        $orgId = $user->organization_id;

        $transportRequired = $request->boolean('transportation_required');
        $this->fillSection($request);
        if ($err = $this->validateWith($request, $this->rules(false, $transportRequired))) return $err;

        if (!$this->mayTouch((int) $request->standard_id, (int) $request->section_id)) {
            return $this->error('You can only add students to your own class.', 403);
        }

        // Brothers and sisters share an address, and so do whole classes whose
        // parents gave the school one; the admission number is what tells two
        // students apart, so an email that is already here is fine. Only the
        // school's own staff keep an address to themselves.
        if (LoginIdentifier::emailReserved($request->email)) {
            return $this->error('This email belongs to a school account. Please use a different one.', 422);
        }

        try {
            $plainPassword = substr(str_shuffle('abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789@#$!'), 0, 10);

            $userData = [
                'name'            => $request->name,
                'email'           => (string) $request->email,
                'mobile_number'   => $request->mobile,
                'role'            => 'user',
                'is_active'       => $request->boolean('is_active'),
                'organization_id' => $orgId,
                'password'        => Hash::make($plainPassword),
            ];
            if (Schema::hasColumn('users', 'password_plain')) {
                $userData['password_plain'] = \Illuminate\Support\Facades\Crypt::encryptString($plainPassword);
            }
            $path = null;
            if ($request->hasFile('image')) {
                // Cut to the square the teacher app's cropper was set to, when
                // it sent one (PhotoCrop); otherwise kept as sent, as before.
                $path = ($crop = PhotoCrop::fromRequest($request)) ? $this->storeCropped($request->file('image')->get(), $crop) : null;
                $path ??= $request->file('image')->store('admin/students/images', 's3');
                Storage::disk('s3')->setVisibility($path, 'public');
                $userData['image'] = Storage::disk('s3')->url($path);
            }

            // Locked per school so two concurrent creates can't read the same
            // admission serial; the lock is released once the transaction ends.
            [$detail, $admissionNo, $student] = StudentNumbers::withCreationLock($orgId, function () use ($request, $userData, $orgId) {
                // The same student sent again — Add pressed twice, or pressed
                // again after the network lost the answer — is the one already
                // saved. Looked for under the lock, so a second press that came
                // in while the first was saving finds the first one's student.
                if ($saved = $this->alreadyAdded($request, $orgId)) {
                    return [$saved, null, null];
                }

                $created = DB::transaction(function () use ($request, $userData, $orgId) {
                    $student = new User();
                    $student->fill($userData)->save();

                    $admissionNo = $this->generateAdmissionNumber($orgId, $request->dob);
                    $rollNo      = $this->generateRollNumber($request->standard_id);
                    $board       = Standard::where('id', (int) $request->standard_id)->value('board');

                    $detail = StudentDetail::create($this->detailData($request, $student->id, $orgId, $admissionNo, $rollNo, $board));
                    $this->syncTransport($detail, $request, $orgId);

                    return [$detail, $admissionNo, $student];
                });

                // This form's mark, so the same form sent again is this student.
                StudentDuplicates::remember($orgId, $request->input('client_ref'), $created[0]);

                return $created;
            });

            if (!$student) {
                // Nobody new: no second welcome by email or on WhatsApp, and
                // the photo sent again is not kept twice.
                if ($path) {
                    try { Storage::disk('s3')->delete($path); }
                    catch (\Throwable $e) { logger()->warning('AdminStudent s3 delete failed: ' . $e->getMessage()); }
                }

                $row = $this->shapeRow($detail->fresh(['user', 'standard', 'section']));
                $row['already_added'] = true;

                return $this->success($row, 'Student Created Successfully!');
            }

            $this->sendWelcomeEmail($student, $orgId, $plainPassword, $admissionNo);
            // And on WhatsApp: the admission number, and a link to the password and the app.
            \App\Services\WelcomeWhatsApp::student((int) $student->id);

            return $this->success($this->shapeRow($detail->fresh(['user', 'standard', 'section'])), 'Student Created Successfully!');
        } catch (\Throwable $e) {
            $msg = $e->getMessage() ?: 'Unknown error';
            return $this->error('Error Saving Student: ' . $msg, 500);
        }
    }

    /** POST /admin/students/{id} (multipart update) */
    public function update(Request $request, $id)
    {
        [$user, $err] = $this->guard();
        if ($err) return $err;
        $orgId = $user->organization_id;

        $detail = StudentDetail::where('organization_id', $orgId)->find($id);
        if (!$detail || !$this->mayTouch($detail->standard_id, $detail->section_id)) {
            return $this->error('Student not found.', 404);
        }
        $student = User::find($detail->user_id);
        if (!$student) return $this->error('Student account not found.', 404);
        // A new number gets the WhatsApp too.
        $oldMobile = $student->mobile_number;

        $transportRequired = $request->boolean('transportation_required');
        $this->fillSection($request);
        if (!$this->mayTouch((int) $request->standard_id, (int) $request->section_id)) {
            return $this->error('You can only keep students in your own class.', 403);
        }
        if ($err = $this->validateWith($request, $this->rules(true, $transportRequired))) return $err;

        if (LoginIdentifier::emailReserved($request->email)) {
            return $this->error('This email belongs to a school account. Please use a different one.', 422);
        }

        try {
            $userData = [
                'name'          => $request->name,
                'email'         => (string) $request->email,
                'mobile_number' => $request->mobile,
                'is_active'     => $request->boolean('is_active'),
            ];
            if ($request->hasFile('image')) {
                if ($student->image) $this->safeS3Delete($student->image);
                // Cut to the square the teacher app's cropper was set to, when
                // it sent one (PhotoCrop); otherwise kept as sent, as before.
                $path = ($crop = PhotoCrop::fromRequest($request)) ? $this->storeCropped($request->file('image')->get(), $crop) : null;
                $path ??= $request->file('image')->store('admin/students/images', 's3');
                Storage::disk('s3')->setVisibility($path, 'public');
                $userData['image'] = Storage::disk('s3')->url($path);
            } elseif ($student->image && ($crop = PhotoCrop::fromRequest($request))) {
                // No new photo, only a square on the one they have: that one is
                // cut, and the uncut one taken off once the cut one is stored.
                $path = $this->cropSaved($student->image, $crop);
                if (!$path) {
                    return $this->error('The photo could not be cropped just now. Please try again.', 422);
                }
                $this->safeS3Delete($student->image);
                Storage::disk('s3')->setVisibility($path, 'public');
                $userData['image'] = Storage::disk('s3')->url($path);
            }

            DB::transaction(function () use ($request, $student, $userData, $detail, $orgId) {
                $student->fill($userData)->save();
                $board = Standard::where('id', (int) $request->standard_id)->value('board');
                $detail->update($this->detailData($request, $student->id, $orgId, $detail->admission_no, $detail->roll_no, $board));
                $this->syncTransport($detail, $request, $orgId);
            });

            if (\App\Services\WelcomeWhatsApp::numberChanged($oldMobile, $request->mobile)) {
                \App\Services\WelcomeWhatsApp::student((int) $student->id);
            }

            return $this->success($this->shapeRow($detail->fresh(['user', 'standard', 'section'])), 'Student Updated Successfully!');
        } catch (\Throwable $e) {
            return $this->error('Error Saving Student: ' . $e->getMessage(), 500);
        }
    }

    /**
     * The student this Add already saved, if it did (StudentDuplicates): the
     * app's mark for the form (client_ref, sent by newer apps), else the same
     * child added to the school a moment ago.
     */
    private function alreadyAdded(Request $request, int $orgId): ?StudentDetail
    {
        return StudentDuplicates::forRef($orgId, $request->input('client_ref'))
            ?? StudentDuplicates::recent($orgId, $request->standard_id, $request->name, $request->father_name, $request->dob, $request->mobile);
    }

    /**
     * The section, as the class has it: none sent for a class with a single
     * section is that one, and another class's section is this class's of the
     * same name (StudentSection). Only when the class is a real one.
     */
    private function fillSection(Request $request): void
    {
        $standardId = (int) $request->input('standard_id');
        if ($standardId <= 0 || !Standard::whereKey($standardId)->exists()) {
            return;
        }

        $section = \App\Support\StudentSection::resolve($standardId, $request->input('section_id'));
        if ($section) {
            $request->merge(['section_id' => $section]);
        }
    }

    private function detailData(Request $request, int $userId, int $orgId, ?string $admissionNo, ?string $rollNo, ?string $board): array
    {
        return [
            'user_id'                => $userId,
            'standard_id'            => (int) $request->standard_id,
            'section_id'             => (int) $request->section_id,
            'full_name'              => $request->name,
            'father_name'            => $request->father_name,
            'mother_name'            => $request->mother_name,
            'email'                  => $request->email,
            'dob'                    => $request->dob,
            'gender'                 => $request->gender,
            'religion'               => $request->religion,
            'city'                   => $request->city,
            'state'                  => $request->state,
            'pincode'                => $request->pincode,
            'admission_no'           => $admissionNo,
            // What the app sent, or none — never the day the student was added.
            'date_of_admission'      => $request->date_of_admission ?: null,
            'roll_no'                => $rollNo,
            'board'                  => $board,
            'aadhar_no'              => $request->aadhar_no,
            'phone'                  => $request->mobile,
            'transportation_required' => $request->boolean('transportation_required'),
            'organization_id'        => $orgId,
            'appar_id'               => $request->appar_id,
            'registration_number'    => $request->registration_number,
        ] + ($request->has('address')
            ? StudentDetail::addressColumns($request->address)
            // An app from before the addresses were merged sends the two.
            : ['local_address' => $request->local_address, 'permanent_address' => $request->permanent_address])
          // Only from an app that asks for it: an older one leaves the PEN saved on the panel.
          + ($request->has('pen_no') ? ['pen_no' => trim((string) $request->pen_no) ?: null] : []);
    }

    private function syncTransport(StudentDetail $detail, Request $request, int $orgId): void
    {
        try {
            if ($request->boolean('transportation_required') && $request->route_id) {
                $detail->transportations()->sync([(int) $request->route_id => ['organization_id' => $orgId]]);
            } else {
                $detail->transportations()->detach();
            }
        } catch (\Throwable $e) {
            logger()->error('AdminStudent syncTransport failed: ' . $e->getMessage());
        }
    }

    private function sendWelcomeEmail(User $student, int $orgId, string $plainPassword, ?string $admissionNo): void
    {
        $key = config('services.zeptomail.student_password_template_key');
        // A school on SMS: the welcome goes by SMS only (WelcomeSms).
        if (!$key || !$student->email || \App\Services\WelcomeSms::on($orgId)) return;
        $schoolName = Organization::find($orgId)?->name ?? 'School';
        dispatch(function () use ($key, $student, $plainPassword, $admissionNo, $schoolName) {
            try {
                \App\Services\ZeptoMailService::sendTemplate($key, $student->email, $student->name, [
                    'password'         => $plainPassword,
                    'school_name'      => $schoolName,
                    'admission_number' => $admissionNo,
                    'username'         => $student->name,
                    'name'             => $student->name,
                    'email'            => $student->email,
                    'login_url'        => url('/login'),
                ]);
            } catch (\Throwable $e) {
                logger()->error('AdminStudent welcome email failed: ' . $e->getMessage());
            }
        })->afterResponse();
    }

    // ══════════════════════════ EXPORT ══════════════════════════

    /**
     * GET /admin/students/export?format=xlsx|pdf&class_id=&section_id= — the
     * panel's Export: the whole school, or one class (and one section of it),
     * as an Excel sheet or a PDF of record cards, built as the panel builds
     * them (App\Support\StudentExport). The file comes back as the download.
     */
    public function export(Request $request)
    {
        [$user, $err] = $this->guard();
        if ($err) return $err;
        if ($err = $this->validateWith($request, [
            'format'     => 'required|in:xlsx,pdf',
            'class_id'   => 'nullable|integer',
            'section_id' => 'nullable|integer',
        ])) return $err;

        $orgId     = $user->organization_id;
        $classId   = $request->filled('class_id') ? (int) $request->class_id : null;
        $sectionId = $classId && $request->filled('section_id') ? (int) $request->section_id : null;

        if ($classId && !Standard::where('organization_id', $orgId)->whereKey($classId)->exists()) {
            return $this->error('Class not found.', 404);
        }
        if ($sectionId && !Section::where('standard_id', $classId)->whereKey($sectionId)->exists()) {
            return $this->error('Section not found.', 404);
        }

        [$headings, $rows, $byClass] = \App\Support\StudentExport::data($orgId, $classId, $sectionId);
        if (!$rows) {
            return $this->error($classId ? 'No students in this class to export.' : 'No students to export.', 422);
        }

        $name = 'students_' . \App\Support\StudentExport::slug($classId, $sectionId) . '_' . now()->format('Y-m-d');
        [$bytes, $type, $name] = $request->format === 'pdf'
            ? [\App\Support\StudentExport::listPdf($orgId, $classId, $sectionId), 'application/pdf', $name . '.pdf']
            : [\App\Support\StudentExport::xlsx($headings, $rows), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $name . '.xlsx'];

        return response($bytes, 200, [
            'Content-Type'        => $type,
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
            'X-Export-Count'      => (string) count($rows),
        ]);
    }

    // ══════════════════════════ PHOTO ══════════════════════════

    /**
     * POST /admin/students/{id}/photo — a new photo (image, up to 2 MB), or
     * remove=1 to take the photo off. The rest of the student is left as it is.
     */
    public function photo(Request $request, $id)
    {
        [$user, $err] = $this->guard();
        if ($err) return $err;

        $detail = StudentDetail::where('organization_id', $user->organization_id)->find($id);
        if (!$detail || !$this->mayTouch($detail->standard_id, $detail->section_id)) {
            return $this->error('Student not found.', 404);
        }
        $student = User::find($detail->user_id);
        if (!$student) return $this->error('Student account not found.', 404);

        if ($request->boolean('remove')) {
            if ($student->image) $this->safeS3Delete($student->image);
            $student->image = null;
            $student->save();

            return $this->success(['image' => null], 'Photo removed.');
        }

        // No new photo, only the part to keep of the one they have (the class
        // teacher's photo editor): that one is cut, and the uncut one taken
        // off once the cut one is stored.
        $crop = PhotoCrop::fromRequest($request);
        if ($crop && !$request->hasFile('image')) {
            if (!$student->image) {
                return $this->error('There is no photo to crop.', 422);
            }
            $path = $this->cropSaved($student->image, $crop);
            if (!$path) {
                return $this->error('The photo could not be cropped just now. Please try again.', 422);
            }
            Storage::disk('s3')->setVisibility($path, 'public');
            $old = $student->image;
            $student->image = Storage::disk('s3')->url($path);
            $student->save();
            $this->safeS3Delete($old);

            return $this->success(['image' => $student->image], 'Photo updated.');
        }

        if ($err = $this->validateWith($request, ['image' => 'required|image|max:2048'], [
            'image.max' => 'The photo may not be larger than 2 MB.',
        ])) return $err;

        try {
            // A new photo with a part to keep is cut to it (PhotoCrop); without, kept as sent.
            $path = $crop ? $this->storeCropped($request->file('image')->get(), $crop) : null;
            $path ??= $request->file('image')->store('admin/students/images', 's3');
            Storage::disk('s3')->setVisibility($path, 'public');
            $old = $student->image;
            $student->image = Storage::disk('s3')->url($path);
            $student->save();
            if ($old) $this->safeS3Delete($old);
        } catch (\Throwable $e) {
            return $this->error('Could not save the photo: ' . $e->getMessage(), 500);
        }

        return $this->success(['image' => $student->image], 'Photo updated.');
    }

    /**
     * POST …/students/{id}/photo-circle — circle_x, circle_y, circle_w,
     * circle_h: the circle the lists show of the student's photo (Profile on
     * the large photo). The photo itself is left as it is.
     */
    public function photoCircle(Request $request, $id)
    {
        [$user, $err] = $this->guard();
        if ($err) return $err;

        $detail = StudentDetail::where('organization_id', $user->organization_id)->find($id);
        if (!$detail || !$this->mayTouch($detail->standard_id, $detail->section_id)) {
            return $this->error('Student not found.', 404);
        }
        $student = User::find($detail->user_id);
        if (!$student) return $this->error('Student account not found.', 404);
        if (!$student->image) return $this->error('There is no photo to set.', 422);

        $rect = PhotoCircle::fromInput($request->all());
        if (!$rect) return $this->error('Please set the circle on the photo.', 422);

        PhotoCircle::store($student, $rect);

        return $this->success([
            'image'        => $student->image,
            'photo_circle' => PhotoCircle::keyed(PhotoCircle::of($student)),
        ], 'Profile photo set.');
    }

    // ══════════════════════════ DELETE ══════════════════════════

    /** DELETE /admin/students/{id} */
    public function destroy($id)
    {
        [$user, $err] = $this->guard();
        if ($err) return $err;

        $detail = StudentDetail::where('organization_id', $user->organization_id)->find($id);
        if (!$detail || !$this->mayTouch($detail->standard_id, $detail->section_id)) {
            return $this->error('Student not found.', 404);
        }

        $student = User::find($detail->user_id);
        if ($student && $student->image) $this->safeS3Delete($student->image);
        $detail->delete();
        $student?->delete();

        return $this->success(null, 'Student Deleted Successfully!');
    }

    // ══════════════════════════ HELPERS ══════════════════════════

    /**
     * The photo cut to the part kept (PhotoCrop) and stored; its path — or
     * null when no part was asked for or the picture could not be cut.
     */
    private function storeCropped(string $bytes, ?array $crop): ?string
    {
        return PhotoCrop::store($bytes, $crop, 'admin/students/images');
    }

    /** The photo a student has, cut to the part kept and stored as a new one. */
    private function cropSaved(string $url, array $crop): ?string
    {
        return PhotoCrop::storeSaved($url, $crop, 'admin/students/images');
    }

    private function safeS3Delete(?string $url): void
    {
        if (!$url) return;
        try { Storage::disk('s3')->delete(parse_url($url, PHP_URL_PATH)); }
        catch (\Throwable $e) { logger()->warning('AdminStudent s3 delete failed: ' . $e->getMessage()); }
    }

    /**
     * Admission number / roll number — same shared implementation the admin and
     * super-admin screens use (App\Support\StudentNumbers).
     */
    private function generateAdmissionNumber(int $orgId, $dob): string
    {
        return StudentNumbers::admissionNumber($orgId, $dob);
    }

    private function generateRollNumber($classId): string
    {
        return StudentNumbers::rollNumber($classId);
    }
}
