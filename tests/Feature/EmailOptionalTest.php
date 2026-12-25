<?php

namespace Tests\Feature;

use App\Http\Controllers\v1\AdminTeacherController;
use App\Livewire\Admin\Teacher as AdminTeacher;
use App\Livewire\SuperAdmin\Student as SuperStudent;
use App\Livewire\SuperAdmin\Teacher as SuperTeacher;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Adding or editing a student or teacher without an email (2026-12-25): they
 * sign in with the admission number or username, so none is asked for. The
 * account keeps '' (users.email takes no NULL), and no mail is sent.
 */
class EmailOptionalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
        Http::fake();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('k', 32)),
            'services.zeptomail.student_password_template_key' => 'S', 'services.zeptomail.teacher_password_template_key' => 'T']);

        // The admission serial is read with MySQL's RIGHT().
        DB::connection()->getPdo()->sqliteCreateFunction('RIGHT', fn ($v, $n) => substr((string) $v, -$n), 2);

        Schema::create('organizations', function (Blueprint $t) {
            $t->id(); $t->string('name')->nullable(); $t->string('school_code')->nullable(); $t->string('code')->nullable();
            $t->string('education_board')->nullable(); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('school_infos', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id')->nullable(); $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email');   // no NULL, as on the live database
            foreach (['username', 'previous_username', 'password', 'mobile_number', 'image', 'role', 'gender', 'permissions'] as $c) {
                $t->string($c)->nullable();
            }
            $t->date('dob')->nullable(); $t->boolean('is_active')->default(true);
            $t->unsignedBigInteger('organization_id')->nullable(); $t->timestamps();
        });
        Schema::create('teacher_details', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id'); $t->unsignedBigInteger('organization_id');
            foreach (['employee_id', 'qualification', 'phone', 'address', 'city', 'state', 'pincode', 'emergency_contact'] as $c) {
                $t->string($c)->nullable();
            }
            $t->date('date_of_joining')->nullable(); $t->timestamps();
        });
        Schema::create('student_details', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('user_id')->nullable(); $t->unsignedBigInteger('organization_id')->nullable();
            $t->unsignedBigInteger('standard_id')->nullable(); $t->unsignedBigInteger('section_id')->nullable();
            foreach (['full_name', 'father_name', 'mother_name', 'email', 'gender', 'religion', 'phone', 'local_address', 'permanent_address', 'state', 'city',
                'pincode', 'aadhar_no', 'board', 'admission_no', 'roll_no', 'appar_id', 'registration_number', 'pen_no'] as $c) {
                $t->string($c)->nullable();
            }
            $t->date('dob')->nullable(); $t->date('date_of_admission')->nullable(); $t->boolean('transportation_required')->default(false);
            $t->softDeletes(); $t->timestamps();
        });
        Schema::create('standards', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id')->nullable(); $t->string('name')->nullable(); $t->string('board')->nullable();
            $t->integer('order')->nullable(); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('sections', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id')->nullable(); $t->unsignedBigInteger('standard_id')->nullable(); $t->string('name')->nullable(); $t->timestamps();
        });
        Schema::create('transportations', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id')->nullable(); $t->string('route_name')->nullable(); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('transportation_students', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id')->nullable(); $t->unsignedBigInteger('transportation_id'); $t->unsignedBigInteger('student_detail_id'); $t->timestamps();
        });
        foreach (['assign_teacher_standards', 'teacher_subjects', 'teacher_sections', 'teacher_attendances'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id(); $t->unsignedBigInteger('organization_id')->nullable(); $t->unsignedBigInteger('teacher_detail_id')->nullable(); $t->unsignedBigInteger('standard_id')->nullable();
                $t->unsignedBigInteger('section_id')->nullable(); $t->unsignedBigInteger('subject_id')->nullable(); $t->integer('status')->nullable(); $t->date('date')->nullable(); $t->timestamps();
            });
        }

        DB::table('organizations')->insert(['id' => 4, 'name' => 'Tappal School', 'school_code' => 'TDS', 'code' => 'TDS']);
        DB::table('standards')->insert(['id' => 1, 'organization_id' => 4, 'name' => 'Class 1']);
        DB::table('sections')->insert(['id' => 1, 'organization_id' => 4, 'standard_id' => 1, 'name' => 'A']);
    }

    private function actAs(string $role): void
    {
        $u = new User(['name' => 'Head', 'email' => 'head@example.com']);
        $u->id = 900;
        $u->organization_id = 4;
        $u->role = $role;
        $this->actingAs($u);
    }

    private const TEACHER = ['Name' => 'Meera Rao', 'Mobile' => '9876543210', 'Dob' => '1990-04-12', 'Gender' => 'female', 'EmployeeId' => 'E1',
        'DateOfJoining' => '2024-04-01', 'Qualification' => 'BEd', 'Address' => 'Main Road', 'Pincode' => '202165', 'EmergencyContact' => '9876543211'];

    private function fill($page, string $prefix, array $values)
    {
        foreach ($values as $k => $v) {
            $page->set($prefix . $k, $v);
        }

        return $page;
    }

    public function test_the_super_admin_adds_and_edits_a_teacher_without_an_email(): void
    {
        $this->actAs('super-admin');
        $this->fill(Livewire::test(SuperTeacher::class), 'add', ['OrgId' => 4] + self::TEACHER)->call('saveNewTeacher')->assertHasNoErrors();

        $user = User::where('role', 'teacher')->sole();
        $this->assertSame(['', 'meera@tds'], [$user->email, $user->username]);

        // One who had an email can have it taken off; a wrong one is still refused.
        $user->update(['email' => 'old@example.com']);
        $detail = DB::table('teacher_details')->value('id');
        $page = $this->fill(Livewire::test(SuperTeacher::class)->set('editDetailId', $detail)->set('editUserId', $user->id), 'edit', ['OrgId' => 4] + self::TEACHER);
        $page->set('editEmail', 'nonsense')->call('saveEditTeacher')->assertHasErrors('editEmail');
        $page->set('editEmail', ' ')->call('saveEditTeacher')->assertHasNoErrors();
        $this->assertSame('', $user->fresh()->email);
        Http::assertNothingSent();
    }

    public function test_the_super_admin_adds_a_student_without_an_email(): void
    {
        $this->actAs('super-admin');
        $this->fill(Livewire::test(SuperStudent::class), 'add', ['OrgId' => 4, 'Name' => 'Ravi', 'Mobile' => '9876543210', 'Gender' => 'male', 'Dob' => '2015-01-01',
            'FatherName' => 'Mohan', 'StandardId' => 1, 'SectionId' => 1])->call('saveNewStudent')->assertHasNoErrors();

        $this->assertSame('', User::where('role', 'user')->sole()->email);
        $row = DB::table('student_details')->first();
        $this->assertNull($row->email);
        $this->assertNotEmpty($row->admission_no);
        Http::assertNothingSent();
    }

    public function test_the_school_admin_adds_teachers_without_an_email_on_the_panel_and_in_the_app(): void
    {
        $this->actAs('admin');
        $page = Livewire::test(AdminTeacher::class);
        foreach (['teacherName' => 'Meera Rao', 'teacherUsername' => 'meera@tds', 'teacherMobile' => '9876543210', 'dob' => '1990-04-12', 'teacherGender' => 'female',
            'employeeId' => 'E1', 'qualification' => 'BEd', 'address' => 'Main Road', 'pincode' => '202165'] as $k => $v) {
            $page->set($k, $v);
        }
        $page->call('onSave')->assertHasNoErrors();
        $this->assertSame('', User::where('username', 'meera@tds')->sole()->email);

        $res = app(AdminTeacherController::class)->store(Request::create('/', 'POST', ['name' => 'Asha Devi', 'email' => null, 'mobile' => '9876543212', 'dob' => '1991-01-01',
            'gender' => 'female', 'employee_id' => 'E2', 'qualification' => 'BEd', 'address' => 'Main Road', 'pincode' => '202165', 'is_active' => 1]));
        $this->assertSame(200, $res->getStatusCode(), json_encode($res->getData(true)));
        $this->assertSame('', User::where('username', 'asha@tds')->sole()->email);
        Http::assertNothingSent();
    }
}
