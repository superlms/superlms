<?php

namespace Tests\Feature;

use App\Livewire\SuperAdmin\Fees;
use App\Models\PaymentTransaction;
use App\Models\Student\StudentDetail;
use App\Models\SuperAdmin\SuperAdminFeePayment;
use App\Models\SuperAdmin\SuperAdminFeeReceipt;
use App\Services\SuperAdminLedgerService;
use App\Models\SuperAdmin\SuperAdminFeeStructure;
use App\Models\User;
use App\Support\FeeAccess;
use App\Support\SuperAdminFeeAllocator;
use App\Support\SuperAdminFeeTotals;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Super Admin Fees, "Fee Applies To": a Per Student fee is for all the
 * school's students (the default, as before) or only its active ones — then
 * every total, list and due counts those, and what came in plus what is left
 * is always what is to be collected. And "Yes, save" closes its panel.
 *
 * Alpha School, ₹70 a student: Asha, Bela, Chirag (inactive), Dev (inactive), Esha.
 */
class SuperAdminFeeAppliesToTest extends TestCase
{
    private const YEAR = '2026-2027';

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('a', 32))]);
        Carbon::setTestNow('2026-12-01 10:00:00');
        FeeAccess::flush();

        Schema::create('organizations', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('school_code')->nullable();
            $t->string('logo')->nullable();
            $t->string('education_board')->nullable();
            $t->timestamps();
        });
        Schema::create('standards', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('organization_id');
            $t->string('name');
            $t->integer('order')->default(0);
            $t->timestamps();
        });
        Schema::create('sections', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('organization_id')->nullable();
            $t->unsignedBigInteger('standard_id');
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('student_details', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('organization_id');
            $t->unsignedBigInteger('standard_id')->nullable();
            $t->unsignedBigInteger('section_id')->nullable();
            $t->string('full_name')->nullable();
            $t->string('admission_no')->nullable();
            $t->string('roll_no')->nullable();
            $t->timestamps();
        });
        Schema::create('teacher_details', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('organization_id');
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->nullable();
            $t->string('role')->nullable();
            $t->unsignedBigInteger('organization_id')->nullable();
            $t->boolean('is_active')->default(true);
            $t->text('permissions')->nullable();
            $t->timestamps();
        });
        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->text('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
        Schema::create('super_admin_fee_structures', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('organization_id');
            $t->unsignedBigInteger('standard_id')->nullable();
            $t->string('fee_type');
            $t->decimal('amount', 10, 2)->default(0);
            $t->decimal('total_amount', 10, 2)->nullable();
            $t->string('installment_frequency')->nullable();
            $t->text('period_amounts')->nullable();
            $t->string('academic_year');
            $t->string('fee_label')->nullable();
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });
        Schema::create('super_admin_fee_payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('organization_id');
            $t->unsignedBigInteger('standard_id')->nullable();
            $t->unsignedBigInteger('section_id')->nullable();
            $t->unsignedBigInteger('student_detail_id')->nullable();
            $t->unsignedBigInteger('super_admin_fee_structure_id');
            $t->string('installment_period')->nullable();
            $t->decimal('amount', 10, 2);
            $t->string('academic_year');
            $t->string('payment_mode')->nullable();
            $t->date('payment_date')->nullable();
            $t->string('receipt_number')->nullable();
            $t->text('remark')->nullable();
            $t->boolean('is_paid')->default(false);
            $t->timestamps();
            $t->unique(['student_detail_id', 'super_admin_fee_structure_id']);
        });
        foreach ([
            '2026_06_16_000002_create_payment_transactions_table',
            '2026_10_12_100000_create_super_admin_fee_receipts_table',
            '2026_10_14_120000_add_allocation_to_super_admin_fee_receipts',
            '2026_11_09_120000_add_collect_from_to_super_admin_fee_structures',
            '2026_12_01_190000_add_applies_to_to_super_admin_fee_structures',
        ] as $migration) {
            (require base_path("database/migrations/{$migration}.php"))->up();
        }

        $this->app->instance(\App\Services\FirebaseNotificationService::class, new class {
            public function sendToUser(...$args) {}
        });

        DB::table('organizations')->insert([
            ['id' => 1, 'name' => 'Alpha School', 'school_code' => 'ALP'],
            ['id' => 2, 'name' => 'Beta School', 'school_code' => 'BET'],
        ]);
        DB::table('standards')->insert(['id' => 10, 'organization_id' => 1, 'name' => 'Class 1', 'order' => 1]);
        DB::table('sections')->insert(['id' => 11, 'organization_id' => 1, 'standard_id' => 10, 'name' => 'A']);
        DB::table('users')->insert(['id' => 1, 'name' => 'Super', 'email' => 'super@example.com', 'role' => 'super-admin', 'organization_id' => null, 'is_active' => 1]);
        foreach (['Asha' => 1, 'Bela' => 1, 'Chirag' => 0, 'Dev' => 0, 'Esha' => 1] as $name => $active) {
            $user = DB::table('users')->insertGetId([
                'name' => $name, 'email' => strtolower($name) . '@example.com', 'role' => 'user', 'organization_id' => 1, 'is_active' => $active,
            ]);
            DB::table('student_details')->insert([
                'user_id' => $user, 'organization_id' => 1, 'standard_id' => 10, 'section_id' => 11, 'full_name' => $name,
            ]);
        }
        // Beta: two students and no fee.
        DB::table('student_details')->insert([
            ['organization_id' => 2, 'full_name' => 'Farah'],
            ['organization_id' => 2, 'full_name' => 'Gopal'],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        FeeAccess::flush();
        parent::tearDown();
    }

    private function fee(string $appliesTo, string $from = 'school'): SuperAdminFeeStructure
    {
        return SuperAdminFeeStructure::withoutEvents(fn () => SuperAdminFeeStructure::create([
            'organization_id' => 1, 'fee_type' => 'per_student', 'collect_from' => $from, 'applies_to' => $appliesTo,
            'amount' => 70, 'academic_year' => self::YEAR, 'fee_label' => 'Annual Platform Fee', 'is_active' => true,
        ]));
    }

    private function signIn(): void
    {
        $this->actingAs(User::find(1));
    }

    private function detail(string $name): StudentDetail
    {
        return StudentDetail::where('full_name', $name)->firstOrFail();
    }

    private function userOf(string $name): User
    {
        return User::findOrFail($this->detail($name)->user_id);
    }

    /** ['Asha' => 70.0, …] — what each student's row holds ('' is money carried). */
    private function rows(): array
    {
        return DB::table('super_admin_fee_payments as p')
            ->leftJoin('student_details as s', 's.id', '=', 'p.student_detail_id')
            ->orderBy('s.full_name')
            ->get(['s.full_name', 'p.amount'])
            ->mapWithKeys(fn ($r) => [(string) $r->full_name => (float) $r->amount])
            ->all();
    }

    private function text($page): string
    {
        return html_entity_decode(preg_replace('/\s+/', ' ', strip_tags($page->html())), ENT_QUOTES);
    }

    /** Everywhere the fee is worked out says the same, and it adds up. */
    private function assertAddsUp(SuperAdminFeeStructure $fs, int $students, float $collected): void
    {
        $fs       = $fs->fresh();
        $expected = 70.0 * $students;
        $left     = max(0.0, $expected - $collected);

        $this->assertSame($students, $fs->studentCount());
        $this->assertEquals($expected, SuperAdminFeeTotals::expected($fs, 5));
        $summary = SuperAdminFeeTotals::summary();
        $this->assertEquals([$expected, $collected, $left], [$summary['expected'], $summary['collected'], $summary['remaining']]);
        $this->assertEquals($left, array_sum(array_column(SuperAdminFeeAllocator::dues($fs), 'due')));

        $this->signIn();
        $list = Livewire::test(Fees::class);
        $this->assertEquals([$expected, $collected, $left], [$list->get('totalFeeToCollect'), $list->get('totalFeeCollected'), $list->get('totalFeeRemaining')]);

        $page   = Livewire::test(Fees::class)->call('selectSchool', 1);
        $stats  = $page->get('schoolStats');
        $counts = $page->instance()->detailCounts();
        $this->assertEquals([$students, $expected, $collected, $left], [$stats['total_students'], $stats['total_to_collect'], $stats['collected'], $stats['remaining']]);
        $this->assertSame($students, $counts['total']);
        $this->assertSame($students, $counts['paid'] + $counts['partial'] + $counts['pending']);

        $rows = $page->instance()->viewFeeStudents();
        $this->assertCount($students, $rows);
        $this->assertEquals($left, array_sum(array_column($rows, 'remaining')));
        $this->assertEquals($left, array_sum(array_column($page->instance()->viewFeeClasses(), 'due')));

        // Whatever moved, no money came or went: the receipts still add up to the rows.
        $this->assertEquals($collected, (float) DB::table('super_admin_fee_payments')->sum('amount'));
        $this->assertEquals($collected, (float) DB::table('super_admin_fee_receipts')->sum('amount'));
    }

    public function test_the_fee_is_for_all_students_until_active_only_is_picked(): void
    {
        $this->signIn();

        $page = Livewire::test(Fees::class)->call('selectSchool', 1)
            ->call('openAddFeePanel')
            ->assertSet('feeAppliesTo', 'all')
            ->set('feePlan', 'per_student')
            ->set('perStudentAmount', '70');
        $this->assertStringContainsString('Fee Applies To * All students (5) Active students only (3)', $this->text($page));
        $this->assertStringContainsString('₹70.00 × 5 students ₹350', $this->text($page));

        // The default is every student, as before.
        $page->call('saveFeeStructures')->assertHasNoErrors()->assertSet('showFeePanel', false);
        $fs = SuperAdminFeeStructure::first();
        $this->assertSame('all', $fs->applies_to);
        $this->assertStringContainsString('₹70 × 5 students', $this->text($page));
        $this->assertStringContainsString('Applies to All students Students 5', $this->text($page));
        $this->assertAddsUp($fs, 5, 0);
        $this->assertSame(7, SuperAdminFeeTotals::students());

        // Active students only: the total is worked out before it is saved …
        $page->call('openUpdateFeePanel')->assertSet('feeAppliesTo', 'all')->set('feeAppliesTo', 'active');
        $this->assertStringContainsString('₹70.00 × 3 active students ₹210', $this->text($page));
        $page->set('feeAppliesTo', 'everyone')->call('saveFeeStructures')->assertHasErrors('feeAppliesTo');

        // … and once saved it is what every place shows.
        $page->set('feeAppliesTo', 'active')->call('saveFeeStructures')->assertHasNoErrors();
        $this->assertSame('active', $fs->fresh()->applies_to);
        $this->assertSame(1, SuperAdminFeeStructure::count());
        $school = $this->text($page);
        foreach (['Analytics Students 3', 'To Collect ₹210', '₹70 × 3 active students', 'Students Paid 0 / 3',
                  'Applies to Active students Students 3', 'Active students 3 Payments 0 Remaining ₹210 Avg / student ₹70'] as $seen) {
            $this->assertStringContainsString($seen, $school);
        }
        $this->assertAddsUp($fs, 3, 0);
        $page->call('openUpdateFeePanel')->assertSet('feeAppliesTo', 'active');

        // The list: the school's column, its collection and the header's students
        // (Alpha's three and Beta's two).
        $list = $this->text(Livewire::test(Fees::class)->assertSet('totalStudentsAll', 5)->assertSet('totalFeeToCollect', 210.0));
        $this->assertStringContainsString('₹70 / student 3 active ₹0 / ₹210', $list);
        $this->assertSame(5, SuperAdminFeeTotals::students());

        // Students, and the Update Fee panel: only who the fee is for.
        $students = $this->text(Livewire::test(Fees::class)->call('selectSchool', 1)->call('setTab', 'students'));
        $this->assertStringContainsString('Who the school has paid for · active students only All 3', $students);
        $this->assertStringContainsString('1 Asha', $students);
        $this->assertStringNotContainsString('Chirag', $students);
        $panel = Livewire::test(Fees::class)->call('openUpdatePanel')->set('updateOrgId', '1')->set('updateStandardId', '10');
        $this->assertSame(['Asha', 'Bela', 'Esha'], array_column($panel->get('studentFeeList'), 'name'));
        $this->assertStringContainsString("Goes to the first class's active students first", $this->text($panel));
        $this->assertStringContainsString('Total due ₹210', $this->text($panel));
    }

    public function test_a_monthly_or_one_time_fee_has_no_such_choice(): void
    {
        $this->signIn();
        $page = Livewire::test(Fees::class)->call('selectSchool', 1)->call('openAddFeePanel');
        $this->assertStringNotContainsString('Fee Applies To', $this->text($page));

        // Even if it was picked before the plan was changed.
        $page->set('feePlan', 'per_student')->set('feeAppliesTo', 'active')
            ->set('feePlan', 'one_time')->set('oneTimeAmount', '6000')
            ->call('saveFeeStructures')->assertHasNoErrors();
        $fs = SuperAdminFeeStructure::first();
        $this->assertFalse($fs->forActiveOnly());
        $this->assertEquals(6000, SuperAdminFeeTotals::summary()['expected']);
    }

    public function test_what_the_school_paid_stays_the_schools_whichever_is_picked(): void
    {
        $fs = $this->fee('all');
        // ₹230: Asha, Bela and Chirag in full, Dev ₹20.
        SuperAdminFeeAllocator::apply($fs, 230, 'cash', '2026-11-20');
        $this->assertSame(['Asha' => 70.0, 'Bela' => 70.0, 'Chirag' => 70.0, 'Dev' => 20.0], $this->rows());
        $this->assertAddsUp($fs, 5, 230);

        // Active only (₹210 to collect): the panel already counts three, and
        // the ₹90 on Chirag and Dev goes to Esha, with ₹20 carried.
        $this->signIn();
        $page = Livewire::test(Fees::class)->call('selectSchool', 1)->call('openUpdateFeePanel')->set('feeAppliesTo', 'active');
        $this->assertStringContainsString('All students (5) Active students only (3)', $this->text($page));
        $page->call('saveFeeStructures')->assertHasNoErrors();
        $this->assertSame(['' => 20.0, 'Asha' => 70.0, 'Bela' => 70.0, 'Esha' => 70.0], $this->rows());
        $this->assertSame(1, DB::table('super_admin_fee_receipts')->count());
        $this->assertAddsUp($fs, 3, 230);

        // Opened again and again: nothing more moves.
        Livewire::test(Fees::class)->call('selectSchool', 1)->call('selectSchool', 1);
        $this->assertSame(['' => 20.0, 'Asha' => 70.0, 'Bela' => 70.0, 'Esha' => 70.0], $this->rows());

        // All again: the ₹20 carried goes to the next one owing.
        $page->call('openUpdateFeePanel')->set('feeAppliesTo', 'all')->call('saveFeeStructures')->assertHasNoErrors();
        $this->assertSame(['Asha' => 70.0, 'Bela' => 70.0, 'Chirag' => 20.0, 'Esha' => 70.0], $this->rows());
        $this->assertAddsUp($fs, 5, 230);
    }

    public function test_the_fee_follows_a_student_made_inactive_or_active_again(): void
    {
        $fs = $this->fee('active');
        SuperAdminFeeAllocator::apply($fs, 100, 'upi', '2026-11-20');
        $this->assertSame(['Asha' => 70.0, 'Bela' => 30.0], $this->rows());
        $this->assertAddsUp($fs, 3, 100);

        // Asha is made inactive: one student fewer, and her ₹70 goes on.
        $this->userOf('Asha')->update(['is_active' => false]);
        $this->assertSame(['Bela' => 70.0, 'Esha' => 30.0], $this->rows());
        $this->assertAddsUp($fs, 2, 100);

        // Active again: she owes, as any active student.
        $this->userOf('Asha')->update(['is_active' => true]);
        $this->assertAddsUp($fs, 3, 100);

        // Saved without events (Super Admin → Students): it still adds up, and
        // the school's page puts it right as it opens.
        DB::table('users')->where('id', $this->userOf('Bela')->id)->update(['is_active' => false]);
        $this->assertEquals(110, array_sum(array_column(SuperAdminFeeAllocator::dues($fs), 'due')));
        $this->assertEquals(110, SuperAdminFeeTotals::summary()['remaining']);
        $this->signIn();
        Livewire::test(Fees::class)->call('selectSchool', 1);
        $this->assertSame(['Asha' => 70.0, 'Esha' => 30.0], $this->rows());
        $this->assertAddsUp($fs, 2, 100);

        // A payment from before can still be edited, up and down.
        $receipt = \App\Models\SuperAdmin\SuperAdminFeeReceipt::first();
        $this->assertTrue(SuperAdminFeeAllocator::editReceipt($receipt, 140, 'upi', '2026-11-20')['ok']);
        $this->assertAddsUp($fs, 2, 140);
        $this->assertTrue(SuperAdminFeeAllocator::editReceipt($receipt->fresh(), 50, 'upi', '2026-11-20')['ok']);
        $this->assertAddsUp($fs, 2, 50);
        $this->assertFalse(SuperAdminFeeAllocator::editReceipt($receipt->fresh(), 141, 'upi', '2026-11-20')['ok']);

        // A fee for all students does not follow the status.
        $fs->update(['applies_to' => 'all']);
        $before = $this->rows();
        $this->userOf('Asha')->update(['is_active' => false]);
        $this->assertSame($before, $this->rows());
        $this->assertAddsUp($fs, 5, 50);
    }

    public function test_students_who_pay_in_the_app_are_asked_and_locked_only_while_active(): void
    {
        $fs = $this->fee('active', 'student');

        // Chirag is not active: nothing to pay, and the school can take his fee.
        $locked = fn () => StudentDetail::whereIn('id', array_keys(FeeAccess::lockedIds(1)))->orderBy('full_name')->pluck('full_name')->all();
        $this->assertSame(['Asha', 'Bela', 'Esha'], $locked());
        $this->assertTrue(FeeAccess::userMustPay($this->userOf('Asha')));
        $this->assertFalse(FeeAccess::userMustPay($this->userOf('Chirag')));
        $this->assertFalse(FeeAccess::locked($this->detail('Chirag')->id));

        Sanctum::actingAs($this->userOf('Chirag'));
        $this->getJson('/api/v1/platform-fee')->assertOk()->assertJsonPath('data.required', false)->assertJsonPath('data.must_pay', false);
        $this->postJson('/api/v1/platform-fee/pay')->assertStatus(422);
        Sanctum::actingAs($this->userOf('Asha'));
        $this->getJson('/api/v1/platform-fee')->assertOk()->assertJsonPath('data.must_pay', true)->assertJsonPath('data.due', 70);

        // For all students he is asked too.
        $fs->update(['applies_to' => 'all']);
        $this->assertSame(['Asha', 'Bela', 'Chirag', 'Dev', 'Esha'], $locked());
        $this->assertTrue(FeeAccess::userMustPay($this->userOf('Chirag')));
    }

    public function test_what_a_student_paid_in_the_app_is_never_moved(): void
    {
        $fs  = $this->fee('active', 'student');
        $txn = PaymentTransaction::create([
            'organization_id' => 1, 'student_detail_id' => $this->detail('Asha')->id, 'user_id' => $this->userOf('Asha')->id, 'fee_type' => 'platform',
            'gateway' => 'phonepe', 'merchant_order_id' => 'PLF1-1', 'amount' => 70, 'state' => 'PENDING',
            'meta' => ['structure_id' => $fs->id],
        ]);
        $txn->settle('COMPLETED', []);
        $this->assertSame(['Asha' => 70.0], $this->rows());

        // Made inactive, she keeps it and stays counted, so it still adds up …
        $this->userOf('Asha')->update(['is_active' => false]);
        $this->assertSame(['Asha' => 70.0], $this->rows());
        $this->assertAddsUp($fs, 3, 70);

        // … even once the school pays instead, when Bela's (the school's) moves on.
        $fs->update(['collect_from' => 'school']);
        SuperAdminFeeAllocator::apply($fs->fresh(), 70, 'cash', '2026-12-01');
        $this->userOf('Bela')->update(['is_active' => false]);
        $this->assertSame(['Asha' => 70.0, 'Esha' => 70.0], $this->rows());
        $this->assertAddsUp($fs, 2, 140);

        // Back, with the students paying: she is not asked again.
        $fs->update(['collect_from' => 'student']);
        $this->userOf('Asha')->update(['is_active' => true]);
        $this->assertFalse(FeeAccess::userMustPay($this->userOf('Asha')));
    }

    public function test_before_its_migration_the_fee_saves_for_all_students(): void
    {
        Schema::table('super_admin_fee_structures', fn (Blueprint $t) => $t->dropColumn('applies_to'));
        $this->signIn();

        Livewire::test(Fees::class)->call('selectSchool', 1)->call('openAddFeePanel')
            ->set('feePlan', 'per_student')->set('perStudentAmount', '70')
            ->call('saveFeeStructures')->assertHasNoErrors();
        $this->userOf('Asha')->update(['is_active' => false]);
        $this->assertEquals(350, SuperAdminFeeTotals::summary()['expected']);
    }

    public function test_yes_save_closes_its_panel(): void
    {
        $this->signIn();
        $this->fee('all');

        // Update Fee: hidden from the press itself; an amount refused brings it back.
        $page = Livewire::test(Fees::class)->call('selectSchool', 1)->call('openUpdatePanelForCurrent')
            ->assertSet('showUpdatePanel', true);
        $this->assertMatchesRegularExpression('/x-show="!saving" @keydown\.escape\.window="\$wire\.closeUpdatePanel\(\)"/', $page->html());
        $this->assertStringContainsString("wire:click=\"applyReceivedAmount\" x-on:click=\"ask = false; hideFor('applyReceivedAmount')\"", $page->html());
        $page->set('receiveAmount', '9999')->call('applyReceivedAmount')
            ->assertHasErrors('receiveAmount')->assertSet('showUpdatePanel', true);

        $page->set('receiveAmount', '140')->call('applyReceivedAmount')
            ->assertHasNoErrors()
            ->assertSet('showUpdatePanel', false)
            ->assertSet('updateOrgId', '')
            ->assertSet('activeView', 'school')
            ->assertSee('Students Paid');
        $this->assertEquals(140, $page->get('schoolStats')['collected']);

        // From the list too.
        Livewire::test(Fees::class)->call('openUpdatePanel')->set('updateOrgId', '1')
            ->set('receiveAmount', '70')->call('applyReceivedAmount')
            ->assertHasNoErrors()
            ->assertSet('showUpdatePanel', false)
            ->assertSet('totalFeeCollected', 210.0);

        // And a payment's Edit.
        $page->call('openEditPayment', DB::table('super_admin_fee_receipts')->min('id'));
        $this->assertMatchesRegularExpression('/x-show="!saving" @keydown\.escape\.window="\$wire\.closeEditPayment\(\)"/', $page->html());
        $this->assertStringContainsString("wire:click=\"saveEditPayment\" x-on:click=\"ask = false; hideFor('saveEditPayment')\"", $page->html());
        $page->set('editPayAmount', '100')->call('saveEditPayment')->assertHasNoErrors()->assertSet('editPaymentId', null);
        $this->assertEquals(170, $page->get('schoolStats')['collected']);
    }

    // ─── The fee changed to another type: all the school paid stays (2026-12-28) ───

    /** ₹70 a student, in tables with production's cascades: a fee deleted takes its payments and receipts. */
    private function feeWithCascades(): SuperAdminFeeStructure
    {
        $this->cascades();

        return $this->fee('all');
    }

    private function cascades(): void
    {
        $this->signIn();
        DB::statement('CREATE TRIGGER fee_cascade AFTER DELETE ON super_admin_fee_structures BEGIN
            DELETE FROM super_admin_fee_payments WHERE super_admin_fee_structure_id = OLD.id;
            DELETE FROM super_admin_fee_receipts WHERE super_admin_fee_structure_id = OLD.id;
        END');
        DB::statement('CREATE UNIQUE INDEX one_period ON super_admin_fee_payments (super_admin_fee_structure_id, installment_period)');
    }

    private function change(string $plan, array $set)
    {
        $page = Livewire::test(Fees::class)->call('selectSchool', 1)->call('openUpdateFeePanel')->set('feePlan', $plan);
        foreach ($set as $k => $v) {
            $page->set($k, $v);
        }

        return $page->call('saveFeeStructures')->assertHasNoErrors();
    }

    private function assertStats($page, float $expected, float $collected, float $left): void
    {
        $s = $page->get('schoolStats');
        $this->assertEquals([$expected, $collected, $left], [$s['total_to_collect'], $s['collected'], $s['remaining']]);

        $fee = SuperAdminFeeStructure::where('organization_id', 1)->sole();
        $this->assertEquals($left, array_sum(array_column(SuperAdminFeeAllocator::dues($fee), 'due')));
        $this->assertEquals($collected, (float) DB::table('super_admin_fee_payments')->where('super_admin_fee_structure_id', $fee->id)->sum('amount'));
        $this->assertEquals($collected, (float) DB::table('super_admin_fee_receipts')->where('super_admin_fee_structure_id', $fee->id)->sum('amount'));
    }

    /** What the Ledger must not change: each entry's day, amount, mode and number. */
    private function ledger(): array
    {
        return SuperAdminLedgerService::entries(null, null)
            ->map(fn ($r) => [$r['date']->toDateString(), $r['type'], $r['amount'], $r['mode'], $r['receipt']])->all();
    }

    public function test_per_student_to_one_time_keeps_the_payments_and_the_ledger(): void
    {
        $fs = $this->feeWithCascades();
        SuperAdminFeeAllocator::apply($fs, 100, 'upi', '2026-11-01', 'first');
        SuperAdminFeeAllocator::apply($fs, 80, 'cash', '2026-11-20');
        $ledger = $this->ledger();
        $this->assertCount(2, $ledger);

        $page = $this->change('one_time', ['oneTimeAmount' => '1000']);

        $this->assertStats($page, 1000, 180, 820);
        $this->assertSame($ledger, $this->ledger());
        $this->assertSame(180.0, SuperAdminLedgerService::netBalance());
        $row = DB::table('super_admin_fee_payments')->sole();
        $this->assertSame([self::YEAR, null, 0], [$row->installment_period, $row->student_detail_id, (int) $row->is_paid]);
        $this->assertSame(2, $page->instance()->schoolPayments()['count']);

        // Both can still be edited, and more money goes on from there.
        $receipt = SuperAdminFeeReceipt::orderBy('id')->first();
        $this->assertTrue(SuperAdminFeeAllocator::editReceipt($receipt, 150, 'upi', '2026-11-01')['ok']);
        $this->assertEquals(230, DB::table('super_admin_fee_payments')->sum('amount'));
        SuperAdminFeeAllocator::apply(SuperAdminFeeStructure::sole(), 770, 'cash', '2026-12-01');
        $this->assertSame([], SuperAdminFeeAllocator::dues(SuperAdminFeeStructure::sole()));
    }

    public function test_every_change_of_type_keeps_the_sum_and_back_again(): void
    {
        $fs = $this->feeWithCascades();
        SuperAdminFeeAllocator::apply($fs, 180, 'upi', '2026-11-01');
        $ledger = $this->ledger();
        $months = array_fill_keys(array_column((new SuperAdminFeeStructure(['academic_year' => self::YEAR, 'installment_frequency' => 'monthly']))->installmentPeriods(), 'key'), '50');

        $this->assertStats($this->change('monthly', ['periodAmounts' => $months]), 600, 180, 420);
        $this->assertEquals(['2026-04' => 50, '2026-05' => 50, '2026-06' => 50, '2026-07' => 30],
            DB::table('super_admin_fee_payments')->pluck('amount', 'installment_period')->map(fn ($v) => (float) $v)->all());

        // Monthly ↔ One Time is the same row, whose months become one sum.
        $this->assertStats($this->change('one_time', ['oneTimeAmount' => '900']), 900, 180, 720);
        $this->assertStats($this->change('monthly', ['periodAmounts' => $months]), 600, 180, 420);

        $page = $this->change('per_student', ['perStudentAmount' => '70']);
        $this->assertStats($page, 350, 180, 170);
        $this->assertSame(['paid' => 2, 'partial' => 1, 'pending' => 2, 'total' => 5, 'unit' => 'student'], $page->instance()->detailCounts());
        $this->assertSame('3 students', SuperAdminFeeReceipt::sole()->label);
        $this->assertSame($ledger, $this->ledger());
    }

    public function test_money_above_a_smaller_fee_is_kept_and_counts_when_it_grows(): void
    {
        SuperAdminFeeAllocator::apply($this->feeWithCascades(), 350, 'cash', '2026-11-01');

        $this->assertStats($this->change('one_time', ['oneTimeAmount' => '200']), 200, 350, 0);
        $this->assertEquals(150, SuperAdminFeeAllocator::carriedFor(1, self::YEAR));

        $this->assertStats($this->change('one_time', ['oneTimeAmount' => '500']), 500, 350, 150);
        $this->assertEquals(0, SuperAdminFeeAllocator::carriedFor(1, self::YEAR));
    }

    public function test_a_payment_taken_back_stays_taken_back(): void
    {
        $fs = $this->feeWithCascades();
        SuperAdminFeeAllocator::apply($fs, 140, 'cash', '2026-11-01');
        SuperAdminFeePayment::orderByDesc('id')->first()->delete();   // cleared: a −70 receipt
        $ledger = $this->ledger();

        $this->assertStats($this->change('one_time', ['oneTimeAmount' => '1000']), 1000, 70, 930);
        $this->assertSame($ledger, $this->ledger());
    }

    public function test_what_a_student_paid_in_the_app_comes_back_to_that_student(): void
    {
        $fs   = $this->feeWithCascades();
        $esha = $this->detail('Esha')->id;
        $txn  = PaymentTransaction::create([
            'organization_id' => 1, 'student_detail_id' => $esha, 'user_id' => $this->userOf('Esha')->id, 'fee_type' => 'platform',
            'gateway' => 'phonepe', 'merchant_order_id' => 'PF-1', 'amount' => 70, 'state' => 'PENDING',
            'meta' => ['structure_id' => $fs->id],
        ]);
        $txn->settle('COMPLETED', []);
        SuperAdminFeeAllocator::apply($fs, 70, 'cash', '2026-11-01');

        $this->assertStats($this->change('one_time', ['oneTimeAmount' => '1000']), 1000, 140, 860);
        $this->assertStats($this->change('per_student', ['perStudentAmount' => '70']), 350, 140, 210);

        $paid = DB::table('super_admin_fee_payments')->join('student_details as s', 's.id', '=', 'student_detail_id')->orderBy('full_name')->pluck('full_name')->all();
        $this->assertSame(['Asha', 'Esha'], $paid);
        $this->assertEquals(SuperAdminFeeStructure::sole()->id, $txn->fresh()->meta['structure_id']);
    }

    public function test_an_old_class_wise_fee_keeps_its_money_and_a_refused_save_changes_nothing(): void
    {
        $this->cascades();
        $old = SuperAdminFeeStructure::withoutEvents(fn () => SuperAdminFeeStructure::create([
            'organization_id' => 1, 'standard_id' => 10, 'fee_type' => 'class_wise', 'amount' => 40, 'academic_year' => self::YEAR, 'is_active' => true,
        ]));
        SuperAdminFeePayment::create([
            'organization_id' => 1, 'super_admin_fee_structure_id' => $old->id, 'student_detail_id' => 1, 'standard_id' => 10,
            'amount' => 40, 'academic_year' => self::YEAR, 'payment_mode' => 'cash', 'payment_date' => '2026-08-01',
        ]);

        Livewire::test(Fees::class)->call('selectSchool', 1)->call('openAddFeePanel')
            ->set('feePlan', 'one_time')->set('oneTimeAmount', '')->call('saveFeeStructures')->assertHasErrors('oneTimeAmount');
        $this->assertSame('class_wise', SuperAdminFeeStructure::sole()->fee_type);

        $this->assertStats($this->change('one_time', ['oneTimeAmount' => '100']), 100, 40, 60);
    }
}
