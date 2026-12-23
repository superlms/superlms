<?php

namespace Tests\Feature;

use App\Livewire\Chat\Messenger;
use App\Models\Chat\Call;
use App\Models\Chat\Message;
use App\Models\User;
use App\Support\ChatPerson;
use App\Support\Platform;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The admin app's Messages with the Super Admin in it (2026-12-22): the Super
 * Admin among the people, their messages on the phone as pushes, and calls
 * between a browser and the app (v1\AdminCallController) — the web's calls,
 * signed in with the app's token.
 */
class AdminAppCallTest extends TestCase
{
    /** @var array<int, array> every push asked for: [user ids, type, opts] */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('c', 32))]);
        ChatPerson::flush();
        // MySQL's NOW(), which reading a conversation uses, for the test's SQLite.
        DB::connection()->getPdo()->sqliteCreateFunction('NOW', fn () => now()->toDateTimeString(), 0);

        Schema::create('organizations', function (Blueprint $t) {
            $t->id(); $t->string('name')->nullable(); $t->string('logo')->nullable(); $t->timestamps();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->nullable(); $t->string('role')->nullable(); $t->string('image')->nullable();
            $t->unsignedBigInteger('organization_id')->nullable(); $t->unsignedBigInteger('allowed_organization_id')->nullable();
            $t->text('permissions')->nullable(); $t->boolean('is_active')->default(true); $t->string('mobile_number')->nullable();
            $t->string('remember_token')->nullable(); $t->timestamps();
        });
        foreach (['2026_05_22_120000_create_chat_tables', '2026_09_10_000001_extend_chat_messaging',
                  '2026_09_15_000001_create_chat_blocks_table', '2026_09_16_000001_add_attachment_received_at_to_chat_messages',
                  '2026_12_21_000001_create_chat_calls_tables'] as $m) {
            (require base_path("database/migrations/{$m}.php"))->up();
        }

        DB::table('organizations')->insert([['id' => 1, 'name' => 'Adarsh Public School', 'logo' => 'https://cdn.test/adarsh.png']]);
        DB::table('users')->insert([
            ['id' => 1,  'name' => 'Amit Dagur',   'role' => 'super-admin', 'organization_id' => null, 'image' => null, 'is_active' => 1],
            ['id' => 2,  'name' => 'Amit (other)', 'role' => 'super-admin', 'organization_id' => null, 'image' => null, 'is_active' => 1],
            ['id' => 10, 'name' => 'Adarsh Admin', 'role' => 'admin',       'organization_id' => 1, 'image' => 'https://cdn.test/me.jpg', 'is_active' => 1],
            ['id' => 12, 'name' => 'Adarsh Clerk', 'role' => 'sub-admin',   'organization_id' => 1, 'image' => null, 'is_active' => 1],
            ['id' => 13, 'name' => 'Adarsh Books', 'role' => 'accounts',    'organization_id' => 1, 'image' => null, 'is_active' => 1],
            ['id' => 20, 'name' => 'A Teacher',    'role' => 'teacher',     'organization_id' => 1, 'image' => null, 'is_active' => 1],
        ]);

        $this->mock(\App\Services\FirebaseNotificationService::class, function ($m) {
            $m->shouldReceive('notifyUserIds')->andReturnUsing(function (...$a) { $this->sent[] = $a; return true; });
        });
    }

    /** Pushes of one type, once each (the test's one application sends the earlier ones again after each request). */
    private function sent(string $type): array
    {
        return array_values(array_unique(array_filter($this->sent, fn ($a) => $a[1] === $type), SORT_REGULAR));
    }

    private function phone(int $userId): void
    {
        Sanctum::actingAs(User::find($userId));
    }

    /** The Super Admin's browser. */
    private function web(): string
    {
        $this->app['auth']->guard('superadmin')->setUser(User::find(1));

        return '?as=superadmin';
    }

    private function contactIds(): array
    {
        return collect($this->getJson('/api/v1/admin/chat/contacts')->assertOk()->json('data'))->pluck('user_id')->sort()->values()->all();
    }

    public function test_the_super_admin_is_in_the_apps_messages_and_their_messages_reach_the_phone(): void
    {
        // An admin has the main Super Admin login, drawn as on the web.
        $this->phone(10);
        $this->assertSame([1, 12, 13], $this->contactIds());
        $sa = collect($this->getJson('/api/v1/admin/chat/contacts')->json('data'))->firstWhere('user_id', 1);
        $this->assertSame(['Amit Dagur', Platform::logoUrl(), 'Super Admin · SuperLMS'], [$sa['name'], $sa['avatar'], $sa['subtitle']]);
        // … and the others keep theirs.
        $clerk = collect($this->getJson('/api/v1/admin/chat/contacts')->json('data'))->firstWhere('user_id', 12);
        $this->assertSame([null, 'Sub-admin'], [$clerk['avatar'], $clerk['subtitle']]);

        // A sub-admin, the Super Admin only once written to.
        $this->phone(12);
        $this->assertSame([10, 13], $this->contactIds());
        $this->getJson('/api/v1/admin/chat/with/1')->assertStatus(403);

        $this->actingAs(User::find(1));
        Livewire::test(Messenger::class)->call('openChat', 12)->call('sendMessage', 'Your fee report, please');

        $this->phone(12);
        $this->assertSame([1, 10, 13], $this->contactIds());
        $this->getJson('/api/v1/admin/chat/with/1')->assertOk()->assertJsonPath('data.messages.0.body', 'Your fee report, please')
            ->assertJsonPath('data.contact.subtitle', 'Super Admin · SuperLMS');
        $this->postJson('/api/v1/admin/chat/with/1', ['body' => 'Sending it today'])->assertStatus(201);
        $this->assertSame(1, Message::where('sender_id', 12)->count());
        $this->assertSame(1, DB::table('chat_conversations')->count());   // the one chat, both ways

        // The phone was told, as a chat message that opens this chat.
        $push = $this->sent('chat_message');
        $this->assertCount(1, $push);
        $this->assertSame([12], $push[0][0]);
        $this->assertSame(['Amit Dagur', 'Your fee report, please', 'UserChats'], [$push[0][2]['title'], $push[0][2]['body'], $push[0][2]['screen']]);
        $this->assertSame(['user_id' => 1, 'name' => 'Amit Dagur', 'avatar' => Platform::logoUrl(), 'subtitle' => 'Super Admin · SuperLMS', 'role' => 'super-admin'],
            $push[0][2]['params']['contact']);
        $this->assertSame(['admin', 12], [$push[0][2]['params']['userRole'], $push[0][2]['params']['accountId']]);

        // A school's own people chat on as before: no push.
        $this->actingAs(User::find(10));
        Livewire::test(Messenger::class)->call('openChat', 12)->call('sendMessage', 'Hi');
        $this->assertCount(1, $this->sent('chat_message'));

        // Not for a teacher's or a stranger's phone.
        $this->phone(20);
        $this->getJson('/api/v1/admin/chat/contacts')->assertStatus(403);
        $this->getJson('/api/v1/admin/chat/calls/poll')->assertStatus(403);
    }

    public function test_a_browser_and_the_app_call_each_other(): void
    {
        // A call needs a chat: the app asks for one with the person it calls.
        $this->phone(10);
        $chat = $this->postJson('/api/v1/admin/chat/with/1/conversation')->assertOk()->json('data.conversation_id');
        $this->assertSame($chat, $this->postJson('/api/v1/admin/chat/with/1/conversation')->json('data.conversation_id'));
        $this->postJson('/api/v1/admin/chat/with/2/conversation')->assertStatus(403);   // not the main login, and no chat yet

        // The Super Admin rings from the browser; the phone gets the call by push, and by asking.
        $id = $this->postJson('/chat/calls' . $this->web(), ['conversation_id' => $chat, 'kind' => 'video'])->assertOk()->json('call.id');
        $ring = $this->sent('incoming_call');
        $this->assertCount(1, $ring);
        $this->assertSame([10], $ring[0][0]);
        $this->assertSame('Video call from Amit Dagur', $ring[0][2]['title']);
        $p = $ring[0][2]['params'];
        $this->assertSame([$id, $chat, 'video', 10, 'Amit Dagur', Platform::logoUrl()],
            [$p['call_id'], $p['conversation_id'], $p['kind'], $p['accountId'], $p['person']['name'], $p['person']['image']]);
        $this->assertGreaterThan(now()->getTimestampMs(), $p['ring_until']);

        $this->phone(10);
        $this->getJson('/api/v1/admin/chat/calls/poll')->assertOk()->assertJsonPath('call.id', $id)->assertJsonPath('call.mine', false)
            ->assertJsonMissingPath('token');
        $this->postJson("/api/v1/admin/chat/calls/{$id}/accept")->assertOk()->assertJsonPath('call.status', 'active');

        // The two find each other through the server, both ways, each hearing only the other.
        $this->postJson("/api/v1/admin/chat/calls/{$id}/signal", ['type' => 'hello', 'payload' => json_encode(['from' => 'phone'])])->assertOk();
        $this->getJson("/chat/calls/poll" . $this->web() . "&call={$id}&after=0")->assertJsonPath('signals.0.data.from', 'phone');
        $this->postJson("/chat/calls/{$id}/signal" . $this->web(), ['type' => 'offer', 'payload' => json_encode(['from' => 'pc', 'to' => 'phone', 'sdp' => ['type' => 'offer', 'sdp' => "v=0\r\n"]])])->assertOk();
        $this->phone(10);
        $heard = $this->getJson("/api/v1/admin/chat/calls/poll?call={$id}&after=0")->assertJsonCount(1, 'signals')->json('signals.0');
        $this->assertSame(['offer', "v=0\r\n"], [$heard['type'], $heard['data']['sdp']['sdp']]);
        $this->assertCount(1, $this->sent('call_update'));        // answered: the phone's other ringing stops
        $this->assertSame('Call answered', $this->sent('call_update')[0][2]['title']);

        $this->postJson("/api/v1/admin/chat/calls/{$id}/end")->assertOk()->assertJsonPath('call.status', 'ended');
        $this->assertSame('ended', Call::find($id)->status);

        // The phone rings the Super Admin, whose browser finds it.
        $this->phone(10);
        $back = $this->postJson('/api/v1/admin/chat/calls', ['conversation_id' => $chat, 'kind' => 'audio'])->assertOk()
            ->assertJsonPath('call.person.name', 'Amit Dagur')->json('call.id');
        $this->getJson('/chat/calls/poll' . $this->web())->assertJsonPath('call.id', $back)->assertJsonPath('call.person.role', 'Admin · Adarsh Public School');
        $this->assertCount(1, $this->sent('incoming_call'));    // the Super Admin has no app
        $this->postJson("/chat/calls/{$back}/decline" . $this->web())->assertOk();
        $this->assertCount(1, $this->sent('call_update'));      // nor is told

        // Not a chat of theirs: no call.
        $this->phone(13);
        $this->postJson('/api/v1/admin/chat/calls', ['conversation_id' => $chat, 'kind' => 'audio'])->assertStatus(403);
    }

    public function test_the_phone_stops_ringing_and_keeps_a_missed_call(): void
    {
        $this->phone(10);
        $chat = $this->postJson('/api/v1/admin/chat/with/1/conversation')->json('data.conversation_id');
        $ring = fn () => $this->postJson('/chat/calls' . $this->web(), ['conversation_id' => $chat, 'kind' => 'audio'])->json('call.id');

        // Given up by the caller: a missed call that opens the chat.
        $id = $ring();
        $this->postJson("/chat/calls/{$id}/end" . $this->web())->assertOk()->assertJsonPath('call.status', 'cancelled');
        $u = $this->sent('call_update');
        $this->assertCount(1, $u);
        $this->assertSame([[10], 'Missed voice call', 'Amit Dagur called you.', 'UserChats', 'cancelled', $id, 1, 'admin'],
            [$u[0][0], $u[0][2]['title'], $u[0][2]['body'], $u[0][2]['screen'], $u[0][2]['params']['status'], $u[0][2]['params']['call_id'],
             $u[0][2]['params']['contact']['user_id'], $u[0][2]['params']['userRole']]);

        // Declined on the phone: the call says so; nothing rings any more.
        $id = $ring();
        $this->phone(10);
        $this->postJson("/api/v1/admin/chat/calls/{$id}/decline")->assertOk()->assertJsonPath('call.status', 'declined');
        $this->assertSame('Call declined', $this->sent('call_update')[1][2]['title']);
        $this->assertArrayNotHasKey('screen', array_filter($this->sent('call_update')[1][2]));

        // Not answered in time.
        $id = $ring();
        Call::whereKey($id)->update(['created_at' => now()->subMinutes(5)]);
        $this->phone(10);
        $this->getJson('/api/v1/admin/chat/calls/poll')->assertJsonPath('call', null);
        $this->assertSame(['missed', 'Missed voice call'], [Call::find($id)->status, $this->sent('call_update')[2][2]['title']]);
        $this->assertSame(['Missed voice call', 'Voice call declined', 'Missed voice call'],
            Message::where('attachment_type', 'call')->orderBy('id')->pluck('body')->all());
    }
}
