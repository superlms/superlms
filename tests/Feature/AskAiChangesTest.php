<?php

namespace Tests\Feature;

use App\Livewire\Components\GeminiAssistant;
use App\Livewire\SuperAdmin\Users;
use App\Models\User;
use App\Services\Gemini\LmsChanges;
use App\Services\Gemini\LmsScope;
use App\Services\Gemini\LmsToolbox;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Ask AI reads AND writes for the Super Admin (user's ask, 2026-12-23): it
 * shows the change on a review card and makes it only on "Yes, do it". A sub
 * super admin's Ask AI only reads until areas are ticked for it on Users;
 * school logins only read, as before.
 */
class AskAiChangesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key'              => 'base64:' . base64_encode(str_repeat('w', 32)),
            'cache.default'        => 'array',
            'gemini.api_key'       => 'test-key',
            'gemini.model'         => 'main-model',
            'gemini.fallback_models' => '',
            'gemini.cache.enabled' => false,
        ]);
        Cache::flush();
        Http::swap(new Factory());

        Schema::create('organizations', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('serial_number')->nullable(); $t->boolean('status')->default(true);
            $t->string('school_code')->nullable(); $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            foreach (['name', 'email', 'role', 'mobile_number', 'alternative_mobile', 'address', 'gender', 'image', 'password', 'password_plain', 'username'] as $c) {
                $t->string($c)->nullable();
            }
            $t->date('dob')->nullable(); $t->date('date_of_joining')->nullable();
            $t->boolean('is_active')->default(true);
            $t->text('permissions')->nullable();
            $t->unsignedBigInteger('allowed_organization_id')->nullable();
            $t->unsignedBigInteger('organization_id')->default(0);
            $t->timestamp('last_login_at')->nullable();
            $t->timestamps();
        });
        Schema::create('standards', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->string('name'); $t->string('code')->nullable(); $t->timestamps();
        });
        Schema::create('sections', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id')->nullable(); $t->unsignedBigInteger('standard_id'); $t->string('name'); $t->timestamps();
        });
        Schema::create('student_details', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->unsignedBigInteger('user_id')->nullable();
            $t->string('full_name'); $t->string('admission_no')->nullable(); $t->string('phone')->nullable();
            $t->unsignedBigInteger('standard_id')->nullable(); $t->unsignedBigInteger('section_id')->nullable(); $t->timestamps();
        });
        Schema::create('announcements', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->unsignedBigInteger('user_id')->nullable();
            $t->string('type')->nullable(); $t->unsignedBigInteger('standard_id')->nullable();
            $t->string('announcement_name'); $t->text('announcement_content')->nullable(); $t->timestamps();
        });
        Schema::create('fee_payments', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('organization_id'); $t->decimal('amount', 10, 2)->default(0); $t->timestamps();
        });
        (require base_path('database/migrations/2026_12_23_120000_add_ask_ai_write_access.php'))->up();

        DB::table('organizations')->insert([
            ['id' => 1, 'name' => 'Sunrise School', 'serial_number' => '001', 'status' => 1],
            ['id' => 2, 'name' => 'Moon School', 'serial_number' => '002', 'status' => 1],
        ]);
        DB::table('users')->insert([
            ['id' => 1, 'name' => 'Super', 'email' => 'super@example.com', 'role' => 'super-admin', 'organization_id' => 0],
            ['id' => 2, 'name' => 'Sub All', 'email' => 'sub@example.com', 'role' => 'sub-super-admin', 'organization_id' => 0],
            ['id' => 3, 'name' => 'Sub Moon', 'email' => 'moon@example.com', 'role' => 'sub-super-admin', 'organization_id' => 0],
            ['id' => 4, 'name' => 'Asha', 'email' => 'asha@sunrise.test', 'role' => 'admin', 'organization_id' => 1],
            ['id' => 10, 'name' => 'Riya', 'email' => 'riya@sunrise.test', 'role' => 'student', 'organization_id' => 1],
        ]);
        DB::table('users')->where('id', 3)->update(['allowed_organization_id' => 2, 'ai_write_modules' => json_encode(['students'])]);
        DB::table('standards')->insert([
            ['id' => 1, 'organization_id' => 1, 'name' => 'Class 1'],
            ['id' => 2, 'organization_id' => 1, 'name' => 'Class 10'],
            ['id' => 3, 'organization_id' => 2, 'name' => 'Class 1'],
        ]);
        DB::table('student_details')->insert([
            ['id' => 1, 'organization_id' => 1, 'user_id' => 10, 'full_name' => 'Riya Sharma', 'admission_no' => 'S-1', 'phone' => '9000000001', 'standard_id' => 1],
            ['id' => 2, 'organization_id' => 1, 'user_id' => null, 'full_name' => 'Aman Gupta', 'admission_no' => 'S-2', 'phone' => '9000000002', 'standard_id' => 2],
            ['id' => 3, 'organization_id' => 2, 'user_id' => null, 'full_name' => 'Moon Kid', 'admission_no' => 'M-1', 'phone' => '9000000003', 'standard_id' => 3],
        ]);
    }

    private function toolbox(int $userId, bool $writes = true): LmsToolbox
    {
        $scope = LmsScope::for(User::find($userId));

        return new LmsToolbox($writes ? $scope : $scope->readOnly());
    }

    private function names(LmsToolbox $box): array
    {
        return array_column($box->declarations(), 'name');
    }

    public function test_who_may_change_what(): void
    {
        $super = LmsScope::for(User::find(1));
        $this->assertTrue($super->canWrite('students') && $super->canWrite('platform'));

        // A sub super admin only reads until areas are ticked for it.
        $sub = LmsScope::for(User::find(2));
        $this->assertFalse($sub->writes());
        $this->assertTrue($sub->can('students'));

        $moon = LmsScope::for(User::find(3));
        $this->assertTrue($moon->canWrite('students'));
        $this->assertFalse($moon->canWrite('fees'));

        // School logins only ever read.
        $this->assertFalse(LmsScope::for(User::find(4))->writes());

        $this->assertContains('propose_change', $this->names($this->toolbox(1)));
        $this->assertNotContains('propose_change', $this->names($this->toolbox(1, false)), 'the app reads only');
        $this->assertNotContains('propose_change', $this->names($this->toolbox(2)));
        $this->assertNotContains('propose_change', $this->names($this->toolbox(4)));

        // A read-only login and one that writes never share a context cache.
        $this->assertNotSame($super->key(), $super->readOnly()->key());
        $this->assertSame(LmsScope::for(User::find(4))->key(), LmsScope::for(User::find(4))->readOnly()->key());
    }

    public function test_a_proposal_changes_nothing_and_yes_makes_it(): void
    {
        $box   = $this->toolbox(1);
        $reply = $box->run('propose_change', [
            'action'  => 'update', 'entity' => 'students', 'school' => 'Sunrise School',
            'ids'     => [1],
            'changes' => [['field' => 'phone', 'value' => '9999999999'], ['field' => 'user.is_active', 'value' => 'false']],
            'summary' => 'Riya ka phone badlo aur login band karo',
        ]);

        $this->assertStringContainsString('NOTHING has changed', $reply['status'] ?? '');
        $this->assertSame('9000000001', DB::table('student_details')->where('id', 1)->value('phone'));
        $this->assertSame(1, (int) DB::table('users')->where('id', 10)->value('is_active'));

        $plan = $box->proposals()[0];
        $this->assertSame('Change 1 student', $plan['title']);
        $this->assertSame('Sunrise School', $plan['school']);
        $this->assertSame(['Record', 'Phone', 'Login: is active'], $plan['head']);
        $this->assertSame([['Riya Sharma', '9000000001 → 9999999999', '1 → 0']], $plan['rows']);

        $done = LmsChanges::apply(User::find(1), $plan);

        $this->assertTrue($done['ok'], $done['text']);
        $this->assertSame('Done — 1 student changed.', $done['text']);
        $this->assertSame('9999999999', DB::table('student_details')->where('id', 1)->value('phone'));
        $this->assertSame(0, (int) DB::table('users')->where('id', 10)->value('is_active'));

        $log = DB::table('assistant_changes')->first();
        $this->assertSame(1, (int) $log->user_id);
        $this->assertSame('update', $log->action);
        $this->assertSame([1], json_decode($log->row_ids, true));
        $this->assertSame('9000000001', json_decode($log->before, true)['1']['phone']);
    }

    public function test_a_read_only_login_is_told_so_and_proposes_nothing(): void
    {
        // Sub Moon may change students, not announcements or fees.
        $box = $this->toolbox(3);
        $reply = $box->run('propose_change', ['action' => 'create', 'entity' => 'announcements', 'changes' => [['field' => 'announcement_name', 'value' => 'Holiday']], 'summary' => 'x']);

        $this->assertStringContainsString('may only READ', $reply['error'] ?? '');
        $this->assertSame([], $box->proposals());

        // And write access taken away between the card and the click: not made.
        $plan = $box->run('propose_change', ['action' => 'update', 'entity' => 'students', 'ids' => [3], 'changes' => [['field' => 'phone', 'value' => '1']], 'summary' => 'x']);
        $this->assertArrayNotHasKey('error', $plan);
        DB::table('users')->where('id', 3)->update(['ai_write_modules' => json_encode([])]);

        $done = LmsChanges::apply(User::find(3), $box->proposals()[0]);
        $this->assertFalse($done['ok']);
        $this->assertSame('9000000003', DB::table('student_details')->where('id', 3)->value('phone'));
    }

    public function test_a_pinned_sub_super_admin_cannot_reach_another_school(): void
    {
        $box   = $this->toolbox(3);
        $reply = $box->run('propose_change', ['action' => 'update', 'entity' => 'students', 'ids' => [1, 2], 'changes' => [['field' => 'phone', 'value' => '1']], 'summary' => 'x']);

        $this->assertStringContainsString('No rows match', $reply['error'] ?? '');

        // A plan for another school, however it was made, is refused at the click.
        $done = LmsChanges::apply(User::find(3), ['action' => 'update', 'entity' => 'students', 'org' => 1, 'ids' => [1], 'changes' => ['phone' => '1'], 'module' => 'students']);
        $this->assertFalse($done['ok']);
        $this->assertSame('9000000001', DB::table('student_details')->where('id', 1)->value('phone'));
    }

    public function test_money_people_and_locked_fields_stay_with_their_screens(): void
    {
        $box = $this->toolbox(1);

        $this->assertStringContainsString('own screens', $box->run('propose_change', ['action' => 'update', 'entity' => 'fee_payments', 'ids' => [1], 'changes' => [['field' => 'amount', 'value' => '0']], 'summary' => 'x'])['error'] ?? '');
        $this->assertStringContainsString('own screen', $box->run('propose_change', ['action' => 'create', 'entity' => 'students', 'school' => '001', 'changes' => [['field' => 'full_name', 'value' => 'New']], 'summary' => 'x'])['error'] ?? '');
        $this->assertStringContainsString('own screen', $box->run('propose_change', ['action' => 'delete', 'entity' => 'students', 'ids' => [1], 'summary' => 'x'])['error'] ?? '');
        $this->assertStringContainsString('never changed here', $box->run('propose_change', ['action' => 'update', 'entity' => 'students', 'ids' => [1], 'changes' => [['field' => 'organization_id', 'value' => '2']], 'summary' => 'x'])['error'] ?? '');
        $this->assertStringContainsString('never changed here', $box->run('propose_change', ['action' => 'update', 'entity' => 'logins', 'ids' => [10], 'changes' => [['field' => 'role', 'value' => 'super-admin']], 'summary' => 'x'])['error'] ?? '');

        // Platform logins are out of reach of a change.
        $this->assertStringContainsString('No rows match', $box->run('propose_change', ['action' => 'update', 'entity' => 'logins', 'ids' => [2], 'changes' => [['field' => 'name', 'value' => 'X']], 'summary' => 'x'])['error'] ?? '');

        // Rows must be named: no change to everything.
        $this->assertStringContainsString('Name the rows', $box->run('propose_change', ['action' => 'update', 'entity' => 'students', 'changes' => [['field' => 'phone', 'value' => '1']], 'summary' => 'x'])['error'] ?? '');

        $this->assertSame([], $box->proposals());
    }

    public function test_a_class_by_name_is_that_class_only(): void
    {
        $box = $this->toolbox(1);
        $box->run('propose_change', [
            'action' => 'update', 'entity' => 'students', 'school' => 'Sunrise School', 'standard' => 'Class 1',
            'changes' => [['field' => 'phone', 'value' => '1234567890']], 'summary' => 'Class 1 ke phone',
        ]);

        // "Class 1" is not "Class 10", and not Moon School's Class 1.
        $this->assertSame([1], $box->proposals()[0]['ids']);

        $none = $this->toolbox(1)->run('propose_change', [
            'action' => 'update', 'entity' => 'students', 'school' => 'Sunrise School', 'standard' => 'Class 9',
            'changes' => [['field' => 'phone', 'value' => '1']], 'summary' => 'x',
        ]);
        $this->assertStringContainsString('No rows match', $none['error'] ?? '');

        // A class given by name as the new value, too.
        $move = $this->toolbox(1);
        $move->run('propose_change', ['action' => 'update', 'entity' => 'students', 'school' => '001', 'ids' => [1], 'changes' => [['field' => 'class', 'value' => 'Class 10']], 'summary' => 'x']);
        $this->assertSame(['standard_id' => 2], $move->proposals()[0]['changes']);
        $this->assertSame([['Riya Sharma', 'Class 1 → Class 10']], $move->proposals()[0]['rows']);
    }

    public function test_an_announcement_is_added_and_deleted_after_yes(): void
    {
        $box = $this->toolbox(1);
        $box->run('propose_change', [
            'action' => 'create', 'entity' => 'announcements', 'school' => 'Moon School',
            'changes' => [['field' => 'announcement_name', 'value' => 'Winter holidays'], ['field' => 'announcement_content', 'value' => '25 Dec se 1 Jan tak']],
            'summary' => 'Moon School mein chhutti ki soochna',
        ]);
        $plan = $box->proposals()[0];
        $this->assertSame('Add 1 announcement', $plan['title']);
        $this->assertSame(0, DB::table('announcements')->count());

        $this->assertTrue(LmsChanges::apply(User::find(1), $plan)['ok']);
        $row = DB::table('announcements')->first();
        $this->assertSame([2, 1, 'Winter holidays'], [(int) $row->organization_id, (int) $row->user_id, $row->announcement_name]);

        $del = $this->toolbox(1);
        $del->run('propose_change', ['action' => 'delete', 'entity' => 'announcements', 'ids' => [(int) $row->id], 'summary' => 'hatao']);
        $this->assertTrue(LmsChanges::apply(User::find(1), $del->proposals()[0])['ok']);
        $this->assertSame(0, DB::table('announcements')->count());
    }

    private function gemini(array ...$responses): void
    {
        Http::fake(['*' => Http::sequence(array_map(fn ($r) => Http::response($r, 200), $responses))]);
    }

    public function test_the_panel_shows_the_card_and_makes_it_once_on_yes(): void
    {
        $this->actingAs(User::find(1));
        $call = ['candidates' => [['content' => ['role' => 'model', 'parts' => [['functionCall' => ['name' => 'propose_change', 'args' => [
            'action' => 'update', 'entity' => 'students', 'school' => 'Sunrise School', 'ids' => [2],
            'changes' => [['field' => 'phone', 'value' => '8888888888']], 'summary' => 'Aman ka phone badlo',
        ]]]]]]]];
        $text = ['candidates' => [['content' => ['parts' => [['text' => 'Card dekhiye aur "Yes, do it" dabaiye.']]]]]];
        $this->gemini($call, $text, $call, $text);

        $page = Livewire::test(GeminiAssistant::class)->set('prompt', 'Aman ka phone 8888888888 kar do')->call('submit')->call('run');

        $card = $page->get('messages')[1]['changes'][0];
        $this->assertSame(['waiting', 'Change 1 student'], [$card['state'], $card['title']]);
        $this->assertArrayNotHasKey('plan', $card, 'the plan stays on the server');
        $this->assertStringContainsString('Yes, do it', $page->html());
        $this->assertSame('9000000002', DB::table('student_details')->where('id', 2)->value('phone'));

        $page->call('approveChange', 1, 0);
        $this->assertSame('8888888888', DB::table('student_details')->where('id', 2)->value('phone'));
        $this->assertSame('done', $page->get('messages')[1]['changes'][0]['state']);
        $messages = $page->get('messages');
        $this->assertSame('Done — 1 student changed.', end($messages)['text']);

        // A second click finds nothing to make.
        DB::table('student_details')->where('id', 2)->update(['phone' => '7']);
        $page->call('approveChange', 1, 0);
        $this->assertSame('7', DB::table('student_details')->where('id', 2)->value('phone'));
        $this->assertSame(1, DB::table('assistant_changes')->count());

        // Cancel makes nothing.
        $page->set('prompt', 'phir se')->call('submit')->call('run');
        $last = count($page->get('messages')) - 1;
        $page->call('rejectChange', $last, 0);
        $this->assertSame('7', DB::table('student_details')->where('id', 2)->value('phone'));
        $this->assertSame('cancelled', $page->get('messages')[$last]['changes'][0]['state']);
    }

    public function test_a_school_admins_assistant_still_only_reads(): void
    {
        $this->actingAs(User::find(4));
        $sent = [];
        Http::fake(function ($request) use (&$sent) {
            $sent[] = $request->data();

            return Http::response(['candidates' => [['content' => ['parts' => [['text' => 'ok']]]]]], 200);
        });

        Livewire::test(GeminiAssistant::class)->set('prompt', 'Riya ka phone badlo')->call('submit')->call('run');

        $tools  = array_column((array) data_get($sent[0], 'tools.0.functionDeclarations', []), 'name');
        $system = (string) data_get($sent[0], 'systemInstruction.parts.0.text', '');
        $this->assertNotContains('propose_change', $tools);
        $this->assertStringContainsString("- You are READ-ONLY. You cannot create, edit or delete anything. If\n  asked to, say so and point to the screen in the panel where they can.", $system);
    }

    public function test_users_screen_gives_a_sub_super_admin_write_areas(): void
    {
        $this->actingAs(User::find(1));

        $page = Livewire::test(Users::class)->call('edit', 2);
        $this->assertSame([], $page->get('aiWriteModules'));
        $this->assertStringContainsString('Ask AI — write access', $page->html());

        $page->call('view', 2);
        $this->assertStringContainsString('Read only', $page->html());

        $page->call('edit', 3);
        $this->assertSame(['students'], $page->get('aiWriteModules'));

        $page->call('view', 3);
        $this->assertStringContainsString('Read + write: Students', preg_replace('/\s+/', ' ', $page->html()));
    }

    // ── Exactly what was asked (2026-12-24) ─────────────────────────────

    private const XMAS = [['field' => 'announcement_name', 'value' => 'Merry Christmas'], ['field' => 'announcement_content', 'value' => 'Kal chhutti hai']];

    private function announce(array $args): array
    {
        $box   = $this->toolbox(1);
        $reply = $box->run('propose_change', $args + ['action' => 'create', 'entity' => 'announcements', 'summary' => 'x']);

        return [$reply, $box->proposals()];
    }

    public function test_every_school_gets_its_own_copy(): void
    {
        DB::table('organizations')->insert(['id' => 3, 'name' => 'Closed School', 'serial_number' => '003', 'status' => 0]);
        $long = str_repeat('Lamba sandesh ', 60);

        [, $plans] = $this->announce(['schools' => ['all'], 'changes' => [self::XMAS[0], ['field' => 'announcement_content', 'value' => $long]]]);

        $this->assertCount(1, $plans);
        $this->assertSame('Add 1 announcement in 2 schools', $plans[0]['title']);
        $this->assertSame(['Moon School', 'Sunrise School'], $plans[0]['schools']);
        $this->assertCount(1, $plans[0]['items'], 'shown once, not once a school');
        $this->assertSame([
            ['label' => 'Title', 'now' => 'Merry Christmas'],
            ['label' => 'Message', 'now' => trim($long)],
            ['label' => 'For', 'now' => 'Everyone (students and teachers)'],
        ], $plans[0]['items'][0]['fields'], 'the whole message, and who gets it');

        $done = LmsChanges::apply(User::find(1), $plans[0]);
        $this->assertSame('Done — 2 announcements added in 2 schools.', $done['text']);
        $this->assertSame([1, 2], DB::table('announcements')->orderBy('organization_id')->pluck('organization_id')->map(fn ($i) => (int) $i)->all());
        $this->assertSame(['all'], DB::table('announcements')->distinct()->pluck('type')->all());
    }

    public function test_the_same_record_twice_in_one_school_is_refused(): void
    {
        [$reply, $plans] = $this->announce(['school' => 'Sunrise School', 'rows' => [['fields' => self::XMAS], ['fields' => self::XMAS]]]);

        $this->assertStringContainsString('SAME school', $reply['error'] ?? '');
        $this->assertSame([], $plans);
    }

    public function test_a_school_that_could_be_several_is_asked_about(): void
    {
        [$reply, $plans] = $this->announce(['school' => 'School', 'changes' => self::XMAS]);
        $this->assertStringContainsString('fits several schools: Moon School (002), Sunrise School (001)', $reply['error'] ?? '');
        $this->assertSame([], $plans);

        // Told that, it may not pick one itself or take them all: the user says which.
        $box = $this->toolbox(1);
        foreach ([['school' => 'School'], ['school' => 'Moon School'], ['schools' => ['Moon School', 'Sunrise School']], ['schools' => ['all']]] as $schools) {
            $box->run('propose_change', $schools + ['action' => 'create', 'entity' => 'announcements', 'changes' => self::XMAS, 'summary' => 'x']);
        }
        $this->assertSame([], $box->proposals());

        [$reply] = $this->announce(['changes' => self::XMAS]);
        $this->assertStringContainsString('Which school', $reply['error'] ?? '');

        [, $plans] = $this->announce(['school' => 'Moon', 'changes' => self::XMAS]);
        $this->assertSame('Moon School', $plans[0]['school'], 'part of a name only one school has');
    }

    public function test_the_schools_chosen_are_held_against_the_users_own_words(): void
    {
        DB::table('organizations')->insert([
            ['id' => 11, 'name' => 'RBS INTER COLLEGE', 'serial_number' => '011', 'status' => 1],
            ['id' => 12, 'name' => 'ADARSH SATYADEV INTER COLLEGE', 'serial_number' => '012', 'status' => 1],
        ]);
        [$rbs, $adarsh] = ['RBS INTER COLLEGE', 'ADARSH SATYADEV INTER COLLEGE'];

        foreach ([
            ['Inter College mein ek announcement dalo', [$rbs], false],
            ['Inter College mein ek announcement dalo', [$rbs, $adarsh], false],
            ['dono inter college mein announcement dalo', [$rbs, $adarsh], true],
            ['dono inter college mein announcement dalo', [$rbs], false],
            ['RBS mein announcement dalo', [$rbs], true],
            ['adarsh satyadev inter college mein dalo', [$adarsh], true],
            ['Aadarsh inter college mein dalo', [$adarsh], true],
            ['adarsh satyadev inter college mein dalo', [$rbs], false],
            ['RBS aur Adarsh mein dalo', [$rbs, $adarsh], true],
            ['pehle wale mein dalo', [$rbs], true],
            ['sab schools mein dalo', ['all'], true],
        ] as [$said, $schools, $ok]) {
            $box = $this->toolbox(1);
            $box->userSaid($said);
            $box->run('propose_change', ['action' => 'create', 'entity' => 'announcements', 'schools' => $schools, 'changes' => self::XMAS, 'summary' => 'x']);
            $this->assertCount($ok ? 1 : 0, $box->proposals(), $said . ' → ' . implode(' + ', $schools));
        }
    }

    public function test_a_value_its_screen_would_not_take_is_refused(): void
    {
        foreach ([
            [[...self::XMAS, ['field' => 'type', 'value' => 'general']], 'is one of: all, user, teacher'],
            [[self::XMAS[0]], 'announcement_content'],
            [[self::XMAS[0], ['field' => 'announcement_content', 'value' => str_repeat('a', 3001)]], 'at most 3000'],
            [[...self::XMAS, ['field' => 'type', 'value' => 'teacher'], ['field' => 'class', 'value' => 'Class 10']], 'for one class'],
        ] as [$changes, $why]) {
            [$reply, $plans] = $this->announce(['school' => 'Sunrise School', 'changes' => $changes]);
            $this->assertStringContainsString($why, $reply['error'] ?? '');
            $this->assertSame([], $plans);
        }

        // For one class: then it is for students.
        [, $plans] = $this->announce(['school' => 'Sunrise School', 'changes' => [...self::XMAS, ['field' => 'class', 'value' => 'Class 10']]]);
        $this->assertSame('user', $plans[0]['copies'][0]['values']['type']);

        // A class only one of the schools has: says which one lacks it.
        [$reply] = $this->announce(['schools' => ['all'], 'changes' => [...self::XMAS, ['field' => 'class', 'value' => 'Class 10']]]);
        $this->assertStringContainsString('Moon School: No standard named "Class 10"', $reply['error'] ?? '');
    }

    public function test_a_pinned_login_adds_in_its_own_school_only(): void
    {
        DB::table('users')->where('id', 3)->update(['ai_write_modules' => json_encode(['announcements'])]);
        $box = $this->toolbox(3);
        $box->run('propose_change', ['action' => 'create', 'entity' => 'announcements', 'schools' => ['all'], 'changes' => self::XMAS, 'summary' => 'x']);
        $plan = $box->proposals()[0];
        $this->assertSame('Moon School', $plan['school']);

        $plan['copies'][] = ['org' => 1, 'values' => $plan['copies'][0]['values']];
        $this->assertFalse(LmsChanges::apply(User::find(3), $plan)['ok']);
        $this->assertSame(0, DB::table('announcements')->count());
    }

    public function test_an_update_shows_every_row_before_and_after(): void
    {
        foreach (range(100, 119) as $id) {
            DB::table('student_details')->insert(['id' => $id, 'organization_id' => $id % 2 + 1, 'full_name' => "Kid {$id}", 'phone' => '1']);
        }
        $box = $this->toolbox(1);
        $box->run('propose_change', ['action' => 'update', 'entity' => 'students', 'ids' => range(100, 119), 'changes' => [['field' => 'phone', 'value' => '2']], 'summary' => 'x']);
        $plan = $box->proposals()[0];

        $this->assertCount(20, $plan['items']);
        $this->assertSame(0, $plan['more']);
        $this->assertSame(['name' => 'Kid 100', 'school' => 'Sunrise School', 'fields' => [['label' => 'Phone', 'was' => '1', 'now' => '2']]], $plan['items'][0]);
    }

    public function test_a_card_it_only_talks_about_is_asked_for_once(): void
    {
        $this->actingAs(User::find(1));
        $says = fn (string $text) => ['candidates' => [['content' => ['parts' => [['text' => $text]]]]]];
        $call = ['candidates' => [['content' => ['role' => 'model', 'parts' => [['functionCall' => ['name' => 'propose_change', 'args' => [
            'action' => 'create', 'entity' => 'announcements', 'schools' => ['all'], 'changes' => self::XMAS, 'summary' => 'Christmas',
        ]]]]]]]];
        $this->gemini($says('Card taiyar hai, "Yes, do it" dabaiye.'), $call, $says('Card dekhiye.'));

        $page = Livewire::test(GeminiAssistant::class)->set('prompt', 'Sab schools mein Christmas announcement dalo')->call('submit')->call('run');

        $this->assertCount(1, $page->get('messages')[1]['changes']);
        $page->assertSee('In these 2 schools')->assertSee('Kal chhutti hai')->assertSee('Everyone (students and teachers)');
    }
}
