<?php

namespace App\Livewire\SuperAdmin;

use App\Models\Admin\Fee\FeePayment;
use App\Models\Admin\TransportFeePayment;
use App\Models\Organization;
use App\Models\OrganizationPaymentSetting;
use App\Models\Student\StudentDetail;
use App\Models\Teacher\TeacherDetail;
use App\Models\User;
use App\Services\ZeptoMailService;
use App\Support\TransportBilling;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use WireUi\Traits\WireUiActions;

class Schools extends Component
{
    use WireUiActions, WithFileUploads, WithPagination;

    public int $totalSchools   = 0;
    public int $activeSchools  = 0;
    public int $pendingSchools = 0;
    public int $inactiveSchools = 0;
    public int $totalStudents  = 0;
    public int $totalTeachers  = 0;
    public     $avgStudents    = 0;

    // ── Registration analytics ────────────────────────────────────────────────
    public int $weekSchools      = 0;
    public int $monthSchools     = 0;
    public int $lastMonthSchools = 0;

    public string $search       = '';
    public string $statusFilter = ''; // '' | 'active' | 'inactive'
    public string $mediumFilter = ''; // '' | 'english' | 'hindi' | 'both'
    public string $boardFilter  = ''; // '' | any education_board value

    // ── Sorting ────────────────────────────────────────────────────────────────
    public string $sortBy  = 'name';       // name | created_at | students — A to Z by default
    public string $sortDir = 'asc';        // asc | desc

    // ── Add-school flow ────────────────────────────────────────────────────────
    public int   $modalStep       = 1; // 1 = details, 2 = module selection (create only)
    public array $selectedModules = []; // module_key => bool for a new school

    public string $activeView   = 'list';
    public        $detailSchool = null;
    public string $detailTab    = 'overview';

    // ── Selected rows for analytics ───────────────────────────────────────────
    public $selectedStudentId = null;
    public $selectedTeacherId = null;

    // ── Per-school module toggles (module_key => bool) ─────────────────────────
    public array $moduleStates = [];

    /** The ticks as last saved: Save Module Access is dull until one differs (2026-12-25). */
    #[\Livewire\Attributes\Locked]
    public array $savedModules = [];

    // Fees → "Fee submitted date = fee date" (App\Support\FeeSubmittedDate).
    public bool $feeSubmittedAsPaymentDate = false;

    public bool $showModal   = false;
    public      $editId      = null;
    public      $adminUserId = null;

    public $schoolName     = '';
    public $email          = '';
    public $mobileNumber   = '';
    public $state          = '';
    public $educationBoard = '';
    public $medium         = '';
    public $schoolCode     = '';
    public $affiliationNo  = '';
    public $udiseNumber    = '';
    public $serialNumber   = '';
    public $address        = '';
    public $logo;
    public $existingLogo   = null;

    public bool   $showBankModal   = false;
    public bool   $editBankMode    = false;

    public bool   $showDeleteConfirm = false;
    public        $deleteTargetId    = null;
    // OTP-gated delete (code emailed to the logged-in super-admin)
    public string $deleteStep            = 'confirm'; // 'confirm' | 'otp'
    public string $deleteOtpInput        = '';
    public ?string $deleteOtpEmailMasked = null;
    // OTP-gated Custom Fee switch (code emailed to the logged-in super-admin)
    public bool    $showCustomFeeConfirm    = false;
    public string  $customFeeStep           = 'confirm'; // 'confirm' | 'otp'
    public string  $customFeeOtpInput       = '';
    public ?string $customFeeOtpEmailMasked = null;
    public string $bankName       = '';
    public string $bankAccountNo  = '';
    public string $bankIfsc       = '';
    public string $bankBranch     = '';
    public string $bankHolderName = '';

    // ── Online payment (per-org PhonePe) ──
    public bool   $showPaymentModal = false;
    public bool   $editPaymentMode  = false;
    public string $pgClientId        = '';
    public string $pgClientSecret    = '';   // blank = keep existing
    public string $pgClientVersion   = '1';
    public string $pgEnv             = 'sandbox';
    public string $pgWebhookUsername = '';
    public string $pgWebhookPassword = '';   // blank = keep existing
    public bool   $pgIsActive        = false;
    public bool   $pgAutopay         = false;   // Fee Autopay (App\Services\FeeAutopay)

    protected $listeners = [
        'editSchool'   => 'onEdit',
        'deleteSchool' => 'onDelete',
    ];

    public function mount(): void
    {
        $this->loadStats();

        // Schools → Login found no admin account (SchoolLoginController).
        if ($message = session('school-login-error')) {
            $this->notification()->error($message);
        }
    }

    private function loadStats(): void
    {
        $this->totalSchools   = Organization::count();
        $this->activeSchools  = Organization::where('status', true)->count();
        $this->pendingSchools = Organization::where('status', false)->count();
        $this->inactiveSchools = $this->pendingSchools;
        $this->totalStudents  = StudentDetail::count();
        $this->totalTeachers  = TeacherDetail::count();
        $this->avgStudents    = $this->totalSchools > 0
            ? round($this->totalStudents / $this->totalSchools) : 0;

        // Registered-school analytics
        $this->weekSchools      = Organization::where('created_at', '>=', now()->startOfWeek())->count();
        $this->monthSchools     = Organization::where('created_at', '>=', now()->startOfMonth())->count();
        $this->lastMonthSchools = Organization::whereBetween('created_at', [
            now()->subMonthNoOverflow()->startOfMonth(),
            now()->subMonthNoOverflow()->endOfMonth(),
        ])->count();
    }

    // ─── Search / filters ───────────────────────────────────────────────────────

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedMediumFilter(): void
    {
        $this->resetPage();
    }

    public function updatedBoardFilter(): void
    {
        $this->resetPage();
    }

    public function updatedSortBy(): void
    {
        $this->resetPage();
    }

    public function updatedSortDir(): void
    {
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'statusFilter', 'mediumFilter', 'boardFilter', 'sortBy', 'sortDir']);
        $this->resetPage();
    }

    // ─── Detail View ──────────────────────────────────────────────────────────

    public function viewSchoolDetail($id): void
    {
        $this->detailSchool = Organization::withCount([
            'students as total_students',
            'teachers as total_teachers',
        ])->find($id);

        if (!$this->detailSchool) {
            $this->notification()->error('School not found!');
            return;
        }
        $this->detailTab          = 'overview';
        $this->activeView         = 'detail';
        $this->selectedStudentId  = null;
        $this->selectedTeacherId  = null;
        $this->showCustomFeeConfirm = false;
        $this->showBiometricConfirm = false;
        $this->loadSecondName();
    }

    public function backToList(): void
    {
        $this->activeView         = 'list';
        $this->detailSchool       = null;
        $this->detailTab          = 'overview';
        $this->selectedStudentId  = null;
        $this->selectedTeacherId  = null;
        $this->showCustomFeeConfirm = false;
    }

    // WhatsApp and SMS of a school: Super Admin → Messaging (App\Livewire\SuperAdmin\Messaging).

    // ─── Custom Fee tab: the school's own per-student fee in place of the ordinary one ──

    /**
     * The switch: asks first, then a code emailed to the super admin turns
     * Custom Fee on or off for the school on screen (App\Support\CustomFee).
     */
    public function toggleCustomFee(): void
    {
        if (!$this->customFeeOrgId()) {
            return;
        }

        $this->customFeeStep           = 'confirm';
        $this->customFeeOtpInput       = '';
        $this->customFeeOtpEmailMasked = null;
        $this->resetErrorBag('customFeeOtpInput');
        $this->showCustomFeeConfirm = true;
    }

    public function cancelCustomFee(): void
    {
        $this->showCustomFeeConfirm = false;
        $this->customFeeStep        = 'confirm';
        $this->customFeeOtpInput    = '';
        session()->forget(['custom_fee_otp', 'custom_fee_otp_expires', 'custom_fee_otp_target']);
    }

    /**
     * Email a 6-digit code to the logged-in super admin. Kept hashed in the
     * session with the school and what it is to become (on / off) — never sent
     * to the browser.
     */
    public function sendCustomFeeOtp(): void
    {
        $orgId = $this->customFeeOrgId();
        if (!$orgId) {
            return;
        }

        $admin = auth('superadmin')->user() ?? Auth::user();
        if (!$admin || !$admin->email) {
            $this->notification()->error('No email on file', 'Your super-admin account has no email to receive the code.');
            return;
        }

        $turnOn = !\App\Support\CustomFee::enabled($orgId);
        $otp    = (string) random_int(100000, 999999);
        session([
            'custom_fee_otp'         => Hash::make($otp),
            'custom_fee_otp_expires' => now()->addMinutes(10)->timestamp,
            'custom_fee_otp_target'  => $orgId . ':' . ($turnOn ? 'on' : 'off'),
        ]);

        try {
            $this->mailSuperAdminCode(
                $admin,
                'SuperLMS — Custom Fee verification code',
                $this->customFeeOtpEmailHtml($otp, $this->detailSchool->name ?? 'a school', $turnOn)
            );
        } catch (\Throwable $e) {
            Log::error('Custom Fee OTP email failed: ' . $e->getMessage());
            session()->forget(['custom_fee_otp', 'custom_fee_otp_expires', 'custom_fee_otp_target']);
            $this->notification()->error('Could not send code', 'Email delivery failed. Please try again.');
            return;
        }

        $this->customFeeOtpEmailMasked = $this->maskEmail($admin->email);
        $this->customFeeStep           = 'otp';
        $this->customFeeOtpInput       = '';
        $this->resetErrorBag('customFeeOtpInput');
        $this->notification()->success('Code sent', 'A verification code has been emailed to you.');
    }

    /** The right code turns Custom Fee on or off — as it was asked for when the code went. */
    public function verifyCustomFeeOtp(): void
    {
        $orgId  = $this->customFeeOrgId();
        $hash   = session('custom_fee_otp');
        $expiry = session('custom_fee_otp_expires');
        [$target, $state] = array_pad(explode(':', (string) session('custom_fee_otp_target')), 2, null);

        if (!$orgId || !$hash || !$expiry || (int) $target !== $orgId || !in_array($state, ['on', 'off'], true)) {
            $this->addError('customFeeOtpInput', 'No active code. Please request a new one.');
            return;
        }
        if (now()->timestamp > (int) $expiry) {
            $this->addError('customFeeOtpInput', 'This code has expired. Request a new one.');
            return;
        }
        if (!Hash::check(trim($this->customFeeOtpInput), $hash)) {
            $this->addError('customFeeOtpInput', 'Incorrect code. Please check your email and try again.');
            return;
        }

        session()->forget(['custom_fee_otp', 'custom_fee_otp_expires', 'custom_fee_otp_target']);

        $on = $state === 'on';
        \App\Support\CustomFee::setEnabled($orgId, $on, auth()->id());

        $this->showCustomFeeConfirm = false;
        $this->customFeeStep        = 'confirm';
        $this->customFeeOtpInput    = '';
        $this->notification()->success('Custom Fee is ' . ($on ? 'on' : 'off') . ' for ' . $this->detailSchool->name . '.');
    }

    private function customFeeOrgId(): ?int
    {
        $orgId = $this->detailSchool?->id ? (int) $this->detailSchool->id : null;

        return $orgId && \App\Support\CustomFee::tracked() ? $orgId : null;
    }

    /**
     * A verification code to the super admin: ZeptoMail first, then the app's
     * own mailer when it is a real one — so a ZeptoMail outage or empty
     * credit does not leave the switch stuck. Throws when neither can send.
     */
    private function mailSuperAdminCode(User $admin, string $subject, string $html): void
    {
        try {
            ZeptoMailService::sendRaw($subject, $html, $admin->email, $admin->name ?? 'Super Admin');
            return;
        } catch (\Throwable $e) {
            Log::warning('Super admin code via ZeptoMail failed — trying the app mailer: ' . $e->getMessage());
            if (in_array(config('mail.default'), ['log', 'array', null, ''], true)) {
                throw $e;
            }
        }

        \Illuminate\Support\Facades\Mail::html($html, function ($message) use ($admin, $subject) {
            $message->to($admin->email, $admin->name ?? 'Super Admin')->subject($subject);
        });
    }

    private function customFeeOtpEmailHtml(string $otp, string $schoolName, bool $turnOn): string
    {
        $safeSchool = e($schoolName);
        $action     = $turnOn ? 'turn <strong>on</strong>' : 'turn <strong>off</strong>';
        $effect     = $turnOn
            ? 'Its ordinary fee screens will be hidden and replaced by Add Fee, Submit Fee and View Fee.'
            : 'Its ordinary fee screens will come back as they were.';

        return <<<HTML
            <div style="font-family:Arial,Helvetica,sans-serif;max-width:520px;margin:0 auto;color:#111827;">
                <h2 style="margin:0 0 12px;font-size:18px;">Custom Fee verification</h2>
                <p style="font-size:14px;color:#374151;line-height:1.6;">
                    You asked to {$action} Custom Fee for <strong>{$safeSchool}</strong> on SuperLMS.
                    {$effect} Use the verification code below to confirm.
                </p>
                <div style="font-size:32px;font-weight:700;letter-spacing:8px;color:#1d4ed8;
                            background:#eff6ff;border:1px solid #bfdbfe;border-radius:12px;
                            padding:16px;text-align:center;margin:18px 0;">
                    {$otp}
                </div>
                <p style="font-size:13px;color:#6b7280;line-height:1.6;">
                    This code expires in 10 minutes. If you did not ask for this, ignore this email —
                    nothing changes without the code.
                </p>
            </div>
        HTML;
    }

    /** What the Custom Fee tab shows: on or off, and the school's custom fee so far. */
    public function customFeeSummary(): ?array
    {
        $orgId = $this->detailSchool?->id ? (int) $this->detailSchool->id : null;
        if (!$orgId || !\App\Support\CustomFee::tracked()) {
            return null;
        }

        $total     = \App\Support\CustomFee::schoolTotal($orgId);
        $collected = \App\Support\CustomFee::collected($orgId);

        return [
            'enabled'   => \App\Support\CustomFee::enabled($orgId),
            'students'  => \App\Models\Admin\Fee\CustomFeeItem::where('organization_id', $orgId)
                ->whereIn('student_detail_id', \App\Models\Student\StudentDetail::where('organization_id', $orgId)->select('id'))
                ->distinct()->count('student_detail_id'),
            'total'     => $total,
            'collected' => $collected,
            'balance'   => max(0, round($total - $collected, 2)),
            'payments'  => \App\Models\Admin\Fee\CustomFeePayment::where('organization_id', $orgId)->count(),
        ];
    }

    // ─── Biometric tab: attendance by the school's fingerprint / card machines ──
    // As Custom Fee: the switch asks first, then a code emailed to the super
    // admin turns it on or off. The machines are added here by serial number.
    public bool    $showBiometricConfirm    = false;
    public string  $biometricStep           = 'confirm'; // 'confirm' | 'otp'
    public string  $biometricOtpInput       = '';
    public ?string $biometricOtpEmailMasked = null;
    public string  $bioSerial               = '';
    public string  $bioName                 = '';

    private function biometricOrgId(): ?int
    {
        $orgId = $this->detailSchool?->id ? (int) $this->detailSchool->id : null;

        return $orgId && \App\Support\Biometric::tracked() ? $orgId : null;
    }

    public function toggleBiometric(): void
    {
        if (!$this->biometricOrgId()) {
            return;
        }

        $this->biometricStep           = 'confirm';
        $this->biometricOtpInput       = '';
        $this->biometricOtpEmailMasked = null;
        $this->resetErrorBag('biometricOtpInput');
        $this->showBiometricConfirm = true;
    }

    public function cancelBiometric(): void
    {
        $this->showBiometricConfirm = false;
        $this->biometricStep        = 'confirm';
        $this->biometricOtpInput    = '';
        session()->forget(['biometric_otp', 'biometric_otp_expires', 'biometric_otp_target']);
    }

    /** A 6-digit code to the logged-in super admin, kept hashed in the session with the school and on / off. */
    public function sendBiometricOtp(): void
    {
        $orgId = $this->biometricOrgId();
        if (!$orgId) {
            return;
        }

        $admin = auth('superadmin')->user() ?? Auth::user();
        if (!$admin || !$admin->email) {
            $this->notification()->error('No email on file', 'Your super-admin account has no email to receive the code.');
            return;
        }

        $turnOn = !\App\Support\Biometric::enabled($orgId);
        $otp    = (string) random_int(100000, 999999);
        session([
            'biometric_otp'         => Hash::make($otp),
            'biometric_otp_expires' => now()->addMinutes(10)->timestamp,
            'biometric_otp_target'  => $orgId . ':' . ($turnOn ? 'on' : 'off'),
        ]);

        try {
            $this->mailSuperAdminCode(
                $admin,
                'SuperLMS — Biometric attendance verification code',
                $this->biometricOtpEmailHtml($otp, $this->detailSchool->name ?? 'a school', $turnOn)
            );
        } catch (\Throwable $e) {
            Log::error('Biometric OTP email failed: ' . $e->getMessage());
            session()->forget(['biometric_otp', 'biometric_otp_expires', 'biometric_otp_target']);
            $this->notification()->error('Could not send code', 'Email delivery failed. Please try again.');
            return;
        }

        $this->biometricOtpEmailMasked = $this->maskEmail($admin->email);
        $this->biometricStep           = 'otp';
        $this->biometricOtpInput       = '';
        $this->resetErrorBag('biometricOtpInput');
        $this->notification()->success('Code sent', 'A verification code has been emailed to you.');
    }

    public function verifyBiometricOtp(): void
    {
        $orgId  = $this->biometricOrgId();
        $hash   = session('biometric_otp');
        $expiry = session('biometric_otp_expires');
        [$target, $state] = array_pad(explode(':', (string) session('biometric_otp_target')), 2, null);

        if (!$orgId || !$hash || !$expiry || (int) $target !== $orgId || !in_array($state, ['on', 'off'], true)) {
            $this->addError('biometricOtpInput', 'No active code. Please request a new one.');
            return;
        }
        if (now()->timestamp > (int) $expiry) {
            $this->addError('biometricOtpInput', 'This code has expired. Request a new one.');
            return;
        }
        if (!Hash::check(trim($this->biometricOtpInput), $hash)) {
            $this->addError('biometricOtpInput', 'Incorrect code. Please check your email and try again.');
            return;
        }

        session()->forget(['biometric_otp', 'biometric_otp_expires', 'biometric_otp_target']);

        $on = $state === 'on';
        \App\Support\Biometric::setEnabled($orgId, $on, auth()->id());

        $this->showBiometricConfirm = false;
        $this->biometricStep        = 'confirm';
        $this->biometricOtpInput    = '';
        $this->notification()->success('Biometric attendance is ' . ($on ? 'on' : 'off') . ' for ' . $this->detailSchool->name . '.');
    }

    private function biometricOtpEmailHtml(string $otp, string $schoolName, bool $turnOn): string
    {
        $safeSchool = e($schoolName);
        $action     = $turnOn ? 'turn <strong>on</strong>' : 'turn <strong>off</strong>';
        $effect     = $turnOn
            ? 'Its fingerprint and card machines will mark students\' and teachers\' attendance as they punch.'
            : 'Punches from its machines will no longer mark attendance; what was marked stays.';

        return <<<HTML
            <div style="font-family:Arial,Helvetica,sans-serif;max-width:520px;margin:0 auto;color:#111827;">
                <h2 style="margin:0 0 12px;font-size:18px;">Biometric attendance verification</h2>
                <p style="font-size:14px;color:#374151;line-height:1.6;">
                    You asked to {$action} biometric attendance for <strong>{$safeSchool}</strong> on SuperLMS.
                    {$effect} Use the verification code below to confirm.
                </p>
                <div style="font-size:32px;font-weight:700;letter-spacing:8px;color:#1d4ed8;
                            background:#eff6ff;border:1px solid #bfdbfe;border-radius:12px;
                            padding:16px;text-align:center;margin:18px 0;">
                    {$otp}
                </div>
                <p style="font-size:13px;color:#6b7280;line-height:1.6;">
                    This code expires in 10 minutes. If you did not ask for this, ignore this email —
                    nothing changes without the code.
                </p>
            </div>
        HTML;
    }

    /** A machine for the school, by the serial number it shows (or one that called and was listed). */
    public function addBiometricDevice(?string $serial = null): void
    {
        $orgId = $this->biometricOrgId();
        if (!$orgId) {
            return;
        }

        try {
            $device = \App\Support\Biometric::addDevice($orgId, $serial ?? $this->bioSerial, $this->bioName);
        } catch (\RuntimeException $e) {
            $this->addError('bioSerial', $e->getMessage());
            return;
        }

        $this->reset(['bioSerial', 'bioName']);
        $this->resetErrorBag('bioSerial');
        $this->notification()->success('Machine added', $device->serial_number . ' gets the school\'s students and teachers when it next calls.');
    }

    public function removeBiometricDevice(int $id): void
    {
        $orgId = $this->biometricOrgId();
        if ($orgId) {
            \App\Models\Biometric\BiometricDevice::where('organization_id', $orgId)->whereKey($id)->delete();
            $this->notification()->success('Machine removed.');
        }
    }

    /** Everyone of the school (with cards and fingerprints) onto the machine again. */
    public function syncBiometricDevice(int $id): void
    {
        $orgId  = $this->biometricOrgId();
        $device = $orgId ? \App\Models\Biometric\BiometricDevice::where('organization_id', $orgId)->find($id) : null;
        if ($device) {
            $n = \App\Support\Biometric::queueEveryone($device);
            if ($device->protocol === 'fk' && !$device->fk_released) {
                $this->notification()->success('One test user first', 'The rest go after it has reached the machine and you press Send everyone again.');
                return;
            }
            $this->notification()->success('Sending ' . $n . ' students and teachers', 'The machine takes them as it next calls.');
        }
    }

    /** What the Biometric tab shows: on or off, the machines, the cards, today's punches. */
    public function biometricSummary(): ?array
    {
        $orgId = $this->biometricOrgId();
        if (!$orgId) {
            return null;
        }

        $devices = \App\Models\Biometric\BiometricDevice::where('organization_id', $orgId)
            ->withCount(['commands as waiting' => fn ($q) => $q->whereIn('status', ['pending', 'sent'])])
            ->orderBy('id')->get();
        $cards = \App\Models\Biometric\BiometricCard::where('organization_id', $orgId)
            ->selectRaw('holder_type, COUNT(*) as c')->groupBy('holder_type')->pluck('c', 'holder_type');
        $today = \App\Models\Biometric\BiometricPunch::where('organization_id', $orgId)
            ->whereBetween('punched_at', [now()->startOfDay(), now()->endOfDay()]);

        // The address as a SecurEye machine's keypad takes it: 003.111.194.066.
        $host = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'superlms.in';
        $ip   = cache()->remember('biometric:server-ip:' . $host, now()->addDay(), fn () => gethostbyname($host));
        $fkIp = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)
            ? implode('.', array_map(fn ($p) => str_pad($p, 3, '0', STR_PAD_LEFT), explode('.', $ip)))
            : null;

        return [
            'fkIp'     => $fkIp,
            'enabled'  => \App\Support\Biometric::enabled($orgId),
            'devices'  => $devices,
            'cards'    => ['student' => (int) ($cards['student'] ?? 0), 'teacher' => (int) ($cards['teacher'] ?? 0)],
            'punches'  => (clone $today)->count(),
            'people'   => (clone $today)->whereNotNull('holder_id')->get(['holder_type', 'holder_id'])
                ->unique(fn ($p) => $p->holder_type . ':' . $p->holder_id)->count(),
            'unknown'  => \App\Support\Biometric::unknown(),
            'host'     => parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'superlms.in',
            'times'    => \App\Support\Biometric::times($orgId),
        ];
    }

    public function setDetailTab(string $tab): void
    {
        // A page of the Other tab opens only while its tool is ticked there.
        if (in_array($tab, \App\Support\SchoolTools::PAGES, true) && !$this->otherOn($tab)) {
            $tab = 'other';
        }

        $this->detailTab         = $tab;
        $this->selectedStudentId = null;
        $this->selectedTeacherId = null;

        if ($tab === 'modules') {
            $this->loadModuleStates();
        }
        if ($tab === 'custom_fee' || $tab === 'second_name') {
            $this->loadSecondName();
        }
    }

    // ─── Other tab: the school's own tools (App\Support\SchoolTools) ─────────
    // In the Modules tab's look: a tick turns a tool on (Custom Fee and
    // Biometric after the code emailed to the super admin, as before) or shows
    // its page; a ticked one has an arrow to that page. Unticked: its name alone.

    /** This request's ticks of the school on screen (read again after a change). */
    private ?array $otherStatesMemo = null;

    private function otherStates(): array
    {
        if ($this->otherStatesMemo === null) {
            $org = $this->detailSchool ? Organization::find($this->detailSchool->id) : null;
            $this->otherStatesMemo = $org ? \App\Support\SchoolTools::states($org) : [];
        }

        return $this->otherStatesMemo;
    }

    private function otherOn(string $item): bool
    {
        return \App\Support\SchoolTools::available($item) && (bool) ($this->otherStates()[$item] ?? false);
    }

    /** The tab shown: a page of Other whose tool was unticked meanwhile shows Other instead. */
    public function shownDetailTab(): string
    {
        return in_array($this->detailTab, \App\Support\SchoolTools::PAGES, true) && !$this->otherOn($this->detailTab)
            ? 'other'
            : $this->detailTab;
    }

    /** What the Other tab lists: each tool, ticked or not, and where its arrow goes. */
    public function otherTools(): array
    {
        if (!$this->detailSchool) {
            return [];
        }

        $user      = Auth::user();
        $messaging = $user && method_exists($user, 'canAccessSuperAdminRoute') && $user->canAccessSuperAdminRoute('super-admin.messaging');
        $tools     = [];
        foreach (\App\Support\SchoolTools::ITEMS as $key => $label) {
            if (!\App\Support\SchoolTools::available($key)) {
                continue;
            }
            $tools[$key] = [
                'label' => $label,
                'on'    => (bool) ($this->otherStates()[$key] ?? false),
                // Where the arrow goes: a page here, Messaging, or the school's own Fee → Payments or ITI.
                'goes'  => match (true) {
                    in_array($key, \App\Support\SchoolTools::PAGES, true) => 'page',
                    $key === 'credentials' => $messaging ? 'messaging' : null,
                    in_array($key, ['fee_delete', 'iti'], true) => 'school',
                    default                => null,
                },
            ];
        }

        return $tools;
    }

    /** A tick in the Other tab. */
    public function toggleOther(string $item): void
    {
        $org = $this->detailSchool ? Organization::find($this->detailSchool->id) : null;
        if (!$org || !array_key_exists($item, \App\Support\SchoolTools::ITEMS) || !\App\Support\SchoolTools::available($item)) {
            return;
        }

        $on   = $this->otherOn($item);
        $name = \App\Support\SchoolTools::ITEMS[$item];

        // Their own switches, as on their pages: asked first, then a code by email.
        if ($item === 'custom_fee') {
            $this->toggleCustomFee();
            return;
        }
        if ($item === 'biometric') {
            $this->toggleBiometric();
            return;
        }

        // A page with something working on it is not hidden: it is turned off there first.
        if ($on && $item === 'payment' && OrganizationPaymentSetting::forOrg((int) $org->id)?->collectionReady()) {
            $this->notification()->error('Online Payment is collecting', 'Fees go to this school\'s own PhonePe account. Turn off Active on its page first.');
            return;
        }
        if ($on && $item === 'second_name' && filled($org->second_name)) {
            $this->notification()->error('The second name is in use', 'Its classes print it on their documents. Clear the name on its page first.');
            return;
        }

        if ($item === 'credentials') {
            \App\Services\SchoolWhatsApp::setEnabled((int) $org->id, 'credentials', !$on);
        } else {
            \App\Support\SchoolTools::setFlag((int) $org->id, $item, !$on);
        }
        $this->otherStatesMemo = null;

        if ($on && $this->detailTab === $item) {
            $this->detailTab = 'other';
        }
        $this->notification()->success($name . ' is ' . ($on ? 'off' : 'on') . ' for ' . $org->name . '.');
    }

    /** From the Import page: on to the school's Students or Teachers (App\Livewire\SuperAdmin\SchoolImport). */
    #[\Livewire\Attributes\On('school-open-tab')]
    public function openSchoolTab(string $tab): void
    {
        if ($this->detailSchool && in_array($tab, ['students', 'teachers', 'other'], true)) {
            $this->setDetailTab($tab);
        }
    }

    // ─── Second name & logo (Custom Fee tab) ──────────────────────────────────
    // A school under two names (e.g. a Public School for Nursery–5 and an
    // Inter College for 6–12): the classes the school sets to the second name
    // print it and this logo on their documents (App\Support\SchoolBrand).
    // The address and the rest stay the school's own.
    public string $secondName          = '';
    public        $secondLogo          = null;   // a new upload
    public ?string $existingSecondLogo = null;

    private function loadSecondName(): void
    {
        $this->resetErrorBag(['secondName', 'secondLogo']);
        $this->secondLogo         = null;
        $this->secondName         = (string) ($this->detailSchool?->second_name ?? '');
        $this->existingSecondLogo = $this->detailSchool?->second_logo ?: null;
    }

    /** How many of the school's classes are set to the second name. */
    public function secondWingClassCount(): int
    {
        if (!$this->detailSchool || !Schema::hasColumn('standards', 'wing')) {
            return 0;
        }

        return \App\Models\Student\Standard::where('organization_id', $this->detailSchool->id)
            ->where('wing', \App\Support\SchoolBrand::SECOND)->count();
    }

    public function saveSecondName(): void
    {
        if (!$this->detailSchool) {
            return;
        }

        $this->validate([
            'secondName' => 'nullable|string|max:255',
            'secondLogo' => 'nullable|image|max:2048',
        ], [
            'secondLogo.image' => 'The second logo must be an image.',
            'secondLogo.max'   => 'The second logo may not be larger than 2 MB.',
        ]);

        $name = trim($this->secondName);
        if ($name === '' && $this->secondLogo) {
            $this->addError('secondName', 'Enter the second name to go with this logo.');
            return;
        }

        $logoUrl = $this->existingSecondLogo;
        if ($this->secondLogo) {
            try {
                $path = $this->secondLogo->store('superadmin/schools/logos', 's3');
                Storage::disk('s3')->setVisibility($path, 'public');
                $logoUrl = Storage::disk('s3')->url($path);
            } catch (\Throwable $e) {
                Log::error('School second logo upload failed', [
                    'school' => $this->detailSchool->id,
                    'error'  => $e->getMessage(),
                ]);
                $this->addError('secondLogo', 'The logo could not be uploaded. Please try again.');
                return;
            }
        }

        // No second name: one name for every class again (the classes keep
        // their setting, so it comes back as it was if a name is put back).
        Organization::whereKey($this->detailSchool->id)->update([
            'second_name' => $name !== '' ? $name : null,
            'second_logo' => $name !== '' ? $logoUrl : null,
        ]);

        $this->detailSchool = Organization::withCount([
            'students as total_students',
            'teachers as total_teachers',
        ])->find($this->detailSchool->id);
        $this->loadSecondName();

        $this->notification()->success($name !== '' ? 'Second name and logo saved.' : 'Second name removed.');
    }

    public function removeSecondLogo(): void
    {
        $this->secondLogo         = null;
        $this->existingSecondLogo = null;
    }

    // ─── Module access (per-school feature toggles) ────────────────────────────

    private function loadModuleStates(): void
    {
        if (!$this->detailSchool) {
            $this->moduleStates              = [];
            $this->savedModules              = [];
            $this->feeSubmittedAsPaymentDate = false;
            return;
        }

        $saved = \App\Models\OrganizationModule::where('organization_id', $this->detailSchool->id)
            ->pluck('enabled', 'module_key')
            ->toArray();

        $this->feeSubmittedAsPaymentDate = (bool) ($saved[\App\Support\FeeSubmittedDate::KEY] ?? false);

        $states = [];
        foreach (config('modules', []) as $key => $def) {
            $states[$key] = array_key_exists($key, $saved)
                ? (bool) $saved[$key]
                : (bool) ($def['default'] ?? true);
        }

        $this->moduleStates = $states;
        $this->savedModules = $this->moduleTicks();
    }

    /** What Save Module Access would save now: this tab's ticks, and the fee date option. */
    private function moduleTicks(): array
    {
        $ticks = [];
        foreach (config('modules', []) as $key => $def) {
            if (!in_array($key, self::OTHER_TAB_MODULES, true)) {
                $ticks[$key] = (bool) ($this->moduleStates[$key] ?? ($def['default'] ?? true));
            }
        }

        return $ticks + [\App\Support\FeeSubmittedDate::KEY => $this->feeSubmittedAsPaymentDate];
    }

    public function modulesChanged(): bool
    {
        return $this->moduleTicks() != $this->savedModules;
    }

    public function enableAllModules(): void
    {
        foreach (array_keys(config('modules', [])) as $key) {
            if (!in_array($key, self::OTHER_TAB_MODULES, true)) {
                $this->moduleStates[$key] = true;
            }
        }
    }

    public function disableAllModules(): void
    {
        foreach (array_keys(config('modules', [])) as $key) {
            if (!in_array($key, self::OTHER_TAB_MODULES, true)) {
                $this->moduleStates[$key] = false;
            }
        }
    }

    public function saveModules(): void
    {
        if (!$this->detailSchool) {
            return;
        }

        foreach (config('modules', []) as $key => $def) {
            // Delete Fee is ticked in the Other tab, at once: never written from here.
            if (in_array($key, self::OTHER_TAB_MODULES, true)) {
                continue;
            }
            $enabled = (bool) ($this->moduleStates[$key] ?? ($def['default'] ?? true));

            \App\Models\OrganizationModule::updateOrCreate(
                ['organization_id' => $this->detailSchool->id, 'module_key' => $key],
                ['enabled' => $enabled],
            );
        }

        \App\Support\FeeSubmittedDate::setEnabled((int) $this->detailSchool->id, $this->feeSubmittedAsPaymentDate);
        $this->savedModules = $this->moduleTicks();

        $this->notification()->success('Module access updated successfully!');
    }

    // ─── Student / Teacher selection ──────────────────────────────────────────

    public function selectStudent($id): void
    {
        $this->selectedStudentId = ($this->selectedStudentId == $id) ? null : $id;
    }

    public function selectTeacher($id): void
    {
        $this->selectedTeacherId = ($this->selectedTeacherId == $id) ? null : $id;
    }

    // ─── Bank Details ─────────────────────────────────────────────────────────

    public function openBankModal(): void
    {
        if ($this->detailSchool) {
            $this->bankName       = $this->detailSchool->bank_name ?? '';
            $this->bankAccountNo  = $this->detailSchool->bank_account_no ?? '';
            $this->bankIfsc       = $this->detailSchool->bank_ifsc ?? '';
            $this->bankBranch     = $this->detailSchool->bank_branch ?? '';
            $this->bankHolderName = $this->detailSchool->bank_holder_name ?? '';
            $this->editBankMode   = !empty($this->detailSchool->bank_name);
        }
        $this->showBankModal = true;
    }

    public function closeBankModal(): void
    {
        $this->showBankModal = false;
        $this->reset(['bankName', 'bankAccountNo', 'bankIfsc', 'bankBranch', 'bankHolderName']);
    }

    public function saveBankDetails(): void
    {
        $this->validate([
            'bankName'       => 'required|string|max:255',
            'bankAccountNo'  => 'required|string|max:50',
            'bankIfsc'       => 'required|string|max:20',
            'bankBranch'     => 'required|string|max:255',
            'bankHolderName' => 'required|string|max:255',
        ]);

        // Instance update so model events fire (super-admin notification).
        Organization::find($this->detailSchool->id)?->update([
            'bank_name'        => $this->bankName,
            'bank_account_no'  => $this->bankAccountNo,
            'bank_ifsc'        => strtoupper($this->bankIfsc),
            'bank_branch'      => $this->bankBranch,
            'bank_holder_name' => $this->bankHolderName,
        ]);

        $this->detailSchool = Organization::withCount([
            'students as total_students',
            'teachers as total_teachers',
        ])->find($this->detailSchool->id);

        $this->closeBankModal();
        $this->notification()->success('Bank details saved successfully!');
    }

    // ─── Online Payment (per-org PhonePe) ─────────────────────────────────────

    /** Current org's payment setting (for the detail tab display). */
    public function getPgSettingProperty(): ?OrganizationPaymentSetting
    {
        return $this->detailSchool
            ? OrganizationPaymentSetting::forOrg($this->detailSchool->id)
            : null;
    }

    public function openPaymentModal(): void
    {
        $setting = $this->pgSetting;

        $this->pgClientId        = $setting->client_id ?? '';
        $this->pgClientVersion   = $setting->client_version ?? '1';
        $this->pgEnv             = $setting->env ?? 'sandbox';
        $this->pgWebhookUsername = $setting->webhook_username ?? '';
        $this->pgIsActive        = (bool) ($setting->is_active ?? false);
        $this->pgAutopay         = (bool) ($setting->autopay_enabled ?? false);
        // Secrets are never sent back to the browser — blank means "keep".
        $this->pgClientSecret     = '';
        $this->pgWebhookPassword  = '';
        $this->editPaymentMode    = (bool) $setting;
        $this->showPaymentModal   = true;
    }

    public function closePaymentModal(): void
    {
        $this->showPaymentModal = false;
        $this->reset([
            'pgClientId', 'pgClientSecret', 'pgClientVersion', 'pgEnv',
            'pgWebhookUsername', 'pgWebhookPassword', 'pgIsActive', 'pgAutopay', 'editPaymentMode',
        ]);
        $this->pgClientVersion = '1';
        $this->pgEnv = 'sandbox';
    }

    public function savePaymentSettings(): void
    {
        $this->validate([
            'pgClientId'        => 'required|string|max:255',
            'pgClientVersion'   => 'required|string|max:20',
            'pgEnv'             => 'required|in:sandbox,production',
            'pgWebhookUsername' => 'nullable|string|max:255',
        ]);

        $setting = OrganizationPaymentSetting::firstOrNew([
            'organization_id' => $this->detailSchool->id,
        ]);

        // Activation needs both Client ID and a secret (new or already stored).
        $hasSecret = filled($this->pgClientSecret) || ($setting->exists && filled($setting->client_secret));
        if ($this->pgIsActive && (!filled($this->pgClientId) || !$hasSecret)) {
            $this->addError('pgIsActive', 'Client ID and Client Secret are required to activate online collection.');
            return;
        }

        // Fee Autopay runs only on the school's own, active merchant.
        if ($this->pgAutopay && !$this->pgIsActive) {
            $this->addError('pgAutopay', 'Turn on online collection for this school first — Autopay uses its own PhonePe account.');
            return;
        }
        if (\App\Services\FeeAutopay::tracked()) {
            $setting->autopay_enabled = $this->pgAutopay;
        }

        $setting->gateway          = 'phonepe';
        $setting->client_id        = $this->pgClientId;
        $setting->client_version   = $this->pgClientVersion;
        $setting->env              = $this->pgEnv;
        $setting->webhook_username = $this->pgWebhookUsername ?: null;
        $setting->is_active        = $this->pgIsActive;

        if (filled($this->pgClientSecret)) {
            $setting->client_secret = $this->pgClientSecret;
        }
        if (filled($this->pgWebhookPassword)) {
            $setting->webhook_password = $this->pgWebhookPassword;
        }

        $setting->save();

        $this->closePaymentModal();
        $this->notification()->success('Online payment settings saved!');
    }

    // ─── School CRUD ──────────────────────────────────────────────────────────

    public function openModal(): void
    {
        $this->resetForm();
        $this->initNewSchoolModules();
        $this->modalStep = 1;
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->resetForm();
    }

    /** Pre-tick the new-school module list from each module's config default. */
    private function initNewSchoolModules(): void
    {
        $states = [];
        foreach (config('modules', []) as $key => $def) {
            $states[$key] = (bool) ($def['default'] ?? true);
        }
        $this->selectedModules = $states;
    }

    /**
     * Modules the Super Admin no longer switches here: Credit has left the
     * school panel, so it is not offered. Its saved state is left as it is.
     */
    public const HIDDEN_MODULES = ['credit'];

    /**
     * Modules ticked in the school's Other tab instead (App\Support\SchoolTools):
     * not listed in Modules or Add School, and never set by their Enable all,
     * Disable all or Save — a new school has them at their default (off).
     */
    public const OTHER_TAB_MODULES = ['fee_delete', 'iti'];

    /** The modules listed in the Modules tab and the Add School step. */
    public function shownModules(): array
    {
        return array_diff_key((array) config('modules', []), array_flip([...self::HIDDEN_MODULES, ...self::OTHER_TAB_MODULES]));
    }

    /** Step 1 → 2: validate the school fields, then show module selection. */
    public function goToModuleStep(): void
    {
        $this->trimSchoolCode();

        try {
            $this->validate($this->schoolRules());
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error('School step-1 validation failed', [
                'email' => $this->email,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);
            $this->notification()->error('Could not validate school details', $e->getMessage());
            return;
        }
        $this->modalStep = 2;
    }

    public function backToDetailsStep(): void
    {
        $this->modalStep = 1;
    }

    public function enableAllNewModules(): void
    {
        foreach (array_keys(config('modules', [])) as $key) {
            if (!in_array($key, self::OTHER_TAB_MODULES, true)) {
                $this->selectedModules[$key] = true;
            }
        }
    }

    public function disableAllNewModules(): void
    {
        foreach (array_keys(config('modules', [])) as $key) {
            if (!in_array($key, self::OTHER_TAB_MODULES, true)) {
                $this->selectedModules[$key] = false;
            }
        }
    }

    /** Validation rules shared by the step transition and the final save. */
    protected function schoolRules(): array
    {
        return [
            'schoolName'     => 'required|string|max:255',
            'email'          => [
                'required',
                'email',
                Rule::unique('organizations', 'email')->ignore($this->editId),
                Rule::unique('users', 'email')->ignore($this->adminUserId),
            ],
            'mobileNumber'   => 'required|string|max:15',
            'state'          => 'required|string',
            'educationBoard' => 'required|string',
            'medium'         => 'nullable|in:english,hindi,both',
            'schoolCode'     => [
                'required',
                'string',
                Rule::unique('organizations', 'school_code')->ignore($this->editId),
                // Every school has a code of its own: the same code in other
                // capitals, or one an older school saved with spaces around it,
                // is the same code.
                function ($attribute, $value, $fail) {
                    if ($this->schoolCodeTaken((string) $value)) {
                        $fail('The school code has already been taken.');
                    }
                },
            ],
            'serialNumber'   => [
                'required',
                'string',
                Rule::unique('organizations', 'serial_number')->ignore($this->editId),
            ],
            'affiliationNo'  => 'nullable|string|max:100',
            'udiseNumber'    => 'nullable|string|max:100',
            'logo'           => 'nullable|image|max:2048',
        ];
    }

    /** Another school has this code already (capitals and spaces around it aside). */
    private function schoolCodeTaken(string $code): bool
    {
        $code = mb_strtolower(trim($code));
        if ($code === '') {
            return false;
        }

        return DB::table('organizations')
            ->when($this->editId, fn ($q) => $q->where('id', '!=', $this->editId))
            ->whereRaw('LOWER(TRIM(school_code)) = ?', [$code])
            ->exists();
    }

    /** The code is saved without spaces around it, so " DPS" is not a code of its own. */
    private function trimSchoolCode(): void
    {
        $this->schoolCode = trim((string) $this->schoolCode);
    }

    public function onEdit($id): void
    {
        $school = Organization::find($id);
        if (!$school) return;

        $this->editId         = $id;
        $this->schoolName     = $school->name;
        $this->email          = $school->email;
        $this->mobileNumber   = $school->mobile_number;
        $this->state          = $school->state;
        $this->educationBoard = $school->education_board;
        $this->medium         = $school->medium ?? '';
        $this->schoolCode     = $school->school_code;
        $this->affiliationNo  = $school->affiliation_no;
        $this->udiseNumber    = $school->udise_number;
        $this->serialNumber   = $school->serial_number;
        $this->address        = $school->address;
        $this->existingLogo   = $school->logo;

        $this->adminUserId = User::where('organization_id', $id)
            ->where('role', 'admin')
            ->value('id');

        $this->showModal = true;
    }

    public function saveSchool(): void
    {
        // Wrap EVERYTHING (validation included) so no path can return a raw 500.
        // ValidationException is re-thrown so Livewire still shows inline field
        // errors; any other failure surfaces its real message in a toast.
        $this->trimSchoolCode();

        try {
            $this->validate($this->schoolRules());
            $this->persistSchool();

            $this->closeModal();
            $this->loadStats();
            $this->resetPage();
            $this->notification()->success('School saved successfully!');
        } catch (ValidationException $e) {
            // Saved from the modules step: a school field that no longer
            // passes (another school took the code meanwhile) is on the
            // details step — show that step, with the message under the field.
            if ($this->modalStep === 2) {
                $this->modalStep = 1;
            }
            throw $e;
        } catch (\Throwable $e) {
            // Another school was saved with this code a moment ago — the
            // database's own lock on the code (its unique index) stopped this
            // one. Said under the code, as the check above would have.
            if ($e instanceof UniqueConstraintViolationException
                && str_contains((string) ($e->errorInfo[2] ?? ''), 'school_code')) {
                $this->modalStep = 1;
                $this->addError('schoolCode', 'The school code has already been taken.');
                return;
            }

            Log::error('School save failed', [
                'editId' => $this->editId,
                'email'  => $this->email,
                'error'  => $e->getMessage(),
                'trace'  => $e->getTraceAsString(),
            ]);
            $this->notification()->error('Could not save school', $e->getMessage());
        }
    }

    /** Create/update the school + its admin user + module access, then email creds. */
    private function persistSchool(): void
    {
        $plainPassword = null;

        // Schema drift guard: on deploys where the `migrate` task didn't apply
        // 2026_06_29_000001 (or lms:migrate never ran), the affiliation/bank/udise
        // columns are missing and an insert with them 500s with "Unknown column".
        // Make the write self-healing — add any missing columns first (best effort,
        // outside the transaction since MySQL DDL implicitly commits).
        $this->ensureOrganizationColumns();

        // Upload the logo before the transaction so an S3 failure (e.g. a bucket
        // with ACLs disabled) never rolls back the school record — the logo is
        // optional, so we log and continue without it.
        $logoUrl = $this->existingLogo;
        if ($this->logo) {
            try {
                $path    = $this->logo->store('superadmin/schools/logos', 's3');
                Storage::disk('s3')->setVisibility($path, 'public');
                $logoUrl = Storage::disk('s3')->url($path);
            } catch (\Throwable $e) {
                Log::error('School logo upload failed', [
                    'school' => $this->schoolName,
                    'error'  => $e->getMessage(),
                ]);
            }
        }

        DB::transaction(function () use (&$plainPassword, $logoUrl) {
            $orgData = [
                'name'            => $this->schoolName,
                'email'           => $this->email,
                'mobile_number'   => $this->mobileNumber,
                'state'           => $this->state,
                'education_board' => $this->educationBoard,
                'medium'          => $this->medium ?: null,
                'school_code'     => $this->schoolCode,
                'affiliation_no'  => $this->affiliationNo,
                'udise_number'    => $this->udiseNumber,
                'serial_number'   => $this->serialNumber,
                'address'         => $this->address,
                'logo'            => $logoUrl,
                'status'          => true,
            ];

            // Final safety net: if a column still can't be created (e.g. the DB
            // user lacks ALTER), drop it from the payload rather than 500'ing.
            // The required fields (name/email/code) always exist, so the school
            // still gets created.
            $orgData = $this->onlyExistingColumns('organizations', $orgData);

            if ($this->editId) {
                Organization::findOrFail($this->editId)->update($orgData);
                if ($this->adminUserId) {
                    User::where('id', $this->adminUserId)->update([
                        'email'         => $this->email,
                        'mobile_number' => $this->mobileNumber,
                    ]);
                }
            } else {
                $org = Organization::create($orgData);

                $plainPassword = Str::upper(Str::random(4)) . rand(100, 999) . Str::random(3);

                $schoolAdmin = User::create([
                    'name'            => $this->schoolName . ' Admin',
                    'email'           => $this->email,
                    'mobile_number'   => $this->mobileNumber,
                    'organization_id' => $org->id,
                    'role'            => 'admin',
                    'password'        => Hash::make($plainPassword),
                ]);
                $schoolAdmin->rememberPlainPassword($plainPassword);
                $schoolAdmin->save();

                // Persist the modules selected during the add-school flow.
                foreach (config('modules', []) as $key => $def) {
                    \App\Models\OrganizationModule::updateOrCreate(
                        ['organization_id' => $org->id, 'module_key' => $key],
                        ['enabled' => (bool) ($this->selectedModules[$key] ?? ($def['default'] ?? true))],
                    );
                }
            }
        });

        // Send welcome email after transaction so a mail failure never rolls back the school record
        if ($plainPassword !== null) {
            $templateKey = config('services.zeptomail.school_creation_template_key');
            if ($templateKey) {
                try {
                    ZeptoMailService::sendTemplate(
                        $templateKey,
                        $this->email,
                        $this->schoolName . ' Admin',
                        [
                            'school_name' => $this->schoolName,
                            'email'       => $this->email,
                            'password'    => $plainPassword,
                        ]
                    );
                } catch (\Throwable $e) {
                    Log::error('School creation welcome email failed', [
                        'email' => $this->email,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }
    }

    /**
     * Add any organizations columns the write path needs but that are missing
     * from the live DB (schema drift). Mirrors the hasColumn-guarded pattern in
     * the lms:migrate command, but runs at write time so a deploy that skipped
     * migrations can't break school creation. Best effort — swallows failures
     * (e.g. missing ALTER privilege); the onlyExistingColumns() net handles the
     * rest.
     */
    private function ensureOrganizationColumns(): void
    {
        $needed = [
            'affiliation_no', 'udise_number', 'medium', 'bank_name',
            'bank_account_no', 'bank_ifsc', 'bank_branch', 'bank_holder_name',
        ];

        $missing = array_filter(
            $needed,
            fn($col) => !Schema::hasColumn('organizations', $col),
        );

        if (empty($missing)) {
            return;
        }

        try {
            Schema::table('organizations', function (Blueprint $table) use ($missing) {
                foreach ($missing as $col) {
                    $table->string($col)->nullable();
                }
            });
        } catch (\Throwable $e) {
            Log::warning('Could not auto-add missing organizations columns', [
                'missing' => array_values($missing),
                'error'   => $e->getMessage(),
            ]);
        }
    }

    /** Keep only the keys that are real columns on the given table. */
    private function onlyExistingColumns(string $table, array $data): array
    {
        return array_filter(
            $data,
            fn($col) => Schema::hasColumn($table, $col),
            ARRAY_FILTER_USE_KEY,
        );
    }

    public function onDelete($id): void
    {
        $this->deleteTargetId    = $id;
        $this->deleteStep        = 'confirm';
        $this->deleteOtpInput    = '';
        $this->deleteOtpEmailMasked = null;
        $this->resetErrorBag('deleteOtpInput');
        $this->showDeleteConfirm = true;
    }

    public function cancelDelete(): void
    {
        $this->showDeleteConfirm = false;
        $this->deleteTargetId    = null;
        $this->deleteStep        = 'confirm';
        $this->deleteOtpInput    = '';
        session()->forget(['school_delete_otp', 'school_delete_otp_expires', 'school_delete_target']);
    }

    /**
     * Email a 6-digit verification code to the logged-in super-admin. The code
     * is stored (hashed) in the session — never sent to the browser — and must
     * be entered before a school can be permanently deleted.
     */
    public function sendDeleteOtp(): void
    {
        if (!$this->deleteTargetId) {
            return;
        }

        $admin = auth('superadmin')->user() ?? Auth::user();
        if (!$admin || !$admin->email) {
            $this->notification()->error('No email on file', 'Your super-admin account has no email to receive the code.');
            return;
        }

        $otp = (string) random_int(100000, 999999);
        session([
            'school_delete_otp'         => Hash::make($otp),
            'school_delete_otp_expires' => now()->addMinutes(10)->timestamp,
            'school_delete_target'      => (int) $this->deleteTargetId,
        ]);

        $school = Organization::find($this->deleteTargetId);

        try {
            ZeptoMailService::sendRaw(
                'SuperLMS — School deletion verification code',
                $this->deleteOtpEmailHtml($otp, $school?->name ?? 'a school'),
                $admin->email,
                $admin->name ?? 'Super Admin'
            );
        } catch (\Throwable $e) {
            Log::error('School delete OTP email failed: ' . $e->getMessage());
            $this->notification()->error('Could not send code', 'Email delivery failed. Please try again.');
            return;
        }

        $this->deleteOtpEmailMasked = $this->maskEmail($admin->email);
        $this->deleteStep           = 'otp';
        $this->deleteOtpInput       = '';
        $this->resetErrorBag('deleteOtpInput');
        $this->notification()->success('Code sent', 'A verification code has been emailed to you.');
    }

    public function verifyAndDelete(): void
    {
        $hash   = session('school_delete_otp');
        $expiry = session('school_delete_otp_expires');
        $target = session('school_delete_target');

        if (!$hash || !$expiry || (int) $target !== (int) $this->deleteTargetId) {
            $this->addError('deleteOtpInput', 'No active code. Please request a new one.');
            return;
        }
        if (now()->timestamp > (int) $expiry) {
            $this->addError('deleteOtpInput', 'This code has expired. Request a new one.');
            return;
        }
        if (!Hash::check(trim($this->deleteOtpInput), $hash)) {
            $this->addError('deleteOtpInput', 'Incorrect code. Please check your email and try again.');
            return;
        }

        session()->forget(['school_delete_otp', 'school_delete_otp_expires', 'school_delete_target']);
        $this->deleteStep     = 'confirm';
        $this->deleteOtpInput = '';
        $this->doDelete((int) $this->deleteTargetId);
    }

    private function maskEmail(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $maskedName = mb_strlen($name) <= 2
            ? substr($name, 0, 1) . '*'
            : substr($name, 0, 2) . str_repeat('*', max(1, mb_strlen($name) - 3)) . substr($name, -1);

        return $maskedName . '@' . $domain;
    }

    private function deleteOtpEmailHtml(string $otp, string $schoolName): string
    {
        $safeSchool = e($schoolName);

        return <<<HTML
            <div style="font-family:Arial,Helvetica,sans-serif;max-width:520px;margin:0 auto;color:#111827;">
                <h2 style="margin:0 0 12px;font-size:18px;">School deletion verification</h2>
                <p style="font-size:14px;color:#374151;line-height:1.6;">
                    You requested to permanently delete <strong>{$safeSchool}</strong> and all of its data
                    on SuperLMS. Use the verification code below to confirm this action.
                </p>
                <div style="font-size:32px;font-weight:700;letter-spacing:8px;color:#dc2626;
                            background:#fef2f2;border:1px solid #fecaca;border-radius:12px;
                            padding:16px;text-align:center;margin:18px 0;">
                    {$otp}
                </div>
                <p style="font-size:13px;color:#6b7280;line-height:1.6;">
                    This code expires in 10 minutes. If you did not request this, ignore this email —
                    no school will be deleted without the code.
                </p>
            </div>
        HTML;
    }

    // ─── Login as School Admin ────────────────────────────────────────────────

    public function loginAsSchool($orgId): mixed
    {
        $admin = User::where('organization_id', $orgId)
            ->where('role', 'admin')
            ->first();

        if (!$admin) {
            $this->notification()->error('No admin account found for this school.');
            return null;
        }

        // Log into the ADMIN guard only — the super-admin session stays intact,
        // so closing the admin tab returns to a still-logged-in super-admin.
        Auth::guard('admin')->login($admin);
        return redirect()->route('admin.home', ['organization' => $admin->organization_id]);
    }

    // The list's Login button: the same login as loginAsSchool(), but the page
    // gets the school's URL back and opens it in the school tab (see the
    // script at the foot of the view), so this super-admin tab stays put.
    public function schoolLoginUrl($orgId): ?string
    {
        $admin = User::where('organization_id', $orgId)
            ->where('role', 'admin')
            ->first();

        if (!$admin) {
            $this->notification()->error('No admin account found for this school.');
            return null;
        }

        Auth::guard('admin')->login($admin);
        return route('admin.home', ['organization' => $admin->organization_id]);
    }

    public function doDelete($id): void
    {
        // Deleting the organization cascades to ALL of its data (students,
        // teachers, employees, users and every org-scoped record) via
        // Organization::purgeSchoolData(). Wrapped in a transaction so the whole
        // school is removed atomically — never a half-deleted school.
        try {
            DB::transaction(function () use ($id) {
                Organization::find($id)?->delete();
            });
        } catch (\Throwable $e) {
            Log::error("School delete failed for org #{$id}: {$e->getMessage()}");
            $this->notification()->error('Delete failed', 'Could not fully delete the school. Please try again.');
            return;
        }

        $this->showDeleteConfirm = false;
        $this->deleteTargetId    = null;

        if ($this->activeView === 'detail' && $this->detailSchool?->id == $id) {
            $this->backToList();
        }

        $this->loadStats();
        $this->resetPage();
        $this->notification()->success('School and all its data permanently deleted!');
    }

    private function resetForm(): void
    {
        $this->reset([
            'schoolName',
            'email',
            'mobileNumber',
            'state',
            'educationBoard',
            'medium',
            'schoolCode',
            'affiliationNo',
            'udiseNumber',
            'serialNumber',
            'address',
            'logo',
            'existingLogo',
            'editId',
            'adminUserId',
            'modalStep',
            'selectedModules',
        ]);
    }

    public function render()
    {
        $schools = Organization::withCount([
            'students as total_students',
            'teachers as total_teachers',
        ])
            ->when($this->search, fn($q) => $q->where(
                fn($q) => $q
                    ->where('name', 'like', "%{$this->search}%")
                    ->orWhere('email', 'like', "%{$this->search}%")
                    ->orWhere('school_code', 'like', "%{$this->search}%")
                    ->orWhere('affiliation_no', 'like', "%{$this->search}%")
            ))
            ->when($this->statusFilter !== '', fn($q) => $q->where('status', $this->statusFilter === 'active'))
            ->when($this->mediumFilter !== '', fn($q) => $q->where('medium', $this->mediumFilter))
            ->when($this->boardFilter !== '', fn($q) => $q->where('education_board', $this->boardFilter))
            ->orderBy(
                match ($this->sortBy) {
                    'name'     => 'name',
                    'students' => 'total_students',
                    default    => 'created_at',
                },
                $this->sortDir === 'asc' ? 'asc' : 'desc'
            )
            ->paginate(20);

        // Filter dropdown: every selectable board type (same list as the Add
        // School form) merged with any legacy values already in the data — so
        // all types always show even before a school uses them.
        $boardOptions = [
            'CBSE',
            'UP BOARD',
            'UP BOARD (ENGLISH MEDIUM)',
            'UP BOARD (HINDI MEDIUM)',
            'UP BOARD (HINDI & ENGLISH MEDIUM)',
        ];

        $boards = collect($boardOptions)
            ->merge(
                Organization::whereNotNull('education_board')
                    ->where('education_board', '<>', '')
                    ->distinct()
                    ->pluck('education_board')
            )
            ->unique(fn($b) => mb_strtoupper(trim($b)))
            ->sort()
            ->values();

        // ── Fee Stats ─────────────────────────────────────────────────────────
        $feeStats = [];
        if ($this->activeView === 'detail' && $this->detailSchool && $this->detailTab === 'fees') {
            $orgId = $this->detailSchool->id;

            // Financial year: April 2026 → March 2027
            $fyMonthlyChart = FeePayment::forOrg($orgId)
                ->where(function ($q) {
                    $q->where(function ($q) {
                        $q->whereYear('payment_date', 2026)
                            ->whereMonth('payment_date', '>=', 4);
                    })->orWhere(function ($q) {
                        $q->whereYear('payment_date', 2027)
                            ->whereMonth('payment_date', '<=', 3);
                    });
                })
                ->selectRaw('MONTH(payment_date) as month, YEAR(payment_date) as year, SUM(amount) as total')
                ->groupBy('month', 'year')
                ->get()
                ->mapWithKeys(fn($row) => ["{$row->year}-{$row->month}" => (float) $row->total])
                ->toArray();

            // ── Total to collect ──
            // Academic: the school's active fee structures, applying to every
            // student of the class/section. Transport: each student's route —
            // its monthly fee × the months they are billed for, as View Fee
            // charges it (TransportBilling).
            $structures = \App\Models\Admin\Fee\FeeStructure::where('organization_id', $orgId)
                ->where('is_active', true)
                ->get(['standard_id', 'section_id', 'fee_type', 'amount']);

            $feeStudents = StudentDetail::where('organization_id', $orgId)
                ->get(['id', 'standard_id', 'section_id']);

            $academicToCollect = 0.0;
            foreach ($feeStudents as $s) {
                $applicable = $structures->filter(
                    fn($st) => (int) $st->standard_id === (int) $s->standard_id
                        && (is_null($st->section_id) || (int) $st->section_id === (int) $s->section_id)
                );
                $academicToCollect += (float) $applicable->where('fee_type', 'academic')->sum('amount');
            }
            // …and every student's own Last Year Dues.
            $academicToCollect += \App\Models\Admin\Fee\FeeStructure::ownTotalForSchool($orgId);
            $transportToCollect = (float) array_sum(TransportBilling::yearTotals($orgId, $feeStudents->pluck('id')->all()));
            $totalToCollect = $academicToCollect + $transportToCollect;

            // Collected in a window: fee_payments plus the bus fees, which live in
            // transport_fee_payments.
            $collected = fn (?callable $window = null) => (float) FeePayment::forOrg($orgId)->when($window, $window)->sum('amount')
                + (float) TransportFeePayment::where('organization_id', $orgId)->when($window, $window)->sum('amount');

            $feeStats = [
                'total_collected'    => $collected(),
                'this_month'         => $collected(fn ($q) => $q
                    ->whereMonth('payment_date', now()->month)
                    ->whereYear('payment_date', now()->year)),
                'last_month'         => $collected(fn ($q) => $q
                    ->whereMonth('payment_date', now()->subMonth()->month)
                    ->whereYear('payment_date', now()->subMonth()->year)),
                'this_year'          => FeePayment::forOrg($orgId)
                    ->whereYear('payment_date', now()->year)
                    ->sum('amount'),
                'academic_total'     => FeePayment::forOrg($orgId)->academic()->sum('amount'),
                'transport_total'    => TransportBilling::paidForOrg($orgId),
                'total_transactions' => FeePayment::forOrg($orgId)->count(),
                'this_month_count'   => FeePayment::forOrg($orgId)
                    ->whereMonth('payment_date', now()->month)
                    ->whereYear('payment_date', now()->year)
                    ->count(),
                'recent_payments'    => FeePayment::forOrg($orgId)
                    ->with(['studentDetail.user', 'standard', 'section'])
                    ->latest('payment_date')
                    ->take(10)
                    ->get(),
                'fy_monthly_chart'   => $fyMonthlyChart,
                'total_to_collect'      => $totalToCollect,
                'academic_to_collect'   => $academicToCollect,
                'transport_to_collect'  => $transportToCollect,
            ];

            $feeStats['total_remaining'] = max(0, $totalToCollect - (float) $feeStats['total_collected']);

            // Recent Transactions: today's and yesterday's only — fee payments
            // and bus fees alike, newest first.
            $yesterday = now()->subDay()->toDateString();
            $today     = now()->toDateString();
            $twoDays   = collect();
            FeePayment::forOrg($orgId)
                ->with(['studentDetail:id,full_name', 'standard:id,name', 'section:id,name'])
                ->whereDate('payment_date', '>=', $yesterday)->whereDate('payment_date', '<=', $today)
                ->orderByDesc('id')->get()
                ->each(fn ($p) => $twoDays->push([
                    'receipt' => $p->receipt_number,
                    'name'    => $p->studentDetail?->full_name,
                    'class'   => $p->standard?->name,
                    'section' => $p->section?->name,
                    'type'    => ucfirst((string) ($p->fee_type ?: 'academic')),
                    'amount'  => (float) $p->amount,
                    'mode'    => $p->payment_mode,
                    'date'    => $p->payment_date?->toDateString(),
                    'at'      => (string) $p->created_at,
                ]));
            TransportFeePayment::where('organization_id', $orgId)
                ->with(['studentDetail:id,full_name,standard_id,section_id', 'studentDetail.standard:id,name', 'studentDetail.section:id,name'])
                ->whereDate('payment_date', '>=', $yesterday)->whereDate('payment_date', '<=', $today)
                ->orderByDesc('id')->get()
                ->each(fn ($p) => $twoDays->push([
                    'receipt' => $p->receipt_number,
                    'name'    => $p->studentDetail?->full_name,
                    'class'   => $p->studentDetail?->standard?->name,
                    'section' => $p->studentDetail?->section?->name,
                    'type'    => 'Transport',
                    'amount'  => (float) $p->amount,
                    'mode'    => $p->payment_mode,
                    'date'    => $p->payment_date?->toDateString(),
                    'at'      => (string) $p->created_at,
                ]));
            $feeStats['two_days']        = $twoDays->sortByDesc(fn ($r) => [$r['date'], $r['at']])->values()->all();
            $feeStats['today_total']     = (float) $twoDays->where('date', $today)->sum('amount');
            $feeStats['yesterday_total'] = (float) $twoDays->where('date', $yesterday)->sum('amount');
        }

        // ── Student Stats ─────────────────────────────────────────────────────
        $studentStats = [];
        if ($this->activeView === 'detail' && $this->detailSchool && $this->detailTab === 'students') {
            $orgId = $this->detailSchool->id;
            $studentStats = [
                'total'    => StudentDetail::where('organization_id', $orgId)->count(),
                'active'   => StudentDetail::where('organization_id', $orgId)
                    ->whereHas('user', fn($q) => $q->where('is_active', true))->count(),
                'inactive' => StudentDetail::where('organization_id', $orgId)
                    ->whereHas('user', fn($q) => $q->where('is_active', false))->count(),
                'male'     => StudentDetail::where('organization_id', $orgId)
                    ->whereRaw('LOWER(gender) = ?', ['male'])->count(),
                'female'   => StudentDetail::where('organization_id', $orgId)
                    ->whereRaw('LOWER(gender) = ?', ['female'])->count(),
                'selected' => $this->selectedStudentId
                    ? StudentDetail::with(['user', 'standard', 'section'])
                    ->find($this->selectedStudentId)
                    : null,
            ];
        }

        // ── Teacher Stats ─────────────────────────────────────────────────────
        $teacherStats = [];
        if ($this->activeView === 'detail' && $this->detailSchool && $this->detailTab === 'teachers') {
            $orgId = $this->detailSchool->id;
            $teacherStats = [
                'total'    => TeacherDetail::where('organization_id', $orgId)->count(),
                'active'   => TeacherDetail::where('organization_id', $orgId)
                    ->whereHas('user', fn($q) => $q->where('is_active', true))->count(),
                'inactive' => TeacherDetail::where('organization_id', $orgId)
                    ->whereHas('user', fn($q) => $q->where('is_active', false))->count(),
                'selected' => $this->selectedTeacherId
                    ? TeacherDetail::with(['user', 'assignedSubjects.subject'])
                    ->find($this->selectedTeacherId)
                    : null,
            ];
        }

        return view('livewire.super-admin.schools', compact(
            'schools',
            'boards',
            'feeStats',
            'studentStats',
            'teacherStats'
        ));
    }
}
