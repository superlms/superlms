<?php

namespace Tests\Feature;

use App\Http\Controllers\v1\AdminStudentController;
use App\Models\Student\StudentDetail;
use App\Support\Import\ImportFields;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * A student has one address (2027-01-01): local and permanent are no longer
 * asked for apart. What only a permanent one held still shows, and an app from
 * before still saves its two.
 */
class StudentOneAddressTest extends TestCase
{
    private function columns(array $sent): array
    {
        $method = new \ReflectionMethod(AdminStudentController::class, 'detailData');
        $data = $method->invoke(app(AdminStudentController::class), new Request($sent), 1, 1, null, null, null);

        return array_intersect_key($data, ['local_address' => 1, 'permanent_address' => 1]);
    }

    public function test_the_address_is_the_local_one_else_the_permanent_one(): void
    {
        $of = fn ($local, $permanent) => (new StudentDetail(['local_address' => $local, 'permanent_address' => $permanent]))->address;

        $this->assertSame('12 Civil Lines', $of('12 Civil Lines', '7 Abu Lane'));
        $this->assertSame('7 Abu Lane', $of(null, '7 Abu Lane'));
        $this->assertSame('7 Abu Lane', $of(' ', '7 Abu Lane'));
        $this->assertNull($of('', ''));
    }

    public function test_saving_it_leaves_an_older_permanent_one_unless_it_is_cleared(): void
    {
        $this->assertSame(['local_address' => 'New Road'], StudentDetail::addressColumns(' New Road '));
        $this->assertSame(['local_address' => null, 'permanent_address' => null], StudentDetail::addressColumns(''));
    }

    public function test_the_app_sends_one_and_an_older_app_still_sends_two(): void
    {
        $this->assertSame(['local_address' => 'New Road'], $this->columns(['address' => 'New Road']));
        $this->assertSame(['local_address' => null, 'permanent_address' => null], $this->columns(['address' => null]));
        $this->assertSame(['local_address' => 'A', 'permanent_address' => 'B'], $this->columns(['local_address' => 'A', 'permanent_address' => 'B']));
    }

    public function test_the_pen_number_is_saved_only_when_the_app_sends_it(): void
    {
        $method = new \ReflectionMethod(AdminStudentController::class, 'detailData');
        $data = fn (array $sent) => $method->invoke(app(AdminStudentController::class), new Request($sent), 1, 1, null, null, null);

        $this->assertSame('20123456789', $data(['pen_no' => ' 20123456789 '])['pen_no']);
        $this->assertNull($data(['pen_no' => null])['pen_no']);
        // An app from before it was asked: what the panel saved is left alone.
        $this->assertArrayNotHasKey('pen_no', $data(['name' => 'Kavya']));
    }

    public function test_a_file_s_permanent_address_is_read_when_it_has_no_other(): void
    {
        $this->assertSame(1, ImportFields::guess('students', ['Name', 'Permanent Address'])['local_address']);
        $this->assertSame(2, ImportFields::guess('students', ['Name', 'Permanent Address', 'Address'])['local_address']);
    }
}
