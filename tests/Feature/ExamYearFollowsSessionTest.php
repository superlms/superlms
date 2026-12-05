<?php

namespace Tests\Feature;

use App\Http\Controllers\v1\AdminExamController;
use App\Livewire\Admin\AddExam;
use App\Models\User;
use App\Support\AcademicYear;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * A school's exam Academic Year (panel Add Exam and the app) follows the
 * current session of Super Admin → Session (user's ask of 2026-12-05): a
 * session the super admin has only added — not made current — is not offered
 * to schools, nor taken from them. An exam already under another year keeps it
 * when edited, and only this school's exams are opened, changed or deleted.
 */
class ExamYearFollowsSessionTest extends TestCase
{
    private int $org = 5;

    private int $head;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-05 11:00:00');
        config(['app.key' => 'base64:' . base64_encode(str_repeat('e', 32))]);

        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->string('role')->nullable();
            $t->unsignedBigInteger('organization_id')->nullable(); $t->timestamps();
        });
        Schema::create('standards', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->string('name'); $t->string('code')->nullable();
            $t->integer('order')->default(0); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('sections', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->unsignedBigInteger('standard_id'); $t->string('name');
            $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('subjects', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->string('name'); $t->boolean('is_active')->default(true); $t->timestamps();
        });
        Schema::create('exams', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->string('exam_name'); $t->string('term')->nullable();
            $t->string('academic_year')->nullable(); $t->date('start_date')->nullable(); $t->date('end_date')->nullable();
            $t->text('description')->nullable(); $t->boolean('is_published')->default(false); $t->string('exam_type')->nullable();
            $t->integer('total_marks')->nullable(); $t->integer('passing_marks')->nullable(); $t->boolean('uses_grading_system')->default(false);
            $t->unsignedBigInteger('created_by')->nullable(); $t->unsignedBigInteger('updated_by')->nullable(); $t->timestamps();
        });
        Schema::create('exam_syllabus_chapters', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->unsignedBigInteger('exam_id'); $t->unsignedBigInteger('standard_id');
            $t->unsignedBigInteger('section_id')->nullable(); $t->unsignedBigInteger('subject_id'); $t->unsignedBigInteger('chapter_id'); $t->timestamps();
        });
        Schema::create('chapters', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->unsignedBigInteger('standard_id'); $t->unsignedBigInteger('section_id')->nullable();
            $t->unsignedBigInteger('subject_id'); $t->string('name'); $t->integer('order')->default(1); $t->timestamps();
        });
        Schema::create('exam_papers', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->unsignedBigInteger('exam_id'); $t->unsignedBigInteger('standard_id');
            $t->unsignedBigInteger('section_id')->nullable(); $t->unsignedBigInteger('subject_id')->nullable(); $t->string('title');
            $t->text('description')->nullable(); $t->string('file_path')->nullable(); $t->unsignedBigInteger('uploaded_by')->nullable(); $t->timestamps();
        });
        (require base_path('database/migrations/2026_11_03_100000_create_academic_sessions_table.php'))->up();
        DB::table('academic_sessions')->delete();

        $head = User::forceCreate(['name' => 'Head', 'role' => 'admin', 'organization_id' => $this->org]);
        $this->head = $head->id;
        $this->actingAs($head);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** 2026–27 and 2027–28 on Super Admin → Session; $current is the one made current (null = none). */
    private function sessions(?string $current): void
    {
        foreach (['2026–27' => 2026, '2027–28' => 2027] as $name => $year) {
            DB::table('academic_sessions')->insert([
                'name' => $name, 'starts_on' => "$year-04-01", 'ends_on' => ($year + 1) . '-03-31',
                'is_current' => $name === $current, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    private function exam(string $year, ?int $org = null, ?int $by = null): int
    {
        return DB::table('exams')->insertGetId([
            'organization_id' => $org ?? $this->org, 'exam_name' => 'FA 1', 'term' => 'Term-1', 'academic_year' => $year,
            'exam_type' => 'unit_test', 'total_marks' => 20, 'passing_marks' => 7, 'is_published' => true,
            'created_by' => $by, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function api(): AdminExamController
    {
        return app(AdminExamController::class);
    }

    /** [today, current session, what the school is offered] */
    public static function cases(): array
    {
        return [
            'next only added (the screenshot)'      => ['2026-12-05 11:00:00', '2026–27', ['2026-2027']],
            'no session made current'               => ['2026-12-05 11:00:00', null, ['2026-2027']],
            'next made current before its first day' => ['2026-12-05 11:00:00', '2027–28', ['2026-2027', '2027-2028']],
            '1 April, old one still current'        => ['2027-04-01 00:00:00', '2026–27', ['2026-2027']],
            '1 April, next made current'            => ['2027-04-01 00:00:00', '2027–28', ['2027-2028']],
        ];
    }

    #[DataProvider('cases')]
    public function test_the_panel_and_the_app_offer_only_up_to_the_current_session(string $now, ?string $current, array $offered): void
    {
        Carbon::setTestNow($now);
        $this->sessions($current);

        $this->assertSame($offered, AcademicYear::choices());

        $panel = Livewire::test(AddExam::class);
        $this->assertSame($offered, $panel->get('academicYearOptions'));
        $this->assertSame($offered[0], $panel->get('academicYear'));
        $panel->call('onAddExam');
        $html = $panel->html();
        foreach (['2026-2027', '2027-2028'] as $year) {
            in_array($year, $offered, true)
                ? $this->assertStringContainsString('<option value="' . $year . '">', $html)
                : $this->assertStringNotContainsString('<option value="' . $year . '">', $html);
        }

        $app = $this->api()->index(new Request())->getData(true)['data'];
        $this->assertSame($offered, $app['options']['academic_years']);
    }

    public function test_an_exam_cannot_be_added_to_a_session_that_is_not_current(): void
    {
        $this->sessions('2026–27');
        $form = ['term' => 'Term-1', 'examName' => 'Annual', 'examType' => 'annual', 'totalMarks' => 100, 'passingMarks' => 33];

        // A stale form (opened before) or a typed value: refused, nothing saved.
        $panel = Livewire::test(AddExam::class)->call('onAddExam');
        foreach ($form as $k => $v) $panel->set($k, $v);
        $panel->set('academicYear', '2027-2028')->call('onSave')->assertHasErrors(['academicYear' => 'in']);
        $this->assertSame(0, DB::table('exams')->count());

        $panel->set('academicYear', '2026-2027')->call('onSave')->assertHasNoErrors();
        $this->assertSame(['2026-2027'], DB::table('exams')->pluck('academic_year')->all());

        // The app the same.
        $body = ['exam_name' => 'Unit 1', 'term' => 'Term-1', 'exam_type' => 'unit_test', 'total_marks' => 20, 'passing_marks' => 7];
        $refused = $this->api()->store(new Request($body + ['academic_year' => '2027-2028']));
        $this->assertSame(422, $refused->status());
        $this->assertSame('Pick the academic year from the list.', $refused->getData(true)['message']);
        $this->assertSame(200, $this->api()->store(new Request($body + ['academic_year' => '2026-2027']))->status());
        $this->assertSame(2, DB::table('exams')->count());
    }

    public function test_an_exam_already_under_another_year_keeps_it_when_edited(): void
    {
        $this->sessions('2026–27');
        $teacher = DB::table('users')->insertGetId(['name' => 'Maker', 'role' => 'admin', 'organization_id' => $this->org]);
        $early = $this->exam('2027-2028', null, $teacher);   // made before this change, when the next year was offered
        $old   = $this->exam('2025-2026');

        $panel = Livewire::test(AddExam::class)->call('onEditExam', $early);
        $this->assertSame('2027-2028', $panel->get('academicYear'));
        $this->assertSame(['2027-2028', '2026-2027'], $panel->instance()->examYearOptions());
        $this->assertStringContainsString('<option value="2027-2028">', $panel->html());
        $panel->set('examName', 'FA 1 (renamed)')->call('onSave')->assertHasNoErrors();
        $row = DB::table('exams')->find($early);
        $this->assertSame(['FA 1 (renamed)', '2027-2028'], [$row->exam_name, $row->academic_year]);
        $this->assertSame($teacher, (int) $row->created_by);                 // who made it stays
        $this->assertSame($this->head, (int) $row->updated_by);

        // Closed again: the next year is gone from the form.
        $this->assertSame(['2026-2027'], $panel->instance()->examYearOptions());

        // It may be moved to the current year, but not to another one it does not have.
        $panel->call('onEditExam', $old)->set('academicYear', '2027-2028')->call('onSave')->assertHasErrors(['academicYear' => 'in']);
        $panel->call('onEditExam', $old)->set('academicYear', '2026-2027')->call('onSave')->assertHasNoErrors();
        $this->assertSame('2026-2027', DB::table('exams')->where('id', $old)->value('academic_year'));

        // The app: the same exam keeps its own year; another year it does not have is refused.
        $body = ['exam_name' => 'FA 1', 'term' => 'Term-1', 'exam_type' => 'unit_test', 'total_marks' => 20, 'passing_marks' => 7];
        $this->assertSame(200, $this->api()->update(new Request($body + ['academic_year' => '2027-2028']), $early)->status());
        $this->assertSame(422, $this->api()->update(new Request($body + ['academic_year' => '2027-2028']), $old)->status());
        $this->assertSame(422, $this->api()->update(new Request($body + ['academic_year' => '2028-2029']), $early)->status());
    }

    public function test_another_schools_exam_is_never_opened_changed_or_deleted(): void
    {
        $this->sessions('2026–27');
        $theirs = $this->exam('2026-2027', 9);

        $panel = Livewire::test(AddExam::class);

        $panel->call('onTogglePublish', $theirs);
        $this->assertSame(1, (int) DB::table('exams')->where('id', $theirs)->value('is_published'));

        $panel->set('editId', $theirs)->set('term', 'Term-1')->set('examName', 'Hacked')->set('examType', 'annual')
            ->set('totalMarks', 100)->set('passingMarks', 33)->call('onSave');
        $this->assertSame('FA 1', DB::table('exams')->where('id', $theirs)->value('exam_name'));

        $panel->call('onDeleteExam', $theirs)->call('confirmDelete');
        $this->assertSame(1, DB::table('exams')->where('id', $theirs)->count());

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $panel->call('onEditExam', $theirs);
    }
}
