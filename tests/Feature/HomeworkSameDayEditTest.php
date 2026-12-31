<?php

namespace Tests\Feature;

use App\Http\Controllers\v1\HomeWorkController;
use App\Models\Admin\HomeWork;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The teacher app's homework: edited and deleted only on the day it was set, until
 * midnight; each homework carries its subject's icon.
 */
class HomeworkSameDayEditTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        HomeWork::flushEventListeners();                            // no pushes from a test

        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('role')->nullable();
            $t->unsignedBigInteger('organization_id')->nullable(); $t->timestamps();
        });
        foreach (['standards', 'sections', 'subjects'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id(); $t->string('name'); $t->string('code')->nullable();
                $t->unsignedBigInteger('organization_id')->nullable(); $t->timestamps();
            });
            DB::table($table)->insert(['id' => 1, 'name' => $table === 'subjects' ? 'Mathematics' : 'A', 'organization_id' => 9]);
        }
        Schema::create('home_works', function (Blueprint $t) {
            $t->id();
            foreach (['organization_id', 'user_id', 'standard_id', 'section_id', 'subject_id'] as $c) $t->unsignedBigInteger($c);
            $t->string('title'); $t->text('description')->nullable(); $t->string('file')->nullable(); $t->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Homework set at 9 in the evening of 31 December by a $role. */
    private function homework(string $role): HomeWork
    {
        Carbon::setTestNow('2026-12-31 21:00:00');
        $user = User::forceCreate(['name' => 'Anita', 'role' => $role, 'organization_id' => 9]);
        Auth::setUser($user);

        return HomeWork::create(['organization_id' => 9, 'user_id' => $user->id, 'standard_id' => 1,
            'section_id' => 1, 'subject_id' => 1, 'title' => 'Exercise 1']);
    }

    private function rename(HomeWork $hw, string $title)
    {
        return app(HomeWorkController::class)->updateHomeWork(new Request(['title' => $title]), $hw->id);
    }

    public function test_a_teacher_edits_until_midnight_and_not_after(): void
    {
        $hw = $this->homework('teacher');

        Carbon::setTestNow('2026-12-31 23:59:59');
        $res = $this->rename($hw, 'Exercise 2');
        $this->assertSame(200, $res->status());
        $this->assertSame('Exercise 2', $hw->fresh()->title);
        $this->assertStringContainsString('mathematics', $res->getData(true)['data']['subject_image']);

        Carbon::setTestNow('2027-01-01 00:00:00');
        $res = $this->rename($hw, 'Exercise 3');
        $this->assertSame(403, $res->status());
        $this->assertStringContainsString('on the day it was set', $res->getContent());
        $this->assertSame('Exercise 2', $hw->fresh()->title);
    }

    public function test_a_teacher_deletes_until_midnight_and_not_after(): void
    {
        $old = $this->homework('teacher');
        $delete = fn (HomeWork $hw) => app(HomeWorkController::class)->destroyHomeWork($hw->id);

        Carbon::setTestNow('2027-01-01 00:00:00');
        $res = $delete($old);
        $this->assertSame(403, $res->status());
        $this->assertStringContainsString('on the day it was set', $res->getContent());
        $this->assertNotNull($old->fresh());

        Carbon::setTestNow('2026-12-31 23:59:59');
        $this->assertSame(200, $delete($old)->status());
        $this->assertNull($old->fresh());
    }

    public function test_the_school_admin_is_not_held_to_the_day(): void
    {
        $hw = $this->homework('admin');

        Carbon::setTestNow('2027-01-03 10:00:00');
        $this->assertSame(200, $this->rename($hw, 'Corrected')->status());
        $this->assertSame('Corrected', $hw->fresh()->title);
        $this->assertSame(200, app(HomeWorkController::class)->destroyHomeWork($hw->id)->status());
        $this->assertNull($hw->fresh());
    }
}
