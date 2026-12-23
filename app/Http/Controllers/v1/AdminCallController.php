<?php

namespace App\Http\Controllers\v1;

use App\Http\Controllers\Chat\CallController;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Calls in the admin app's Messages (2026-12-22): the web panels' calls
 * (Chat\CallController, public/js/chat-call.js) for a phone signed in with its
 * app token — the same calls, rules and words between the two sides, so a
 * phone and a browser call each other as two browsers do.
 *
 *   GET  /v1/admin/chat/calls/poll?call=&after=
 *   POST /v1/admin/chat/calls                  { conversation_id, kind: audio|video }
 *   POST /v1/admin/chat/calls/{call}/accept
 *   POST /v1/admin/chat/calls/{call}/decline
 *   POST /v1/admin/chat/calls/{call}/end
 *   POST /v1/admin/chat/calls/{call}/signal    { type, payload: a JSON string }
 *
 * For a school's admin, sub-admin or accounts login, as Messages in the app.
 */
class AdminCallController extends CallController
{
    private const APP_ROLES = ['admin', 'sub-admin', 'accounts'];

    /** Who the phone is signed in as. */
    protected function me(Request $request): User
    {
        $user = $request->user();

        if (!$user instanceof User) {
            $this->refuse('Please sign in again.', 401);
        }
        if (!in_array($user->role, self::APP_ROLES, true) || !$user->organization_id) {
            $this->refuse("Calls are only for the school's admins, sub-admins and accounts team.", 403);
        }

        return $user;
    }

    /** As the web's answers, without the page's CSRF token: the app signs every request with its own. */
    protected function reply(array $data, int $status = 200)
    {
        return response()->json($data, $status)->header('Cache-Control', 'no-store');
    }
}
