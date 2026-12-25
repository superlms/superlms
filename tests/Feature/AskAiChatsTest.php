<?php

namespace Tests\Feature;

use App\Livewire\Components\GeminiAssistant;
use App\Models\AssistantChat;
use App\Models\User;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Super Admin's Ask AI keeps its chats (user's ask, 2026-12-25): the chat is
 * still there on the next page, open chats are tabs, every chat is in History,
 * and a question asked just before the page changed is answered once. The
 * school panels' Ask AI is as it was.
 */
class AskAiChatsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'app.key'                => 'base64:' . base64_encode(str_repeat('w', 32)),
            'cache.default'          => 'array',
            'gemini.api_key'         => 'test-key',
            'gemini.enabled'         => true,
            'gemini.model'           => 'main-model',
            'gemini.fallback_models' => '',
            'gemini.cache.enabled'   => false,
        ]);
        Cache::flush();
        (require database_path('migrations/2026_12_25_120000_create_assistant_chats_table.php'))->up();

        Http::swap(new Factory());
        Http::fake(fn () => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'Theek hai']]]]]], 200));
        $this->login(1);
    }

    private function login(int $id, string $role = 'super-admin', int $org = 0): void
    {
        $user = new User(['name' => 'Someone']);
        $user->id = $id;
        $user->role = $role;
        $user->organization_id = $org;
        $user->ai_write_modules = [];
        $this->actingAs($user);
    }

    private function asked(string $question)
    {
        return Livewire::test(GeminiAssistant::class)->call('newChat')->set('prompt', $question)->call('submit')->call('run');
    }

    private static function texts($page): array
    {
        return array_column($page->get('messages'), 'text');
    }

    public function test_the_chat_is_there_on_the_next_page(): void
    {
        $this->asked('Kitne schools hain?')->assertSet('waiting', false);

        $next = Livewire::test(GeminiAssistant::class);
        $this->assertSame(['Kitne schools hain?', 'Theek hai'], self::texts($next));
        $next->assertSet('pending', false)->assertSee('Theek hai');

        // … and goes on there, in the same chat.
        $next->set('prompt', 'Aur students?')->call('submit')->call('run');
        $this->assertSame(1, AssistantChat::count());
        $this->assertCount(4, AssistantChat::first()->messages);
        $this->assertSame('Kitne schools hain?', AssistantChat::first()->title);
    }

    public function test_tabs_and_history(): void
    {
        $this->asked('Pehla');
        $page = $this->asked('Doosra');
        [$one, $two] = AssistantChat::orderBy('id')->pluck('id')->all();

        $page->assertViewHas('tabs', fn ($t) => $t->pluck('title')->all() === ['Pehla', 'Doosra'])
            ->call('openChat', $one)->assertSet('chatId', $one);
        $this->assertSame(['Pehla', 'Theek hai'], self::texts($page));

        // × closes the tab; the chat stays in History and opens from there.
        $page->call('closeTab', $one)->assertSet('chatId', $two)
            ->assertViewHas('tabs', fn ($t) => $t->pluck('id')->all() === [$two])
            ->call('toggleHistory')->assertViewHas('history', fn ($h) => $h->count() === 2)
            ->call('openChat', $one)->assertSet('historyOpen', false)
            ->assertViewHas('tabs', fn ($t) => $t->count() === 2);

        $page->call('deleteChat', $one)->assertSet('chatId', null)->assertSet('messages', []);
        $this->assertSame([$two], AssistantChat::pluck('id')->all());

        foreach (range(1, 8) as $n) {
            $page = $this->asked("Sawal $n");
        }
        $page->assertViewHas('tabs', fn ($t) => $t->count() === 6 && $t->last()->title === 'Sawal 8');
        $this->assertSame(9, AssistantChat::count(), 'nothing is lost, only its tab');
    }

    public function test_a_question_left_with_the_page_is_answered_once(): void
    {
        $left = Livewire::test(GeminiAssistant::class)->set('prompt', 'Q')->call('submit');

        // The page changed before the answer was started: two pages show it now.
        $next = Livewire::test(GeminiAssistant::class)->assertSet('pending', true);

        // The first is answering …
        AssistantChat::query()->update(['answering_at' => now()]);
        $next->call('run')->assertSet('waiting', true);
        Http::assertNothingSent();
        $third = Livewire::test(GeminiAssistant::class)->assertSet('waiting', true)->assertSet('pending', false);
        $third->set('prompt', 'Doosra')->call('submit');
        $this->assertSame(['Q'], self::texts($third), 'one question at a time');

        // … and done: the page that waits shows it.
        AssistantChat::query()->update(['answering_at' => null]);
        $left->call('run');
        $next->call('checkAnswer')->assertSet('waiting', false)->assertDispatched('gemini-answered');
        $this->assertSame(['Q', 'Theek hai'], self::texts($next));
        Http::assertSentCount(1);
    }

    public function test_a_question_never_answered_can_be_asked_again(): void
    {
        Livewire::test(GeminiAssistant::class)->set('prompt', 'Q')->call('submit');
        AssistantChat::query()->update(['answering_at' => now()->subMinutes(5)]);

        $page = Livewire::test(GeminiAssistant::class)->assertSet('pending', false)->assertSet('waiting', false)->assertSee('Ask again');
        $page->call('retryAnswer')->assertSet('pending', true)->assertDispatched('gemini-run')->call('run');
        $this->assertSame(['Q', 'Theek hai'], self::texts($page));
    }

    public function test_a_chat_is_its_own_logins_only(): void
    {
        $this->asked('Mera');
        $id = AssistantChat::value('id');

        $this->login(2);
        $other = Livewire::test(GeminiAssistant::class)->assertSet('chatId', null)->assertSet('messages', []);
        $other->call('openChat', $id)->assertSet('chatId', null)->call('deleteChat', $id)->call('closeTab', $id)
            ->call('toggleHistory')->assertViewHas('history', fn ($h) => $h->isEmpty());
        $this->assertTrue(AssistantChat::find($id)->is_open);
    }

    public function test_the_window_is_plain_and_the_school_panels_is_as_it_was(): void
    {
        $html = Livewire::test(GeminiAssistant::class)->html();
        foreach (['Unlimited', 'data only', 'No daily question limit', 'gem-shade absolute'] as $gone) {
            $this->assertStringNotContainsString($gone, $html);
        }
        $this->assertStringContainsString('aria-label="Minimize"', $html);

        $this->login(3, 'admin', 5);
        $school = Livewire::test(GeminiAssistant::class);
        foreach (['data only', 'gem-shade absolute', 'x-on:keydown.escape.window="if (shown) hide()"', 'questions left today'] as $kept) {
            $this->assertStringContainsString($kept, $school->html());
        }
        foreach (['aria-label="Minimize"', 'aria-label="History"', 'putAside', 'sessionStorage'] as $not) {
            $this->assertStringNotContainsString($not, $school->html());
        }
        $school->set('prompt', 'Q')->call('submit')->call('run')->call('newChat')->call('toggleHistory')->assertSet('historyOpen', false);
        $this->assertSame(['Q', 'Theek hai'], self::texts($school));
        $this->assertSame(0, AssistantChat::count());
    }
}
