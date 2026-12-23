<?php

namespace Tests\Feature;

use App\Livewire\Chat\Messenger;
use App\Livewire\Chat\Notifier;
use App\Models\Chat\Call;
use App\Models\Chat\Message;
use App\Models\User;
use App\Support\ChatPerson;
use App\Support\Platform;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Messages (2026-12-21): voice / video calls between the two people of a chat
 * (App\Http\Controllers\Chat\CallController), the line each leaves in the
 * chat, and whose picture a person is shown with (App\Support\ChatPerson).
 */
class ChatCallTest extends TestCase
{
    private int $chat;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:' . base64_encode(str_repeat('c', 32))]);
        ChatPerson::flush();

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

        DB::table('organizations')->insert([
            ['id' => 1, 'name' => 'Adarsh Public School', 'logo' => 'https://cdn.test/adarsh.png'],
            ['id' => 2, 'name' => 'Sunrise Academy', 'logo' => null],
        ]);
        DB::table('users')->insert([
            ['id' => 1,  'name' => 'Amit Dagur',    'role' => 'super-admin',     'organization_id' => null, 'image' => null, 'is_active' => 1],
            ['id' => 3,  'name' => 'Neha Sub',      'role' => 'sub-super-admin', 'organization_id' => null, 'image' => 'https://cdn.test/neha.jpg', 'is_active' => 1],
            ['id' => 4,  'name' => 'Ravi Sub',      'role' => 'sub-super-admin', 'organization_id' => null, 'image' => null, 'is_active' => 1],
            ['id' => 10, 'name' => 'Adarsh Admin',  'role' => 'admin',           'organization_id' => 1, 'image' => 'https://cdn.test/person.jpg', 'is_active' => 1],
            ['id' => 11, 'name' => 'Sunrise Admin', 'role' => 'admin',           'organization_id' => 2, 'image' => null, 'is_active' => 1],
            ['id' => 12, 'name' => 'Adarsh Clerk',  'role' => 'sub-admin',       'organization_id' => 1, 'image' => null, 'is_active' => 1],
            ['id' => 13, 'name' => 'Adarsh Photo',  'role' => 'sub-admin',       'organization_id' => 1, 'image' => 'https://cdn.test/clerk.jpg', 'is_active' => 1],
        ]);

        $this->chat = $this->chat(1, 10, 1);
    }

    private function chat(int $a, int $b, int $org = 0): int
    {
        $id = DB::table('chat_conversations')->insertGetId(['organization_id' => $org, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([$a, $b] as $user) {
            DB::table('chat_conversation_user')->insert(['conversation_id' => $id, 'user_id' => $user]);
        }

        return $id;
    }

    /** One person's page in their panel. */
    private function as(int $userId): string
    {
        $user  = User::find($userId);
        $guard = match ($user->role) {
            'super-admin', 'sub-super-admin' => 'superadmin',
            'accounts'                       => 'accounts',
            default                          => 'admin',
        };
        $this->app['auth']->guard($guard)->setUser($user);

        return '?as=' . $guard;
    }

    private function ring(string $kind = 'audio'): int
    {
        return $this->postJson('/chat/calls' . $this->as(1), ['conversation_id' => $this->chat, 'kind' => $kind])
            ->assertOk()->assertJsonPath('call.status', 'ringing')->json('call.id');
    }

    public function test_a_call_rings_is_answered_and_leaves_its_line_in_the_chat(): void
    {
        // Nothing rings.
        $this->getJson('/chat/calls/poll' . $this->as(10))->assertOk()->assertJsonPath('call', null);

        $id = $this->ring('video');

        // The admin's panel shows it, with who is calling; the caller then sees it ringing there.
        $this->getJson('/chat/calls/poll' . $this->as(10))->assertOk()
            ->assertJsonPath('call.id', $id)->assertJsonPath('call.kind', 'video')->assertJsonPath('call.mine', false)
            ->assertJsonPath('call.person.name', 'Amit Dagur')->assertJsonPath('call.person.image', Platform::logoUrl());
        $this->getJson('/chat/calls/poll' . $this->as(1) . "&call={$id}")
            ->assertJsonPath('call.rang', true)->assertJsonPath('call.mine', true)
            ->assertJsonPath('call.person.role', 'Admin · Adarsh Public School')
            ->assertJsonPath('call.person.image', 'https://cdn.test/adarsh.png');

        // The caller does not hear their own ring; only the person called can answer, once.
        $this->getJson('/chat/calls/poll' . $this->as(1))->assertJsonPath('call', null);
        $this->postJson("/chat/calls/{$id}/accept" . $this->as(1))->assertStatus(409);
        $this->postJson("/chat/calls/{$id}/accept" . $this->as(10))->assertOk()->assertJsonPath('call.status', 'active');
        $this->postJson("/chat/calls/{$id}/accept" . $this->as(10))->assertStatus(409)->assertJsonPath('message', 'Answered in another window.');

        // What one browser says reaches the other, and only the other, once.
        $this->postJson("/chat/calls/{$id}/signal" . $this->as(10), ['type' => 'hello', 'payload' => json_encode(['from' => 'abc', 'sdp' => "v=0\r\n"])])->assertOk();
        $heard = $this->getJson('/chat/calls/poll' . $this->as(1) . "&call={$id}&after=0")->assertJsonCount(1, 'signals')
            ->assertJsonPath('signals.0.data.from', 'abc')->assertJsonPath('signals.0.data.sdp', "v=0\r\n")   // to the last line break
            ->json('signals.0.id');
        $this->getJson('/chat/calls/poll' . $this->as(1) . "&call={$id}&after={$heard}")->assertJsonCount(0, 'signals');
        $this->getJson('/chat/calls/poll' . $this->as(10) . "&call={$id}&after=0")->assertJsonCount(0, 'signals');
        $this->postJson("/chat/calls/{$id}/signal" . $this->as(10), ['type' => 'nonsense', 'payload' => '{}'])->assertStatus(422);
        $this->postJson("/chat/calls/{$id}/signal" . $this->as(10), ['type' => 'hello', 'payload' => 'not json'])->assertStatus(422);

        // Hung up after 3 min 12 sec: one line, already read, and nothing of the call left behind.
        Call::whereKey($id)->update(['answered_at' => now()->subSeconds(192)]);
        $this->postJson("/chat/calls/{$id}/end" . $this->as(1))->assertJsonPath('call.status', 'ended');
        $this->postJson("/chat/calls/{$id}/end" . $this->as(10))->assertJsonPath('call.status', 'ended');
        $this->assertSame(1, Message::count());
        $line = Message::first();
        $this->assertSame('Video call · 3 min 12 sec', $line->body);
        $this->assertTrue($line->isCall());
        $this->assertSame(0, Message::unreadCountFor(10));
        $this->assertSame(0, DB::table('chat_call_signals')->count());
    }

    public function test_declined_cancelled_and_unanswered_calls(): void
    {
        $id = $this->ring();
        $this->postJson("/chat/calls/{$id}/decline" . $this->as(10))->assertJsonPath('call.status', 'declined');
        $this->assertSame('Voice call declined', Message::latest('id')->first()->body);
        $this->assertSame(0, Message::unreadCountFor(10));   // they know

        // The caller gives up: a missed call, unread.
        $id = $this->ring();
        $this->postJson("/chat/calls/{$id}/end" . $this->as(1))->assertJsonPath('call.status', 'cancelled');
        $this->getJson('/chat/calls/poll' . $this->as(10))->assertJsonPath('call', null);
        $this->assertSame('Missed voice call', Message::latest('id')->first()->body);
        $this->assertSame(1, Message::unreadCountFor(10));

        // Nobody answers for 45 seconds.
        $id = $this->ring();
        $this->travel(46)->seconds();
        $this->getJson('/chat/calls/poll' . $this->as(1) . "&call={$id}")->assertJsonPath('call.status', 'missed');

        // The caller's page is closed while it rings: it stops ringing.
        $this->ring();
        $this->travel(25)->seconds();
        $this->getJson('/chat/calls/poll' . $this->as(10))->assertJsonPath('call', null);
        $this->assertSame(3, Message::where('body', 'Missed voice call')->count());
    }

    public function test_one_call_at_a_time_and_a_side_that_left_ends_it(): void
    {
        $id = $this->ring();
        $this->postJson('/chat/calls' . $this->as(1), ['conversation_id' => $this->chat, 'kind' => 'audio'])
            ->assertStatus(409)->assertJsonPath('message', 'You are already on a call.');
        $this->postJson('/chat/calls' . $this->as(10), ['conversation_id' => $this->chat, 'kind' => 'audio'])
            ->assertStatus(409)->assertJsonPath('message', 'A call is coming in for you.');
        $this->postJson("/chat/calls/{$id}/accept" . $this->as(10))->assertOk();

        // A third person finds the admin on another call.
        $this->postJson('/chat/calls' . $this->as(12), ['conversation_id' => $this->chat(12, 10, 1), 'kind' => 'audio'])
            ->assertOk()->assertJsonPath('call.status', 'busy');

        // Both pages gone without a word: the next one to look closes the call.
        $this->travel(100)->seconds();
        $this->ring();
        $this->assertSame('ended', Call::find($id)->status);
    }

    public function test_only_the_two_people_of_a_chat_signed_in_to_a_panel(): void
    {
        $id = $this->ring();

        // Not in the chat, or not signed in to that panel.
        $this->postJson('/chat/calls' . $this->as(11), ['conversation_id' => $this->chat, 'kind' => 'audio'])->assertStatus(403);
        $this->getJson('/chat/calls/poll' . $this->as(11) . "&call={$id}")->assertJsonPath('call', null);
        $this->postJson("/chat/calls/{$id}/end" . $this->as(11))->assertStatus(404);
        $this->postJson("/chat/calls/{$id}/signal" . $this->as(11), ['type' => 'hello', 'payload' => '{"x":1}'])->assertStatus(404);
        $this->getJson('/chat/calls/poll?as=accounts')->assertStatus(401);
        $this->getJson('/chat/calls/poll?as=web')->assertStatus(401);
        $this->getJson('/chat/calls/poll')->assertStatus(401);

        // One browser signed in to both panels: each page is its own person.
        $this->as(1);
        $this->getJson('/chat/calls/poll' . $this->as(10))->assertJsonPath('call.id', $id);
        $this->getJson('/chat/calls/poll?as=superadmin')->assertJsonPath('call', null);

        // A person who was made inactive is not called.
        $this->postJson("/chat/calls/{$id}/end" . $this->as(1));
        DB::table('users')->where('id', 10)->update(['is_active' => 0]);
        $this->postJson('/chat/calls' . $this->as(1), ['conversation_id' => $this->chat, 'kind' => 'audio'])->assertStatus(403);
    }

    public function test_a_call_also_tells_the_phone_app_of_the_school_person_rung(): void
    {
        $sent = [];
        $this->mock(\App\Services\FirebaseNotificationService::class, function ($m) use (&$sent) {
            $m->shouldReceive('notifyUserIds')->andReturnUsing(function (...$a) use (&$sent) { $sent[] = $a; return true; });
        });

        $id = $this->ring('video');
        $this->assertCount(1, $sent);
        $this->assertSame([[10], 'incoming_call'], [$sent[0][0], $sent[0][1]]);   // an older app shows its words
        $this->assertSame('Video call from Amit Dagur', $sent[0][2]['title']);
        $this->assertStringContainsString('/login', $sent[0][2]['body']);
        $this->assertStringNotContainsString('http', $sent[0][2]['body']);

        // (The test's one application runs the first call's sending again after each request.)
        $titles = function () use (&$sent) { return array_values(array_unique(array_map(fn ($a) => $a[2]['title'], array_filter($sent, fn ($a) => $a[1] === 'incoming_call')))); };

        // On another call already: nothing rings, so nothing is sent.
        $this->postJson('/chat/calls' . $this->as(3), ['conversation_id' => $this->chat(3, 10, 1), 'kind' => 'audio'])->assertJsonPath('call.status', 'busy');
        $this->assertSame(['Video call from Amit Dagur'], $titles());

        // The Super Admin's side has no app.
        Call::find($id)->finish('cancelled');
        $this->postJson('/chat/calls' . $this->as(10), ['conversation_id' => $this->chat, 'kind' => 'audio'])->assertJsonPath('call.status', 'ringing');
        $this->assertSame(['Video call from Amit Dagur'], $titles());
    }

    public function test_the_relay_is_offered_only_when_one_is_set(): void
    {
        config(['calls.turn.urls' => [], 'calls.stun' => ['stun:stun.test:3478']]);
        $id = $this->ring();
        $this->getJson('/chat/calls/poll' . $this->as(1) . "&call={$id}")->assertJsonCount(1, 'call.ice');

        config(['calls.turn.urls' => ['turn:turn.test:3478'], 'calls.turn.secret' => 'shh']);
        $ice = $this->getJson('/chat/calls/poll' . $this->as(1) . "&call={$id}")->assertJsonCount(2, 'call.ice')->json('call.ice.1');
        $this->assertSame(base64_encode(hash_hmac('sha1', $ice['username'], 'shh', true)), $ice['credential']);
        $this->assertStringNotContainsString('shh', json_encode($ice));
    }

    public function test_whose_picture_a_person_is_shown_with(): void
    {
        $pic = fn (int $id) => ChatPerson::avatar(User::find($id));

        $this->assertSame(['url' => 'https://cdn.test/adarsh.png', 'logo' => true], $pic(10));   // an admin: the school's logo
        $this->assertSame(['url' => null, 'logo' => false], $pic(11));                           // … a school without one: the letter
        $this->assertSame(['url' => 'https://cdn.test/clerk.jpg', 'logo' => false], $pic(13));   // a sub-admin: their own
        $this->assertSame(['url' => 'https://cdn.test/adarsh.png', 'logo' => true], $pic(12));   // … none added: the school's
        $this->assertSame(['url' => Platform::logoUrl(), 'logo' => true], $pic(1));
        $this->assertSame(['url' => 'https://cdn.test/neha.jpg', 'logo' => false], $pic(3));
        $this->assertSame(['url' => Platform::logoUrl(), 'logo' => true], $pic(4));

        // In the list, the open chat and the toast.
        $this->actingAs(User::find(1));
        $page = Livewire::test(Messenger::class);
        $this->assertSame(2, substr_count($page->html(), 'https://cdn.test/adarsh.png'));   // its admin, and its sub-admin without a photo
        $page->call('openChat', 10);
        $this->assertGreaterThanOrEqual(2, substr_count($page->html(), 'https://cdn.test/adarsh.png'));
        $page->assertSeeHtml("window.lmsCall.start({$this->chat}, 'audio'")->assertSeeHtml("window.lmsCall.start({$this->chat}, 'video'");

        $notifier = Livewire::test(Notifier::class);
        DB::table('chat_messages')->insert(['conversation_id' => $this->chat, 'sender_id' => 10, 'body' => 'Hello', 'created_at' => now(), 'updated_at' => now()]);
        $notifier->call('poll')->assertDispatched('chat-sync', fn ($name, $data) => $data['toasts'][0]['image'] === 'https://cdn.test/adarsh.png' && $data['toasts'][0]['logo'] === true);
    }

    /** A missed call is news to the one who was rung; one they took is not. */
    public function test_only_a_missed_call_pops_up_afterwards(): void
    {
        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary(); $t->string('type'); $t->morphs('notifiable'); $t->text('data'); $t->timestamp('read_at')->nullable(); $t->timestamps();
        });
        $this->actingAs(User::find(10));
        $page = Livewire::test(Notifier::class);
        $line = fn(string $status, $answered) => Call::create([
            'conversation_id' => $this->chat, 'caller_id' => 1, 'callee_id' => 10, 'kind' => 'audio',
            'status' => $answered ? 'active' : 'ringing', 'answered_at' => $answered,
        ])->finish($status);

        $line('ended', now()->subSeconds(9));
        $page->call('poll')->assertDispatched('chat-sync', unread: 0, toasts: []);
        $this->assertSame(0, DB::table('notifications')->count());

        $line('missed', null);
        $page->call('poll')->assertDispatched('chat-sync', fn($name, $data) => $data['unread'] === 1
            && count($data['toasts']) === 1 && $data['toasts'][0]['preview'] === 'Missed voice call');
        $this->assertSame([10], DB::table('notifications')->pluck('notifiable_id')->map(fn($id) => (int) $id)->all());
        $this->assertStringContainsString('Missed voice call', DB::table('notifications')->value('data'));

        // Their calls go with them.
        \App\Support\Cascade::user(10);
        $this->assertSame(0, Call::count());
    }

    public function test_a_call_line_reads_right_on_both_sides_and_is_forwarded_as_words(): void
    {
        $id = $this->ring();
        $this->postJson("/chat/calls/{$id}/end" . $this->as(1));

        $this->actingAs(User::find(1));
        $mine = Livewire::test(Messenger::class)->assertSee('Voice call · No answer')->call('openChat', 10);
        $this->assertStringNotContainsString('Missed voice call', strip_tags($mine->html()));

        // The words make room for the pin and delete buttons under the pointer.
        $this->assertStringContainsString('group-hover:pr-[60px]', $mine->html());

        $mine->call('forwardMessage', Message::first()->id)->call('toggleForwardTarget', 3)->call('forwardSelected');
        $copy = Message::latest('id')->first();
        $this->assertFalse($copy->isCall());
        $this->assertSame('Missed voice call', $copy->body);

        $this->actingAs(User::find(10));
        Livewire::test(Messenger::class)->assertSee('Missed voice call')->call('openChat', 1)->assertSee('Call back from the buttons above');
    }
}
