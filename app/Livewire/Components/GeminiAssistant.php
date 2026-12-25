<?php

namespace App\Livewire\Components;

use App\Livewire\Concerns\KeepsAssistantChats;
use App\Services\Gemini\GeminiAssistant as Assistant;
use App\Services\Gemini\GeminiException;
use App\Services\Gemini\GeminiQuota;
use App\Services\Gemini\LmsChanges;
use App\Services\Gemini\LmsScope;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Livewire\Attributes\Isolate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The floating Super LMS assistant, mounted on every panel page.
 *
 * Asking is two round-trips on purpose: `submit()` paints the user's bubble and
 * the typing dots immediately, then the browser calls `run()`, which is the one
 * that waits on the answer. One trip would leave the panel frozen with nothing
 * on screen for as long as the model takes.
 *
 * Isolated: its requests travel on their own, so the long `run()` never holds
 * up another component's update (the top bar's bell poll and the like) that
 * happened to be sent at the same moment. Showing and hiding the panel is done
 * in the browser (see the view), so it never waits on `run()` either.
 */
#[Isolate]
class GeminiAssistant extends Component
{
    // The Super Admin's chats: kept, in tabs, with a History (2026-12-25).
    use KeepsAssistantChats;

    public bool $open = false;

    public string $prompt = '';

    /** @var array<int,array{role:string,text:string}> */
    public array $messages = [];

    /** Set between submit() and run() so the view can show the typing state. */
    #[Locked]
    public bool $pending = false;

    #[Locked]
    public string $scopeLabel = '';

    /** @var array<int,string> */
    #[Locked]
    public array $suggestions = [];

    /** The day's allowance, shared by everyone with this role in this school. */
    #[Locked]
    public int $remaining = 0;

    #[Locked]
    public int $dailyLimit = 0;

    /** Super-admins have no cap; the counter is hidden rather than faked. */
    #[Locked]
    public bool $unlimited = false;

    /** "admin", "accounts" … — what the footer calls the shared allowance. */
    #[Locked]
    public string $roleLabel = '';

    /** e.g. "Sun, 13 Sep at 12:00 AM (in 4 hours 53 minutes)". */
    #[Locked]
    public string $resetsAt = '';

    public function mount(): void
    {
        $scope = ($user = Auth::user()) ? LmsScope::for($user) : null;

        if (! $scope) {
            return;
        }

        $this->scopeLabel = $scope->isSchool() ? 'This school' : 'All schools';
        $this->roleLabel  = str_replace('-', ' ', $scope->role);
        $this->refreshQuota($scope);
        $this->suggestions = array_merge(
            $scope->readsPage() ? Assistant::pageSuggestions() : [],
            Assistant::suggestionsFor($scope),
        );

        $this->resumeChat();
    }

    public function toggle(): void
    {
        $this->open = ! $this->open;

        // The allowance is shared, so another user in the same school may have
        // spent some of it since this page was loaded.
        if ($this->open) {
            $this->refreshQuota();
        }
    }

    /**
     * Re-read the shared allowance. Cheap — one cache get.
     */
    private function refreshQuota(?LmsScope $scope = null): void
    {
        $scope ??= ($user = Auth::user()) ? LmsScope::for($user) : null;

        if (! $scope) {
            return;
        }

        $quota = new GeminiQuota($scope);

        $this->unlimited  = $quota->unlimited();
        $this->dailyLimit = $quota->limit();
        $this->remaining  = $this->unlimited ? 0 : $quota->remaining();
        $this->resetsAt   = $quota->resetDescription();
    }

    /**
     * The panel was opened in the browser: note it, and re-read the shared
     * allowance as toggle() does on opening. (toggle() itself is kept.)
     */
    public function opened(): void
    {
        $this->open = true;
        $this->refreshQuota();
    }

    public function close(): void
    {
        $this->open = false;
    }

    public function clear(): void
    {
        // Cards still waiting cannot be approved once the chat is gone.
        $this->forgetCards($this->messages);

        if ($this->keepsChats()) {
            $this->blankChat();
        }

        $this->messages = [];
        $this->pending  = false;
        $this->prompt   = '';
    }

    public function useSuggestion(int $index): void
    {
        $this->prompt = $this->suggestions[$index] ?? '';
        $this->submit();
    }

    public function submit(): void
    {
        $question = trim($this->prompt);

        if ($question === '' || $this->pending || $this->waiting) {
            return;
        }

        $this->syncChat();

        $this->messages[] = ['role' => 'user', 'text' => Str::limit($question, 1000, '')];
        $this->prompt     = '';
        $this->pending    = true;

        // Keep the transcript from growing without bound in a long session.
        $most = $this->keepsChats() ? self::CHAT_MESSAGES : 40;
        if (count($this->messages) > $most) {
            $this->messages = array_slice($this->messages, -$most);
        }

        $this->historyOpen = false;
        $this->saveChat(['answering_at' => null]);

        $this->dispatch('gemini-run');
    }

    /**
     * @param  mixed  $page  what the open page shows (partials.ask-ai-page), sent
     *                       by the browser only for a login whose Ask AI reads
     *                       pages; ask() checks that again
     */
    public function run(Assistant $assistant, $page = null): void
    {
        if (! $this->pending) {
            return;
        }

        $this->pending = false;

        // Another page has this question already: wait for its answer.
        if (! $this->claimAnswer()) {
            $this->waiting = true;

            return;
        }

        // The page may be left before the answer is there; it is kept all the same.
        if ($this->chatId) {
            ignore_user_abort(true);
        }

        $user = Auth::user();
        $last = end($this->messages) ?: null;

        if (! $user || ! $last || $last['role'] !== 'user') {
            return;
        }

        if (! $assistant->available()) {
            $this->answer(['role' => 'model', 'text' => 'The assistant is not configured yet. An administrator needs to set its API key in the environment.']);

            return;
        }

        $this->refreshQuota();

        // Everything before the question just asked is the conversation so far.
        $history = array_slice($this->messages, 0, -1);

        try {
            // withChanges: this panel shows review cards, so Ask AI may propose
            // changes for a login that may make them (LmsChanges).
            $answer  = $assistant->ask($user, $last['text'], $history, true, is_array($page) ? $page : null);
            $message = ['role' => 'model', 'text' => $answer['text']];

            if ($cards = $this->cardsFor($user->id, (array) ($answer['changes'] ?? []))) {
                $message['changes'] = $cards;
            }

            $this->answer($message);
        } catch (GeminiException $e) {
            $this->answer(['role' => 'model', 'text' => $e->userMessage()]);
        } catch (\Throwable $e) {
            Log::error('gemini.assistant failed', ['error' => $e->getMessage()]);
            $this->answer(['role' => 'model', 'text' => 'Something went wrong while answering. Please try again.']);
        } finally {
            $this->refreshQuota();
        }
    }

    /** The answer, on screen and in the kept chat. */
    private function answer(array $message): void
    {
        $this->syncChat();
        $this->messages[] = $message;
        $this->saveChat(['answering_at' => null]);
        $this->dispatch('gemini-answered');
    }

    // ── Review cards: Ask AI's changes, made only on "Yes, do it" ──────────

    private const CHANGE_MINUTES = 30;

    private static function changeKey(string $token): string
    {
        return 'assistant:change:' . $token;
    }

    /**
     * The changes proposed while answering, kept on the server for half an
     * hour; the page only holds a token and what the card shows. The plan
     * itself never travels through the browser, so the browser cannot alter
     * what is made.
     *
     * @return array<int,array<string,mixed>>
     */
    private function cardsFor(int $userId, array $plans): array
    {
        $cards = [];

        foreach ($plans as $plan) {
            $token = Str::random(40);
            Cache::put(self::changeKey($token), ['user' => $userId, 'plan' => $plan], now()->addMinutes(self::CHANGE_MINUTES));

            $cards[] = [
                'token'   => $token,
                'action'  => (string) ($plan['action'] ?? 'update'),
                'title'   => (string) ($plan['title'] ?? 'Change'),
                'school'  => (string) ($plan['school'] ?? ''),
                'summary' => (string) ($plan['summary'] ?? ''),
                // Every record with every value, whole (2026-12-24).
                'items'   => array_values((array) ($plan['items'] ?? [])),
                'schools' => array_values((array) ($plan['schools'] ?? [])),
                'note'    => (string) ($plan['note'] ?? ''),
                'more'    => (int) ($plan['more'] ?? 0),
                'state'   => 'waiting',
                'result'  => '',
            ];
        }

        return $cards;
    }

    /** "Yes, do it" on a card. */
    public function approveChange(int $message, int $card): void
    {
        $this->settleChange($message, $card, true);
    }

    /** "Cancel" on a card. */
    public function rejectChange(int $message, int $card): void
    {
        $this->settleChange($message, $card, false);
    }

    private function settleChange(int $message, int $card, bool $approve): void
    {
        $this->syncChat();

        $entry = $this->messages[$message]['changes'][$card] ?? null;
        $user  = Auth::user();

        if (! is_array($entry) || ($entry['state'] ?? '') !== 'waiting' || ! $user) {
            return;
        }

        // Taken from the cache, not read: a second click (or a second tab)
        // finds nothing, so a change is never made twice.
        $stored = Cache::pull(self::changeKey((string) ($entry['token'] ?? '')));

        if (! is_array($stored) || (int) ($stored['user'] ?? 0) !== (int) $user->id) {
            $this->settle($message, $card, 'expired', 'This card has expired. Ask again for a fresh one.');

            return;
        }

        if (! $approve) {
            $this->settle($message, $card, 'cancelled', 'Cancelled — nothing was changed.');

            return;
        }

        $result = LmsChanges::apply($user, (array) ($stored['plan'] ?? []));

        $this->settle($message, $card, $result['ok'] ? 'done' : 'failed', $result['text']);
    }

    /**
     * Mark the card, and say it in the chat too, so the next question's
     * history tells Ask AI what was (or was not) made.
     */
    private function settle(int $message, int $card, string $state, string $text): void
    {
        $this->messages[$message]['changes'][$card]['state']  = $state;
        $this->messages[$message]['changes'][$card]['result'] = $text;
        $this->messages[] = ['role' => 'model', 'text' => $text, 'status' => $state];
        $this->saveChat();
    }

    /** Model output is markdown; render it with raw HTML stripped out. */
    public function html(string $text): string
    {
        $html = Str::markdown($text, [
            'html_input'         => 'strip',
            'allow_unsafe_links' => false,
        ]);

        // A wide table scrolls by itself, not the whole reply with it.
        return str_replace(['<table>', '</table>'], ['<div class="gem-table"><table>', '</table></div>'], $html);
    }

    public function render()
    {
        $enabled = Auth::check()
            && in_array(Auth::user()->role, (array) config('gemini.roles', []), true)
            && app(Assistant::class)->available();

        return view('livewire.components.gemini-assistant', [
            'enabled'   => $enabled,
            // Reads the open page along with the question (2026-12-24).
            'readsPage' => $enabled && (bool) LmsScope::for(Auth::user())?->readsPage(),
        ] + $this->chatViewData());
    }
}
