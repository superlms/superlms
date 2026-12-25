<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureModuleEnabled;
use App\Livewire\Admin\More;
use App\Livewire\SuperAdmin\Schools;
use App\Models\Organization;
use App\Models\User;
use App\Support\ModuleAccess;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Every tile of the school admin's More screen is a module (user's ask of
 * 2026-12-07): the Super Admin ticks it in the school's Modules tab and in
 * Add School's step 2; a tile turned off leaves More and its page is blocked.
 * All are on by default, so a school with nothing saved keeps every tile.
 */
class AdminMoreModulesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $flag = new \ReflectionProperty(Organization::class, 'moduleTableExists');
        $flag->setValue(null, null);

        Schema::create('organizations', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->string('role')->nullable();
            $t->unsignedBigInteger('organization_id')->nullable(); $t->timestamps();
        });
        Schema::create('module_organization', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->string('module_key'); $t->boolean('enabled')->default(true); $t->timestamps();
        });

        DB::table('organizations')->insert([['id' => 1, 'name' => 'Sunrise School'], ['id' => 2, 'name' => 'Moon School']]);
        DB::table('users')->insert([
            ['id' => 5, 'name' => 'Asha', 'role' => 'admin', 'organization_id' => 1],
            ['id' => 6, 'name' => 'Ben', 'role' => 'admin', 'organization_id' => 2],
        ]);
    }

    private function off(int $orgId, string $key): void
    {
        DB::table('module_organization')->updateOrInsert(
            ['organization_id' => $orgId, 'module_key' => $key],
            ['enabled' => false],
        );
    }

    private function tiles(int $userId): array
    {
        $this->actingAs(User::find($userId));
        $more = new More();
        $more->mount();

        return array_column($more->items, 'title');
    }

    public function test_every_more_tile_belongs_to_a_module_that_is_on_by_default(): void
    {
        $shown = (new Schools())->shownModules();

        foreach ((new More())->items as $item) {
            $key = ModuleAccess::moduleForLink($item['route']);
            // ITI is ticked in the school's Other tab, and off until then (AdminItiTest).
            if ($key === 'iti') {
                $this->assertFalse((bool) config('modules.iti.default'));
                continue;
            }
            $this->assertNotNull($key, "{$item['title']} has no module");
            $this->assertArrayHasKey($key, $shown, "{$item['title']} is not offered to the Super Admin");
            $this->assertTrue((bool) config("modules.{$key}.default"), "{$item['title']} is off by default");
        }

        // Exam Copy has a module of its own now; Exam keeps its other screens.
        $this->assertSame('exam_copy', ModuleAccess::moduleForLink('admin.exam-copy'));
        $this->assertSame('exam', ModuleAccess::moduleForLink('admin.add-exam'));
        $this->assertSame('gatepass', ModuleAccess::moduleForLink('admin.gatepass.pdf'));

        // Still last, and the core screens stay core.
        $this->assertSame('notification', array_key_last(config('modules')));
        foreach (['admin.home', 'admin.student', 'admin.teacher', 'admin.analytics', 'admin.more', 'admin.profile'] as $core) {
            $this->assertNull(ModuleAccess::moduleForLink($core), "{$core} became a module");
        }

        // A school with nothing saved keeps every tile.
        $this->assertCount(18, $this->tiles(5));
    }

    public function test_a_tile_turned_off_leaves_more_only_for_that_school(): void
    {
        $this->off(1, 'reception');
        $this->off(1, 'setting');
        $this->off(1, 'terms_of_use');

        $tiles = $this->tiles(5);
        $this->assertNotContains('Reception', $tiles);
        $this->assertNotContains('Setting', $tiles);
        $this->assertNotContains('Terms Of Use', $tiles);
        $this->assertContains('Gatepass', $tiles);
        $this->assertCount(15, $tiles);

        $this->assertCount(18, $this->tiles(6));   // the other school is untouched
    }

    public function test_the_page_of_a_tile_turned_off_is_blocked(): void
    {
        $this->off(1, 'boards');
        $guard = new EnsureModuleEnabled();
        $pass  = fn () => response('ok');

        $request = function (string $route, int $userId) {
            $r = Request::create('/x');
            $r->setRouteResolver(fn () => (new \Illuminate\Routing\Route('GET', '/x', []))->name($route));
            $r->setUserResolver(fn () => User::find($userId));
            return $r;
        };

        $this->assertSame('ok', $guard->handle($request('admin.boards', 6), $pass)->getContent());
        $this->assertSame('ok', $guard->handle($request('admin.gatepass', 5), $pass)->getContent());

        try {
            $guard->handle($request('admin.boards', 5), $pass);
            $this->fail('Boards opened for a school without the module');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_more_says_so_when_a_school_has_none_of_its_tiles(): void
    {
        foreach ((new More())->items as $item) {
            $this->off(1, ModuleAccess::moduleForLink($item['route']));
        }

        $this->assertSame([], $this->tiles(5));
        $html = view('livewire.admin.more', ['items' => [], 'organization' => 1])->render();
        $this->assertStringContainsString('Nothing here for your school yet.', $html);
    }

    public function test_exam_copy_stays_off_where_exam_was_off(): void
    {
        $this->off(2, 'exam');
        DB::table('module_organization')->insert(['organization_id' => 1, 'module_key' => 'exam', 'enabled' => true]);

        $migration = require database_path('migrations/2026_12_07_200000_split_exam_copy_module.php');
        $migration->up();
        $migration->up();   // a second run adds nothing

        $this->assertSame(1, DB::table('module_organization')->where('module_key', 'exam_copy')->count());
        $this->assertFalse(Organization::find(2)->hasModule('exam_copy'));
        $this->assertTrue(Organization::find(1)->hasModule('exam_copy'));
    }
}
