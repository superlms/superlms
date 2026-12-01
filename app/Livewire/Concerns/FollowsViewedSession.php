<?php

namespace App\Livewire\Concerns;

use App\Livewire\Components\NavBar;
use App\Support\ViewedSession;
use Livewire\Attributes\On;

/**
 * A Super Admin screen that shows one session's SuperLMS fee, with the switch
 * for it (partials/session-switch). See App\Support\ViewedSession.
 */
trait FollowsViewedSession
{
    /** Show the picked session: load what hangs on it again. */
    abstract protected function showViewedSession(): void;

    /** The switch on this screen: look at another session, with no codes. */
    public function viewSession($id): void
    {
        if (!ViewedSession::allowed()) {
            return;
        }

        ViewedSession::pick((int) $id);
        $this->showViewedSession();
        $this->dispatch('viewed-session-changed')->to(NavBar::class);
    }

    /** It was picked in a phone's top bar. */
    #[On('viewed-session-picked')]
    public function viewedSessionPicked(): void
    {
        $this->showViewedSession();
    }
}
