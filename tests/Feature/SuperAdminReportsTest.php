<?php

namespace Tests\Feature;

use App\Livewire\Components\NavBar;
use App\Livewire\SuperAdmin\Reports;
use App\Livewire\SuperAdmin\Schools;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Super Admin Reports: revenue is the money received each day (receipts — an
 * Amount Received for many students is one row, part payments included),
 * Credit is gone from Reports and the page search, Today's figures are not
 * greyed out, and the month list runs April 2026 → this month.
 */
class SuperAdminReportsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('r', 32))]);
        Carbon::setTestNow('2026-10-12 10:45:00');

        Schema::create('organizations', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('super_admin_fee_structures', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('organization_id');
            $t->string('fee_type')->default('per_student');
            $t->string('academic_year')->default('2026-2027');
            $t->timestamps();
        });
        (require base_path('database/migrations/2026_10_12_100000_create_super_admin_fee_receipts_table.php'))->up();

        DB::table('organizations')->insert(['id' => 9, 'name' => 'ADARSH SATYADEV INTER COLLEGE']);
        DB::table('super_admin_fee_structures')->insert(['id' => 3, 'organization_id' => 9]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function signIn(): void
    {
        $user = new User(['name' => 'Super', 'email' => 'super@example.com']);
        $user->id = 1;
        $user->role = 'super-admin';
        $this->actingAs($user);
    }

    private function receipt(float $amount, string $date, array $more = []): void
    {
        DB::table('super_admin_fee_receipts')->insert($more + [
            'organization_id' => 9, 'super_admin_fee_structure_id' => 3, 'amount' => $amount,
            'academic_year' => '2026-2027', 'payment_mode' => 'cash', 'payment_date' => $date,
            'label' => '215 students', 'items' => 215, 'receipt_number' => 'SARC-9-2026-00180 – SARC-9-2026-00394',
            'created_at' => $date . ' 10:39:00',
        ]);
    }

    public function test_revenue_is_the_money_received_and_one_amount_is_one_row(): void
    {
        $this->receipt(15000, '2026-10-12');                          // 214 paid + 1 part paid: all of it
        $this->receipt(500, '2026-10-03', ['label' => 'Apr 2026', 'items' => 1]);
        $this->receipt(-20, '2026-10-12', ['label' => 'Zoya', 'items' => 1, 'created_at' => '2026-10-12 11:00:00']);

        $page = Livewire::test(Reports::class);
        $this->assertEquals(14980, $page->get('today')['revenue']);
        $this->assertEquals(15480, $page->get('totals')['revenue']);
        $this->assertEquals(15480, $page->get('snapshot')['revenue']);

        $page->call('openDetail', '2026-10-12', 'revenue');
        $rows = $page->get('detailRows');
        $this->assertCount(2, $rows);
        $this->assertSame('ADARSH SATYADEV INTER COLLEGE', $rows[1]['title']);
        $this->assertSame('Cash · 215 students', $rows[1]['subtitle']);
        $this->assertSame('SARC-9-2026-00180 – SARC-9-2026-00394', $rows[1]['meta']);
        $this->assertEquals(15000, $rows[1]['amount']);
        $this->assertSame('10:39 AM', $rows[1]['time']);
    }

    public function test_one_amount_received_shows_its_full_sum(): void
    {
        $this->receipt(15000, '2026-10-12');

        $page = Livewire::test(Reports::class);
        $this->assertEquals(15000, $page->get('today')['revenue']);
        $this->assertStringContainsString('₹15,000', $page->html());
    }

    public function test_credit_is_gone_from_reports(): void
    {
        $page = Livewire::test(Reports::class);

        $this->assertArrayNotHasKey('credit', $page->get('today'));
        $this->assertArrayNotHasKey('credit', $page->get('snapshot'));
        $this->assertArrayNotHasKey('credit', $page->get('totals'));
        $this->assertStringNotContainsString('Credit', strip_tags($page->html()));

        // Its drill-down no longer opens.
        $page->call('openDetail', '2026-10-12', 'credit')->assertSet('detailOpen', false);
    }

    public function test_todays_figures_are_not_greyed_out(): void
    {
        $html = Livewire::test(Reports::class)->html();

        // Since 2026-11-19 today is one table (Today · Yesterday · Change).
        $today = substr($html, strpos($html, 'data-rp-today'), strpos($html, 'data-rp-month') - strpos($html, 'data-rp-today'));
        $this->assertStringContainsString('New Students', $today);
        $this->assertStringNotContainsString('text-gray-300', $today);
    }

    public function test_the_day_by_day_month_filter_runs_from_april_2026_to_this_month(): void
    {
        $page = Livewire::test(Reports::class);

        $this->assertSame(
            ['2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10'],
            array_keys($page->get('monthOptions'))
        );
        $this->assertSame('2026-10', $page->get('selectedMonth'));
        $this->assertStringContainsString('aria-label="Day by day month"', $page->html());

        $this->receipt(700, '2026-08-14');
        $page->call('setMonth', '2026-08');
        $this->assertSame('2026-08', $page->get('selectedMonth'));
        $this->assertCount(31, $page->get('rows'));
        $this->assertEquals(700, $page->get('totals')['revenue']);

        // A month outside the list is ignored.
        $page->call('setMonth', '2026-11')->assertSet('selectedMonth', '2026-08');

        // A reload puts the month back through this hook: its figures come with it.
        $back = Livewire::test(Reports::class)->set('selectedMonth', '2026-08');
        $this->assertEquals([700, 31], [$back->get('totals')['revenue'], count($back->get('rows'))]);
        $this->assertEquals(700, $back->get('details')['revenue']['now']['amount']);
        $this->assertSame('2026-10', $back->set('selectedMonth', 'nonsense')->get('selectedMonth'));

        // Later on the list carries on past March.
        Carbon::setTestNow('2027-05-02 09:00:00');
        $this->assertSame('2027-05', array_key_last(Livewire::test(Reports::class)->get('monthOptions')));
        $this->assertSame('2026-04', array_key_first(Livewire::test(Reports::class)->get('monthOptions')));
    }

    public function test_the_month_is_set_against_the_same_days_of_the_month_before_and_broken_down(): void
    {
        $this->receipt(15000, '2026-10-12');
        $this->receipt(500, '2026-10-01', ['payment_mode' => 'upi', 'label' => 'Apr 2026', 'items' => 1]);
        $this->receipt(4000, '2026-09-05');   // within 1–12 Sep: counted
        $this->receipt(9000, '2026-09-20');   // after the 12th: not

        $page = Livewire::test(Reports::class);

        $this->assertSame('vs 1–12 Sep', $page->get('compareLabel'));
        $this->assertEquals(4000, $page->get('prevTotals')['revenue']);
        $this->assertEquals(15500, $page->get('totals')['revenue']);   // the 1st counts too

        $b = $page->get('breakdowns');
        $this->assertSame('ADARSH SATYADEV INTER COLLEGE', $b['revenueBySchool'][0]['name']);
        $this->assertEquals(15500, $b['revenueBySchool'][0]['value']);
        $this->assertSame(2, $b['revenueBySchool'][0]['count']);
        $this->assertSame(['Cash', 'UPI'], array_column($b['revenueByMode'], 'label'));
        $this->assertSame(2, $b['counts']['receipts']);

        $stats = $page->get('monthStats');
        $this->assertSame('2026-10-12', $stats['bestRevenue']['date']);
        $this->assertSame(12, $stats['daysGone']);
        $this->assertSame(2, $stats['activeDays']);

        $text = strip_tags($page->html());
        foreach (['Oct 2026 in Figures', 'Days with activity', 'Best revenue day', 'Platform Revenue · Day by Day', 'Revenue by School',
                  'Fees by Payment Mode', 'Revenue by Payment Mode', 'Registrations · Day by Day', 'Who Joined', 'Support Tickets',
                  'Website Enquiries', 'All time', 'Day by Day'] as $part) {
            $this->assertStringContainsString($part, $text);
        }

        // A past month is set against the whole month before it.
        $page->call('setMonth', '2026-09');
        $this->assertSame('vs Aug 2026', $page->get('compareLabel'));
        $this->assertEquals(13000, $page->get('totals')['revenue']);
    }

    public function test_today_says_how_it_stands_against_yesterday(): void
    {
        $this->receipt(500, '2026-10-11');
        $this->receipt(15000, '2026-10-12');

        $page = Livewire::test(Reports::class);
        $this->assertEquals(500, $page->get('yesterday')['revenue']);
        $text = preg_replace('/\s+/', ' ', strip_tags($page->html()));
        // Today's table: the figure, yesterday's, and the change.
        $this->assertStringContainsString('Platform Revenue ₹15,000 ₹500 +₹14,500', $text);
        $this->assertStringContainsString('New Students 0 0 Same', $text);
    }

    public function test_each_section_has_its_deeper_figures(): void
    {
        Schema::create('website_demos', function (Blueprint $t) {
            $t->id();
            foreach (['full_name', 'school_name', 'phone', 'city', 'no_of_students', 'status'] as $c) {
                $t->string($c)->nullable();
            }
            $t->timestamps();
        });
        Schema::create('contact_super_admins', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('organization_id');
            $t->string('topic')->nullable();
            $t->text('admin_query')->nullable();
            $t->boolean('super_admin_reply')->default(false);
            $t->timestamps();
        });
        $this->receipt(15000, '2026-10-12');
        $this->receipt(5000, '2026-10-01');
        $this->receipt(4000, '2026-09-05');
        $this->receipt(9000, '2026-09-20');   // past the 12th: in September's bar, not in the comparison
        DB::table('website_demos')->insert(['full_name' => 'Ravi Kumar', 'school_name' => 'Sunrise', 'phone' => '9000000001', 'city' => 'agra', 'status' => 'booked', 'created_at' => '2026-10-05 10:00:00']);
        DB::table('website_demos')->insert(['full_name' => 'Neha', 'city' => 'Agra ', 'status' => null, 'created_at' => '2026-10-06 10:00:00']);
        // Waiting since August, answered in October.
        DB::table('contact_super_admins')->insert(['organization_id' => 9, 'topic' => 'fee_receipt', 'admin_query' => 'Logo is missing', 'created_at' => '2026-08-13 09:00:00']);
        DB::table('contact_super_admins')->insert(['organization_id' => 9, 'topic' => 'x', 'super_admin_reply' => true, 'created_at' => '2026-10-03 09:00:00']);

        $page = Livewire::test(Reports::class);
        $d    = $page->get('details');

        $this->assertEquals([20000, 2, 10000, 1, 15000], array_values($d['revenue']['now']));
        $this->assertEquals([4000, 1, 4000, 1, 4000], array_values($d['revenue']['before']));
        $this->assertSame(['2026-05', '2026-10'], [$d['months'][0]['key'], $d['months'][5]['key']]);
        $this->assertEquals([13000, 20000], [$d['months'][4]['revenue'], $d['months'][5]['revenue']]);
        $this->assertSame(['1–7 Oct', '8–12 Oct'], array_column($d['weeks'], 'label'));
        $this->assertEquals([5000, 15000], array_column($d['weeks'], 'revenue'));
        $this->assertEquals([15000, 0, 0, 5000, 0, 0, 0], array_column($d['weekdays'], 'revenue'));   // Mon 12, Thu 1
        $this->assertSame('Per Student', $d['revenue']['plans'][0]['name']);
        $this->assertEquals([20000, 33000, '12 Oct 2026'], [$d['schools'][0]['revenue'], $d['schools'][0]['paidAll'], $d['schools'][0]['lastPaid']]);
        $this->assertSame([1, 1, 2, 1], [$d['support']['now']['tickets'], $d['support']['now']['replied'], $d['support']['now']['demos'], $d['support']['now']['booked']]);
        $this->assertSame([1, 60], [$d['support']['open'], $d['support']['waiting'][0]['days']]);
        $this->assertSame([['name' => 'Agra', 'value' => 2.0, 'count' => 2]], $d['support']['cities']);
        $this->assertSame(['Neha', 'Ravi Kumar'], array_column($d['support']['latest'], 'who'));

        $text = preg_replace('/\s+/', ' ', strip_tags($page->html()));
        foreach (['Month by Month', 'Week by Week', 'School by School', 'Fees in Short', 'Fees by Class', 'Latest Payments', 'Revenue in Short', 'What Each School Has Paid',
                  'Latest Receipts', 'Boys and Girls', 'Schools and Their People', 'Latest to Join', 'Tickets Waiting for a Reply', 'Demo Requests by City', 'Latest Enquiries',
                  'Fee Receipt Logo is missing 13 Aug 2026 60 days'] as $part) {
            $this->assertStringContainsString($part, $text);
        }
        // Off since 2026-12-27: the header's date and the line over the headline figures.
        foreach (['Month to date', 'Click a figure for its full detail'] as $gone) {
            $this->assertStringNotContainsString($gone, $text);
        }
        $this->assertMatchesRegularExpression('#<h1>Reports</h1>\s*</div>#', $page->html());

        // The first month: the months after it stand beside it.
        $page->call('setMonth', '2026-04');
        $this->assertSame(['2026-04', '2026-09'], [$page->get('details')['months'][0]['key'], $page->get('details')['months'][5]['key']]);
    }

    public function test_the_month_downloads_as_a_csv(): void
    {
        $this->receipt(15000, '2026-10-12');

        Livewire::test(Reports::class)
            ->call('exportCsv')
            ->assertFileDownloaded('superlms-report-2026-10.csv');
    }

    public function test_the_page_search_does_not_find_credit(): void
    {
        $this->signIn();
        $nav = new NavBar();

        $nav->search = 'cred';
        $nav->updatedSearch();
        $this->assertSame([], $nav->searchResults);

        $nav->search = 'Fee';
        $nav->updatedSearch();
        $this->assertContains('Fees', array_column($nav->searchResults, 'title'));
    }

    public function test_the_add_school_form_is_in_the_add_student_look(): void
    {
        $this->signIn();
        Schema::create('teacher_details', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('organization_id');
            $t->timestamps();
        });
        Schema::create('student_details', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('organization_id');
            $t->timestamps();
        });
        Schema::table('organizations', function (Blueprint $t) {
            foreach (['email', 'mobile_number', 'education_board', 'medium', 'logo', 'school_code', 'status'] as $c) {
                $t->string($c)->nullable();
            }
        });

        $page = Livewire::test(Schools::class)->call('openModal');
        $text = preg_replace('/\s+/', ' ', strip_tags($page->html()));

        $this->assertStringContainsString('New School Step 1 of 2 · a login password is generated and emailed to the school on save', $text);
        foreach (['School Logo', 'School Name', 'School Code', 'Email', 'Mobile', 'Education Board', 'Medium', 'State',
                  'Serial Number', 'Affiliation No', 'UDISE Number', 'Address', 'Cancel', 'Next: Select Modules →'] as $field) {
            $this->assertStringContainsString($field, $text);
        }
        // The Add Student form's inputs and dark save button.
        $this->assertStringContainsString('px-3.5 py-2.5 border border-gray-300 rounded-md', $page->html());
        $this->assertStringContainsString('bg-gray-900 hover:bg-gray-800', $page->html());
    }
}
