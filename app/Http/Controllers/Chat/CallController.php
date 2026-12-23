<?php

namespace App\Http\Controllers\Chat;

use App\Http\Controllers\Controller;
use App\Livewire\Chat\Messenger;
use App\Models\Chat\Call;
use App\Models\Chat\Conversation;
use App\Models\User;
use App\Services\AppPushNotifier;
use App\Support\ChatPerson;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Voice and video calls in Messages, with the screen shared in them
 * (public/js/chat-call.js, on every page of the panels that chat).
 *
 * The two browsers talk to each other directly; what comes through here is the
 * ringing and the few messages they need to find each other. Every page asks
 * `poll`: with no call, whether one is ringing for it; on a call, how the call
 * stands and what the other browser has said since.
 *
 *   GET  /chat/calls/poll?as=&call=&after=
 *   POST /chat/calls                  { conversation_id, kind: audio|video }
 *   POST /chat/calls/{call}/accept
 *   POST /chat/calls/{call}/decline
 *   POST /chat/calls/{call}/end
 *   POST /chat/calls/{call}/signal    { type, payload: a JSON string }
 *
 * `as` is the panel (guard) the page is in: one browser can be signed in to
 * the Super Admin's panel and a school's at the same time.
 *
 * The admin app calls through the same steps with its token
 * (v1\AdminCallController, which says who is signed in its own way).
 */
class CallController extends Controller
{
    /** The panels that chat, and who signs in to each. */
    public const PANELS = [
        'superadmin' => ['super-admin', 'sub-super-admin'],
        'admin'      => ['admin', 'sub-admin'],
        'accounts'   => ['accounts'],
    ];

    private const SIGNALS = ['hello', 'offer', 'answer', 'ice', 'restart', 'msg'];

    public function poll(Request $request)
    {
        $me = $this->me($request);
        $id = (int) $request->query('call');

        if ($id) {
            $call = Call::of($me->id)->find($id);
            if (!$call) {
                return $this->reply(['call' => null]);
            }

            $call->seenBy($me->id);
            $call->settle();

            $signals = $call->status === 'active'
                ? DB::table('chat_call_signals')
                    ->where('call_id', $call->id)
                    ->where('sender_id', '!=', $me->id)
                    ->where('id', '>', (int) $request->query('after'))
                    ->orderBy('id')->limit(200)->get(['id', 'type', 'payload'])
                    ->map(fn ($s) => ['id' => (int) $s->id, 'type' => $s->type, 'data' => json_decode((string) $s->payload, true)])
                : collect();

            return $this->reply(['call' => $this->shape($call, $me), 'signals' => $signals]);
        }

        $call = Call::where('callee_id', $me->id)->where('status', 'ringing')->orderByDesc('id')->first()?->settle();
        if ($call?->status !== 'ringing') {
            return $this->reply(['call' => null]);
        }

        if (!$call->rang_at) {
            Call::whereKey($call->id)->update(['rang_at' => now()]);
        }

        return $this->reply(['call' => $this->shape($call, $me)]);
    }

    public function start(Request $request)
    {
        $me   = $this->me($request);
        $data = $request->validate([
            'conversation_id' => 'required|integer',
            'kind'            => 'required|in:audio,video',
        ]);

        // Being the two people of the chat is what lets them call each other
        // (who may open a chat with whom: Messenger::candidateQuery).
        $people = DB::table('chat_conversation_user')->where('conversation_id', $data['conversation_id'])
            ->pluck('user_id')->map(fn ($id) => (int) $id);
        if ($people->count() !== 2 || !$people->contains((int) $me->id)) {
            $this->refuse('This chat cannot be called.', 403);
        }

        $other = User::find($people->first(fn ($id) => $id !== (int) $me->id));
        if (!$other || !in_array($other->role, array_merge(...array_values(self::PANELS)), true)
            || (!$other->is_active && $other->role !== 'super-admin')) {
            $this->refuse('This person cannot be called.', 403);
        }

        $mine = Call::openFor($me->id);
        if ($mine) {
            $this->refuse($mine->callee_id === (int) $me->id && $mine->status === 'ringing'
                ? 'A call is coming in for you.'
                : 'You are already on a call.', 409);
        }

        $busy = Call::openFor($other->id) !== null;

        $call = Call::create([
            'conversation_id' => (int) $data['conversation_id'],
            'caller_id'       => $me->id,
            'callee_id'       => $other->id,
            'kind'            => $data['kind'],
            'status'          => 'ringing',
            'caller_seen_at'  => now(),
        ]);

        if ($busy) {
            $call->finish('busy');
        } else {
            // Their phone's app too, once the answer is on its way: ringing here never waits on it.
            app()->terminating(fn () => app(AppPushNotifier::class)->incomingCall($me, $other, $data['kind'], $call));
        }

        // Yesterday's leftovers of calls nobody closed.
        DB::table('chat_call_signals')->where('created_at', '<', now()->subDay())->delete();

        return $this->reply(['call' => $this->shape($call, $me)]);
    }

    public function accept(Request $request, int $call)
    {
        $me   = $this->me($request);
        $call = $this->call($call, $me);

        if ((int) $call->callee_id !== (int) $me->id || !$call->settle()->answer()) {
            $this->refuse($call->status === 'active' ? 'Answered in another window.' : 'This call has ended.', 409);
        }

        return $this->reply(['call' => $this->shape($call, $me)]);
    }

    public function decline(Request $request, int $call)
    {
        $me   = $this->me($request);
        $call = $this->call($call, $me);

        if ((int) $call->callee_id === (int) $me->id && $call->status === 'ringing') {
            $call->finish('declined');
        }

        return $this->reply(['call' => $this->shape($call, $me)]);
    }

    public function end(Request $request, int $call)
    {
        $me   = $this->me($request);
        $call = $this->call($call, $me);

        if ($call->isOpen()) {
            $call->finish(match (true) {
                $call->status === 'active'                => 'ended',
                (int) $call->callee_id === (int) $me->id  => 'declined',
                default                                   => 'cancelled',
            });
        }

        return $this->reply(['call' => $this->shape($call, $me)]);
    }

    public function signal(Request $request, int $call)
    {
        $me   = $this->me($request);
        $call = $this->call($call, $me);
        $data = $request->validate([
            'type'    => 'required|in:' . implode(',', self::SIGNALS),
            // JSON in a string: TrimStrings would cut the end off what is in it.
            'payload' => 'required|string|json|max:200000',
        ]);

        if ($call->status !== 'active') {
            $this->refuse('This call has ended.', 409);
        }

        DB::table('chat_call_signals')->insert([
            'call_id'    => $call->id,
            'sender_id'  => $me->id,
            'type'       => $data['type'],
            'payload'    => $data['payload'],
            'created_at' => now(),
        ]);

        return $this->reply([]);
    }

    // ── Plumbing ────────────────────────────────────────────────────────────

    /** Who is signed in to the panel the page is in. */
    protected function me(Request $request): User
    {
        $as    = (string) $request->query('as');
        $roles = self::PANELS[$as] ?? null;
        $user  = $roles ? Auth::guard($as)->user() : null;

        if (!$user || !in_array($user->role, $roles, true)) {
            $this->refuse('Please sign in again.', 401);
        }

        // Asked every few seconds: leave the session as it was found. Saving it
        // would undo what another request of the page changed in the meantime,
        // and use up a message meant for the next page. (Not on a sign-in just
        // made from the "remember me" cookie, which has to be kept.)
        if (!Auth::guard($as)->viaRemember()) {
            $request->session()->setHandler(new \Illuminate\Session\NullSessionHandler());
        }

        return $user;
    }

    protected function call(int $id, User $me): Call
    {
        return Call::of($me->id)->find($id) ?? $this->refuse('This call has ended.', 404);
    }

    protected function refuse(string $message, int $status): never
    {
        throw new HttpResponseException($this->reply(['message' => $message], $status));
    }

    protected function reply(array $data, int $status = 200)
    {
        // The page may outlive its own CSRF token (another panel signed in to
        // in this browser): it takes the current one from every answer.
        return response()->json($data + ['token' => csrf_token()], $status)->header('Cache-Control', 'no-store');
    }

    private function shape(Call $call, User $me): array
    {
        $other = User::find($call->otherId((int) $me->id));

        return [
            'id'      => (int) $call->id,
            'kind'    => $call->kind,
            'status'  => $call->status,
            'mine'    => (int) $call->caller_id === (int) $me->id,
            'rang'    => $call->rang_at !== null,
            'seconds' => $call->seconds(),
            'last'    => $call->isOpen() ? (int) DB::table('chat_call_signals')->where('call_id', $call->id)->max('id') : 0,
            'person'  => self::person($other, $me),
            'ice'     => $call->isOpen() ? $this->iceServers($call, $me) : [],
        ];
    }

    /** The other person as the call shows them. */
    public static function person(?User $user, User $viewer): array
    {
        $pic    = ChatPerson::avatar($user);
        $school = in_array($user?->role, ['admin', 'sub-admin', 'accounts'], true) && !$viewer->organization_id ? ChatPerson::schoolName((int) $user->organization_id) : null;

        return [
            'name'  => (string) ($user?->name ?: 'SuperLMS user'),
            'role'  => Messenger::roleLabel($user?->role) . ($school ? ' · ' . $school : ''),
            'image' => $pic['url'],
            'logo'  => $pic['logo'],
        ];
    }

    /** Where the browsers learn their public address, and the relay when one is set (config/calls.php). */
    private function iceServers(Call $call, User $me): array
    {
        $servers = [];
        if ($stun = config('calls.stun')) {
            $servers[] = ['urls' => $stun];
        }

        $urls   = config('calls.turn.urls');
        $secret = (string) config('calls.turn.secret');
        if ($urls && $secret !== '') {
            // coturn's "REST" login: good until the time in its name.
            $name      = (time() + (int) config('calls.turn.ttl')) . ':' . $call->id . '-' . $me->id;
            $servers[] = [
                'urls'       => $urls,
                'username'   => $name,
                'credential' => base64_encode(hash_hmac('sha1', $name, $secret, true)),
            ];
        }

        return $servers;
    }
}
