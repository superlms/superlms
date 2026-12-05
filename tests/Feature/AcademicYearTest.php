<?php

namespace Tests\Feature;

use App\Http\Controllers\v1\AdminExamController;
use App\Livewire\Admin\AddExam;
use App\Livewire\Admin\Payroll as AdminPayroll;
use App\Livewire\SuperAdmin\Payroll as SuperAdminPayroll;
use App\Support\AcademicYear;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The school year runs April → March: January, February and March belong to
 * the session that began the April before. What used the calendar year went on
 * to the next session on 1 January — an exam could not even be added to the
 * session that was still running.
 */
class AcademicYearTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** [now, this session, the next one, "2026-27", its first year] */
    public static function days(): array
    {
        return [
            'last second of December' => ['2026-12-31 23:59:59', '2026-2027', '2027-2028', '2026-27', '2026'],
            'first of January'        => ['2027-01-01 00:00:00', '2026-2027', '2027-2028', '2026-27', '2026'],
            'last second of March'    => ['2027-03-31 23:59:59', '2026-2027', '2027-2028', '2026-27', '2026'],
            'first of April'          => ['2027-04-01 00:00:00', '2027-2028', '2028-2029', '2027-28', '2027'],
        ];
    }

    #[DataProvider('days')]
    public function test_the_year_turns_on_the_first_of_april(string $now, string $this_, string $next, string $short): void
    {
        Carbon::setTestNow($now);

        $this->assertSame($this_, AcademicYear::full());
        $this->assertSame($short, AcademicYear::label());
        // No session made current here: the running year alone — the next one
        // only once the super admin makes it current (ExamYearFollowsSessionTest).
        $this->assertSame([$this_], AcademicYear::choices());
        $this->assertNotContains($next, AcademicYear::choices());
    }

    #[DataProvider('days')]
    public function test_an_exam_is_added_to_the_running_session_in_the_panel_and_the_app(string $now, string $this_, string $next): void
    {
        Carbon::setTestNow($now);

        $panel = new AddExam();
        $panel->loadAcademicYearOptions();
        $this->assertSame([$this_], $panel->academicYearOptions);
        $this->assertSame($this_, $panel->academicYear);

        // The app's exam form is given the same.
        $app = new \ReflectionMethod(AdminExamController::class, 'academicYears');
        $this->assertSame([$this_], $app->invoke(app(AdminExamController::class)));
    }

    #[DataProvider('days')]
    public function test_clearing_the_staff_attendance_filters_keeps_the_running_year(string $now, string $this_, string $next, string $short, string $first): void
    {
        Carbon::setTestNow($now);

        foreach ([AdminPayroll::class, SuperAdminPayroll::class] as $class) {
            $page = new $class();
            $page->attYear = '2020';
            $page->clearAttFilters();
            $this->assertSame($first, $page->attYear, $class);
        }
    }
}
