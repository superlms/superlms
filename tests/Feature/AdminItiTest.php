<?php

namespace Tests\Feature;

use App\Livewire\Admin\Iti;
use App\Livewire\Admin\More;
use App\Models\Admin\Iti\ItiFeePayment;
use App\Models\Admin\Iti\ItiInstitute;
use App\Models\Admin\Iti\ItiStudent;
use App\Models\Admin\Iti\ItiTrade;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Admin → More → ITI: master data, students, fees with receipts, analytics; only where the Super Admin ticked it. */
class AdminItiTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('i', 32))]);
        Storage::fake('s3');
        $this->withoutVite();
        (new \ReflectionProperty(Organization::class, 'moduleTableExists'))->setValue(null, null);

        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->string('role')->nullable();
            $t->unsignedBigInteger('organization_id')->nullable(); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('organizations', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->string('mobile_number')->nullable();
            $t->text('address')->nullable(); $t->text('logo')->nullable(); $t->timestamps();
        });
        Schema::create('school_infos', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->string('website_url')->nullable(); $t->timestamps();
        });
        (require base_path('database/migrations/2026_05_27_000001_create_module_organization_table.php'))->up();
        (require base_path('database/migrations/2026_12_25_180000_create_iti_tables.php'))->up();

        DB::table('organizations')->insert([['id' => 6, 'name' => 'Sunrise School', 'address' => 'Kota'], ['id' => 7, 'name' => 'Other School', 'address' => null]]);
        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Admin', 'role' => 'admin', 'organization_id' => 6],
            ['id' => 2, 'name' => 'Other', 'role' => 'admin', 'organization_id' => 7],
        ]);
        $this->module(6, 'iti');
        $this->module(7, 'iti');
        $this->actingAs(User::find(1));
        $this->actingAs(User::find(1), 'admin');
    }

    private function module(int $org, string $key, bool $on = true): void
    {
        DB::table('module_organization')->updateOrInsert(['organization_id' => $org, 'module_key' => $key], ['enabled' => $on]);
    }

    private function master(int $org = 6): ItiInstitute
    {
        $iti = ItiInstitute::create(['organization_id' => $org, 'name' => 'Sunrise Private ITI', 'code' => 'PR09']);
        $iti->trades()->create(['organization_id' => $org, 'name' => 'Electrician', 'years' => 2, 'first_year_fee' => 20000, 'second_year_fee' => 15000]);
        $iti->trades()->create(['organization_id' => $org, 'name' => 'Fitter', 'years' => 2, 'first_year_fee' => 18000, 'second_year_fee' => 12000]);

        return $iti;
    }

    private function add(array $with = [])
    {
        $page = Livewire::test(Iti::class)->call('showTab', 'students')->call('openAdd');
        foreach ($with + ['name' => 'Ravi Kumar', 'fatherName' => 'Mohan', 'motherName' => 'Sita', 'mobile' => '9876543210',
            'tradeId' => (string) ItiTrade::where('name', 'Electrician')->value('id')] as $k => $v) {
            $page->set($k, $v);
        }

        return $page->call('saveStudent');
    }

    public function test_only_a_school_it_is_ticked_for_has_it(): void
    {
        $this->assertContains('ITI', array_column(Livewire::test(More::class)->get('items'), 'title'));
        $this->get(route('admin.iti', ['organization' => 6]))->assertOk()->assertSee('Master Data');

        $this->module(6, 'iti', false);
        $this->actingAs(User::find(1)->fresh());
        $this->actingAs(User::find(1)->fresh(), 'admin');
        $this->assertNotContains('ITI', array_column(Livewire::test(More::class)->get('items'), 'title'));
        $this->get(route('admin.iti', ['organization' => 6]))->assertForbidden();
        Livewire::test(Iti::class)->assertForbidden();

        DB::table('module_organization')->delete();
        $this->assertFalse(Organization::find(6)->hasModule('iti'));
    }

    public function test_master_data_is_added_and_edited(): void
    {
        $page = Livewire::test(Iti::class)->call('showTab', 'master')->call('openMaster')->assertSee('Trades and Fees');
        $this->assertSame(['Electrician', 'Fitter'], array_column($page->get('tradeRows'), 'name'));

        $page->call('saveMaster')->assertHasErrors(['itiName', 'tradeRows.0.fee1', 'tradeRows.1.fee2']);
        $page->set('itiName', 'Sunrise ITI')->set('itiCode', 'PR09')->set('logo', UploadedFile::fake()->image('logo.png'))
            ->set('tradeRows.0.fee1', '20000')->set('tradeRows.0.fee2', '15000')
            ->set('tradeRows.1.years', '1')->set('tradeRows.1.fee1', '18000')
            ->call('saveMaster')->assertHasNoErrors()->assertSet('masterOpen', false)->assertSee('Sunrise ITI')->assertSee('PR09');

        $iti = ItiInstitute::with('trades')->sole();
        $this->assertNotNull($iti->logo);
        $this->assertSame([2, 1], $iti->trades->pluck('years')->all());

        // A trade with students stays; one without goes.
        $this->add();
        $page->call('openMaster', $iti->id)->call('removeTrade', 0)->assertHasErrors('tradeRows.0.name')
            ->call('removeTrade', 1)->set('itiName', 'New Name')->call('saveMaster')->assertHasNoErrors();
        $this->assertSame(['Electrician'], ItiTrade::pluck('name')->all());
        $this->assertSame('New Name', $iti->fresh()->name);
        $page->call('confirmDeleteIti', $iti->id)->call('deleteIti');
        $this->assertSame(1, ItiInstitute::count());
    }

    public function test_a_student_is_added_with_every_detail_and_charged_for_the_year(): void
    {
        $this->master();
        $this->add(['mobile' => ''])->assertHasErrors('mobile');
        $this->add(['aadhaarNo' => '1234'])->assertHasErrors('aadhaarNo');
        $this->add(['dob' => '2008-04-02', 'gender' => 'Male', 'caste' => 'OBC', 'state' => 'Uttar Pradesh', 'district' => 'Aligarh',
            'aadhaarNo' => '1234 5678 9012', 'pnrNo' => 'PNR77', 'registrationNo' => 'R1', 'photo' => UploadedFile::fake()->image('p.jpg'), 'year' => '1'])
            ->assertHasNoErrors()->assertSee('Ravi Kumar')->assertSee('PNR77');

        $s = ItiStudent::sole();
        $this->assertSame(['123456789012', 'PNR77', 'OBC', 'Uttar Pradesh', 'Aligarh'], [$s->aadhaar_no, $s->pnr_no, $s->caste, $s->state, $s->district]);
        $this->assertNotNull($s->image);
        $this->assertSame([1 => 20000.0], array_map(fn ($y) => $y['fee'], $s->ledger()));

        $this->add(['registrationNo' => 'R1'])->assertHasErrors('registrationNo');
        Livewire::test(Iti::class)->call('showTab', 'students')->set('search', 'PNR77')->assertSee('Ravi Kumar')
            ->set('search', 'zzz')->assertDontSee('Ravi Kumar')->call('clearFilters')
            ->call('view', $s->id)->assertSee('1234 5678 9012')->assertSee('Aligarh, Uttar Pradesh');
    }

    public function test_the_second_year_adds_its_fee_and_a_changed_fee_reaches_only_that_years_students(): void
    {
        $iti = $this->master();
        $this->add(['name' => 'Mover']);
        $this->add(['name' => 'Stayer']);
        $this->add(['name' => 'Mistake']);
        [$mover, $stayer, $mistake] = ItiStudent::orderBy('id')->get()->all();

        Livewire::test(Iti::class)->call('openEdit', $mover->id)->set('year', '2')->assertSee('Keep the 1st year fee')->call('saveStudent')->assertHasNoErrors();
        Livewire::test(Iti::class)->call('openEdit', $mistake->id)->set('year', '2')->set('keepFirstYear', false)->call('saveStudent');
        $this->assertSame([1, 2], array_keys($mover->ledger()));
        $this->assertSame([2], array_keys($mistake->ledger()));

        Livewire::test(Iti::class)->call('openMaster', $iti->id)->set('tradeRows.0.fee1', '25000')->call('saveMaster')->assertHasNoErrors();
        $this->assertSame(25000.0, $stayer->ledger()[1]['fee']);
        $this->assertSame(20000.0, $mover->ledger()[1]['fee']);

        // Put in the other trade: this year is charged at its fee.
        Livewire::test(Iti::class)->call('openEdit', $stayer->id)->set('tradeId', (string) ItiTrade::where('name', 'Fitter')->value('id'))->call('saveStudent')->assertHasNoErrors();
        $this->assertSame(18000.0, $stayer->ledger()[1]['fee']);
    }

    public function test_fee_is_taken_with_a_receipt_and_never_more_than_is_due(): void
    {
        $this->master();
        $this->add();
        $s = ItiStudent::sole();

        $page = Livewire::test(Iti::class)->call('showTab', 'fees')->set('filterFee', 'none')->assertSee('Ravi Kumar')
            ->call('openPay', $s->id)->assertSet('payAmount', '20000')->assertSet('payCollectedBy', 'Admin')
            ->set('payAmount', '20001')->call('savePayment')->assertHasErrors('payAmount')
            ->set('payAmount', '5000')->set('payMode', 'upi')->call('savePayment')->assertHasNoErrors()
            ->assertSee('Print Receipt')->assertSet('payAmount', '15000');
        $first = ItiFeePayment::sole();
        $this->assertSame('ITI-6-' . date('Y') . '-00001', $first->receipt_number);
        $page->call('savePayment')->assertHasNoErrors()->assertSee('Nothing is due from this student.');
        $page->set('payAmount', '1')->call('savePayment')->assertHasErrors('payAmount');
        $page->call('closePay')->set('filterFee', 'due')->assertDontSee('Ravi Kumar')->set('filterFee', 'paid')->assertSee('Ravi Kumar');

        $this->get(route('admin.iti.receipt', ['organization' => 6, 'id' => $first->id]))->assertOk()
            ->assertSee('Sunrise Private ITI')->assertSee('PR09')->assertSee('Electrician')->assertSee('15,000.00')->assertSee('Five Thousand');

        // Its receipts keep the student; a payment goes only where Delete Fee is on.
        $page->call('confirmDelete', $s->id)->call('deleteStudent');
        $page->call('askDeletePayment', $first->id)->call('deletePayment');
        $this->assertSame([1, 2], [ItiStudent::count(), ItiFeePayment::count()]);
        $this->module(6, 'fee_delete');
        Livewire::test(Iti::class)->call('openPay', $s->id)->call('askDeletePayment', $first->id)->call('deletePayment')->assertSet('payAmount', '5000');
        $this->assertSame(1, ItiFeePayment::count());

        Livewire::test(Iti::class)->assertViewHas('stats', fn ($a) => $a['total'] === 1 && $a['years'][1]['students'] === 1
            && $a['fee'] == 20000 && $a['collected'] == 15000 && $a['balance'] == 5000 && $a['thisMonth'] == 15000
            && $a['standing'] === ['full' => 0, 'part' => 1, 'none' => 0])->assertSee('Fee by Year');
    }

    public function test_another_schools_iti_is_out_of_reach(): void
    {
        $theirs = $this->master(7);
        $s = ItiStudent::create(['organization_id' => 7, 'iti_institute_id' => $theirs->id, 'iti_trade_id' => $theirs->trades[0]->id,
            'year' => 1, 'name' => 'Secret Student', 'father_name' => 'F', 'mother_name' => 'M']);
        $s->charge(1, 100);
        $p = ItiFeePayment::create(['organization_id' => 7, 'iti_student_id' => $s->id, 'year' => 1, 'amount' => 10, 'payment_date' => now()->toDateString()]);

        Livewire::test(Iti::class)->call('showTab', 'students')->assertDontSee('Secret Student')
            ->call('view', $s->id)->assertDontSee('Secret Student')->call('openPay', $s->id)->assertSet('payStudentId', null)
            ->call('openEdit', $s->id)->assertSet('formOpen', false)->call('confirmDelete', $s->id)->call('deleteStudent')
            ->call('openMaster', $theirs->id)->assertSet('masterOpen', false);
        $this->add(['instituteId' => (string) $theirs->id, 'tradeId' => (string) $theirs->trades[0]->id])->assertHasErrors(['instituteId', 'tradeId']);
        $this->get(route('admin.iti.receipt', ['organization' => 6, 'id' => $p->id]))->assertNotFound();
        $this->assertSame(1, ItiStudent::count());
    }
}
