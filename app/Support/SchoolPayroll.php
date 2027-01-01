<?php

namespace App\Support;

use App\Http\Controllers\Admin\LedgerStatementController;
use App\Livewire\Admin\Payroll;
use App\Models\Admin\AdminAttendance;
use App\Models\Admin\AdminEmployee;
use App\Models\Admin\AdminEmployeeDocument;
use App\Models\Admin\AdminPayrollSetting;
use App\Models\Admin\AdminPayslip;
use App\Models\Admin\AdminSalaryAdjustment;
use App\Models\Admin\AdminSalaryChange;
use App\Models\Admin\AdminSalaryPayment;
use App\Models\Organization;
use App\Models\Teacher\TeacherAttendance;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * What a school owes its staff (Admin → Payroll): StaffPayroll's sums over the
 * signed-in person's own school, and never another's — every query here is cut
 * to its organization. A teacher's days come from the Attendance module, the
 * rest's from payroll's own. Payments are made outside and recorded: there is
 * no Razorpay and no office machine here.
 */
class SchoolPayroll extends StaffPayroll
{
    public const KEY       = 'admin_employee_id';
    public const TRANSFERS = false;
    public const MACHINE   = false;
    public const DOCS      = 'admin/payroll/documents/';
    public const PLACE     = 'school';

    protected const MODELS = [
        'payments'    => AdminSalaryPayment::class,
        'adjustments' => AdminSalaryAdjustment::class,
        'payslips'    => AdminPayslip::class,
        'changes'     => AdminSalaryChange::class,
        'documents'   => AdminEmployeeDocument::class,
    ];

    private static function org(): int
    {
        return (int) (Auth::user()->organization_id ?? 0);
    }

    public static function staff(): Builder
    {
        return AdminEmployee::with('teacherDetail')->where('organization_id', self::org());
    }

    public static function rows(string $kind): Builder
    {
        return parent::rows($kind)->where('organization_id', self::org());
    }

    public static function own(): array
    {
        return ['organization_id' => self::org()];
    }

    /** Someone with two types (a teacher who drives) is found under both. */
    public static function ofType(Collection $people, string $type): Collection
    {
        return $people->filter(fn ($e) => $e->hasType($type));
    }

    /** Whether the tables are there (not yet, for a moment, during a deploy). */
    public static function ready(): bool
    {
        return static::has('school.payroll.ready', fn () => Schema::hasTable('admin_payslips'));
    }

    public static function splitReady(): bool
    {
        return self::ready();
    }

    public static function docsReady(): bool
    {
        return self::ready();
    }

    public static function changesReady(): bool
    {
        return self::ready();
    }

    public static function payFieldsReady(): bool
    {
        return self::ready();
    }

    // ── The school's settings ───────────────────────────────────────────────

    /** @return array{paid_leaves: int, pay_day: int, weekly_offs: list<int>} */
    public static function settings(): array
    {
        $key = 'school.payroll.settings.' . self::org();
        if (!app()->bound($key)) {
            $s = self::ready() ? AdminPayrollSetting::where('organization_id', self::org())->first() : null;
            app()->instance($key, [
                'paid_leaves' => min(31, max(0, (int) ($s->paid_leaves ?? Payroll::PAID_LEAVES_A_MONTH))),
                'pay_day'     => min(28, max(1, (int) ($s->pay_day ?? 7))),
                'weekly_offs' => array_map('intval', array_values(array_filter(explode(',', $s->weekly_offs ?? '0'), fn ($d) => preg_match('/^[0-6]$/', $d)))),
            ]);
        }

        return app($key);
    }

    /** @param list<int|string> $offs */
    public static function saveSettings(int $paidLeaves, int $payDay, array $offs): void
    {
        $offs = array_unique(array_map('intval', $offs));
        sort($offs);
        AdminPayrollSetting::updateOrCreate(['organization_id' => self::org()],
            ['paid_leaves' => $paidLeaves, 'pay_day' => $payDay, 'weekly_offs' => $offs ? implode(',', $offs) : 'none']);
        app()->forgetInstance('school.payroll.settings.' . self::org());
    }

    public static function paidLeaves(): int
    {
        return self::settings()['paid_leaves'];
    }

    public static function payDay(): int
    {
        return self::settings()['pay_day'];
    }

    public static function weeklyOffs(): array
    {
        return self::settings()['weekly_offs'];
    }

    public static function clock(): array
    {
        return ['late_after' => null, 'punch_out' => null];
    }

    // ── What differs in the sums ────────────────────────────────────────────

    /**
     * The days as Payroll has always counted them: a teacher's from the
     * Attendance module (1 present, 0 absent, 2 half day, 3 and 4 holiday), or
     * payroll's own in a month that module has none of theirs.
     */
    public static function marks(Collection $employees, string $from, string $to): Collection
    {
        $teachers = $employees->filter(fn ($e) => $e->isTeacher() && $e->teacher_detail_id)->groupBy('teacher_detail_id');
        $names    = [0 => 'absent', 1 => 'present', 2 => 'half_day', 3 => 'holiday', 4 => 'holiday'];
        $out      = collect();
        $has      = [];

        if ($teachers->isNotEmpty()) {
            $rows = TeacherAttendance::whereIn('teacher_detail_id', $teachers->keys()->all())
                ->whereDate('attendance_date', '>=', $from)->whereDate('attendance_date', '<=', $to)
                ->toBase()->get();
            foreach ($rows as $r) {
                foreach ($teachers[$r->teacher_detail_id] as $e) {
                    $date = substr((string) $r->attendance_date, 0, 10);
                    $has[$e->id . '|' . substr($date, 0, 7)] = true;
                    $out->push((object) ['emp_id' => $e->id, 'date' => $date, 'status' => $names[(int) $r->status] ?? '', 'note' => $r->remarks ?? null]);
                }
            }
        }

        AdminAttendance::where('organization_id', self::org())->whereIn('admin_employee_id', $employees->pluck('id')->all())
            ->whereDate('date', '>=', $from)->whereDate('date', '<=', $to)
            ->toBase()->get(['admin_employee_id as emp_id', 'date', 'status', 'note'])
            ->each(fn ($r) => isset($has[$r->emp_id . '|' . substr((string) $r->date, 0, 7)]) ? null : $out->push($r));

        return $out;
    }

    protected static function goingIn(string $month)
    {
        return [];
    }

    /**
     * An account's months for the app, whose screens say "monthly salary, cut,
     * salary": the cut there is all that lies between the two, PF and extras too.
     */
    public static function forApp(array $months): array
    {
        return array_map(fn ($m) => ['deduction' => (float) max(0, $m['base'] - $m['payable'])] + $m, $months);
    }

    public static function person(Model $emp): array
    {
        return ['type' => implode(', ', array_map('ucfirst', $emp->types()))] + parent::person($emp);
    }

    /** The slip is the school's: its name, logo and contacts, as on its Ledger. */
    protected static function letterhead(): array
    {
        $org  = Organization::find(self::org());
        $logo = null;
        if ($org?->logo) {
            $src = PdfLogo::src($org->logo) ?? $org->logo;
            if (preg_match('#^https?:#i', $src)) {
                // dompdf fetches nothing by itself: the picture goes in the page.
                $src = Cache::remember('school-slip-logo:' . md5($src), 600, fn () => ($jpeg = PdfList::logo($src)) ? 'data:image/jpeg;base64,' . base64_encode($jpeg) : '');
            }
            $logo = preg_match('#^data:#', $src) || is_file($src) ? $src : null;
        }

        return [
            'platform' => app(LedgerStatementController::class)->schoolDetails(self::org(), $org),
            'logoSrc'  => $logo,
        ];
    }
}
