<?php

namespace App\Livewire\Concerns;

use App\Models\AssistantChat;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * Ask AI's chats on the Super Admin panel (user's ask of 2026-12-25): each is
 * kept in assistant_chats, so opening another page no longer loses it. Open
 * chats are tabs, every chat is in History, and a question asked just before
 * the page changed still gets its answer.
 *
 * Only for the Super Admin's logins. For everyone else keepsChats() is false
 * and nothing here runs: their chat lives on the page, as before.
 */
trait KeepsAssistantChats
{
    /** The kept chat on screen; null = a new one, saved with its first question. */
    #[Locked]
    public ?int $chatId = null;

    /** Its last question is being answered by a request of another page. */
    #[Locked]
    public bool $waiting = false;

    #[Locked]
    public bool $historyOpen = false;

    private const CHAT_SESSION  = 'ask_ai_chat';
    private const CHAT_TABS     = 6;    // open tabs; the oldest goes to History
    private const CHAT_MESSAGES = 80;   // kept in one chat
    private const CHAT_HISTORY  = 60;   // listed in History
    private const ANSWER_WITHIN = 120;  // seconds; after that no answer is coming

    private ?bool $keeps = null;

    protected function keepsChats(): bool
    {
        if ($this->keeps !== null) {
            return $this->keeps;
        }

        $user = Auth::user();
        if (! $user || ! in_array($user->role, ['super-admin', 'sub-super-admin'], true)) {
            return $this->keeps = false;
        }

        try {
            return $this->keeps = Schema::hasTable('assistant_chats');
        } catch (\Throwable) {
            return $this->keeps = false;
        }
    }

    /** This login's chats: every read and write goes through here. */
    private function chats()
    {
        return AssistantChat::query()->where('user_id', (int) Auth::id());
    }

    private function currentChat(): ?AssistantChat
    {
        return $this->chatId && $this->keepsChats() ? $this->chats()->find($this->chatId) : null;
    }

    /**
     * On a page load: the chat that was on screen on the last page. Reads
     * only — the page's background check loads this too.
     */
    private function resumeChat(): void
    {
        $id = $this->keepsChats() ? (int) session(self::CHAT_SESSION) : 0;

        if ($id && ($chat = $this->chats()->find($id))) {
            $this->showChat($chat);
        }
    }

    private function showChat(AssistantChat $chat): void
    {
        $this->chatId   = $chat->id;
        $this->messages = (array) $chat->messages;
        $asked          = (end($this->messages) ?: [])['role'] ?? '';

        // Asked, but the page was left before the answer was started: start it
        // here. Started: wait for it.
        $this->pending = $asked === 'user' && ! $chat->answering_at;
        $this->waiting = $asked === 'user' && $this->beingAnswered($chat);
    }

    private function beingAnswered(AssistantChat $chat): bool
    {
        return $chat->answering_at !== null && $chat->answering_at->gt(now()->subSeconds(self::ANSWER_WITHIN));
    }

    /** What is kept is what counts: another page may have added to this chat. */
    private function syncChat(): void
    {
        if (! $this->chatId || ! $this->keepsChats()) {
            return;
        }

        if ($chat = $this->currentChat()) {
            $this->messages = (array) $chat->messages;
        } else {
            $this->chatId = null; // deleted on another page: goes on as a new chat
        }
    }

    /** Keep the chat as it is on screen; a new one gets its title and its tab. */
    private function saveChat(array $also = []): void
    {
        if (! $this->keepsChats() || $this->messages === []) {
            return;
        }

        try {
            if ($this->chatId) {
                $this->currentChat()?->update(['messages' => $this->messages] + $also);

                return;
            }

            $first = collect($this->messages)->firstWhere('role', 'user')['text'] ?? 'Chat';
            $chat  = AssistantChat::create([
                'user_id'  => (int) Auth::id(),
                'title'    => Str::limit(Str::squish($first), 60),
                'messages' => $this->messages,
                'is_open'  => true,
            ] + $also);

            $this->chatId = $chat->id;
            session([self::CHAT_SESSION => $chat->id]);
            $this->trimTabs();
        } catch (\Throwable $e) {
            // The answer matters more than keeping it.
            report($e);
        }
    }

    /**
     * Only one request answers a question, however many pages show the chat.
     * True for a chat that is not kept.
     */
    private function claimAnswer(): bool
    {
        if (! $this->chatId || ! $this->keepsChats()) {
            return true;
        }

        return $this->chats()->whereKey($this->chatId)->whereNull('answering_at')
            ->update(['answering_at' => now()]) === 1;
    }

    private function trimTabs(): void
    {
        $extra = $this->chats()->where('is_open', true)->orderByDesc('id')
            ->pluck('id')->reject(fn ($id) => $id === $this->chatId)->slice(self::CHAT_TABS - 1);

        if ($extra->isNotEmpty()) {
            $this->setTab($extra->all(), false);
        }
    }

    /** Not through the model's update: a tab opened or closed is not news in the chat. */
    private function setTab(array $ids, bool $open): void
    {
        $this->chats()->whereKey($ids)->toBase()->update(['is_open' => $open]);
    }

    private function blankChat(): void
    {
        $this->chatId   = null;
        $this->messages = [];
        $this->pending  = false;
        $this->waiting  = false;
        session()->forget(self::CHAT_SESSION);
    }

    // ── What the panel calls ───────────────────────────────────────────────

    public function newChat(): void
    {
        if ($this->keepsChats()) {
            $this->blankChat();
            $this->prompt      = '';
            $this->historyOpen = false;
        }
    }

    public function openChat(int $id): void
    {
        if (! $this->keepsChats() || ! ($chat = $this->chats()->find($id))) {
            return;
        }

        if (! $chat->is_open) {
            $this->setTab([$chat->id], true);
        }

        $this->showChat($chat);
        $this->trimTabs();
        $this->historyOpen = false;
        session([self::CHAT_SESSION => $chat->id]);
        $this->dispatch($this->pending ? 'gemini-run' : 'gemini-scroll');
    }

    /** × on a tab: the chat stays in History. */
    public function closeTab(int $id): void
    {
        if (! $this->keepsChats()) {
            return;
        }

        $this->setTab([$id], false);

        if ($id === $this->chatId) {
            $next = $this->chats()->where('is_open', true)->orderByDesc('id')->value('id');
            $next ? $this->openChat((int) $next) : $this->blankChat();
        }
    }

    public function toggleHistory(): void
    {
        $this->historyOpen = $this->keepsChats() && ! $this->historyOpen;
    }

    public function deleteChat(int $id): void
    {
        if (! $this->keepsChats() || ! ($chat = $this->chats()->find($id))) {
            return;
        }

        // Its waiting cards can no longer be approved.
        $this->forgetCards((array) $chat->messages);
        $chat->delete();

        if ($id === $this->chatId) {
            $this->blankChat();
        }
    }

    /** While another page's request answers: is the answer there yet? */
    public function checkAnswer(): void
    {
        $chat = $this->waiting ? $this->currentChat() : null;

        if (! $chat) {
            $this->waiting = false;

            return;
        }

        $this->showChat($chat);

        if (! $this->waiting) {
            $this->dispatch('gemini-answered');
        }
    }

    /** The last question never got its answer: ask it again. */
    public function retryAnswer(): void
    {
        $chat = $this->currentChat();

        if (! $chat || $this->pending || $this->beingAnswered($chat)) {
            return;
        }

        $chat->update(['answering_at' => null]);
        $this->showChat($chat);

        if ($this->pending) {
            $this->dispatch('gemini-run');
        }
    }

    private function forgetCards(array $messages): void
    {
        foreach ($messages as $message) {
            foreach ((array) ($message['changes'] ?? []) as $card) {
                Cache::forget(self::changeKey((string) ($card['token'] ?? '')));
            }
        }
    }

    /** @return array{keeps:bool,tabs:mixed,history:mixed,unanswered:bool} */
    private function chatViewData(): array
    {
        $keeps = $this->keepsChats();

        return [
            'keeps'      => $keeps,
            'tabs'       => $keeps ? $this->chats()->where('is_open', true)->orderBy('id')->get(['id', 'title']) : collect(),
            'history'    => $keeps && $this->historyOpen
                ? $this->chats()->orderByDesc('updated_at')->orderByDesc('id')->limit(self::CHAT_HISTORY)->get(['id', 'title', 'updated_at'])
                : collect(),
            'unanswered' => $this->chatId && ! $this->pending && ! $this->waiting
                && ((end($this->messages) ?: [])['role'] ?? '') === 'user',
        ];
    }
}
