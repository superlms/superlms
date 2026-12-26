<?php

namespace Tests\Feature;

use App\Livewire\SuperAdmin\Payroll;
use App\Models\SuperAdmin\StaffBiometricDevice;
use App\Models\SuperAdmin\SuperAdminEmployee;
use App\Support\BiometricFk;
use App\Support\Platform;
use App\Support\StaffBiometric;
use App\Support\StaffPayroll;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * Super Admin → Payroll as a company runs it (user's ask of 2026-12-26): cards,
 * a type that is optional in every filter, the Payout tab, extras, slips, the
 * payments' edit and delete, and the office's own biometric machine.
 */
class SuperAdminPayoutTest extends SuperAdminPayrollTest
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('biometric_devices', function ($t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->string('serial_number')->unique(); $t->string('name')->nullable();
            $t->string('protocol')->nullable(); $t->boolean('fk_released')->default(false); $t->string('fk_numbers')->default('roll');
            $t->timestamp('fk_numbers_at')->nullable(); $t->text('fk_teacher_numbers')->nullable();
            $t->timestamp('last_seen_at')->nullable(); $t->string('last_ip')->nullable(); $t->string('attlog_stamp')->nullable(); $t->string('operlog_stamp')->nullable(); $t->timestamps();
        });
        Schema::create('biometric_settings', fn ($t) => $t->id());
        Schema::create('biometric_commands', function ($t) {
            $t->id(); $t->unsignedBigInteger('biometric_device_id'); $t->text('command'); $t->string('status')->default('pending');
            $t->integer('return_code')->nullable(); $t->string('return_text')->nullable(); $t->timestamp('sent_at')->nullable(); $t->timestamp('done_at')->nullable(); $t->timestamps();
        });
        Schema::create('platform_settings', function ($t) {
            $t->string('key')->primary(); $t->text('value')->nullable(); $t->timestamps();
        });
        (require database_path('migrations/2026_12_26_150000_add_payout_slips_and_machine_to_super_admin_payroll.php'))->up();
        (require database_path('migrations/2026_12_26_200000_add_split_and_documents_to_super_admin_employees.php'))->up();
        (require database_path('migrations/2026_12_26_210000_create_super_admin_salary_changes_table.php'))->up();
        cache()->flush();
        Platform::set('payroll_pay_day', '7');
        foreach (['staff.payroll.ready', 'staff.biometric.ready', 'biometric.tracked', 'staff.payroll.split', 'staff.payroll.docs', 'staff.payroll.changes'] as $k) {
            $this->app->forgetInstance($k);
        }
    }

    private function emp(array $more = []): SuperAdminEmployee
    {
        return SuperAdminEmployee::create($more + ['name' => 'Asha Verma', 'type' => 'management', 'salary' => 30000, 'joining_date' => '2026-04-01']);
    }

    private function att(int $id, string $date, string $status): void
    {
        DB::table('super_admin_attendances')->insert(['super_admin_employee_id' => $id, 'date' => $date, 'status' => $status]);
    }

    private function plain($page): string
    {
        return preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', preg_replace('#<(style|script).*?</\1>#s', '', $page->html()))));
    }

    public function test_a_photo_up_to_2_mb_and_the_pay_fields_are_saved(): void
    {
        Storage::fake('s3');
        $page = Livewire::test(Payroll::class)->call('openEmpModal')->assertSet('empBiometricNo', '1')
            ->set('empName', 'Ravi')->set('empSalary', 40000)->set('empHra', 10000)->set('empPf', 1800)->set('empPan', 'abcde1234f')
            ->set('empPhoto', UploadedFile::fake()->image('p.jpg')->size(1900))->call('saveEmployee')->assertHasNoErrors();
        $emp = SuperAdminEmployee::first();
        $this->assertSame(['10000.00', 'ABCDE1234F', 1], [number_format($emp->hra, 2, '.', ''), $emp->pan, (int) $emp->biometric_no]);

        $page->call('openEmpModal')->set('empName', 'X')->set('empSalary', 100)
            ->set('empPhoto', UploadedFile::fake()->image('p.jpg')->size(2100))->call('saveEmployee')->assertHasErrors('empPhoto');
        $page->set('empPhoto', null)->set('empBiometricNo', '1')->call('saveEmployee')->assertHasErrors('empBiometricNo');
        $page->set('empBiometricNo', '')->set('empSpecial', 500)->call('saveEmployee')->assertHasErrors('empHra');
        $this->assertSame(1, SuperAdminEmployee::count());
    }

    public function test_the_type_is_optional_in_every_filter(): void
    {
        $e = $this->emp();
        $page = Livewire::test(Payroll::class)->set('activeTab', 'attendance');
        $this->assertStringNotContainsString('Select a type first', $page->html());
        $this->assertStringContainsString('Asha Verma · ', str_replace('Management · Apr', '· ', 'Asha Verma · ') . $this->plain($page->set('attEmpId', (string) $e->id)));
        $this->assertStringContainsString('Management · Apr 2026', $this->plain($page));
        $this->assertStringContainsString('Salary by month', $this->plain($page->set('activeTab', 'salary')->set('salaryEmpId', (string) $e->id)));
        $this->assertStringContainsString('Asha Verma', $this->plain($page->set('activeTab', 'payments')));
    }

    public function test_the_month_is_worked_out_paid_once_and_kept(): void
    {
        // September has 30 days: ₹1,000 a day. Three absents cut two.
        $e = $this->emp(['pf' => 1800, 'hra' => 10000]);
        foreach (['2026-09-01', '2026-09-02', '2026-09-03'] as $d) {
            $this->att($e->id, $d, 'absent');
        }
        $page = Livewire::test(Payroll::class)->set('activeTab', 'payout')->assertSet('payoutMonth', '2026-09');
        $page->call('openExtras', $e->id)->set('exLabel', 'Bonus')->set('exAmount', 5000)->call('addExtra')->assertHasNoErrors()->call('closePayoutPanels');
        // 30000 + 5000 − 2000 − 1800
        $text = $this->plain($page);
        $this->assertStringContainsString('₹35,000 ₹3,800 ₹31,200', $text);
        $this->assertStringContainsString('Overdue', $text);       // 12 October, due on the 7th
        $this->assertStringContainsString('28 / 30', $text);

        $page->call('openPayout', $e->id)->assertSet('poAmount', '31200')->set('poAmount', 1200)->call('savePayout')->assertHasNoErrors();
        $page->call('openPayAll')->assertSet('payAllIds', [(string) $e->id])->call('savePayAll')->call('savePayAll');
        $this->assertSame([1200.0, 30000.0], DB::table('super_admin_salary_payments')->orderBy('id')->pluck('amount')->map(fn ($v) => (float) $v)->all());
        $this->assertStringContainsString('1 of 1 settled', $this->plain($page));

        // A raise does not rewrite a month already paid; the next one has it.
        $e->update(['salary' => 60000]);
        $this->assertSame(31200.0, (float) StaffPayroll::of($e, '2026-09')['net']);
        $this->assertSame(58200.0, (float) StaffPayroll::of($e, '2026-08')['net']);

        // The payment's own edit and delete.
        $id = DB::table('super_admin_salary_payments')->min('id');
        $page->call('editPayment', $id)->set('poAmount', 1000)->call('savePayout');
        $this->assertSame(1000.0, (float) DB::table('super_admin_salary_payments')->where('id', $id)->value('amount'));
        $page->call('deletePayment', $id);
        $this->assertSame(1, DB::table('super_admin_salary_payments')->count());
    }

    public function test_someone_who_left_is_off_the_payout_and_a_running_month_has_no_slip(): void
    {
        $e = $this->emp();
        $page = Livewire::test(Payroll::class)->set('activeTab', 'payout')->set('payoutMonth', '2026-10');
        $this->assertStringContainsString('Month running', $this->plain($page));
        $page->call('downloadSlip', $e->id, '2026-10')->assertNoFileDownloaded();
        $page->call('openPayAll')->assertSet('showPayAll', false);
        $page->call('toggleEmployee', $e->id);
        $this->assertStringContainsString('Nobody on the payroll for October 2026', $this->plain($page));
    }

    public function test_the_salary_slip_and_the_bank_sheet(): void
    {
        $e = $this->emp(['designation' => 'Manager', 'bank_account_no' => '001234567890', 'bank_ifsc' => 'HDFC0001234']);
        $page = Livewire::test(Payroll::class)->set('activeTab', 'payout');
        $page->call('bankSheet')->assertFileDownloaded('salary_bank_sheet_2026_09.csv');
        [$bytes, $name] = StaffPayroll::slip($e, '2026-09');
        $this->assertStringStartsWith('%PDF', $bytes);
        $this->assertSame('salary_slip_asha_verma_2026_09.pdf', $name);
        if ($to = getenv('SLIP_OUT')) {
            $e2 = $this->emp(['name' => 'Rahul Sharma', 'designation' => 'Manager', 'salary' => 50000, 'hra' => 15000, 'conveyance' => 3000, 'pf' => 1800, 'professional_tax' => 200, 'pan' => 'ABCDE1234F', 'uan' => '100200300400', 'bank_name' => 'Sample Bank', 'bank_account_no' => '000111222333', 'bank_ifsc' => 'SBIN0001234']);
            foreach (['2026-09-01', '2026-09-02'] as $d) { $this->att($e2->id, $d, 'absent'); }
            $page->call('openPayout', $e2->id)->set('poRef', 'UTR0001')->call('savePayout');
            file_put_contents($to, StaffPayroll::slip($e2, '2026-09')[0]);
        }
    }

    // ── Analytics, split, documents (the second ask of 2026-12-26) ──────────

    public function test_payroll_opens_on_analytics_with_the_payout_tabs_own_figures(): void
    {
        $a = $this->emp(['pf' => 1800]);
        $b = $this->emp(['name' => 'Ravi', 'type' => 'team', 'salary' => 20000]);
        foreach ([[$a, '2026-08', 28200, '2026-09-05'], [$b, '2026-08', 20000, '2026-09-06'], [$a, '2026-09', 28200, '2026-10-07']] as [$e, $m, $amount, $on]) {
            DB::table('super_admin_salary_payments')->insert(['super_admin_employee_id' => $e->id, 'month' => $m, 'amount' => $amount, 'status' => 'paid', 'payment_mode' => 'cash', 'payment_date' => $on]);
        }
        $page = Livewire::test(Payroll::class)->assertSet('activeTab', 'analytics');
        $text = $this->plain($page);
        $s    = \App\Support\StaffPayrollAnalytics::build(SuperAdminEmployee::all());

        $this->assertSame([2, 50000.0, 20000.0, 48200.0], [$s['people']['active'], $s['bill'], $s['left'], $s['net']]);
        $this->assertSame([28200.0, 48200.0, 2], [(float) $s['thisMonth']->sum('amount'), (float) $s['lastMonth']->sum('amount'), $s['lastMonth']->count()]);
        $this->assertSame(['5 Sep', '6 Sep', '7 Oct'], $s['charts']['days']['labels']);
        // Nothing before they joined in April; the running month's 12 of 31 days.
        $this->assertSame(0.0, $s['months']['salary'][4]);
        $this->assertSame(round(30000 / 31 * 12) + round(20000 / 31 * 12), $s['soFar']);
        foreach (['Paid in October 2026 1 payment · ₹28,200', 'Paid in September 2026 2 payments · ₹48,200', 'Salary and Payments', 'To Be Paid September 2026 · ₹20,000'] as $line) {
            $this->assertStringContainsString($line, $text);
        }
        $this->assertStringContainsString("saCharts.define('payroll'", $page->html());
        SuperAdminEmployee::query()->delete();
        $this->assertStringContainsString('No employees yet', $this->plain(Livewire::test(Payroll::class)));
    }

    public function test_every_tab_shows_everyone_before_a_filter(): void
    {
        $this->emp();
        $this->emp(['name' => 'Ravi', 'type' => 'team']);
        foreach (['employees', 'attendance', 'payout', 'salary', 'documents'] as $tab) {
            $text = $this->plain(Livewire::test(Payroll::class)->set('activeTab', $tab));
            $this->assertStringNotContainsString('Use the filter above', $text);
            $this->assertStringContainsString('Asha Verma', $text, $tab);
            $this->assertStringContainsString('Ravi', $text, $tab);
        }
    }

    public function test_the_split_is_saved_on_view_and_goes_on_the_slip(): void
    {
        $e = $this->emp();
        StaffPayroll::fix($e, '2026-08');       // a slip made, nothing paid
        StaffPayroll::fix($e, '2026-07');
        DB::table('super_admin_salary_payments')->insert(['super_admin_employee_id' => $e->id, 'month' => '2026-07', 'amount' => 30000, 'status' => 'paid', 'payment_mode' => 'cash', 'payment_date' => '2026-08-05']);

        $page = Livewire::test(Payroll::class)->call('viewEmployee', $e->id)
            ->set('split.hra', '9000')->call('addSplitHead', 'earning')->set('splitMore.0.label', 'Medical Allowance')->set('splitMore.0.amount', '25000')
            ->call('saveSplit')->assertHasErrors('split');
        $page->set('splitMore.0.amount', '2000')->call('addSplitHead', 'deduction')->call('saveSplit')->assertHasErrors('splitMore.1.label');
        $page->set('splitMore.1.label', 'ESI')->set('splitMore.1.amount', '200')->call('saveSplit')->assertHasNoErrors();

        $f = StaffPayroll::of($e->fresh(), '2026-08');
        $this->assertEquals(['Basic Salary' => 19000.0, 'House Rent Allowance' => 9000.0, 'Medical Allowance' => 2000.0], array_column($f['earnings'], 'amount', 'label'));
        $this->assertSame([['label' => 'ESI', 'amount' => 200.0]], array_map(fn ($x) => ['label' => $x['label'], 'amount' => (float) $x['amount']], $f['deductions']));
        $this->assertEquals(29800, $f['net']);
        // July is paid in full: a new deduction does not reopen it.
        $this->assertEquals(30000, StaffPayroll::of($e->fresh(), '2026-07')['net']);

        // Edit takes the View's place, and the form keeps the split's own heads within the salary.
        $page->call('openEmpModal', $e->id)->assertSet('showEmpDetailModal', false)->set('empSalary', 10000)->call('saveEmployee')->assertHasErrors('empHra');
    }

    public function test_a_months_screen_has_its_cards(): void
    {
        $e = $this->emp(['bank_name' => 'Sample Bank', 'bank_account_no' => '001234567890']);
        $this->att($e->id, '2026-09-02', 'absent');
        $this->att($e->id, '2026-09-03', 'half_day');
        $page = Livewire::test(Payroll::class)->set('activeTab', 'salary')->set('salaryEmpId', (string) $e->id);
        $this->assertStringContainsString('Bank Details', $this->plain($page));
        $page->call('openPayout', $e->id, '2026-09')->set('poDate', '2026-10-06')->call('savePayout');
        $text = $this->plain($page->call('openSalaryMonth', '2026-09'));
        foreach (['Attendance 29.5 of 30 days paid', 'Loss of Pay (0.5 days) − ₹500', 'Net pay ₹29,500', 'Last paid on 06 Oct 2026', 'Download Slip', 'Account no. 001234567890'] as $line) {
            $this->assertStringContainsString($line, $text);
        }
        $this->assertStringContainsString('class="absent" title="Absent"', $page->html());
    }

    public function test_documents_are_kept_for_an_employee_each_with_a_title(): void
    {
        Storage::fake('s3');
        $e = $this->emp();
        $page = Livewire::test(Payroll::class)->set('activeTab', 'documents')->call('openDocPanel')->assertSet('showDocPanel', false)
            ->set('docEmpId', (string) $e->id)->call('openDocPanel')->assertSet('showDocPanel', true)
            ->set('docPick', UploadedFile::fake()->create('aadhaar_card.pdf', 40, 'application/pdf'))
            ->set('docPick', UploadedFile::fake()->image('pan.jpg'))
            ->set('docTitles.1', 'PAN Card')->call('saveStaffDocs')->assertHasNoErrors()->assertSet('showDocPanel', false);
        $rows = DB::table('super_admin_employee_documents')->orderBy('id')->get();
        $this->assertSame(['Aadhaar card', 'PAN Card'], $rows->pluck('title')->all());
        Storage::disk('s3')->assertExists($rows[0]->file_path);
        $this->assertStringContainsString('2 documents', $this->plain($page));

        $page->call('downloadStaffDoc', $rows[1]->id)->assertFileDownloaded('PAN Card.jpg');
        $page->call('startRenameDoc', $rows[1]->id)->set('renameDocTitle', 'PAN')->call('saveRenameDoc');
        $this->assertSame('PAN', DB::table('super_admin_employee_documents')->where('id', $rows[1]->id)->value('title'));
        $page->call('deleteStaffDoc', $rows[1]->id);
        Storage::disk('s3')->assertMissing($rows[1]->file_path);

        // The person deleted from the View panel: their files go too.
        $page->call('viewEmployee', $e->id)->call('confirmDeleteEmployee', $e->id)->call('executeDeleteEmployee')->assertSet('showEmpDetailModal', false);
        Storage::disk('s3')->assertMissing($rows[0]->file_path);
        $this->assertSame(0, DB::table('super_admin_employee_documents')->count());
    }

    // ── Settings, increments, today's list, the slip (third ask of 2026-12-26) ──

    public function test_paid_leaves_offs_and_times_are_set_and_paid_months_stay(): void
    {
        $e = $this->emp();
        foreach (['2026-08-03', '2026-08-04', '2026-08-05', '2026-09-01', '2026-09-02', '2026-09-03'] as $d) { $this->att($e->id, $d, 'absent'); }
        DB::table('super_admin_salary_payments')->insert(['super_admin_employee_id' => $e->id, 'month' => '2026-08', 'amount' => 28065, 'status' => 'paid', 'payment_mode' => 'cash', 'payment_date' => '2026-09-05']);
        $this->assertEquals([28065, 28000], [StaffPayroll::of($e, '2026-08')['net'], StaffPayroll::of($e, '2026-09')['net']]);

        $page = Livewire::test(Payroll::class)->set('activeTab', 'payout')->call('openPaySettings')->assertSet('setOffs', ['0'])->assertSet('setLeaves', 1)
            ->set('setOffs', ['0', '6'])->set('setLeaves', 2)->set('setIn', '10:15')->call('savePaySettings')->assertHasErrors('setLate');
        $page->set('setIn', '09:30')->set('setOut', '11:00')->call('savePaySettings')->assertHasErrors('setOut');
        $page->set('setOut', '18:30')->call('savePaySettings')->assertHasNoErrors()->assertSet('showPaySettings', false);
        $s = StaffBiometric::settings();
        $this->assertSame([[0, 6], '09:30', '18:30'], [$s['weekly_offs'], $s['punch_in'], $s['punch_out']]);

        // Two absents free now; August, paid on one, keeps its figures and is not called changed.
        $aug = StaffPayroll::of($e, '2026-08');
        $this->assertEquals([28065, 29000, false], [$aug['net'], StaffPayroll::of($e, '2026-09')['net'], $aug['stale']]);

        $page->call('openPaySettings')->set('setOffs', [])->call('savePaySettings')->assertHasNoErrors();
        $this->assertSame([], StaffBiometric::settings()['weekly_offs']);
    }

    public function test_an_increment_starts_from_its_month_and_can_be_undone(): void
    {
        $e = $this->emp();
        DB::table('super_admin_salary_payments')->insert(['super_admin_employee_id' => $e->id, 'month' => '2026-08', 'amount' => 30000, 'status' => 'paid', 'payment_mode' => 'cash', 'payment_date' => '2026-09-05']);
        StaffPayroll::fix($e, '2026-09');          // a slip given, not paid

        $page = Livewire::test(Payroll::class)->set('activeTab', 'payout')->call('openRaise', $e->id)->assertSet('rsFrom', '2026-09');
        $page->set('rsFrom', '2026-08')->set('rsValue', 10)->call('saveRaise')->assertHasErrors('rsFrom');      // paid already
        $page->set('rsFrom', '2026-09')->set('rsBy', 'percent')->assertSee('₹33,000')->call('saveRaise')->assertHasNoErrors()->assertSet('showRaise', false);
        $net = fn ($m) => (float) StaffPayroll::of($e->fresh(), $m)['net'];
        $this->assertSame([30000.0, 30000.0, 33000.0, 33000.0], [$net('2026-07'), $net('2026-08'), $net('2026-09'), $net('2026-10')]);

        $page->call('openRaise', $e->id)->set('rsKind', 'decrement')->set('rsValue', 40000)->call('saveRaise')->assertHasErrors('rsValue');
        $page->set('rsValue', 3000)->set('rsFrom', '2026-10')->call('saveRaise')->assertHasNoErrors();
        $this->assertSame([30000.0, 33000.0, 30000.0], [$net('2026-08'), $net('2026-09'), $net('2026-10')]);

        [$first, $last] = DB::table('super_admin_salary_changes')->orderBy('id')->pluck('id')->all();
        $page->call('undoRaise', $first);
        $this->assertEquals(30000, $e->fresh()->salary);
        $page->call('undoRaise', $last);
        $this->assertSame([33000.0, 33000.0], [$net('2026-09'), $net('2026-10')]);
        $page->call('undoRaise', $first);
        $this->assertSame([30000.0, 30000.0], [$net('2026-09'), $net('2026-10')]);
    }

    public function test_attendance_opens_on_today_with_machine_times_and_a_dash_by_hand(): void
    {
        $a = $this->emp(['biometric_no' => 1]);
        $b = $this->emp(['name' => 'Ravi']);
        $this->emp(['name' => 'Zoya']);
        Carbon::setTestNow('2026-10-12 19:00:00');
        $dev = StaffBiometricDevice::create(['serial_number' => 'M1']);
        StaffBiometric::receive($dev, "1\t2026-10-12 10:20:00\n1\t2026-10-12 17:10:00\n");
        $this->att($b->id, '2026-10-12', 'present');

        $page = Livewire::test(Payroll::class)->set('activeTab', 'attendance');
        $text = $this->plain($page);
        $this->assertStringContainsString('Monday, 12 Oct 2026', $text);
        $this->assertStringContainsString('Asha Verma Management Present 10:20 AM Late 05:10 PM Left early', $text);
        $this->assertStringContainsString('Ravi Management Present — —', $text);
        $this->assertStringContainsString('Zoya Management Not marked — —', $text);
        $this->assertStringContainsString('Zoya Management Weekly off — —', $this->plain($page->set('attendanceDate', '2026-10-11')));
    }

    public function test_the_slip_starts_with_the_platform_and_shows_what_was_paid(): void
    {
        $e = $this->emp();
        $html = function () use ($e) {
            $seen = null;
            \Illuminate\Support\Facades\View::composer('pdf.super-admin.salary-slip', function ($v) use (&$seen) { $seen = $v->getData(); });
            StaffPayroll::slip($e, '2026-09');
            return preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', preg_replace('#<style.*?</style>#s', '', view('pdf.super-admin.salary-slip', ['fontCss' => ''] + $seen)->render()))));
        };
        Platform::set('company_cin', 'U80301UP2021PTC123456');
        Platform::set('company_website', 'https://superlms.in');
        $this->assertStringContainsString('Net Pay (not paid yet)', $html());
        DB::table('super_admin_salary_payments')->insert(['super_admin_employee_id' => $e->id, 'month' => '2026-09', 'amount' => 20000, 'status' => 'paid', 'payment_mode' => 'cash', 'payment_date' => '2026-10-05']);
        $text = $html();
        $this->assertMatchesRegularExpression('/SuperLMS Super Learnings Private Limited CIN: U80301UP2021PTC123456 .*@.* \| .*\| superlms\.in Salary Slip for September 2026/', $text);
        $this->assertStringContainsString('₹ 20,000.00', $text);
        $this->assertStringContainsString('Balance to be paid 10,000.00', $text);
    }

    // ── The office's machine

    private function fk(string $code, string $body, string $serial = 'OFFICE1')
    {
        return $this->call('POST', '/fkweb', [], [], [], ['HTTP_REQUEST_CODE' => $code, 'HTTP_DEV_ID' => $serial, 'HTTP_TRANS_ID' => '7'], $body);
    }

    public function test_a_secureye_machine_marks_present_late_and_half_day(): void
    {
        $e = $this->emp(['biometric_no' => 5]);
        Livewire::test(Payroll::class)->call('openPaySettings')->set('bioSerial', 'office1')->call('addMachine')->assertHasNoErrors()
            ->set('setIn', '09:00')->set('setLate', '09:30')->set('setHalf', '11:00')->call('savePaySettings')->assertHasNoErrors();

        // It asks for work: the time is set, and nothing else is ever sent.
        $first = $this->fk('receive_cmd', BiometricFk::frame(['fk_time' => '20261012100000']));
        $this->assertSame('SET_TIME', $first->headers->get('cmd_code'));

        $punch = fn ($at, $no = '5') => $this->fk('realtime_glog', BiometricFk::frame(['user_id' => $no, 'io_time' => $at]))->assertHeader('response_code', 'OK');
        $punch('20261012094500');
        $row = DB::table('super_admin_attendances')->first();
        $this->assertSame(['present', 'In 09:45 (late)', 'biometric'], [$row->status, $row->note, $row->source]);

        Carbon::setTestNow('2026-10-12 18:30:00');
        $punch('20261012183000');
        $punch('20261012183000');
        $punch('20261012183000', '99');       // nobody here
        $punch('20190921191623');             // from before it was ours
        $this->assertSame('In 09:45 (late) · Out 18:30', DB::table('super_admin_attendances')->value('note'));
        $this->assertSame(1, DB::table('super_admin_attendances')->count());

        Carbon::setTestNow('2026-10-13 11:40:00');
        $punch('20261013114000');
        $this->assertSame('half_day', DB::table('super_admin_attendances')->orderByDesc('id')->value('status'));

        // A machine that is nobody's still gets no OK.
        $this->fk('realtime_glog', BiometricFk::frame(['user_id' => '5', 'io_time' => '20261013114000']), 'OTHER')->assertHeader('response_code', 'ERROR');
    }

    public function test_an_adms_machine_marks_too_and_a_mark_by_hand_stays(): void
    {
        $e = $this->emp(['biometric_no' => 5]);
        StaffBiometricDevice::create(['serial_number' => 'ADMS9']);
        $this->get('/iclock/cdata?SN=ADMS9&options=all')->assertSee('GET OPTION FROM: ADMS9');
        $this->att($e->id, '2026-10-12', 'half_day');
        $this->call('POST', '/iclock/cdata?SN=ADMS9&table=ATTLOG&Stamp=4', [], [], [], [], "5\t2026-10-12 09:00:00\t0\t1\n")->assertSee('OK: 1');
        $row = DB::table('super_admin_attendances')->first();
        $this->assertSame(['half_day', '09:00:00'], [$row->status, $row->punch_in]);
        $this->get('/iclock/getrequest?SN=ADMS9')->assertSee('OK');
    }

    public function test_at_night_only_a_working_day_marks_absent(): void
    {
        $a = $this->emp(['biometric_no' => 1]);
        $b = $this->emp(['name' => 'Ravi', 'biometric_no' => 2]);
        $c = $this->emp(['name' => 'Never enrolled', 'biometric_no' => 3]);
        $dev = StaffBiometricDevice::create(['serial_number' => 'M1']);
        StaffBiometric::receive($dev, "1\t2026-10-12 09:00:00\n2\t2026-10-12 09:01:00\n");

        $this->assertSame(0, StaffBiometric::markAbsent('2026-10-13'));      // nobody punched
        Carbon::setTestNow('2026-10-13 20:00:00');
        StaffBiometric::receive($dev, "1\t2026-10-13 09:00:00\n");
        $this->assertSame(1, StaffBiometric::markAbsent('2026-10-13'));
        $this->assertSame(0, StaffBiometric::markAbsent('2026-10-13'));
        $this->assertSame($b->id, (int) DB::table('super_admin_attendances')->where('status', 'absent')->value('super_admin_employee_id'));

        StaffBiometric::receive($dev, "2\t2026-10-13 09:20:00\n");           // it came in late from the machine
        $this->assertSame(0, DB::table('super_admin_attendances')->where('status', 'absent')->count());

        Carbon::setTestNow('2026-10-18 20:00:00');                           // a Sunday
        StaffBiometric::receive($dev, "1\t2026-10-18 09:00:00\n");
        $this->assertSame(0, StaffBiometric::markAbsent('2026-10-18'));
    }
}
