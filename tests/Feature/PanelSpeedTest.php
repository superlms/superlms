<?php

namespace Tests\Feature;

use App\Http\Middleware\SlimBackgroundPoll;
use App\Models\Student\StudentAttendance;
use App\Models\Teacher\TeacherAttendance;
use App\Support\AttendanceMonths;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** The panels' speed work of 2026-12-27: the same answers, asked for more cheaply. */
class PanelSpeedTest extends TestCase
{
    private function onMySql(string $model): \Illuminate\Database\Eloquent\Builder
    {
        // Only the SQL is read: nothing is connected to.
        $connection = new \Illuminate\Database\MySqlConnection(fn () => null, 'x', '', ['driver' => 'mysql', 'name' => 'x']);

        return (new $model)->newEloquentBuilder($connection->query())->setModel(new $model);
    }

    public function test_a_day_of_attendance_is_asked_for_without_date_on_mysql(): void
    {
        foreach ([StudentAttendance::class, TeacherAttendance::class] as $model) {
            $q = $this->onMySql($model)->whereDate('attendance_date', Carbon::parse('2026-12-27 10:30'));
            $this->assertStringContainsString('`attendance_date` = ?', $q->toSql());
            $this->assertStringNotContainsString('date(', $q->toSql());
            $this->assertSame(['2026-12-27'], $q->getBindings());

            $q = $this->onMySql($model)->whereDate('attendance_date', '>=', '2026-12-01');
            $this->assertStringContainsString('`attendance_date` >= ?', $q->toSql());
            $this->assertStringNotContainsString('date(', $q->toSql());

            // Another column, or a value that is not a plain day: as before.
            $this->assertStringContainsString('date(`created_at`) = ?', $this->onMySql($model)->whereDate('created_at', '2026-12-27')->toSql());
            $this->assertStringContainsString('date(`attendance_date`) = ?', $this->onMySql($model)->whereDate('attendance_date', '27/12/2026')->toSql());
        }
    }

    public function test_the_years_marks_are_counted_month_by_month(): void
    {
        Schema::create('student_attendances', function ($t) {
            $t->id();
            $t->unsignedBigInteger('organization_id');
            $t->date('attendance_date')->nullable();
            $t->integer('status');
        });
        $mark = fn ($day, $status, $org = 1) => DB::table('student_attendances')
            ->insert(['organization_id' => $org, 'attendance_date' => $day, 'status' => $status]);
        $mark('2026-04-01', 1);
        $mark('2026-04-30', 1);
        $mark('2026-04-30', 0);
        $mark('2027-03-31', 0);
        $mark('2026-05-10', 3);      // a holiday counts as neither
        $mark('2026-03-31', 1);      // the year before
        $mark('2027-04-01', 1);      // the year after
        $mark('2026-04-02', 1, 2);   // another school
        $mark(null, 1);

        [$present, $absent] = AttendanceMonths::counts(StudentAttendance::class, 1, Carbon::create(2026, 4, 1));

        $this->assertSame([2, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], $present);
        $this->assertSame([1, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 1], $absent);

        // …and a day still finds its marks where the tests run (SQLite).
        $this->assertSame(2, StudentAttendance::where('organization_id', 1)->whereDate('attendance_date', '2026-04-30')->count());
    }

    public function test_only_the_live_check_gets_the_slim_page(): void
    {
        $html = '<html><head><title>x</title></head><body><style>.a{}</style><p wire:snapshot="{&quot;a&quot;:1}" class="k">12 students</p><script>1</script></body></html>';
        $run = function (array $server) use ($html) {
            return (new SlimBackgroundPoll)->handle(Request::create('/6/home', 'GET', [], [], [], $server), fn () => response($html))->getContent();
        };

        $this->assertSame($html, $run([]));
        $this->assertSame('<html><body><p class="k">12 students</p></body></html>', $run(['HTTP_X_SUPERLMS_BACKGROUND_POLL' => '1']));

        // It is on the panels' routes, and the check sends its header.
        $this->assertContains(SlimBackgroundPoll::class, app('router')->getMiddlewareGroups()['web']);
        $this->assertStringContainsString(SlimBackgroundPoll::HEADER, file_get_contents(resource_path('views/partials/auto-refresh.blade.php')));
    }

    public function test_no_page_waits_for_libraries_from_other_sites(): void
    {
        $layout = file_get_contents(resource_path('views/components/layouts/app.blade.php'));

        $this->assertDoesNotMatchRegularExpression('/<script[^>]+src="https?:/', $layout);
        $this->assertStringContainsString("<script defer src=\"{{ asset('js/chart-4.6.4.min.js') }}\">", $layout);
        $this->assertFileExists(public_path('js/chart-4.6.4.min.js'));
        // Prefetched as the button goes down, never on a hover (the page would be old by the click).
        $this->assertStringContainsString('"eagerness": "conservative"', $layout);
    }
}
