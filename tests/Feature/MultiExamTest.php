<?php

namespace Tests\Feature;

use App\Http\Controllers\v1\AdminExamController;
use App\Http\Controllers\v1\ExamController;
use App\Http\Controllers\v1\FilterController;
use App\Livewire\Admin\AddExam;
use App\Models\Admin\Exam;
use App\Models\User;
use App\Support\ExamClasses;
use App\Support\SchoolTools;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Multi Exam (user's ask of 2027-01-01): with it ticked in the school's Other
 * tab, an exam is added for the classes picked, and only those classes'
 * students and teachers see it. Exams without classes are for everyone, and a
 * school without the tick works exactly as before.
 */
class MultiExamTest extends TestCase
{
    private int $org = 5;

    /** @var array<int> Class 1, 2, 3 */
    private array $classes = [];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('m', 32))]);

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
        foreach (['standard_subjects', 'section_subjects'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id(); $t->unsignedBigInteger('standard_id'); $t->unsignedBigInteger('section_id')->nullable(); $t->unsignedBigInteger('subject_id');
            });
        }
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
        Schema::create('student_details', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('standard_id')->nullable(); $t->unsignedBigInteger('section_id')->nullable(); $t->timestamps();
        });
        Schema::create('teacher_details', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id')->nullable(); $t->unsignedBigInteger('user_id')->nullable(); $t->timestamps();
        });
        foreach ([(new \App\Models\Admin\TeacherTimeTable())->getTable(), (new \App\Models\Teacher\TeacherSubject())->getTable()] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id(); $t->unsignedBigInteger('organization_id')->nullable(); $t->unsignedBigInteger('teacher_detail_id');
                $t->unsignedBigInteger('standard_id')->nullable(); $t->unsignedBigInteger('section_id')->nullable();
                $t->unsignedBigInteger('subject_id')->nullable(); $t->timestamps();
            });
        }
        Schema::create('exam_copies', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id')->nullable(); $t->unsignedBigInteger('exam_id');
            $t->unsignedBigInteger('student_detail_id'); $t->unsignedBigInteger('subject_id')->nullable(); $t->timestamps();
        });
        (require base_path('database/migrations/2026_05_27_000001_create_module_organization_table.php'))->up();
        (require base_path('database/migrations/2026_11_03_100000_create_academic_sessions_table.php'))->up();
        (require base_path('database/migrations/2027_01_01_120000_add_class_ids_to_exams_table.php'))->up();

        foreach ([1, 2, 3] as $n) {
            $this->classes[] = DB::table('standards')->insertGetId(['organization_id' => $this->org, 'name' => "Class {$n}", 'order' => $n]);
        }
        $this->admin = User::forceCreate(['name' => 'Head', 'role' => 'admin', 'organization_id' => $this->org]);
        $this->actingAs($this->admin);
    }

    private function turnOn(bool $on = true): void
    {
        SchoolTools::setFlag($this->org, 'multi_exam', $on);
    }

    private function exam(string $name, ?array $classIds = null, array $more = []): Exam
    {
        return Exam::create($more + [
            'organization_id' => $this->org, 'exam_name' => $name, 'term' => 'Term-1', 'academic_year' => '2026-2027',
            'exam_type' => 'unit_test', 'total_marks' => 20, 'passing_marks' => 7, 'is_published' => true, 'class_ids' => $classIds,
        ]);
    }

    private function fill($panel, string $name)
    {
        foreach (['term' => 'Term-1', 'examName' => $name, 'examType' => 'annual', 'totalMarks' => 100, 'passingMarks' => 33] as $k => $v) {
            $panel->set($k, $v);
        }

        return $panel;
    }

    private function student(int $class): User
    {
        $u = User::forceCreate(['name' => 'S', 'role' => 'user', 'organization_id' => $this->org]);
        DB::table('student_details')->insert(['organization_id' => $this->org, 'user_id' => $u->id, 'standard_id' => $class]);

        return $u;
    }

    private function teacher(array $classes): User
    {
        $u  = User::forceCreate(['name' => 'T', 'role' => 'teacher', 'organization_id' => $this->org]);
        $id = DB::table('teacher_details')->insertGetId(['organization_id' => $this->org, 'user_id' => $u->id]);
        foreach ($classes as $c) {
            DB::table((new \App\Models\Admin\TeacherTimeTable())->getTable())->insert([
                'organization_id' => $this->org, 'teacher_detail_id' => $id, 'standard_id' => $c, 'subject_id' => 1,
            ]);
        }

        return $u;
    }

    /** @return array<string> what this login's exam list and exam filter show (both must agree) */
    private function sees(User $user): array
    {
        $this->actingAs($user);
        $list   = collect(app(ExamController::class)->index(new Request())->getData(true)['data']['items'] ?? [])->pluck('exam_name')->sort()->values()->all();
        $filter = collect(app(FilterController::class)->exams(new Request())->getData(true)['data'])->pluck('name')->sort()->values()->all();
        $this->assertSame($list, $filter);

        return $list;
    }

    public function test_without_the_tick_the_form_is_as_before(): void
    {
        $panel = Livewire::test(AddExam::class)->call('onAddExam');
        $this->assertStringNotContainsString('data-exam-classes', $panel->html());
        $this->fill($panel, 'Annual')->call('onSave')->assertHasNoErrors();

        $this->assertNull(DB::table('exams')->where('exam_name', 'Annual')->value('class_ids'));
    }

    public function test_with_the_tick_classes_come_first_and_are_required(): void
    {
        $this->turnOn();
        [$one, $two] = $this->classes;

        $panel = Livewire::test(AddExam::class)->call('onAddExam');
        $html  = $panel->html();
        $this->assertStringContainsString('data-exam-classes', $html);
        $this->assertLessThan(strpos($html, 'wire:model.defer="term"'), strpos($html, 'data-exam-classes'));

        $this->fill($panel, 'Junior FA')->call('onSave')->assertHasErrors('examClassIds');
        $panel->set('examClassIds', ['999'])->call('onSave')->assertHasErrors('examClassIds.0');
        $this->assertSame(0, DB::table('exams')->count());

        $panel->set('examClassIds', [(string) $one, (string) $two])->call('onSave')->assertHasNoErrors();
        $exam = Exam::where('exam_name', 'Junior FA')->first();
        $this->assertSame([$one, $two], ExamClasses::of($exam));

        // All ticked = every class.
        $panel->call('onAddExam')->call('toggleAllExamClasses', true);
        $this->fill($panel, 'For all')->call('onSave')->assertHasNoErrors();
        $this->assertNull(DB::table('exams')->where('exam_name', 'For all')->value('class_ids'));
    }

    public function test_editing_keeps_or_changes_the_classes(): void
    {
        [$one, $two, $three] = $this->classes;
        $this->turnOn();
        $old   = $this->exam('Old');
        $named = $this->exam('Named', [$one]);

        // An exam made before Multi Exam opens with every class ticked and stays for all.
        $panel = Livewire::test(AddExam::class)->call('onEditExam', $old->id);
        $this->assertCount(3, $panel->get('examClassIds'));
        $panel->set('examName', 'Old 2')->call('onSave')->assertHasNoErrors();
        $this->assertNull($old->fresh()->class_ids);

        $panel->call('onEditExam', $named->id)->assertSet('examClassIds', [(string) $one])
            ->set('examClassIds', [(string) $three, (string) $two])->call('onSave')->assertHasNoErrors();
        $this->assertSame([$two, $three], ExamClasses::of($named->fresh()));

        // Tick off: the exam keeps its classes, and they can still be seen and changed.
        $this->turnOn(false);
        $panel = Livewire::test(AddExam::class)->call('onEditExam', $named->id);
        $this->assertStringContainsString('data-exam-classes', $panel->html());
        $panel->set('examName', 'Named 2')->call('onSave')->assertHasNoErrors();
        $this->assertSame([$two, $three], ExamClasses::of($named->fresh()));
    }

    public function test_the_class_filter_and_pickers_follow_the_exam(): void
    {
        [$one, $two] = $this->classes;
        $this->exam('Everyone');
        $a = $this->exam('Only one', [$one]);
        $this->exam('Only two', [$two]);

        // The class comes straight after the search, before the other filters.
        Livewire::test(AddExam::class)->assertSeeInOrder(['Search exam name...', 'All Classes', 'All Types', 'All Terms', 'All Status']);
        $panel = Livewire::test(AddExam::class)->assertSee('All Classes')->set('filterClass', (string) $one);
        $this->assertSame(['Everyone', 'Only one'], $panel->viewData('exams')->pluck('exam_name')->all());
        $panel->call('clearExamFilters')->assertSet('filterClass', '');
        $this->assertCount(3, $panel->viewData('exams'));

        // Papers: the exam's classes only; a class it is not for is let go.
        $panel->call('setTab', 'papers')->set('filterPaperStandard', (string) $two)->set('filterPaperExam', (string) $a->id)
            ->assertSet('filterPaperStandard', '');
        $this->assertSame([$one], array_column(ExamClasses::only($panel->get('allStandards'), $a->id), 'id'));

        $panel->set('sylModalExamId', (string) $a->id)->set('sylModalStandardId', (string) $two)->set('sylModalSubjectId', '1')
            ->set('sylModalChapterIds', ['1'])->call('saveSyllabus')->assertHasErrors('sylModalStandardId');
    }

    public function test_students_and_teachers_see_only_their_classes_exams(): void
    {
        [$one, $two, $three] = $this->classes;
        $this->exam('Everyone');
        $a = $this->exam('Only one', [$one]);
        $this->exam('One and two', [$one, $two]);

        $this->assertSame(['Everyone', 'One and two', 'Only one'], $this->sees($this->student($one)));
        $this->assertSame(['Everyone', 'One and two'], $this->sees($this->student($two)));
        $this->assertSame(['Everyone'], $this->sees($this->student($three)));
        $this->assertSame(['Everyone', 'One and two'], $this->sees($this->teacher([$two, $three])));
        $this->assertSame(['Everyone'], $this->sees($this->teacher([])));

        // Moved up a class: the exam they have marks in stays theirs.
        $moved = $this->student($three);
        DB::table('exam_copies')->insert(['exam_id' => $a->id, 'student_detail_id' => DB::table('student_details')->where('user_id', $moved->id)->value('id')]);
        $this->assertSame(['Everyone', 'Only one'], $this->sees($moved));
    }

    public function test_the_admin_app_sends_classes_and_an_older_app_still_works(): void
    {
        [$one, $two] = $this->classes;
        $this->turnOn();
        $api  = app(AdminExamController::class);
        $year = \App\Support\AcademicYear::choices()[0];
        $body = ['exam_name' => 'App', 'term' => 'Term-1', 'exam_type' => 'unit_test', 'total_marks' => 20, 'passing_marks' => 7, 'academic_year' => $year];

        $this->assertSame(422, $api->store(new Request($body + ['class_ids' => []]))->status());
        $made = $api->store(new Request($body + ['class_ids' => [$two]]))->getData(true)['data'];
        $this->assertSame([[$two], 'Class 2'], [$made['class_ids'], $made['class_names']]);

        // An app that knows nothing of classes: an edit keeps them, a new exam is for all.
        $api->update(new Request($body), $made['id']);
        $this->assertSame([$two], ExamClasses::of($made['id']));
        $this->assertNull($api->store(new Request(['exam_name' => 'Plain'] + $body))->getData(true)['data']['class_ids']);

        $list = $api->index(new Request(['standard_id' => $one]))->getData(true)['data'];
        $this->assertSame(['Plain'], array_column($list['exams'], 'exam_name'));
        $this->assertTrue($list['options']['multi_exam']);
        $this->assertCount(3, $list['options']['classes']);
    }
}
