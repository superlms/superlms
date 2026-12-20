<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureIsSuperAdmin;
use App\Livewire\Components\NavBar;
use App\Livewire\SuperAdmin\Fees;
use App\Livewire\SuperAdmin\Session as SessionPage;
use App\Livewire\SuperAdmin\SessionPlan;
use App\Models\AcademicSession;
use App\Models\Organization;
use App\Models\SuperAdmin\SchoolSession;
use App\Models\SuperAdmin\SuperAdminFeeStructure;
use App\Models\User;
use App\Support\FeeAccess;
use App\Support\FeePlanner;
use App\Support\SuperAdminFeeTotals;
use App\Support\ViewedSession;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * User's ask of 2026-12-01: manage the coming sessions now — switch between
 * them, set what each school pays in each, move schools from one to the next —
 * with nothing reaching a school before its session is live.
 *
 * Super Admin → Session → Fee Plan, and the session switch on Fees, Home and
 * Analytics (no codes, this login only).
 */
class SessionPlanTest extends TestCase
{
    private const LIVE = '2026-2027';
    private const NEXT = '2027-2028';
    private const LAST = '2028-2029';

    private AcademicSession $live;
    private AcademicSession $next;
    private AcademicSession $last;
    private array $scopes;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('s', 32))]);
        Carbon::setTestNow('2026-12-01 10:00:00');
        FeeAccess::flush();
        $this->scopes = Model::getAllGlobalScopes();

        Schema::create('organizations', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('school_code')->nullable(); $t->string('logo')->nullable();
            $t->string('education_board')->nullable(); $t->boolean('status')->default(true); $t->timestamps();
        });
        Schema::create('standards', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->string('name'); $t->integer('order')->default(0); $t->timestamps();
        });
        Schema::create('sections', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id')->nullable(); $t->unsignedBigInteger('standard_id'); $t->string('name'); $t->timestamps();
        });
        Schema::create('student_details', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id')->nullable(); $t->unsignedBigInteger('organization_id');
            $t->unsignedBigInteger('standard_id')->nullable(); $t->unsignedBigInteger('section_id')->nullable();
            $t->string('full_name')->nullable(); $t->string('admission_no')->nullable(); $t->timestamps();
        });
        Schema::create('teacher_details', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->string('role')->nullable();
            $t->unsignedBigInteger('organization_id')->nullable(); $t->unsignedBigInteger('allowed_organization_id')->nullable();
            $t->boolean('is_active')->default(true); $t->text('permissions')->nullable(); $t->timestamps();
        });
        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary(); $t->string('type'); $t->morphs('notifiable'); $t->text('data');
            $t->timestamp('read_at')->nullable(); $t->timestamps();
        });
        Schema::create('super_admin_fee_structures', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->unsignedBigInteger('standard_id')->nullable();
            $t->string('fee_type'); $t->decimal('amount', 10, 2)->default(0); $t->decimal('total_amount', 10, 2)->nullable();
            $t->string('installment_frequency')->nullable(); $t->text('period_amounts')->nullable();
            $t->string('academic_year'); $t->string('fee_label')->nullable(); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('super_admin_fee_payments', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->unsignedBigInteger('standard_id')->nullable();
            $t->unsignedBigInteger('section_id')->nullable(); $t->unsignedBigInteger('student_detail_id')->nullable();
            $t->unsignedBigInteger('super_admin_fee_structure_id'); $t->string('installment_period')->nullable();
            $t->decimal('amount', 10, 2); $t->string('academic_year'); $t->string('payment_mode')->nullable();
            $t->date('payment_date')->nullable(); $t->string('receipt_number')->nullable(); $t->text('remark')->nullable();
            $t->boolean('is_paid')->default(false); $t->timestamps();
        });
        // The real migrations: receipts, collect_from, the sessions, and this change.
        foreach ([
            '2026_10_12_100000_create_super_admin_fee_receipts_table',
            '2026_11_09_120000_add_collect_from_to_super_admin_fee_structures',
            '2026_11_03_100000_create_academic_sessions_table',
            '2026_12_01_180000_create_school_sessions_table',
            basename(glob(base_path('database/migrations/*_add_applies_to_to_super_admin_fee_structures.php'))[0], '.php'),
        ] as $file) {
            if ($file === '2026_11_09_120000_add_collect_from_to_super_admin_fee_structures' && !Schema::hasTable('payment_transactions')) {
                (require base_path('database/migrations/2026_06_16_000002_create_payment_transactions_table.php'))->up();
            }
            (require base_path("database/migrations/{$file}.php"))->up();
        }

        $this->app->instance(\App\Services\FirebaseNotificationService::class, new class {
            public function sendToUser(...$args) {}
        });

        DB::table('organizations')->insert([
            ['id' => 1, 'name' => 'Alpha School', 'school_code' => 'ALP'],
            ['id' => 2, 'name' => 'Beta School', 'school_code' => 'BET'],
            ['id' => 3, 'name' => 'Gamma School', 'school_code' => 'GAM'],
        ]);
        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Super', 'email' => 'super@example.com', 'role' => 'super-admin', 'organization_id' => null],
            ['id' => 2, 'name' => 'Riya', 'email' => 'riya@example.com', 'role' => 'user', 'organization_id' => 1],
        ]);
        DB::table('student_details')->insert([
            ['id' => 21, 'user_id' => 2, 'organization_id' => 1, 'full_name' => 'Riya'],
            ['id' => 22, 'user_id' => null, 'organization_id' => 1, 'full_name' => 'Aman'],
            ['id' => 23, 'user_id' => null, 'organization_id' => 2, 'full_name' => 'Zoya'],
        ]);

        $this->live = AcademicSession::sole();
        $this->next = AcademicSession::create(['name' => '2027–28', 'starts_on' => '2027-04-01', 'ends_on' => '2028-03-31']);
        $this->last = AcademicSession::create(['name' => '2028–29', 'starts_on' => '2028-04-01', 'ends_on' => '2029-03-31']);

        $this->actingAs(User::find(1));
    }

    protected function tearDown(): void
    {
        Model::setAllGlobalScopes($this->scopes);
        Carbon::setTestNow();
        FeeAccess::flush();
        parent::tearDown();
    }

    private function perStudent(int $org, float $amount, string $year = self::LIVE, string $from = 'school'): SuperAdminFeeStructure
    {
        return FeePlanner::save($org, $year, ['kind' => 'per_student', 'amount' => $amount, 'collect_from' => $from]);
    }

    private function pay(SuperAdminFeeStructure $fs, float $amount, ?int $student = null): void
    {
        DB::table('super_admin_fee_payments')->insert([
            'organization_id' => $fs->organization_id, 'super_admin_fee_structure_id' => $fs->id, 'student_detail_id' => $student,
            'amount' => $amount, 'academic_year' => $fs->academic_year, 'payment_mode' => 'cash', 'payment_date' => '2026-12-01', 'is_paid' => false,
        ]);
        FeeAccess::flush();
    }

    private function sub(array $permissions, ?int $org = null): User
    {
        return User::forceCreate([
            'name' => 'Sub', 'email' => 'sub' . count($permissions) . $org . '@example.com', 'role' => 'sub-super-admin',
            'permissions' => $permissions, 'allowed_organization_id' => $org,
        ]);
    }

    // ─── The switch ──────────────────────────────────────────────────────────

    public function test_switching_shows_another_sessions_fees_to_this_login_only(): void
    {
        $this->perStudent(1, 90);
        $this->perStudent(1, 100, self::NEXT);

        $page = Livewire::test(Fees::class)
            ->assertSet('academicYear', self::LIVE)
            ->assertSet('totalFeeToCollect', 180.0)
            ->assertSeeHtml('data-session-switch')
            ->assertDontSeeHtml('data-session-note');

        // No "Planning 2027–28" line under the header any more (user's ask of 2026-12-20): the switch says it.
        $page->call('viewSession', $this->next->id)
            ->assertSet('academicYear', self::NEXT)
            ->assertSet('totalFeeToCollect', 200.0)
            ->assertDontSee('Planning 2027–28.')
            ->assertDontSee('see none of this')
            ->assertDontSeeHtml('data-session-note')
            ->assertDispatchedTo(NavBar::class, 'viewed-session-changed');

        // What the schools and the app go by has not moved, and no session was made current.
        $this->assertSame(self::LIVE, FeeAccess::academicYear());
        $this->assertSame('2026–27', AcademicSession::currentLabel());
        $this->assertTrue($this->live->fresh()->is_current);

        // Kept while signed in; Home and Analytics read the same.
        $this->assertSame(self::NEXT, ViewedSession::year());
        $this->assertEquals(200, SuperAdminFeeTotals::summary(ViewedSession::year())['expected']);

        // Back to the live one: it follows the live session again, rather than staying on 2026–27.
        Livewire::test(Fees::class)->assertSet('academicYear', self::NEXT)
            ->call('viewSession', 0)->assertSet('academicYear', self::LIVE)->assertDontSeeHtml('data-session-note');
        $this->assertNull(ViewedSession::picked());
        ViewedSession::pick($this->live->id);
        $this->assertNull(ViewedSession::picked());
    }

    public function test_the_session_comes_right_after_the_pages_name_current_first_then_the_next(): void
    {
        $this->perStudent(1, 90);
        // One before the live session too.
        $past = AcademicSession::create(['name' => '2025–26', 'starts_on' => '2025-04-01', 'ends_on' => '2026-03-31']);

        // Listed everywhere: the current one, under it the next ones, then the older ones.
        $order = [$this->live->id, $this->next->id, $this->last->id, $past->id];
        $this->assertSame($order, AcademicSession::switchable()->pluck('id')->all());
        $this->assertSame($order, ViewedSession::options()->pluck('id')->all());

        $switchAfter = function (string $html, string $name) use ($past) {
            $this->assertMatchesRegularExpression('/>' . preg_quote($name, '/') . '<\/h1>\s*(<!--.*?-->\s*)*<span class="sa-skin[^"]*"[^>]*data-session-switch/', $html);
            preg_match('/data-session-switch.*?<\/select>/s', $html, $m);
            preg_match_all('/<option value="(\d+)"/', $m[0], $ids);
            $this->assertSame(array_map('strval', [$this->live->id, $this->next->id, $this->last->id, $past->id]), $ids[1]);
        };

        // Fees: the list's header, and a school's own page.
        $fees = Livewire::test(Fees::class);
        $switchAfter($fees->html(), 'Fees');
        $this->assertMatchesRegularExpression('/Alpha School<\/h1>.*?<\/div>\s*(<!--.*?-->\s*)*<span class="sa-skin[^"]*"[^>]*data-session-switch/s', $fees->call('selectSchool', 1)->html());

        // Super Admin → Session lists them in the same order.
        $this->assertSame($order, Livewire::test(SessionPage::class)->viewData('sessions')->pluck('id')->all());
    }

    public function test_a_payment_goes_to_the_session_its_own_page_shows_whatever_another_tab_picked(): void
    {
        $now   = $this->perStudent(1, 90);
        $ahead = $this->perStudent(1, 100, self::NEXT);

        $tab = Livewire::test(Fees::class)->call('selectSchool', 1)->call('openUpdatePanelForCurrent')->set('receiveAmount', '50');

        // Another tab looks at 2027–28 while this one's form is open on 2026–27.
        ViewedSession::pick($this->next->id);
        $tab->call('applyReceivedAmount')->assertHasNoErrors()->assertSet('academicYear', self::LIVE);
        $this->assertEquals(50, DB::table('super_admin_fee_payments')->where('super_admin_fee_structure_id', $now->id)->sum('amount'));
        $this->assertSame(0, DB::table('super_admin_fee_payments')->where('super_admin_fee_structure_id', $ahead->id)->count());

        // Recorded on 2027–28, it is that session's: an advance.
        Livewire::test(Fees::class)->assertSet('academicYear', self::NEXT)
            ->call('selectSchool', 1)->call('openUpdatePanelForCurrent')->set('receiveAmount', '80')->call('applyReceivedAmount')->assertHasNoErrors();
        $this->assertSame([self::NEXT], DB::table('super_admin_fee_payments')->where('super_admin_fee_structure_id', $ahead->id)->distinct()->pluck('academic_year')->all());
        $this->assertEquals(50, SuperAdminFeeTotals::summary(self::LIVE)['collected']);
        $this->assertEquals(80, SuperAdminFeeTotals::summary(self::NEXT)['collected']);
    }

    public function test_switching_closes_what_was_open_on_the_last_session_and_a_reload_stays_on_one(): void
    {
        $this->perStudent(1, 90);
        $this->perStudent(1, 100, self::NEXT);

        Livewire::test(Fees::class)->call('selectSchool', 1)
            ->call('openUpdateFeePanel')->assertSet('showFeePanel', true)->assertSet('perStudentAmount', '90.00')
            ->call('viewSession', $this->next->id)
            ->assertSet('showFeePanel', false)
            ->assertSet('activeView', 'school')             // still on the school
            ->assertSee('₹200');                            // its fee in 2027–28: 100 × 2

        // KeepStateOnReload brings a page back only on the session it was on.
        $page = new Fees();
        $page->academicYear = self::NEXT;
        $this->assertTrue($page->keepsState(['academicYear' => self::NEXT]));
        $this->assertFalse($page->keepsState(['academicYear' => self::LIVE]));
        $this->assertFalse($page->keepsState([]));
    }

    public function test_the_phones_top_bar_picks_the_session_to_look_at_without_codes(): void
    {
        Livewire::test(NavBar::class)
            ->assertSee('Session to look at')
            ->assertDontSeeHtml('switch=' . $this->next->id)
            ->call('viewSession', $this->next->id)
            ->assertDispatched('viewed-session-picked');

        $this->assertSame(self::NEXT, ViewedSession::year());
        $this->assertTrue($this->live->fresh()->is_current);

        // A page that is open follows it.
        $page = Livewire::test(Fees::class)->assertSet('academicYear', self::NEXT);
        ViewedSession::pick($this->last->id);
        $page->dispatch('viewed-session-picked')->assertSet('academicYear', self::LAST);
    }

    public function test_who_may_not_open_session_always_sees_the_live_one(): void
    {
        $this->actingAs($this->sub(['super-admin.fees']));
        session(['sa_viewed_session' => $this->next->id]);

        $this->assertSame(self::LIVE, ViewedSession::year());
        Livewire::test(Fees::class)->assertDontSeeHtml('data-session-switch')
            ->call('viewSession', $this->next->id)->assertSet('academicYear', self::LIVE);
        Livewire::test(NavBar::class)->call('viewSession', $this->next->id)->assertNotDispatched('viewed-session-picked');
    }

    // ─── Schools see nothing before the session is live ──────────────────────

    public function test_a_coming_sessions_fee_reaches_no_school_and_no_student_until_it_is_live(): void
    {
        $this->perStudent(1, 90, self::LIVE, 'school');
        Livewire::test(SessionPlan::class)
            ->call('open', 1, $this->next->id)
            ->set('kind', 'per_student')->set('amount', '100')->set('collectFrom', 'student')
            ->call('save')->assertHasNoErrors();
        ViewedSession::pick($this->next->id);   // the super admin is even looking at it

        foreach (['2026-12-01 10:00:00', '2027-03-31 23:59:59'] as $now) {
            Carbon::setTestNow($now);
            FeeAccess::flush();
            $this->assertEquals(90, FeeAccess::perStudentStructure(1)->amount, $now);
            $this->assertFalse(FeeAccess::userMustPay(User::find(2)), $now);
            $this->assertSame([], FeeAccess::lockedIds(1), $now);
        }
        Sanctum::actingAs(User::find(2));
        $this->getJson('/api/v1/platform-fee')->assertOk()->assertJsonPath('data.required', false);
        $this->postJson('/api/v1/platform-fee/pay')->assertStatus(422);

        // Live: it starts by itself.
        Carbon::setTestNow('2027-04-01 00:00:00');
        $this->next->makeCurrent();
        FeeAccess::flush();
        $this->assertTrue(FeeAccess::userMustPay(User::find(2)));
        $this->assertCount(2, FeeAccess::lockedIds(1));
        $this->getJson('/api/v1/platform-fee')->assertOk()
            ->assertJsonPath('data.amount', 100)->assertJsonPath('data.academic_year', self::NEXT);
    }

    public function test_the_payment_screen_waits_for_its_day(): void
    {
        $plan = Livewire::test(SessionPlan::class)->call('open', 1, $this->next->id)
            ->set('kind', 'per_student')->set('amount', '100')->set('collectFrom', 'student');

        // Only a day inside the session.
        $plan->set('payFrom', '2027-03-31')->call('save')->assertHasErrors('payFrom');
        $plan->set('payFrom', '2028-04-01')->call('save')->assertHasErrors('payFrom');
        $plan->set('payFrom', '2027-04-15')->call('save')->assertHasNoErrors();

        Carbon::setTestNow('2027-04-14 23:59:59');
        $this->next->makeCurrent();
        FeeAccess::flush();
        $this->assertFalse(FeeAccess::userMustPay(User::find(2)));
        $this->assertSame([], FeeAccess::lockedIds(1));
        Livewire::test(Fees::class)->call('selectSchool', 1)->assertSee('Payment screen starts')->assertSee('15 Apr 2027')
            // Fees can move the day once the session is live, and keeps it when only the fee changes.
            ->call('openUpdateFeePanel')->assertSet('feePayFrom', '2027-04-15')
            ->set('perStudentAmount', '110')->call('saveFeeStructures')->assertHasNoErrors();
        $this->assertSame('2027-04-15', FeePlanner::plan(1, self::NEXT)->pay_from->toDateString());

        Carbon::setTestNow('2027-04-15 00:00:00');
        FeeAccess::flush();
        $this->assertTrue(FeeAccess::userMustPay(User::find(2)));
    }

    // ─── Setting one school's fee ────────────────────────────────────────────

    public function test_each_kind_of_fee_is_saved_as_fees_keeps_it(): void
    {
        $page = Livewire::test(SessionPlan::class);

        $page->call('open', 1, $this->next->id)->set('kind', 'one_time')->set('amount', '60000')
            ->set('status', 'continuing')->set('note', '  Agreed by phone  ')->call('save')->assertHasNoErrors()->assertSet('orgId', null);
        $one = FeePlanner::plan(1, self::NEXT);
        $this->assertSame(['one_time', 'yearly', [self::NEXT => 60000]], [$one->fee_type, $one->installment_frequency, $one->period_amounts]);
        $this->assertEquals(60000, $one->total_amount);
        $note = SchoolSession::sole();
        $this->assertSame(['continuing', 'Agreed by phone'], [$note->status, $note->note]);

        // Monthly: every month at once, then one changed and one with no fee.
        $page->call('open', 2, $this->next->id)->set('kind', 'monthly')
            ->call('save')->assertHasErrors('months')
            ->set('everyMonth', '1000')->call('fillMonths')
            ->set('months.2027-05', '1500')->set('months.2027-06', '')
            ->call('save')->assertHasNoErrors();
        $monthly = FeePlanner::plan(2, self::NEXT);
        $this->assertEquals(11500, $monthly->total_amount);   // 10 × 1000 + 1500
        $this->assertNull($monthly->period_amounts['2027-06']);
        $this->assertSame(['2027-04', '2028-03'], [array_key_first($monthly->period_amounts), array_key_last($monthly->period_amounts)]);

        // Opened again, it is as it was saved; Fees reads the same plan.
        $page->call('open', 2, $this->next->id)->assertSet('kind', 'monthly')->assertSet('months.2027-05', '1500')->assertSet('months.2027-06', '');
        ViewedSession::pick($this->next->id);
        Livewire::test(Fees::class)->assertSet('totalFeeToCollect', 71500.0)
            ->call('selectSchool', 2)->call('openUpdateFeePanel')->assertSet('feePlan', 'monthly');

        // Another kind, with no money in: the one plan changes over.
        $page->call('open', 2, $this->next->id)->set('kind', 'per_student')->set('amount', '75')->call('save')->assertHasNoErrors();
        $this->assertSame(['per_student'], SuperAdminFeeStructure::forOrg(2)->forYear(self::NEXT)->pluck('fee_type')->all());

        // A status and a note need no fee.
        $page->call('open', 3, $this->next->id)->set('status', 'leaving')->call('save')->assertHasNoErrors();
        $this->assertNull(FeePlanner::plan(3, self::NEXT));
        $this->assertSame('leaving', SchoolSession::where('organization_id', 3)->value('status'));
    }

    public function test_a_wrong_fee_is_refused(): void
    {
        $page = Livewire::test(SessionPlan::class)->call('open', 1, $this->next->id)->set('kind', 'per_student');
        foreach (['', '0', '-5', 'abc'] as $bad) {
            $page->set('amount', $bad)->call('save')->assertHasErrors('amount');
        }
        $page->set('kind', 'monthly')->set('months.2027-04', '-1')->call('save')->assertHasErrors('months.2027-04');
        $page->set('kind', 'weekly')->call('save')->assertHasErrors('kind');

        $this->assertSame(0, SuperAdminFeeStructure::count());
    }

    public function test_the_live_sessions_fee_is_not_changed_here(): void
    {
        $fs = $this->perStudent(1, 90);

        $page = Livewire::test(SessionPlan::class)
            ->assertDontSeeHtml("open(1, {$this->live->id})")
            ->assertSeeHtml("open(1, {$this->next->id})")
            ->call('open', 1, $this->live->id)->assertSet('orgId', null);

        // Open on 2027–28 as it goes live: the save is refused.
        $page->call('open', 1, $this->next->id)->set('kind', 'per_student')->set('amount', '5');
        Carbon::setTestNow('2027-04-01 00:00:05');
        $this->next->makeCurrent();
        $page->call('save')->assertSet('orgId', null);

        $this->assertNull(FeePlanner::plan(1, self::NEXT));
        $this->assertEquals(90, $fs->fresh()->amount);
    }

    public function test_a_plan_that_money_came_in_on_is_never_removed_nor_turned_into_another_kind(): void
    {
        $fs = $this->perStudent(1, 100, self::NEXT);
        $this->pay($fs, 100, 21);

        $page = Livewire::test(SessionPlan::class)->call('open', 1, $this->next->id)
            ->assertSee('₹100.00 has come in on this plan')
            ->assertDontSeeHtml('wire:click="removePlan"');

        $page->call('removePlan')->assertHasErrors('kind');
        $page->set('kind', 'one_time')->set('amount', '5000')->call('save')->assertHasErrors('kind');
        $this->assertTrue($fs->fresh()->exists);
        $this->assertSame('per_student', FeePlanner::plan(1, self::NEXT)->fee_type);
        $this->assertEquals(100, DB::table('super_admin_fee_payments')->sum('amount'));

        // Its amount may change, on the same row.
        $page->set('kind', 'per_student')->set('amount', '120')->call('save')->assertHasNoErrors();
        $this->assertEquals([$fs->id, 120], [FeePlanner::plan(1, self::NEXT)->id, FeePlanner::plan(1, self::NEXT)->amount]);

        // One with no money in is removed, its note stays.
        $this->perStudent(2, 50, self::NEXT);
        SchoolSession::create(['organization_id' => 2, 'academic_session_id' => $this->next->id, 'status' => 'continuing', 'note' => 'Keep me']);
        Livewire::test(SessionPlan::class)->call('open', 2, $this->next->id)->call('removePlan')->assertHasNoErrors();
        $this->assertNull(FeePlanner::plan(2, self::NEXT));
        $this->assertSame('Keep me', SchoolSession::where('organization_id', 2)->value('note'));
    }

    // ─── Moving schools ──────────────────────────────────────────────────────

    public function test_a_fee_is_carried_the_same_or_with_rupees_or_percent_more(): void
    {
        $student = $this->perStudent(1, 70, self::LIVE, 'student');
        $this->assertSame(['per_student', 70.0, 'student'], array_values(array_intersect_key(FeePlanner::carry($student, self::NEXT), array_flip(['kind', 'amount', 'collect_from']))));
        $this->assertSame(80.0, FeePlanner::carry($student, self::NEXT, 'rupees', 10)['amount']);
        $this->assertSame(74.0, FeePlanner::carry($student, self::NEXT, 'percent', 5)['amount']);   // 73.5 to the rupee

        $sum = FeePlanner::save(2, self::LIVE, ['kind' => 'one_time', 'amount' => 60000]);
        $this->assertSame(66000.0, FeePlanner::carry($sum, self::NEXT, 'percent', 10)['amount']);

        // Each month to the same month; one with no fee stays without.
        $months = array_fill_keys(array_column(FeePlanner::periods(self::LIVE, 'monthly'), 'key'), 1000.0);
        $months['2026-06'] = null;
        $months['2027-01'] = 500.0;
        $carried = FeePlanner::carry(FeePlanner::save(3, self::LIVE, ['kind' => 'monthly', 'months' => $months]), self::NEXT, 'rupees', 100)['months'];
        $this->assertCount(12, $carried);
        $this->assertSame([1100.0, null, 600.0], [$carried['2027-04'], $carried['2027-06'], $carried['2028-01']]);

        // A class-wise fee from before can't be carried.
        $old = new SuperAdminFeeStructure(['fee_type' => 'class_wise', 'amount' => 10, 'academic_year' => self::LIVE]);
        $this->assertNull(FeePlanner::carry($old, self::NEXT));
    }

    public function test_a_fee_for_active_students_only_stays_so_in_the_sums_the_panel_and_when_moved(): void
    {
        // Alpha: Riya is active, Aman is not.
        DB::table('users')->insert(['id' => 5, 'name' => 'Aman', 'role' => 'user', 'organization_id' => 1, 'is_active' => false]);
        DB::table('student_details')->where('id', 22)->update(['user_id' => 5]);
        FeePlanner::save(1, self::LIVE, ['kind' => 'per_student', 'amount' => 90, 'applies_to' => 'active']);

        $same = fn (AcademicSession $s) => $this->assertEquals(
            SuperAdminFeeTotals::summary($s->feeYear())['expected'],
            FeePlanner::grid(FeePlanner::sessions())['totals'][$s->id]['expected'],
            $s->name
        );
        $this->assertEquals(90, SuperAdminFeeTotals::summary(self::LIVE)['expected']);   // one active student
        $same($this->live);

        // Moved, with ₹ more and as a new fee: still for the active ones.
        Livewire::test(SessionPlan::class)->assertSee('₹90 / active student')->call('openMove')
            ->set('moveHow', 'rupees')->set('moveBy', '10')->assertSee('₹100 / active student')->assertSeeHtml('about <strong class="text-gray-900">₹100</strong>')
            ->call('move')->assertHasNoErrors();
        $this->assertTrue(FeePlanner::plan(1, self::NEXT)->forActiveOnly());
        $same($this->next);
        Livewire::test(SessionPlan::class)->call('openMove')->set('moveFrom', (string) $this->next->id)
            ->set('moveHow', 'new')->set('moveAmount', '120')->set('moveIds', ['1'])->call('move')->assertHasNoErrors();
        $this->assertTrue(FeePlanner::plan(1, self::LAST)->forActiveOnly());
        $this->assertEquals(120, SuperAdminFeeTotals::summary(self::LAST)['expected']);

        // The panel opens on it and can change it; a fee of another kind is for the school.
        $page = Livewire::test(SessionPlan::class)->call('open', 1, $this->next->id)
            ->assertSet('appliesTo', 'active')->assertSee('Active only · 1')->assertSee('All students · 2')
            ->set('appliesTo', 'everyone')->call('save')->assertHasErrors('appliesTo')
            ->set('appliesTo', 'all')->assertSee('₹200')->call('save')->assertHasNoErrors();
        $this->assertFalse(FeePlanner::plan(1, self::NEXT)->forActiveOnly());
        $same($this->next);
        $page->call('open', 1, $this->last->id)->set('kind', 'one_time')->set('amount', '500')->call('save')->assertHasNoErrors();
        $this->assertSame('all', FeePlanner::plan(1, self::LAST)->applies_to);
    }

    public function test_moving_gives_the_ticked_schools_their_fee_and_never_replaces_one(): void
    {
        $alpha = $this->perStudent(1, 90);
        $this->perStudent(2, 50);
        $this->perStudent(2, 65, self::NEXT);    // Beta already has a fee in 2027–28
        // Gamma has no fee in 2026–27
        $notices = DB::table('notifications')->count();

        $page = Livewire::test(SessionPlan::class)->call('openMove')
            ->assertSet('moveFrom', (string) $this->live->id)->assertSet('moveTo', (string) $this->next->id)
            ->assertSet('moveIds', ['1'])
            ->assertSee('Already has ₹65 / student')->assertSee('No fee in 2026–27')
            ->set('moveHow', 'percent');

        $page->call('move')->assertHasErrors('moveBy');
        $page->set('moveBy', '10')->assertSee('₹99 / student')
            ->set('moveIds', ['1', '2', '3'])           // Beta and Gamma can't be, whatever is sent
            ->call('move')->assertHasNoErrors()->assertSet('moving', false);

        $this->assertEquals(99, FeePlanner::plan(1, self::NEXT)->amount);
        $this->assertEquals(65, FeePlanner::plan(2, self::NEXT)->amount);
        $this->assertNull(FeePlanner::plan(3, self::NEXT));
        $this->assertEquals(90, $alpha->fresh()->amount);   // the live one as it was
        $this->assertSame([1 => 'continuing'], SchoolSession::pluck('status', 'organization_id')->all());
        $this->assertSame($notices + 1, DB::table('notifications')->count());   // one notice, not one a school

        // Two tabs at once: one that was set since the other's list was read is kept too.
        $this->assertSame(0, FeePlanner::move($this->next, [2 => ['kind' => 'per_student', 'amount' => 1]]));
        $this->assertEquals(65, FeePlanner::plan(2, self::NEXT)->amount);
        $this->assertNull(SchoolSession::where('organization_id', 2)->first());

        // Again: nothing left to move.
        Livewire::test(SessionPlan::class)->call('openMove')->assertSet('moveIds', [])
            ->set('moveIds', ['1'])->call('move')->assertHasErrors('moveIds');
        $this->assertSame(1, SuperAdminFeeStructure::forOrg(1)->forYear(self::NEXT)->count());
    }

    public function test_moving_goes_on_to_the_session_after_and_takes_a_new_fee_for_all(): void
    {
        $this->perStudent(1, 90);
        SchoolSession::create(['organization_id' => 3, 'academic_session_id' => $this->last->id, 'status' => 'leaving']);

        // From 2027–28, only 2028–29 comes later.
        $page = Livewire::test(SessionPlan::class)->call('openMove')
            ->set('moveFrom', (string) $this->next->id)->assertSet('moveTo', (string) $this->last->id)
            ->assertSet('moveIds', [])                    // nobody has a fee in 2027–28 to carry
            ->set('moveHow', 'new')->set('moveKind', 'monthly')
            ->assertSet('moveIds', ['1', '2']);           // Gamma is not continuing: left unticked
        $page->call('move')->assertHasErrors('moveAmount');
        $page->set('moveAmount', '2000')->assertSee('₹2,000 / month')->call('move')->assertHasNoErrors();

        $this->assertEquals(24000, FeePlanner::plan(1, self::LAST)->total_amount);
        $this->assertSame('2028-04', array_key_first(FeePlanner::plan(2, self::LAST)->period_amounts));
        $this->assertNull(FeePlanner::plan(3, self::LAST));
        $this->assertNull(FeePlanner::plan(1, self::NEXT));

        // Never back into the live session, nor into an earlier one.
        foreach ([$this->live, $this->next] as $to) {
            Livewire::test(SessionPlan::class)->call('openMove')->set('moveFrom', (string) $this->next->id)
                ->set('moveTo', (string) $to->id)->set('moveIds', ['1'])->call('move')->assertHasErrors('moveTo');
        }
        $this->expectException(\DomainException::class);
        FeePlanner::move($this->live, [1 => ['kind' => 'per_student', 'amount' => 1]]);
    }

    // ─── The table ───────────────────────────────────────────────────────────

    public function test_the_tables_figures_are_the_ones_fees_home_and_analytics_show(): void
    {
        $this->perStudent(1, 90);
        $this->pay($this->perStudent(1, 100, self::NEXT), 40, 21);
        FeePlanner::save(2, self::NEXT, ['kind' => 'one_time', 'amount' => 5000]);
        $this->perStudent(3, 10, self::LAST);
        SchoolSession::create(['organization_id' => 2, 'academic_session_id' => $this->next->id, 'status' => 'leaving', 'note' => 'Closing']);

        $this->assertSame([$this->live->id, $this->next->id, $this->last->id], FeePlanner::sessions()->pluck('id')->all());
        $grid = FeePlanner::grid(FeePlanner::sessions());
        foreach ([$this->live, $this->next, $this->last] as $session) {
            $sum = SuperAdminFeeTotals::summary($session->feeYear());
            $this->assertEquals($sum['expected'], $grid['totals'][$session->id]['expected'], $session->name);
            $this->assertEquals($sum['collected'], $grid['totals'][$session->id]['received'], $session->name);
            $this->assertSame($sum['schools'], $grid['totals'][$session->id]['set'], $session->name);
        }
        $this->assertEquals(5200, $grid['totals'][$this->next->id]['expected']);   // 100 × 2 + 5000
        $this->assertEquals(5000, $grid['totals'][$this->next->id]['leaving']);

        Livewire::test(SessionPlan::class)
            ->assertSee('₹5,200')->assertSee('2 of 3 set')->assertSee('₹40 in advance')->assertSee('₹5,000 of it not continuing')
            ->assertSee('Not continuing')->assertSeeHtml('title="Closing"')->assertSee('+ Set fee')
            ->set('search', 'bet')->assertSee('Beta School')->assertDontSee('Alpha School')
            ->assertSee('₹5,200')                                     // the totals are still every school's
            ->set('search', 'nobody')->assertSee('No school matches');

        // Once 2027–28 is live, 2026–27 is no longer a session to plan.
        Carbon::setTestNow('2027-04-01 00:00:00');
        $this->next->makeCurrent();
        $this->assertSame([$this->next->id, $this->last->id], FeePlanner::sessions()->pluck('id')->all());
        $this->assertFalse(FeePlanner::canPlan($this->next->fresh()));
        $this->assertTrue(FeePlanner::canPlan($this->last->fresh()));
    }

    // ─── Who may use it ──────────────────────────────────────────────────────

    public function test_fee_plan_takes_both_session_and_fees(): void
    {
        Livewire::test(SessionPage::class)->assertSee('Fee Plan')->call('setScreen', 'plan')
            ->assertSet('screen', 'plan')->assertSeeHtml('data-fee-plan')->assertSee('Move Schools');

        foreach ([['super-admin.sessions'], ['super-admin.fees'], []] as $permissions) {
            $this->actingAs($this->sub($permissions));
            Livewire::test(SessionPlan::class)->assertForbidden();
        }

        // Session alone: the page as it was, with no chip and no way to the plan.
        $this->actingAs(User::where('email', 'sub1@example.com')->first()->forceFill(['permissions' => ['super-admin.sessions']]));
        Livewire::withQueryParams(['view' => 'plan'])->test(SessionPage::class)
            ->assertSet('screen', 'sessions')->assertDontSee('Fee Plan')->assertDontSeeHtml('data-fee-plan')
            ->call('setScreen', 'plan')->assertSet('screen', 'sessions');

        // Both, but taken away while the page is open: the next click is refused.
        $sub  = $this->sub(['super-admin.sessions', 'super-admin.fees']);
        $this->actingAs($sub);
        $page = Livewire::test(SessionPlan::class)->assertOk();
        $sub->permissions = ['super-admin.sessions'];
        $page->call('openMove')->assertForbidden();
    }

    public function test_a_sub_super_admin_of_one_school_plans_that_school_alone(): void
    {
        $this->perStudent(1, 90);
        $this->perStudent(2, 50);
        SchoolSession::create(['organization_id' => 2, 'academic_session_id' => $this->next->id, 'status' => 'leaving']);

        $sub = $this->sub(['super-admin.sessions', 'super-admin.fees'], 1);
        $this->actingAs($sub);
        (new \ReflectionMethod(EnsureIsSuperAdmin::class, 'applyOrganizationScope'))->invoke(app(EnsureIsSuperAdmin::class), $sub);

        $this->assertSame(0, SchoolSession::count());
        Livewire::test(SessionPlan::class)->assertSee('Alpha School')->assertDontSee('Beta School')
            ->call('open', 2, $this->next->id)->assertSet('orgId', null)
            ->call('openMove')->assertSet('moveIds', ['1'])
            ->set('moveIds', ['1', '2'])->call('move')->assertHasNoErrors();
        FeePlanner::move($this->next, [2 => ['kind' => 'per_student', 'amount' => 1]]);

        $this->assertSame([1], SuperAdminFeeStructure::withoutGlobalScopes()->forYear(self::NEXT)->pluck('organization_id')->all());
    }

    // ─── Sessions that fees are kept under ───────────────────────────────────

    public function test_a_session_with_fees_is_not_deleted_nor_moved_to_another_year(): void
    {
        $this->perStudent(1, 100, self::NEXT);

        $page = Livewire::test(SessionPage::class)->call('confirmDelete', $this->next->id)->assertSet('deleteId', null);
        $page->call('edit', $this->next->id)->set('startsOn', '2030-04-01')->set('endsOn', '2031-03-31')
            ->call('save')->assertHasErrors('startsOn')->assertSee('so it has to start in 2027');
        $this->assertSame('2027-04-01', $this->next->fresh()->starts_on->toDateString());

        // Its days may still move inside the year it starts in.
        $page->set('startsOn', '2027-04-05')->set('endsOn', '2028-03-31')->call('save')->assertHasNoErrors();
        $this->assertSame(self::NEXT, $this->next->fresh()->feeYear());

        // Two sessions can't start in the same year: their fees would be one.
        $page->call('openCreate')->set('startsOn', '2029-04-01')->set('endsOn', '2029-09-30')->set('name', 'Half one')->call('save')->assertHasNoErrors();
        $page->call('openCreate')->set('startsOn', '2029-10-01')->set('endsOn', '2030-03-31')->set('name', 'Half two')
            ->call('save')->assertHasErrors('startsOn')->assertSee('starts in 2029 too');

        // With its fee removed, it is deleted as before.
        FeePlanner::remove(1, self::NEXT);
        $page->call('closePanel')->call('confirmDelete', $this->next->id)->assertSet('deleteId', $this->next->id)->call('delete');
        $this->assertNull($this->next->fresh());
    }

    public function test_the_migration_can_run_twice_and_be_undone(): void
    {
        $migration = require base_path('database/migrations/2026_12_01_180000_create_school_sessions_table.php');
        $migration->up();
        $this->assertTrue(Schema::hasTable('school_sessions'));
        $this->assertTrue(Schema::hasColumn('super_admin_fee_structures', 'pay_from'));

        $migration->down();
        $this->assertFalse(Schema::hasTable('school_sessions'));
        $this->assertFalse(Schema::hasColumn('super_admin_fee_structures', 'pay_from'));

        // Before it has run, a fee is still saved and the app still asks who must pay.
        app()->forgetInstance('superadmin.fee_structures.tracks_pay_from');
        $this->perStudent(1, 90, self::LIVE, 'student');
        FeeAccess::flush();
        $this->assertTrue(FeeAccess::userMustPay(User::find(2)));
    }
}
