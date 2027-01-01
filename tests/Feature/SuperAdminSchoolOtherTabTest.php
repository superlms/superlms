<?php

namespace Tests\Feature;

use App\Livewire\SuperAdmin\Schools;
use App\Models\Organization;
use App\Models\OrganizationPaymentSetting;
use App\Models\User;
use App\Services\SchoolWhatsApp;
use App\Support\CustomFee;
use App\Support\SchoolTools;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Super Admin → Schools → a school → Other: Import, Custom Fee, Second Name &
 * Logo, Biometric, Bank Details, Online Payment, Send Credentials and Delete
 * Fee in the Modules tab's look. A tick turns the tool on (Custom Fee and
 * Biometric after the emailed code, as before) or shows its page; a ticked one
 * has an arrow to its page, an unticked one is its name alone.
 */
class SuperAdminSchoolOtherTabTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('t', 32))]);

        Schema::create('organizations', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->string('mobile_number')->nullable();
            $t->string('state')->nullable(); $t->string('address')->nullable(); $t->string('logo')->nullable();
            $t->boolean('status')->default(true); $t->string('school_code')->nullable(); $t->string('affiliation_no')->nullable();
            $t->string('medium')->nullable(); $t->string('education_board')->nullable(); $t->string('udise_number')->nullable();
            $t->string('serial_number')->nullable(); $t->string('second_name')->nullable(); $t->string('second_logo')->nullable();
            foreach (['bank_name', 'bank_account_no', 'bank_ifsc', 'bank_branch', 'bank_holder_name'] as $c) {
                $t->string($c)->nullable();
            }
            $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->string('password')->nullable(); $t->string('role')->nullable();
            $t->text('permissions')->nullable(); $t->string('mobile_number')->nullable(); $t->unsignedBigInteger('organization_id')->nullable();
            $t->unsignedBigInteger('allowed_organization_id')->nullable(); $t->boolean('is_active')->default(true);
            $t->string('remember_token')->nullable(); $t->timestamps();
        });
        foreach (['student_details', 'teacher_details'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id(); $t->unsignedBigInteger('organization_id'); $t->unsignedBigInteger('user_id')->nullable(); $t->timestamps();
            });
        }
        // What the Import page reads: the school's classes, and its imports.
        Schema::create('standards', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->string('name'); $t->string('code')->nullable();
            $t->string('board')->nullable(); $t->integer('order')->nullable(); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('sections', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id')->nullable(); $t->unsignedBigInteger('standard_id'); $t->string('name');
            $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('exams', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->string('exam_name'); $t->timestamps();
        });
        foreach ([
            '2027_01_01_120000_add_class_ids_to_exams_table',
            '2026_12_21_220000_create_data_imports_tables',
            '2026_05_27_000001_create_module_organization_table',
            '2026_06_17_000001_create_organization_payment_settings_table',
            '2026_10_14_200000_create_whatsapp_messages_tables',
            '2026_10_15_120000_create_custom_fee_tables',
            '2026_10_21_000000_create_biometric_tables',
        ] as $migration) {
            (require base_path("database/migrations/{$migration}.php"))->up();
        }

        DB::table('organizations')->insert(['id' => 1, 'name' => 'Adarsh Satyadev Inter College']);

        $super = new User(['name' => 'Super', 'email' => 'super@example.com']);
        $super->id = 901;
        $super->role = 'super-admin';
        $super->permissions = [];
        $this->actingAs($super);
    }

    private function page()
    {
        return Livewire::test(Schools::class)->call('viewSchoolDetail', 1);
    }

    private function html($page): string
    {
        return html_entity_decode($page->html(), ENT_QUOTES);
    }

    public function test_the_tools_left_their_own_tabs_for_other(): void
    {
        $html = $this->html($this->page());

        foreach (['overview', 'modules', 'other', 'fees', 'students', 'teachers'] as $tab) {
            $this->assertStringContainsString("wire:click=\"setDetailTab('{$tab}')\"", $html, $tab);
        }
        $this->assertDoesNotMatchRegularExpression('/<button wire:click="setDetailTab\(\'(custom_fee|biometric|bank|payment)\'\)"/', $html);

        $page = $this->page()->call('setDetailTab', 'other');
        $html = $this->html($page);
        $this->assertStringContainsString('data-other-tab', $html);
        foreach (SchoolTools::ITEMS as $key => $label) {
            $this->assertStringContainsString('data-other-tool="' . $key . '"', $html, $key);
            $this->assertStringContainsString('>' . $label . '</span>', $html, $label);
        }
        // Nothing ticked yet: names alone, no arrows.
        $this->assertSame(0, substr_count($html, 'data-other-open'));
        $this->assertStringContainsString('0 of 10 on', $html);
    }

    public function test_a_page_opens_only_while_its_tool_is_ticked(): void
    {
        $page = $this->page()->call('setDetailTab', 'bank')->assertSet('detailTab', 'other');
        $this->assertStringNotContainsString('Bank Account Details', $page->html());

        $page->call('toggleOther', 'bank')->assertSet('detailTab', 'other');
        $this->assertTrue(SchoolTools::on(Organization::find(1), 'bank'));
        $html = $this->html($page);
        $this->assertStringContainsString("wire:click=\"setDetailTab('bank')\" title=\"Open Bank Details\"", $html);
        $this->assertStringContainsString('1 of 10 on', $html);

        $page->call('setDetailTab', 'bank')->assertSet('detailTab', 'bank')
            ->assertSee('Bank Account Details')->assertSee('Back to Other', false);
        $this->assertStringContainsString('data-other-page="bank"', $page->html());

        // Unticked: back to Other, the page hidden, the details kept.
        DB::table('organizations')->where('id', 1)->update(['bank_name' => 'SBI']);
        $page->call('toggleOther', 'bank')->assertSet('detailTab', 'other');
        $this->assertFalse(SchoolTools::on(Organization::find(1), 'bank'));
        $this->assertSame('SBI', DB::table('organizations')->value('bank_name'));
    }

    public function test_a_school_with_details_already_saved_has_them_ticked(): void
    {
        DB::table('organizations')->where('id', 1)->update(['bank_name' => 'SBI', 'second_name' => 'Satyadev Public School']);
        OrganizationPaymentSetting::create(['organization_id' => 1, 'gateway' => 'phonepe', 'client_id' => 'M1', 'client_version' => '1', 'env' => 'sandbox', 'is_active' => false]);

        $states = SchoolTools::states(Organization::find(1));
        $this->assertTrue($states['bank']);
        $this->assertTrue($states['second_name']);
        $this->assertTrue($states['payment']);
        $this->assertFalse($states['import']);
        $this->assertFalse($states['fee_delete']);
    }

    public function test_a_page_with_something_working_on_it_is_not_hidden(): void
    {
        OrganizationPaymentSetting::create(['organization_id' => 1, 'gateway' => 'phonepe', 'client_id' => 'M1', 'client_secret' => 's',
            'client_version' => '1', 'env' => 'sandbox', 'is_active' => true]);
        DB::table('organizations')->where('id', 1)->update(['second_name' => 'Satyadev Public School']);

        $page = $this->page()->call('setDetailTab', 'other');
        $page->call('toggleOther', 'payment');
        $page->call('toggleOther', 'second_name');
        $this->assertTrue(SchoolTools::on(Organization::find(1), 'payment'));
        $this->assertTrue(SchoolTools::on(Organization::find(1), 'second_name'));

        // Turned off on its page: then it can be unticked.
        OrganizationPaymentSetting::forOrg(1)->update(['is_active' => false]);
        $page->call('toggleOther', 'payment');
        $this->assertFalse(SchoolTools::on(Organization::find(1), 'payment'));
    }

    public function test_custom_fee_and_biometric_ask_for_the_emailed_code_first(): void
    {
        $page = $this->page()->call('setDetailTab', 'other');

        $page->call('toggleOther', 'custom_fee')->assertSet('showCustomFeeConfirm', true)->assertSet('customFeeStep', 'confirm');
        $this->assertFalse(CustomFee::enabled(1));
        $page->call('cancelCustomFee');

        $page->call('toggleOther', 'biometric')->assertSet('showBiometricConfirm', true);
        $page->call('cancelBiometric');

        // On (as after the code): its arrow opens the Custom Fee page, without the second name now.
        CustomFee::setEnabled(1, true);
        $html = $this->html($page->call('$refresh'));
        $this->assertStringContainsString("wire:click=\"setDetailTab('custom_fee')\" title=\"Open Custom Fee\"", $html);
        $page->call('setDetailTab', 'custom_fee')->assertSet('detailTab', 'custom_fee')->assertSee('Students with a fee')
            ->assertDontSee('Save Second Name');

        // Turned off meanwhile: the page shows Other.
        CustomFee::setEnabled(1, false);
        $this->assertStringContainsString('data-other-tab', $page->call('$refresh')->html());
    }

    public function test_send_credentials_is_the_whatsapp_switch_and_its_arrow_goes_to_messaging(): void
    {
        $page = $this->page()->call('setDetailTab', 'other')->call('toggleOther', 'credentials');
        $this->assertTrue(SchoolWhatsApp::credentialsOn(1));

        $html = $this->html($page);
        $this->assertStringContainsString('href="' . route('super-admin.messaging', ['tab' => 'whatsapp', 'school' => 1]) . '"', $html);
        $this->assertStringContainsString("wire:click.prevent=\"toggleOther('credentials')\"", $html);
        $this->assertStringContainsString('wire:confirm="Turn off Send Credentials for Adarsh Satyadev Inter College?', $html);

        $page->call('toggleOther', 'credentials');
        $this->assertFalse(SchoolWhatsApp::credentialsOn(1));
    }

    public function test_delete_fee_left_modules_for_other(): void
    {
        $page = $this->page();
        $this->assertArrayNotHasKey('fee_delete', $page->instance()->shownModules());
        $this->assertArrayHasKey('fees', $page->instance()->shownModules());

        $page->call('setDetailTab', 'other');
        $this->assertStringContainsString('wire:confirm="Turn on Delete Fee for Adarsh Satyadev Inter College?', $this->html($page));
        $page->call('toggleOther', 'fee_delete');
        $this->assertTrue(Organization::find(1)->hasModule('fee_delete'));
        $this->assertStringContainsString("lmsLoginAsSchool(1, 'fee-payments')", $page->html());

        // The Modules tab's Disable all and Save leave it as the Other tab set it…
        // Save Module Access is dull until a tick differs from what is saved (2026-12-25).
        $page->call('setDetailTab', 'modules');
        $this->assertFalse($page->instance()->modulesChanged());
        $page->call('disableAllModules');
        $this->assertTrue($page->instance()->modulesChanged());
        $page->call('saveModules');
        $this->assertFalse($page->instance()->modulesChanged());
        $this->assertTrue(Organization::find(1)->hasModule('fee_delete'));
        $this->assertFalse(Organization::find(1)->hasModule('fees'));
        // …and Enable all too, the other way round.
        $page->call('toggleOther', 'fee_delete')->call('setDetailTab', 'modules')->call('enableAllModules')->call('saveModules');
        $this->assertFalse(Organization::find(1)->hasModule('fee_delete'));
        $this->assertTrue(Organization::find(1)->hasModule('fees'));
        $this->assertStringNotContainsString('moduleStates.fee_delete', $page->html());
    }

    public function test_multi_exam_is_ticked_here_and_has_no_page(): void
    {
        $page = $this->page()->call('setDetailTab', 'other');
        $this->assertFalse(\App\Support\ExamClasses::on(1));

        $page->call('toggleOther', 'multi_exam');
        $this->assertTrue(\App\Support\ExamClasses::on(1));
        $this->assertSame(0, substr_count($this->html($page), 'data-other-open'));
        $this->assertArrayNotHasKey('sa_multi_exam', $page->instance()->shownModules());

        $page->call('toggleOther', 'multi_exam');
        $this->assertFalse(\App\Support\ExamClasses::on(1));
    }

    public function test_iti_is_ticked_here_and_its_arrow_opens_the_schools_iti(): void
    {
        $page = $this->page()->call('setDetailTab', 'other');
        $this->assertArrayNotHasKey('iti', $page->instance()->shownModules());
        $this->assertFalse(Organization::find(1)->hasModule('iti'));

        $page->call('toggleOther', 'iti');
        $this->assertTrue(Organization::find(1)->hasModule('iti'));
        $this->assertStringContainsString("lmsLoginAsSchool(1, 'iti')", $this->html($page));

        $page->call('toggleOther', 'iti');
        $this->assertFalse(Organization::find(1)->hasModule('iti'));
    }

    public function test_import_is_off_until_ticked_and_its_page_is_the_schools_import(): void
    {
        $page = $this->page()->call('setDetailTab', 'import')->assertSet('detailTab', 'other');
        $this->assertFalse(SchoolTools::importOn(1));

        $page->call('toggleOther', 'import');
        $this->assertTrue(SchoolTools::importOn(1));
        $page->call('setDetailTab', 'import')->assertSet('detailTab', 'import')->assertSeeLivewire('super-admin.school-import');
    }

    public function test_delete_fee_s_arrow_lands_on_the_schools_fee_payments(): void
    {
        $super = User::forceCreate(['name' => 'Super', 'email' => 'super@example.com', 'role' => 'super-admin']);
        User::forceCreate(['name' => 'Admin', 'email' => 'admin@example.com', 'role' => 'admin', 'organization_id' => 1]);
        Auth::guard('superadmin')->login($super);

        $this->post(route('super-admin.school-login', ['organization' => 1]), ['to' => 'fee-payments'])
            ->assertRedirect(route('admin.fee', ['organization' => 1, 'activeTab' => 'payments']));
        $this->assertSame(route('admin.home', ['organization' => 1]), session('school-login')['url']);

        // As before without it: the school's home.
        $this->post(route('super-admin.school-login', ['organization' => 1]))->assertRedirect(route('admin.home', ['organization' => 1]));
        $this->post(route('super-admin.school-login', ['organization' => 1]), ['to' => 'https://example.com'])
            ->assertRedirect(route('admin.home', ['organization' => 1]));
    }
}
