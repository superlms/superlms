<?php

namespace Tests\Feature;

use App\Models\Student\Chapter;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The app's Syllabus: a teacher marks a chapter complete, and the students of
 * that class and section see how much of the syllabus is done.
 */
class ChapterCompleteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-28 10:00:00');

        $tables = [
            'users' => ['name', 'email', 'role', 'organization_id'],
            'chapters' => ['organization_id', 'standard_id', 'section_id', 'user_id', 'subject_id', 'name', 'description', 'order'],
            'topics' => ['organization_id', 'chapter_id', 'topic_name', 'order'],
            'teacher_details' => ['user_id', 'organization_id'],
            'teacher_subjects' => ['teacher_detail_id', 'subject_id', 'standard_id', 'section_id', 'organization_id'],
            'teacher_time_tables' => ['teacher_detail_id', 'subject_id', 'standard_id', 'section_id', 'organization_id'],
            'student_details' => ['user_id', 'organization_id', 'standard_id', 'section_id'],
        ];
        foreach ($tables as $name => $columns) {
            Schema::create($name, function (Blueprint $t) use ($columns) {
                $t->id();
                foreach ($columns as $c) {
                    str_ends_with($c, '_id') || $c === 'order' ? $t->unsignedBigInteger($c)->nullable() : $t->string($c)->nullable();
                }
                $t->timestamps();
            });
        }
        // Written before the column was there: such chapters start as not complete.
        foreach ([1 => [6, 1], 2 => [6, 1], 3 => [6, 2], 4 => [7, 1]] as $id => [$org, $section]) {
            DB::table('chapters')->insert(['id' => $id, 'organization_id' => $org, 'standard_id' => 5, 'section_id' => $section,
                'subject_id' => 9, 'name' => "Chapter {$id}", 'order' => $id]);
        }
        (require database_path('migrations/2026_12_28_170000_add_completed_at_to_chapters_table.php'))->up();

        // Teacher 10 has the subject assigned; teacher 11 has it in the timetable; 12 teaches section 2 only.
        foreach ([10, 11, 12] as $id) {
            DB::table('teacher_details')->insert(['id' => $id + 100, 'user_id' => $id, 'organization_id' => 6]);
        }
        $pair = ['subject_id' => 9, 'standard_id' => 5, 'organization_id' => 6];
        DB::table('teacher_subjects')->insert([...$pair, 'teacher_detail_id' => 110, 'section_id' => 1]);
        DB::table('teacher_time_tables')->insert([...$pair, 'teacher_detail_id' => 111, 'section_id' => 1]);
        DB::table('teacher_subjects')->insert([...$pair, 'teacher_detail_id' => 112, 'section_id' => 2]);
        DB::table('student_details')->insert(['user_id' => 20, 'organization_id' => 6, 'standard_id' => 5, 'section_id' => 1]);
    }

    private function as(int $id, string $role): void
    {
        $user = new User(['name' => 'U', 'email' => "u{$id}@example.com"]);
        $user->forceFill(['id' => $id, 'role' => $role, 'organization_id' => 6]);
        $user->exists = true;
        Sanctum::actingAs($user);
    }

    private function mark(int $chapter, mixed $done = true)
    {
        return $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class)
            ->postJson("/api/v1/content/chapter/{$chapter}/complete", ['completed' => $done]);
    }

    private function seen(array $filter = []): array
    {
        return collect($this->postJson('/api/v1/content/get', $filter)->assertOk()->json('data.data'))
            ->pluck('is_completed', 'id')->all();
    }

    public function test_a_marked_chapter_is_complete_for_the_teacher_and_the_student_until_unmarked(): void
    {
        $this->as(10, 'teacher');
        $this->mark(1)->assertOk()->assertJsonPath('data.is_completed', true);
        $this->assertSame([1 => true, 2 => false], $this->seen(['standard_id' => 5, 'section_id' => 1, 'subject_id' => 9]));
        $this->assertSame(10, (int) DB::table('chapters')->where('id', 1)->value('completed_by'));

        $this->as(20, 'user');
        $this->assertSame([1 => true, 2 => false], $this->seen());

        // The subject's other teacher (by the timetable) takes it off.
        $this->as(11, 'teacher');
        $this->mark(1, false)->assertOk()->assertJsonPath('data.is_completed', false);
        $this->assertSame([1 => false, 2 => false], $this->seen(['section_id' => 1]));
    }

    public function test_only_the_subjects_own_teacher_can_mark(): void
    {
        $this->as(20, 'user');
        $this->mark(1)->assertForbidden();
        $this->as(12, 'teacher');
        $this->mark(1)->assertForbidden();
        $this->mark(3)->assertOk();
        $this->as(10, 'teacher');
        $this->mark(4)->assertNotFound();            // another school's
        $this->mark(1, 'maybe')->assertStatus(422);
        $this->assertSame([3], DB::table('chapters')->whereNotNull('completed_at')->pluck('id')->all());
    }

    public function test_renaming_keeps_the_mark_and_a_new_session_starts_again(): void
    {
        $this->as(10, 'teacher');
        $this->mark(1)->assertOk();
        $this->postJson('/api/v1/content/chapter/1', ['name' => 'Renamed', 'order' => 1])->assertOk();
        $this->assertTrue(Chapter::find(1)->isCompleted());

        $this->travelTo('2027-03-31 10:00:00');
        $this->assertTrue(Chapter::find(1)->isCompleted());
        $this->travelTo('2027-04-01 10:00:00');
        $this->assertFalse(Chapter::find(1)->isCompleted());
    }
}
