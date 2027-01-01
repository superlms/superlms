<?php

namespace Tests\Feature;

use App\Livewire\Admin\Payroll as PayrollPage;
use App\Models\Admin\AdminAttendance;
use App\Models\Admin\AdminEmployee;
use App\Models\Teacher\TeacherAttendance;
use App\Models\Teacher\TeacherDetail;
use App\Models\User;
use App\Support\SchoolPayroll;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Admin → Payroll as the Super Admin's (2027-01-01): Payout, the salary slip,
 * extras, increments, documents and settings — each school its own, and what
 * is there already unchanged until one of them is used.
 */
class SchoolPayrollTest extends TestCase
{
    private int $org = 7;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('organizations', function (Blueprint $t) {
            $t->id(); $t->string('name')->nullable(); $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->string('username')->nullable();
            $t->string('mobile_number')->nullable(); $t->string('password')->nullable(); $t->string('role')->nullable();
            $t->string('image')->nullable(); $t->unsignedBigInteger('organization_id')->nullable();
            $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('standards', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->string('name');
            $t->integer('order')->default(0); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('school_infos', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->timestamps();
        });
        Schema::create('teacher_details', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('organization_id');
            $t->string('phone')->nullable(); $t->date('date_of_joining')->nullable(); $t->timestamps();
        });
        Schema::create('driver_details', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('organization_id');
            $t->string('image')->nullable(); $t->string('license_no')->nullable(); $t->string('vehicle_no')->nullable();
            $t->string('phone')->nullable(); $t->text('address')->nullable(); $t->integer('experience_years')->default(0);
            $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('transportations', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->string('route_name'); $t->string('vehicle_type')->nullable();
            $t->unsignedBigInteger('driver_detail_id')->default(0); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('admin_employees', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->unsignedBigInteger('organization_id');
            $t->unsignedBigInteger('teacher_detail_id')->nullable(); $t->unsignedBigInteger('driver_detail_id')->nullable();
            $t->string('email')->nullable(); $t->string('mobile')->nullable(); $t->string('designation')->nullable();
            $t->string('type'); $t->decimal('salary', 10, 2)->default(0); $t->text('address')->nullable();
            $t->string('bank_name')->nullable(); $t->string('bank_account_no')->nullable(); $t->string('bank_holder_name')->nullable();
            $t->string('bank_branch')->nullable(); $t->string('bank_ifsc')->nullable(); $t->string('photo')->nullable();
            $t->boolean('is_active')->default(true); $t->date('joining_date')->nullable(); $t->timestamps();
        });
        Schema::create('admin_attendances', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id')->nullable(); $t->unsignedBigInteger('admin_employee_id')->nullable();
            $t->date('date')->nullable(); $t->string('status')->default('present'); $t->string('note')->nullable();
            $t->timestamps(); $t->unique(['admin_employee_id', 'date']);
        });
        Schema::create('teacher_attendances', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('teacher_detail_id')->default(0); $t->unsignedBigInteger('organization_id')->default(0);
            $t->date('attendance_date')->nullable(); $t->integer('status')->default(0); $t->string('remarks')->nullable();
            $t->unsignedBigInteger('marked_by')->default(0); $t->timestamps();
        });
        Schema::create('admin_salary_payments', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id')->nullable(); $t->unsignedBigInteger('admin_employee_id')->nullable();
            $t->string('month')->nullable(); $t->decimal('amount', 10, 2)->default(0); $t->string('payment_mode')->default('cash');
            $t->string('paid_by')->nullable(); $t->string('status')->default('pending'); $t->date('payment_date')->nullable();
            $t->string('transaction_id')->nullable(); $t->text('remark')->nullable(); $t->timestamps();
        });
        Schema::create('employee_id_cards', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('admin_employee_id')->default(0); $t->unsignedBigInteger('organization_id')->default(0);
            $t->string('status')->default('active'); $t->timestamps();
        });

        DB::table('organizations')->insert(['id' => $this->org, 'name' => 'Delhi Public School']);

        // The page filters months with MySQL's DATE_FORMAT; give SQLite one.
        $pdo = DB::connection()->getPdo();
        $dateFormat = fn ($date, $format) => $date === null ? null
            : date(str_replace(['%Y', '%m', '%d'], ['Y', 'm', 'd'], $format), strtotime($date));
        method_exists($pdo, 'createFunction')
            ? $pdo->createFunction('DATE_FORMAT', $dateFormat, 2)
            : $pdo->sqliteCreateFunction('DATE_FORMAT', $dateFormat, 2);

        config(['app.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);

        $admin = new User(['name' => 'Admin', 'email' => 'admin@example.com']);
        $admin->id = 999;
        $admin->organization_id = $this->org;
        $admin->role = 'admin';
        $this->actingAs($admin);

        (require base_path('database/migrations/2027_01_01_200000_give_school_payroll_what_super_admin_payroll_has.php'))->up();
        DB::table('organizations')->insert(['id' => 8, 'name' => 'Another School']);
        Carbon::setTestNow('2026-10-15 11:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function teacher(string $name, string $phone): TeacherDetail
    {
        $user = User::create(['name' => $name, 'email' => uniqid() . '@t.test', 'mobile_number' => $phone, 'role' => 'teacher', 'organization_id' => $this->org]);

        return TeacherDetail::create(['user_id' => $user->id, 'organization_id' => $this->org, 'phone' => $phone]);
    }

    private function staff(string $name, string $type, array $more = []): AdminEmployee
    {
        return AdminEmployee::create(['organization_id' => $this->org, 'name' => $name, 'type' => $type, ...($more + ['salary' => 1000])]);
    }

    private function mark(AdminEmployee $e, string $date, string $status): void
    {
        AdminAttendance::create(['organization_id' => $e->organization_id, 'admin_employee_id' => $e->id, 'date' => $date, 'status' => $status]);
    }

    /** The page's own private sum for a month, as the app's API reads it. */
    private function breakdown(AdminEmployee $e, string $month): array
    {
        $page = new PayrollPage();
        $page->salaryMonth = $month;
        $admin = AdminAttendance::whereBetween('date', ["$month-01", "$month-31"])->get()->groupBy('admin_employee_id');

        return (fn () => $this->salaryBreakdown($e, $admin, []))->call($page);
    }

    public function test_every_tab_opens(): void
    {
        $ravi = $this->staff('Ravi', 'driver', ['salary' => 30000]);
        $this->teacher('Xavier', '9000000001');
        $this->mark($ravi, '2026-09-03', 'absent');

        $page = Livewire::test(PayrollPage::class)->assertSet('activeTab', 'analytics')->assertSee('Payout');
        foreach (['employees', 'attendance', 'payout', 'salary', 'payments', 'documents'] as $tab) {
            $page->set('activeTab', $tab)->assertOk();
        }
        $page->set('activeTab', 'attendance')->set('attendanceDate', '2026-09-03')->assertSee('Ravi')
            ->set('attEmpId', (string) $ravi->id)->assertSee('September 2026')
            ->call('viewEmployee', $ravi->id)->assertSee('Ravi')->assertSee('EMP')
            ->call('openEmpModal', $ravi->id)->assertSeeHtml('empHra')
            ->assertDontSee('Razorpay')->assertDontSee('iometric');
    }

    public function test_the_company_only_methods_are_not_on_the_schools_page(): void
    {
        foreach (['openRazorpay', 'openRazorpayAll', 'sendRazorpayCodes', 'payByRazorpay', 'checkPayout', 'cancelPayout', 'addMachine', 'removeMachine'] as $m) {
            $this->assertFalse(method_exists(PayrollPage::class, $m), $m);
        }
    }

    public function test_split_extras_and_slip_agree_everywhere(): void
    {
        $ravi = $this->staff('Ravi', 'driver', ['salary' => 30000, 'joining_date' => '2026-04-01']);
        $this->mark($ravi, '2026-09-03', 'absent');
        $this->mark($ravi, '2026-09-04', 'absent');
        $this->assertSame(29000.0, $this->breakdown($ravi, '2026-09')['payable']);      // as it always was

        $ravi->update(['pf' => 1800]);
        DB::table('admin_salary_adjustments')->insert(['organization_id' => $this->org, 'admin_employee_id' => $ravi->id, 'month' => '2026-09', 'kind' => 'earning', 'label' => 'Bonus', 'amount' => 500]);
        $net = $this->breakdown($ravi->fresh(), '2026-09')['payable'];
        $this->assertSame(27700.0, $net);
        $account = collect(SchoolPayroll::account($ravi->fresh())['months'])->firstWhere('ym', '2026-09');
        $this->assertSame($net, $account['payable']);
        $this->assertSame(2300.0, collect(SchoolPayroll::forApp([$account]))->first()['deduction']);

        // Paid: the month's figures are kept, whatever is marked after.
        $page = Livewire::test(PayrollPage::class)->set('activeTab', 'salary')->set('salaryEmpId', (string) $ravi->id)
            ->call('openSalaryMonth', '2026-09')->assertSee('27,700')
            ->call('openSalaryPayment', '2026-09')->set('spAmount', '27700')->set('spFrom', 'Head')->call('saveSalaryPayment')->assertHasNoErrors();
        $this->assertSame(1, DB::table('admin_payslips')->where('organization_id', $this->org)->count());
        $this->mark($ravi, '2026-09-08', 'absent');
        $this->assertSame($net, $this->breakdown($ravi->fresh(), '2026-09')['payable']);

        $page->call('downloadSlip', $ravi->id, '2026-09')->assertFileDownloaded();
    }

    public function test_settings_are_each_schools_own(): void
    {
        Livewire::test(PayrollPage::class)->call('openPaySettings')->assertSet('setLeaves', 1)->assertSee('Paid leaves a month')
            ->set('setLeaves', 2)->set('setPayDay', 10)->set('setOffs', ['0', '6'])->call('savePaySettings')->assertHasNoErrors();
        $this->assertSame([2, 10, [0, 6]], [SchoolPayroll::paidLeaves(), SchoolPayroll::payDay(), SchoolPayroll::weeklyOffs()]);

        auth()->user()->organization_id = 8;
        $this->assertSame([1, 7, [0]], [SchoolPayroll::paidLeaves(), SchoolPayroll::payDay(), SchoolPayroll::weeklyOffs()]);
    }

    public function test_another_schools_people_cannot_be_reached(): void
    {
        $other = AdminEmployee::create(['organization_id' => 8, 'name' => 'Stranger', 'type' => 'driver', 'salary' => 5000, 'joining_date' => '2026-04-01']);
        $pay = \App\Models\Admin\AdminSalaryPayment::create(['organization_id' => 8, 'admin_employee_id' => $other->id, 'month' => '2026-09', 'amount' => 999, 'status' => 'paid', 'payment_date' => '2026-10-01']);

        $page = Livewire::test(PayrollPage::class)
            ->call('viewEmployee', $other->id)->assertSet('showEmpDetailModal', false)
            ->call('viewPayment', $pay->id)->assertSet('viewPaymentId', null)
            ->call('openPayout', $other->id, '2026-09')->assertDontSee('Stranger')
            ->set('editEmpId', $other->id)->set('empName', 'Taken')->set('empType', 'driver')->set('empSalary', 1)->call('saveEmployee');
        $page->set('salaryEmpId', (string) $other->id)->set('activeTab', 'salary')->assertDontSee('Stranger');
        $this->assertSame(['Stranger', 8], [$other->fresh()->name, (int) $other->fresh()->organization_id]);
        $this->assertSame(1, \App\Models\Admin\AdminSalaryPayment::count());
        $this->assertFalse(SchoolPayroll::staff()->whereKey($other->id)->exists());
    }

    public function test_deleting_someone_takes_the_new_records_too(): void
    {
        Storage::fake('s3');
        $ravi = $this->staff('Ravi', 'driver');
        Storage::disk('s3')->put('admin/payroll/documents/1/a.pdf', 'x');
        DB::table('admin_employee_documents')->insert(['organization_id' => $this->org, 'admin_employee_id' => $ravi->id, 'title' => 'PAN', 'file_path' => 'admin/payroll/documents/1/a.pdf', 'file_name' => 'a.pdf']);
        DB::table('admin_salary_adjustments')->insert(['organization_id' => $this->org, 'admin_employee_id' => $ravi->id, 'month' => '2026-09', 'kind' => 'earning', 'label' => 'B', 'amount' => 5]);

        Livewire::test(PayrollPage::class)->call('confirmDeleteEmployee', $ravi->id)->call('doDeleteEmployee');
        $this->assertSame([0, 0, 0], [AdminEmployee::count(), DB::table('admin_employee_documents')->count(), DB::table('admin_salary_adjustments')->count()]);
        Storage::disk('s3')->assertMissing('admin/payroll/documents/1/a.pdf');
    }
}
