<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Services\FirebaseNotificationService;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\MulticastSendReport;
use Tests\TestCase;

/** classes:remind — a teacher's next class on their phone five minutes before it starts. */
class ClassReminderTest extends TestCase
{
    /** @var array<int, array{to: array, message: array}> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        (new \ReflectionProperty(Organization::class, 'moduleTableExists'))->setValue(null, null);

        Schema::create('organizations', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->timestamps()]);
        Schema::create('module_organization', fn (Blueprint $t) => [
            $t->id(), $t->unsignedBigInteger('organization_id'), $t->string('module_key'), $t->boolean('enabled'), $t->timestamps(),
        ]);
        Schema::create('users', fn (Blueprint $t) => [
            $t->id(), $t->string('name'), $t->string('role'), $t->boolean('is_active')->default(true),
            $t->unsignedBigInteger('organization_id')->nullable(), $t->timestamps(),
        ]);
        Schema::create('user_fcm_tokens', fn (Blueprint $t) => [
            $t->id(), $t->unsignedBigInteger('user_id'), $t->string('token'), $t->string('platform')->nullable(), $t->timestamps(),
        ]);
        Schema::create('teacher_details', fn (Blueprint $t) => [
            $t->id(), $t->unsignedBigInteger('user_id'), $t->unsignedBigInteger('organization_id'), $t->timestamps(),
        ]);
        foreach (['standards', 'sections', 'subjects'] as $table) {
            Schema::create($table, fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->timestamps()]);
        }
        Schema::create('teacher_time_tables', fn (Blueprint $t) => [
            $t->id(), $t->unsignedBigInteger('teacher_detail_id'), $t->unsignedBigInteger('organization_id'),
            $t->unsignedBigInteger('standard_id'), $t->unsignedBigInteger('section_id'), $t->unsignedBigInteger('subject_id'),
            $t->integer('day_of_week'), $t->time('start_time')->nullable(), $t->time('end_time')->nullable(),
            $t->boolean('is_active')->default(true), $t->timestamps(),
        ]);
        Schema::create('teacher_arrangements', fn (Blueprint $t) => [
            $t->id(), $t->unsignedBigInteger('organization_id')->default(0), $t->unsignedBigInteger('original_teacher_id'),
            $t->unsignedBigInteger('substitute_teacher_id'), $t->unsignedBigInteger('teacher_time_table_id'),
            $t->date('date'), $t->text('reason')->nullable(), $t->timestamps(),
        ]);
        Schema::create('teacher_attendances', fn (Blueprint $t) => [
            $t->id(), $t->unsignedBigInteger('teacher_detail_id'), $t->unsignedBigInteger('organization_id'),
            $t->date('attendance_date'), $t->integer('status'), $t->timestamps(),
        ]);
        Schema::create('time_tables', fn (Blueprint $t) => [
            $t->id(), $t->unsignedBigInteger('organization_id'), $t->string('title')->nullable(), $t->date('date'),
            $t->string('event_type'), $t->boolean('is_cancelled')->default(false), $t->timestamps(),
        ]);

        DB::table('organizations')->insert([['id' => 1, 'name' => 'Sunrise'], ['id' => 2, 'name' => 'Moon']]);
        foreach ([[10, 1, 1], [11, 2, 1], [20, 3, 2]] as [$user, $teacher, $org]) {
            DB::table('users')->insert(['id' => $user, 'name' => "T{$user}", 'role' => 'teacher', 'organization_id' => $org]);
            DB::table('teacher_details')->insert(['id' => $teacher, 'user_id' => $user, 'organization_id' => $org]);
            DB::table('user_fcm_tokens')->insert(['user_id' => $user, 'token' => "tok-{$user}"]);
        }
        DB::table('standards')->insert(['id' => 1, 'name' => '10th']);
        DB::table('sections')->insert([['id' => 1, 'name' => 'A'], ['id' => 2, 'name' => 'B']]);
        DB::table('subjects')->insert([['id' => 1, 'name' => 'Mathematics'], ['id' => 2, 'name' => 'Science']]);

        $messaging = $this->createMock(Messaging::class);
        $messaging->method('sendMulticast')->willReturnCallback(function ($message, $tokens) {
            $this->sent[] = ['to' => array_values((array) $tokens), 'message' => json_decode(json_encode($message), true)];
            return MulticastSendReport::withItems([]);
        });
        $this->app->instance(FirebaseNotificationService::class, new FirebaseNotificationService($messaging));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** A period on Thursday 31 Dec 2026, unless told otherwise. */
    private function period(int $teacher, string $from = '11:30:00', string $to = '12:15:00', array $more = []): int
    {
        return DB::table('teacher_time_tables')->insertGetId($more + [
            'teacher_detail_id' => $teacher, 'organization_id' => $teacher === 3 ? 2 : 1, 'standard_id' => 1, 'section_id' => 1,
            'subject_id' => 1, 'day_of_week' => 4, 'start_time' => $from, 'end_time' => $to, 'is_active' => true,
        ]);
    }

    private function runAt(string $time, string $date = '2026-12-31'): void
    {
        Carbon::setTestNow("{$date} {$time}");
        $this->artisan('classes:remind')->assertSuccessful();
    }

    private function to(): array
    {
        return array_merge([], ...array_column($this->sent, 'to'));
    }

    public function test_five_minutes_before_with_subject_class_and_time(): void
    {
        $this->period(1);

        $this->runAt('11:24:59');
        $this->assertSame([], $this->sent);

        $this->runAt('11:25:03');
        $this->assertSame(['tok-10'], $this->to());
        $data = $this->sent[0]['message']['data'];
        $this->assertSame('class_reminder', $data['type']);
        $this->assertSame('Next class in 5 minutes', $data['title']);
        $this->assertSame('Mathematics · 10th A · 11:30 AM – 12:15 PM', $data['body']);
        $this->assertSame('Timetable', $data['screen']);
        $this->assertSame('300s', $this->sent[0]['message']['android']['ttl']);
        $this->assertSame('high', $this->sent[0]['message']['android']['priority']);
    }

    public function test_every_class_of_the_day_once_each(): void
    {
        $this->period(1);
        $this->period(1, '12:15:00', '13:00:00', ['subject_id' => 2]);

        foreach (['11:25', '11:26', '11:29', '11:30', '12:10', '12:11'] as $t) {
            $this->runAt("{$t}:00");
        }
        $this->assertCount(2, $this->sent);
        $this->assertStringStartsWith('Science', $this->sent[1]['message']['data']['body']);
    }

    public function test_a_missed_minute_is_made_up(): void
    {
        $this->period(1);
        $this->runAt('11:29:10');
        $this->assertSame('Next class in 1 minute', $this->sent[0]['message']['data']['title']);
    }

    public function test_two_sections_together_are_one_push(): void
    {
        $this->period(1);
        $this->period(1, more: ['section_id' => 2]);
        $this->runAt('11:25:00');
        $this->assertCount(1, $this->sent);
        $this->assertSame(
            "Mathematics · 10th A · 11:30 AM – 12:15 PM\nMathematics · 10th B · 11:30 AM – 12:15 PM",
            $this->sent[0]['message']['data']['body'],
        );
    }

    public function test_an_arranged_period_goes_to_the_substitute_that_day_only(): void
    {
        $id = $this->period(1);
        DB::table('teacher_arrangements')->insert([
            'original_teacher_id' => 1, 'substitute_teacher_id' => 2, 'teacher_time_table_id' => $id, 'date' => '2026-12-31',
        ]);
        $this->runAt('11:25:00');
        $this->assertSame(['tok-11'], $this->to());

        $this->runAt('11:25:00', '2027-01-07');
        $this->assertSame(['tok-11', 'tok-10'], $this->to());
    }

    public function test_who_is_not_told(): void
    {
        $this->period(1, more: ['day_of_week' => 5]);
        $this->period(1, more: ['is_active' => false]);
        $this->runAt('11:25:00');
        $this->assertSame([], $this->sent, 'another day, or a period switched off');

        // Marked Holiday or Absent: no. Marked Present: yes.
        $this->period(1);
        $this->period(2);
        DB::table('teacher_attendances')->insert([
            ['teacher_detail_id' => 1, 'organization_id' => 1, 'attendance_date' => '2026-12-31', 'status' => 3],
            ['teacher_detail_id' => 2, 'organization_id' => 1, 'attendance_date' => '2026-12-31', 'status' => 0],
        ]);
        $this->runAt('11:25:00');
        $this->assertSame([], $this->sent);

        DB::table('teacher_attendances')->where('teacher_detail_id', 2)->update(['status' => 1]);
        $this->runAt('11:25:00');
        $this->assertSame(['tok-11'], $this->to());
    }

    public function test_the_week_says_when_the_teacher_is_marked_absent_today(): void
    {
        Carbon::setTestNow('2026-12-31 11:25:00');
        $user = \App\Models\User::find(10);
        $this->actingAs($user);
        $week = fn () => app(\App\Http\Controllers\v1\TimeTableController::class)
            ->getTimeTable(\Illuminate\Http\Request::create('/', 'POST', ['type' => 'week']))->getData(true)['data'];
        $this->assertFalse($week()['absent_today']);

        $mark = ['teacher_detail_id' => 1, 'organization_id' => 1];
        DB::table('teacher_attendances')->insert($mark + ['attendance_date' => '2026-12-30', 'status' => 0]);
        DB::table('teacher_attendances')->insert($mark + ['attendance_date' => '2026-12-31', 'status' => 2]);
        $this->assertFalse($week()['absent_today'], 'another day, or a half day');

        DB::table('teacher_attendances')->where('status', 2)->update(['status' => 0]);
        $this->assertTrue($week()['absent_today']);
    }

    public function test_arranged_periods_reach_the_substitute_and_mark_only_that_period(): void
    {
        Carbon::setTestNow('2026-12-31 08:00:00');
        $stamps = ['created_at' => now(), 'updated_at' => now()];
        $given = $this->period(1, more: $stamps);                      // id 1, as is the teacher's own id
        $kept  = $this->period(1, '12:15:00', '13:00:00', $stamps);
        $gone  = 999;
        foreach ([[$kept, '2026-12-31'], [$given, '2027-01-02'], [$given, '2026-12-21'], [$gone, '2026-12-31']] as [$slot, $date]) {
            DB::table('teacher_arrangements')->insert([
                'original_teacher_id' => 1, 'substitute_teacher_id' => 2, 'teacher_time_table_id' => $slot, 'date' => $date,
            ]);
        }
        $week = function (int $userId) {
            $this->actingAs(\App\Models\User::find($userId));

            return app(\App\Http\Controllers\v1\TimeTableController::class)
                ->getTimeTable(\Illuminate\Http\Request::create('/', 'POST', ['type' => 'week']))->getData(true)['data'];
        };

        // The substitute: this week's, by date; not last week's, nor a deleted period.
        $mine = $week(11);
        $this->assertSame([], $mine['timetable_by_day']);
        $this->assertSame(['2026-12-31', '2027-01-02'], array_column($mine['arrangements'], 'date'));
        $this->assertSame('T10', $mine['arrangements'][0]['in_place_of']);
        $this->assertSame('12:15:00', $mine['arrangements'][0]['start_time']);
        $this->assertSame('Mathematics', $mine['arrangements'][0]['subject']);

        // Its own teacher: only the period given away today is marked.
        $own = $week(10);
        $this->assertSame([], $own['arrangements']);
        $this->assertSame([false, true], array_column($own['timetable_by_day'][0]['timetable'], 'has_substitute'));
        $this->assertSame('T11', $own['timetable_by_day'][0]['timetable'][1]['substitute_details']['substitute_teacher_name']);
    }

    public function test_a_school_holiday_an_inactive_teacher_and_a_module_off(): void
    {
        $this->period(1);
        $this->period(3);
        DB::table('time_tables')->insert(['organization_id' => 1, 'date' => '2026-12-31', 'event_type' => 'holiday']);
        $this->runAt('11:25:00');
        $this->assertSame(['tok-20'], $this->to(), 'only the school that is open');

        $this->sent = [];
        Cache::flush();
        DB::table('time_tables')->delete();
        DB::table('users')->where('id', 10)->update(['is_active' => false]);
        DB::table('module_organization')->insert(['organization_id' => 2, 'module_key' => 'timetable', 'enabled' => false]);
        $this->runAt('11:25:00');
        $this->assertSame([], $this->sent);
    }
}
