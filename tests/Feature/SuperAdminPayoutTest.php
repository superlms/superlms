<?php

namespace Tests\Feature;

use App\Livewire\SuperAdmin\Payroll;
use App\Models\SuperAdmin\StaffBiometricDevice;
use App\Models\SuperAdmin\SuperAdminEmployee;
use App\Support\BiometricFk;
use App\Models\User;
use App\Support\Platform;
use App\Support\SalaryPayouts;
use App\Support\StaffBiometric;
use App\Support\StaffPayroll;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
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
        $this->assertStringContainsString('Asha Verma · Apr 2026', $this->plain($page->set('attEmpId', (string) $e->id)));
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
        $page = Livewire::test(Payroll::class)->set('activeTab', 'payout')->assertSet('payoutMonth', '2026-10')->set('payoutMonth', '2026-09');
        $page->call('openExtras', $e->id)->set('exLabel', 'Bonus')->set('exAmount', 5000)->call('addExtra')->assertHasNoErrors()->call('closePayoutPanels');
        // 30000 + 5000 − 2000 − 1800
        $text = $this->plain($page);
        $this->assertStringContainsString('₹35,000 ₹3,800 ₹31,200', $text);
        $this->assertStringContainsString('Overdue', $text);       // 12 October, due on the 7th
        $this->assertStringContainsString('28 / 30', $text);

        $page->call('openPayout', $e->id)->assertSet('poAmount', '31200')->set('poAmount', 1200)->call('savePayout')->assertHasNoErrors();
        $page->call('openPayAll')->assertSet('payAllIds', [(string) $e->id])->call('savePayAll')->call('savePayAll');
        $this->assertSame([1200.0, 30000.0], DB::table('super_admin_salary_payments')->orderBy('id')->pluck('amount')->map(fn ($v) => (float) $v)->all());
        $this->assertStringContainsString('People Settled 1 / 1', $this->plain($page));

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
        $page = Livewire::test(Payroll::class)->set('activeTab', 'payout')->set('payoutMonth', '2026-09');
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
        // Drawn with the latest days beside them, so the few bars are not alone in the middle.
        $bars = $s['charts']['dayBars'];
        $this->assertCount(15, $bars['labels']);
        $this->assertSame(['5 Sep', '6 Sep'], array_slice($bars['labels'], 0, 2));
        $this->assertSame(now()->format('j M'), end($bars['labels']));
        $this->assertEquals(array_sum($s['charts']['days']['data']), array_sum($bars['data']));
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
        $page = Livewire::test(Payroll::class)->set('activeTab', 'documents')->call('openDocPanel', 999)->assertSet('docPanel', '');
        $this->assertStringContainsString('1 A Asha Verma Management — 0 —', $this->plain($page));

        // A row, the plus for another; the file's name fills a blank title, a typed one stays.
        $page->call('openDocPanel', $e->id, 'add')->assertCount('docRows', 1)->call('saveStaffDocs')->assertHasErrors('docRows');
        $page->set('docRowFiles.1', UploadedFile::fake()->create('aadhaar_card.pdf', 40, 'application/pdf'))->assertSet('docRows.0.title', 'Aadhaar card')
            ->call('addDocRow')->set('docRows.1.title', 'PAN Card')->call('saveStaffDocs')->assertHasErrors('docRowFiles.2');
        $this->assertSame(0, DB::table('super_admin_employee_documents')->count());
        $page->set('docRowFiles.2', UploadedFile::fake()->create('big.pdf', 6000))->assertHasErrors('docRowFiles.2');
        $page->set('docRowFiles.2', UploadedFile::fake()->image('pan.jpg'))->assertSet('docRows.1.title', 'PAN Card')
            ->call('addDocRow')->call('saveStaffDocs')->assertHasNoErrors()->assertSet('docPanel', 'view');
        $rows = DB::table('super_admin_employee_documents')->orderBy('id')->get();
        $this->assertSame(['Aadhaar card', 'PAN Card'], $rows->pluck('title')->all());
        Storage::disk('s3')->assertExists($rows[0]->file_path);
        $this->assertStringContainsString('title="2 documents"', $page->html());

        $page->call('downloadStaffDoc', $rows[1]->id)->assertFileDownloaded('PAN Card.jpg');
        // Edit: the title alone keeps the file; a new file takes the old one's place.
        $page->call('editStaffDoc', $rows[1]->id)->assertSet('docPanel', 'edit')->set('editDocTitle', 'PAN')->call('saveStaffDoc')->assertSet('docPanel', 'view');
        $doc = fn () => DB::table('super_admin_employee_documents')->where('id', $rows[1]->id)->first();
        $this->assertSame(['PAN', $rows[1]->file_path], [$doc()->title, $doc()->file_path]);
        $page->call('editStaffDoc', $rows[1]->id)->set('editDocFile', UploadedFile::fake()->create('new.pdf', 10))->call('saveStaffDoc')->assertHasNoErrors();
        $this->assertSame('new.pdf', $doc()->file_name);
        Storage::disk('s3')->assertMissing($rows[1]->file_path);
        Storage::disk('s3')->assertExists($new = $doc()->file_path);
        $page->call('deleteStaffDoc', $rows[1]->id);
        Storage::disk('s3')->assertMissing($new);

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

        $page = Livewire::test(Payroll::class)->set('activeTab', 'payout')->set('payoutMonth', '2026-09')->call('openRaise', $e->id)->assertSet('rsFrom', '2026-09');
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
        $this->assertStringContainsString('Staff Attendance · Monday, 12 Oct 2026 Sundays off Total 3 Present 2 Absent 0 Half day 0 Leave 0 Holiday 0 Not marked 1 Attendance 100%', $text);
        $this->assertStringNotContainsString('Payroll settings', $page->html());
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
        // Not given in Platform Details: About App's own.
        Schema::create('about_apps', function ($t) { $t->id(); $t->string('company_cin')->nullable(); $t->timestamps(); });
        DB::table('about_apps')->insert(['company_cin' => 'U80904UP2023PTC000001']);
        $this->assertStringContainsString('CIN: U80904UP2023PTC000001', $html());
        Platform::set('company_cin', 'U80301UP2021PTC123456');
        Platform::set('company_website', 'https://superlms.in');
        $this->assertStringContainsString('Net Pay (not paid yet)', $html());
        DB::table('super_admin_salary_payments')->insert(['super_admin_employee_id' => $e->id, 'month' => '2026-09', 'amount' => 20000, 'status' => 'paid', 'payment_mode' => 'cash', 'payment_date' => '2026-10-05']);
        $text = $html();
        $this->assertMatchesRegularExpression('/SuperLMS Super Learnings Private Limited CIN: U80301UP2021PTC123456 .*@.* \| .*\| superlms\.in Salary Slip for September 2026/', $text);
        $this->assertStringContainsString('₹ 20,000.00', $text);
        // Attendance: these four alone. September has 30 days, four of them Sundays, and one holiday here.
        $this->att($e->id, '2026-09-02', 'absent');
        $this->att($e->id, '2026-09-04', 'holiday');
        $this->att($e->id, '2026-09-06', 'holiday');
        $text = $html();
        $this->assertMatchesRegularExpression('/Total Working Days 25 Present \d+ Absent \d+ Half Days \d+ Earnings/', $text);
        $this->assertStringNotContainsString('Paid Days', $text);
        $this->assertStringContainsString('Balance to be paid 10,000.00', $text);
    }

    public function test_payout_opens_on_this_month_and_its_filters_clear(): void
    {
        $e = $this->emp();
        $this->emp(['name' => 'Ravi', 'type' => 'team', 'salary' => 10000]);
        DB::table('super_admin_salary_payments')->insert(['super_admin_employee_id' => $e->id, 'month' => '2026-08', 'amount' => 30000, 'status' => 'paid', 'payment_mode' => 'cash', 'payment_date' => '2026-09-05']);
        $page = Livewire::test(Payroll::class)->set('activeTab', 'payout')->assertSet('payoutMonth', '2026-10')->assertViewHas('payoutRows', fn ($r) => $r->count() === 2);
        foreach (['Increase / decrease', 'Attendance not marked', 'Payroll settings'] as $gone) {
            $this->assertStringNotContainsString($gone, $page->html());
        }
        $page->set('payoutType', 'team')->set('payoutMonth', '2026-08')->assertViewHas('payoutRows', fn ($r) => $r->count() === 1)
            ->assertViewHas('payoutTrend', fn ($t) => $t['labels'][5] === 'Aug 26' && $t['paid'][5] == 30000 && $t['left'][5] == 10000 && $t['settled'][5] === 1);
        $page->call('clearPayoutFilters')->assertSet('payoutMonth', '2026-10')->assertSet('payoutType', '')->assertViewHas('payoutRows', fn ($r) => $r->count() === 2);
        $this->assertStringContainsString('openRaise(' . $e->id . ')', $page->call('viewEmployee', $e->id)->html());
        $this->assertStringNotContainsString('Machine No.', $page->html());
        $this->assertStringNotContainsString('Machine No. (biometric)', $page->call('openEmpModal', $e->id)->html());
    }

    // ── Payments: View and Download; Salary Account's cards (2026-12-27) ─────

    public function test_payments_have_view_and_download_only(): void
    {
        $e = $this->emp();
        $id = DB::table('super_admin_salary_payments')->insertGetId(['super_admin_employee_id' => $e->id, 'month' => '2026-09', 'amount' => 30000, 'status' => 'paid', 'payment_mode' => 'bank_transfer', 'payment_date' => '2026-10-05', 'transaction_id' => 'UTR77']);
        $page = Livewire::test(Payroll::class)->set('activeTab', 'payments');
        $this->assertStringContainsString('Asha Verma Management Sep 2026 ₹30,000', $this->plain($page));      // the type in its own column
        // Salary Account opens on the Employees tab's own cards; View there opens the account.
        $cards = Livewire::test(Payroll::class)->set('activeTab', 'salary')->html();
        $this->assertStringContainsString('pr-card pr-emp', $cards);
        $this->assertStringContainsString("\$set('salaryEmpId', '{$e->id}')", html_entity_decode($cards, ENT_QUOTES));
        $this->assertStringNotContainsString('viewEmployee(', $cards);
        foreach (['editPayment(', 'deletePayment('] as $gone) {
            $this->assertStringNotContainsString($gone, $page->html());
        }
        $this->assertStringContainsString("downloadSlip({$e->id}, '2026-09')", $page->html());
        $this->assertStringContainsString('Transaction no. UTR77', $this->plain($page->call('viewPayment', $id)));
        $page->call('viewPayment', null)->assertSet('viewPaymentId', null);
    }

    public function test_an_unpaid_month_offers_to_pay_and_a_paid_one_its_slip(): void
    {
        $e = $this->emp(['hra' => 9000, 'pf' => 1800, 'bank_name' => 'Sample Bank', 'bank_account_no' => '001234567890']);
        $page = Livewire::test(Payroll::class)->set('activeTab', 'salary')->set('salaryEmpId', (string) $e->id);
        $text = $this->plain($page);
        foreach (['Asha Verma Management Employee ID', 'Bank Details', 'Salary Split', 'Basic Salary ₹21,000 HRA ₹9,000 Monthly salary ₹30,000 Provident Fund (PF) − ₹1,800'] as $line) {
            $this->assertStringContainsString($line, $text);
        }
        // Whose account: in the card's own title; the way back is by the page's title.
        $this->assertStringContainsString('Everyone', $page->html());
        $text = $this->plain($page->call('openSalaryMonth', '2026-09'));
        $this->assertStringContainsString('All months', $page->html());
        $this->assertStringContainsString('September 2026 · ₹1,000 a day', $text);
        $this->assertStringContainsString('Pay Salary Not paid yet · pay by 07 Oct 2026 ₹28,200', $text);
        $this->assertStringContainsString('Not connected', $text);
        $this->assertStringNotContainsString('Connect Razorpay', $text);
        $page->call('openPayout', $e->id, '2026-09')->call('savePayout')->assertHasNoErrors();
        $text = $this->plain($page);
        $this->assertStringContainsString('Salary Slip PS-202609-' . $e->code . ' ₹28,200', $text);
        $this->assertStringNotContainsString('Pay Salary', $text);
        $this->assertStringNotContainsString('Razorpay Payout', $text);
    }

    // ── Razorpay ──────────────────────────────────────────────────────────────

    /** Codes sent, newest last: ['email' => …, 'whatsapp' => …]. */
    private array $codes = [];

    private function razorpay(string $key = 'rzp_live_abc'): User
    {
        Schema::table('users', fn ($t) => $t->string('mobile_number')->nullable());
        (require database_path('migrations/2026_12_27_100000_create_super_admin_salary_payouts_table.php'))->up();
        $this->app->forgetInstance('staff.payroll.payouts');
        config(['services.zeptomail.otp_template_key' => 'k', 'services.zeptomail.api_token' => 't', 'services.whatsapp.token' => 't', 'services.whatsapp.phone_number_id' => '1']);
        $boss = User::forceCreate(['name' => 'Boss', 'email' => 'boss@example.com', 'role' => 'super-admin', 'mobile_number' => '9000000001']);
        $this->actingAs($boss);
        SalaryPayouts::saveConfig($key, 'sec', '7878780080316316', 'whsecret1');

        return $boss;
    }

    /** Razorpay as $answer says it; the codes are read off the mails and messages. */
    private function fakeRazorpay(\Closure $answer): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(function ($request) use ($answer) {
            if (str_contains($request->url(), 'api.razorpay.com')) {
                return $answer($request);
            }
            preg_match_all('/(?<!\d)\d{6}(?!\d)/', $request->body(), $m);
            $this->codes[str_contains($request->url(), 'facebook') ? 'whatsapp' : 'email'] = $m[0][0] ?? '';

            return Http::response(['messages' => [['id' => 'wamid.1']], 'data' => []], 200);
        });
    }

    private function said($request, string $status, array $more = [])
    {
        return Http::response($more + ['id' => 'pout_1', 'entity' => 'payout', 'status' => $status, 'amount' => $request['amount'] ?? 3000000, 'reference_id' => $request['reference_id'] ?? null, 'utr' => null]);
    }

    private function approve($page)
    {
        $page->call('sendRazorpayCodes')->assertHasNoErrors();
        $this->assertNotSame($this->codes['email'], $this->codes['whatsapp']);

        return $page->set('rzpEmailOtp', $this->codes['email'])->call('verifyRazorpayCode', 'email')->assertHasNoErrors()
            ->set('rzpWhatsappOtp', $this->codes['whatsapp'])->call('verifyRazorpayCode', 'whatsapp')->assertHasNoErrors();
    }

    private function hook(array $entity, string $secret = 'whsecret1')
    {
        $body = json_encode(['event' => 'payout.' . $entity['status'], 'payload' => ['payout' => ['entity' => $entity]]]);

        return $this->call('POST', '/api/razorpay/payouts/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, $secret)], $body);
    }

    private const BANK = ['bank_account_no' => '001234567890', 'bank_ifsc' => 'HDFC0001234', 'bank_holder_name' => 'Asha Verma'];

    private function payments(): array
    {
        return DB::table('super_admin_salary_payments')->orderBy('id')->get()->map(fn ($p) => [(float) $p->amount, $p->month, $p->transaction_id])->all();
    }

    public function test_razorpay_pays_only_after_both_codes_and_records_it_when_the_bank_has_it(): void
    {
        $this->razorpay();
        $e    = $this->emp(self::BANK);
        $sent = [];
        $this->fakeRazorpay(function ($r) use (&$sent) { $sent[] = $r; return $this->said($r, 'processing'); });

        $page = Livewire::test(Payroll::class)->set('activeTab', 'salary')->set('salaryEmpId', (string) $e->id)->call('openSalaryMonth', '2026-09');
        $page->call('openRazorpay', $e->id, '2026-10')->assertSet('showRzp', false);       // the month is not over
        $page->call('openRazorpay', $e->id, '2026-09')->assertSet('rzpAmount', '30000')->set('rzpAmount', 30001)->call('sendRazorpayCodes')->assertHasErrors('rzpAmount');
        $page->set('rzpAmount', 30000)->call('sendRazorpayCodes')->assertHasNoErrors();
        $page->call('payByRazorpay')->assertHasErrors('rzp');                               // nothing verified
        $page->call('sendRazorpayCodes')->set('rzpEmailOtp', $this->codes['email'])->call('verifyRazorpayCode', 'email');
        $page->set('rzpWhatsappOtp', $this->codes['email'])->call('verifyRazorpayCode', 'whatsapp')->assertHasErrors('rzpWhatsappOtp');   // the other's code
        $page->call('payByRazorpay')->assertHasErrors('rzp');                               // one is not enough
        $this->assertSame([], $sent);

        $this->approve($page)->call('payByRazorpay')->assertHasNoErrors()->assertSet('showRzp', false);
        $this->assertCount(1, $sent);
        $r = $sent[0];
        $this->assertSame([3000000, 'IMPS', 'salary', '7878780080316316', '001234567890', 'HDFC0001234', 'Asha Verma', 'employee', 'Salary Sep 2026'],
            [$r['amount'], $r['mode'], $r['purpose'], $r['account_number'], $r['fund_account']['bank_account']['account_number'], $r['fund_account']['bank_account']['ifsc'], $r['fund_account']['bank_account']['name'], $r['fund_account']['contact']['type'], $r['narration']]);
        $this->assertSame([$r['reference_id']], $r->header('X-Payout-Idempotency'));
        $this->assertStringNotContainsString('001234567890', (string) DB::table('super_admin_salary_payouts')->value('beneficiary'));

        // On its way: no payment yet, and the month takes no other.
        $this->assertSame([], $this->payments());
        $this->assertStringContainsString('With the bank', $this->plain($page));
        $page->call('openRazorpay', $e->id, '2026-09')->call('sendRazorpayCodes')->assertHasErrors('rzp');
        $page->call('openPayout', $e->id, '2026-09')->call('savePayout');
        $page->set('payoutMonth', '2026-09')->call('openPayAll')->assertSet('showPayAll', false);
        $page->call('openSalaryPayment', '2026-09')->set('spAmount', 100)->call('saveSalaryPayment');
        $page->call('confirmDeleteEmployee', $e->id)->call('executeDeleteEmployee');
        $this->assertSame([[], 1], [$this->payments(), SuperAdminEmployee::count()]);

        // The webhook: signed, once, never backwards.
        $done = ['id' => 'pout_1', 'status' => 'processed', 'amount' => 3000000, 'reference_id' => $r['reference_id'], 'utr' => null];
        $this->hook($done, 'wrong')->assertStatus(401);
        $this->hook(['amount' => 100] + $done)->assertOk();
        $this->assertSame([], $this->payments());
        $this->hook($done)->assertOk();
        $this->hook($done)->assertOk();
        $this->hook(['utr' => 'HDFCN01'] + $done)->assertOk();
        $this->hook(['status' => 'processing'] + $done)->assertOk();
        $this->assertSame([[30000.0, '2026-09', 'HDFCN01']], $this->payments());
        $this->assertStringContainsString('Salary Slip PS-202609', $this->plain($page->call('openSalaryMonth', '2026-09')));

        // Razorpay's record is not changed by hand.
        $pid = DB::table('super_admin_salary_payments')->value('id');
        $page->call('closePayoutPanels')->call('editPayment', $pid)->assertSet('showPayout', false)->call('deletePayment', $pid);
        $this->assertCount(1, $this->payments());

        // The bank gives it back: the salary is due again.
        $this->hook(['status' => 'reversed', 'status_details' => ['description' => 'Account closed']] + $done)->assertOk();
        $this->assertSame([], $this->payments());
        $this->hook($done)->assertOk();
        $this->assertSame([], $this->payments());
        $this->assertStringContainsString('Account closed', $this->plain($page->call('openSalaryMonth', '2026-09')));
    }

    public function test_a_lost_answer_is_asked_again_with_the_same_key_and_never_paid_twice(): void
    {
        $this->razorpay();
        $e    = $this->emp(self::BANK);
        $keys = [];
        $mode = 'lost';
        $this->fakeRazorpay(function ($r) use (&$keys, &$mode) {
            if ($r->method() === 'GET') {
                return Http::response(['items' => []]);
            }
            $keys[] = $r->header('X-Payout-Idempotency')[0];
            return match ($mode) {
                'lost'    => throw new \Illuminate\Http\Client\ConnectionException('timed out'),
                'down'    => Http::response('', 502),
                'refused' => Http::response(['error' => ['description' => 'Bad request']], 400),
                default   => $this->said($r, 'processed', ['utr' => 'U1']),
            };
        });
        $page = Livewire::test(Payroll::class)->set('activeTab', 'payout')->set('payoutMonth', '2026-09')->call('openRazorpay', $e->id);
        $this->approve($page)->call('payByRazorpay');
        $status = fn () => DB::table('super_admin_salary_payouts')->orderByDesc('id')->value('status');
        $this->assertSame('sending', $status());
        $this->assertStringContainsString('On its way', $this->plain($page));

        foreach (['down', 'refused'] as $mode) {          // unclear, or refused after an earlier call: not "failed" yet
            $this->artisan('payroll:sync-payouts')->assertSuccessful();
            $this->assertSame('sending', $status());
        }
        $mode = 'ok';
        $this->artisan('payroll:sync-payouts')->assertSuccessful();
        $this->artisan('payroll:sync-payouts')->assertSuccessful();
        $this->assertSame(['processed', 1, 4], [$status(), count(array_unique($keys)), count($keys)]);
        $this->assertSame([[30000.0, '2026-09', 'U1']], $this->payments());

        // Refused on the first call: nothing went, and it can be paid again.
        $mode = 'refused';
        $page->set('payoutMonth', '2026-08')->call('openRazorpay', $e->id);
        $this->approve($page)->call('payByRazorpay');
        $this->assertSame(['failed', 'Bad request'], [$status(), DB::table('super_admin_salary_payouts')->orderByDesc('id')->value('error')]);
        $this->assertFalse(SalaryPayouts::isGoing($e->id, '2026-08'));
    }

    public function test_pay_all_leaves_out_who_has_no_bank_and_what_changed_after_the_codes(): void
    {
        $this->razorpay();
        $a = $this->emp(self::BANK);
        $b = $this->emp(['name' => 'Ravi Kumar', 'bank_holder_name' => 'Ravi Kumar', 'bank_account_no' => '555555555'] + self::BANK);
        $c = $this->emp(['name' => 'Zoya']);
        $n = 0;
        $this->fakeRazorpay(function ($r) use (&$n) { $n++; return $this->said($r, 'processed', ['id' => 'pout_' . $n]); });

        $page = Livewire::test(Payroll::class)->set('activeTab', 'payout')->set('payoutMonth', '2026-09')->call('openRazorpayAll')->assertSet('rzpIds', [(string) $a->id, (string) $b->id]);
        $this->assertStringContainsString('Bank account or IFSC missing', $this->plain($page));
        $this->approve($page->set('rzpIds', [(string) $a->id, (string) $b->id, (string) $c->id]));
        $b->update(['bank_account_no' => '666666666']);
        $page->call('payByRazorpay');
        $this->assertSame([1, 1], [$n, count($this->payments())]);
        $page->call('payByRazorpay')->assertHasErrors('rzp');       // the approval is used up
        $this->assertSame(1, $n);
    }

    public function test_test_keys_record_nothing_and_the_keys_are_set_from_the_terminal(): void
    {
        $boss = $this->razorpay('rzp_test_abc');
        $e    = $this->emp(self::BANK);
        $this->fakeRazorpay(fn ($r) => $this->said($r, 'processed'));
        $page = Livewire::test(Payroll::class)->set('activeTab', 'payout')->set('payoutMonth', '2026-09')->call('openRazorpay', $e->id);
        $this->approve($page)->call('payByRazorpay');
        $this->assertSame([[], 'processed'], [$this->payments(), DB::table('super_admin_salary_payouts')->value('status')]);

        // The keys are on no page; the server's terminal saves them. Enter keeps a secret, a new key needs its own.
        $this->assertStringNotContainsString('rzp_test_abc', $page->call('openPaySettings')->html());
        $this->assertStringNotContainsString('Key secret', $page->html());
        $ask = fn (string $key, ?string $secret, string $account = '7878780080316316', ?string $hook = null) => $this->artisan('payroll:razorpay')
            ->expectsQuestion('Key ID, rzp_live_… or rzp_test_…', $key)->expectsQuestion('Key secret (Enter keeps the one saved)', $secret)
            ->expectsQuestion('RazorpayX account number', $account)->expectsQuestion('Webhook secret (Enter keeps the one saved)', $hook);
        $ask('rzp_live_new', null)->expectsOutputToContain('Nothing was saved')->assertFailed()->run();
        $ask('wrong', 'newsecret')->assertFailed()->run();
        $this->assertSame('rzp_test_abc', SalaryPayouts::config()['key_id']);
        $ask('rzp_live_new', 'newsecret')->expectsOutputToContain('Saved.')->doesntExpectOutputToContain('newsecret')->assertSuccessful()->run();
        $this->artisan('payroll:razorpay --status')->expectsOutputToContain('Razorpay: connected')->doesntExpectOutputToContain('newsecret')->assertSuccessful()->run();
        $this->assertSame(['rzp_live_new', 'newsecret', 'whsecret1'], [SalaryPayouts::config()['key_id'], SalaryPayouts::config()['key_secret'], SalaryPayouts::config()['webhook_secret']]);
        $this->assertStringNotContainsString('newsecret', $page->html() . DB::table('platform_settings')->pluck('value')->implode(' '));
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
