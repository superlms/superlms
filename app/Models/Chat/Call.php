<?php

namespace App\Models\Chat;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * A voice or video call between the two people of a chat.
 *
 *   ringing → active → ended
 *   ringing → declined | cancelled (the caller gave up) | missed (no answer)
 *   busy: the other person was on another call
 *
 * When a call is over it leaves one line in the chat — "Voice call · 3 min",
 * "Missed video call" — an ordinary message (attachment_type "call"), so the
 * unread badge, the toasts and the mobile app show it like any other.
 */
class Call extends Model
{
    protected $table = 'chat_calls';

    protected $guarded = [];

    protected $casts = [
        'rang_at'        => 'datetime',
        'answered_at'    => 'datetime',
        'ended_at'       => 'datetime',
        'caller_seen_at' => 'datetime',
        'callee_seen_at' => 'datetime',
    ];

    public const OPEN = ['ringing', 'active'];

    public function caller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'caller_id');
    }

    public function callee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'callee_id');
    }

    /** Calls this person is one of the two in. */
    public function scopeOf(Builder $query, int $userId): Builder
    {
        return $query->where(fn ($q) => $q->where('caller_id', $userId)->orWhere('callee_id', $userId));
    }

    public function otherId(int $userId): int
    {
        return (int) ($this->caller_id === $userId ? $this->callee_id : $this->caller_id);
    }

    /** The call this person is on or being rung for right now, once those nobody holds any more are closed. */
    public static function openFor(int $userId): ?self
    {
        return static::query()->of($userId)->whereIn('status', self::OPEN)->orderByDesc('id')->get()
            ->first(fn (self $call) => $call->settle()->isOpen());
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    /** This side's page is still there. */
    public function seenBy(int $userId): void
    {
        $column = $this->caller_id === $userId ? 'caller_seen_at' : 'callee_seen_at';

        static::whereKey($this->id)->update([$column => now()]);
        $this->setAttribute($column, now());
    }

    /** Close a call that rang out, or that one side left without saying so. */
    public function settle(): self
    {
        if ($this->status === 'ringing') {
            $gone = $this->caller_seen_at && $this->caller_seen_at->lt(now()->subSeconds((int) config('calls.ring_gone_seconds')));
            if ($gone || $this->created_at->lt(now()->subSeconds((int) config('calls.ring_seconds')))) {
                $this->finish('missed');
            }
        } elseif ($this->status === 'active') {
            $limit = now()->subSeconds((int) config('calls.gone_seconds'));
            if (($this->caller_seen_at && $this->caller_seen_at->lt($limit)) || ($this->callee_seen_at && $this->callee_seen_at->lt($limit))) {
                // Over when the side that left was last heard from, not when it was noticed.
                $this->finish('ended', min($this->caller_seen_at, $this->callee_seen_at));
            }
        }

        return $this;
    }

    /** Answer it. Only one of the callee's tabs can: the others find it answered. */
    public function answer(): bool
    {
        $now = now();
        $won = static::whereKey($this->id)->where('status', 'ringing')
            ->update(['status' => 'active', 'answered_at' => $now, 'callee_seen_at' => $now]) === 1;
        $this->refresh();

        return $won;
    }

    /** Close the call once, whoever gets there first, and leave its line in the chat. */
    public function finish(string $status, $at = null): bool
    {
        $at  = $at ?: now();
        $won = static::whereKey($this->id)->whereIn('status', self::OPEN)
            ->update(['status' => $status, 'ended_at' => $at]) === 1;
        $this->refresh();

        if ($won) {
            DB::table('chat_call_signals')->where('call_id', $this->id)->delete();
            $this->note();
        }

        return $won;
    }

    /** Seconds talked. */
    public function seconds(): int
    {
        return $this->answered_at ? max(0, (int) $this->answered_at->diffInSeconds($this->ended_at ?: now())) : 0;
    }

    /** The call's line in the chat. */
    public function note(): void
    {
        $what = $this->kind === 'video' ? 'video call' : 'voice call';
        $took = $this->answered_at !== null || $this->status === 'declined';   // the callee knows about it already

        $body = match (true) {
            $this->answered_at !== null  => ucfirst($what) . ' · ' . self::length($this->seconds()),
            $this->status === 'declined' => ucfirst($what) . ' declined',
            default                      => 'Missed ' . $what,
        };

        Message::create([
            'conversation_id' => $this->conversation_id,
            'sender_id'       => $this->caller_id,
            'body'            => $body,
            'attachment_type' => 'call',
            'attachment_name' => $this->kind . ':' . ($this->answered_at ? 'answered' : ($this->status === 'declined' ? 'declined' : 'missed')),
            'delivered_at'    => $took ? now() : null,
            'read_at'         => $took ? now() : null,
        ]);

        Conversation::whereKey($this->conversation_id)->update(['last_message_at' => now()]);
    }

    public static function length(int $seconds): string
    {
        if ($seconds < 60) {
            return $seconds . ' sec';
        }

        $hours = intdiv($seconds, 3600);
        $mins  = intdiv($seconds % 3600, 60);
        $secs  = $seconds % 60;

        return $hours
            ? $hours . ' hr' . ($mins ? ' ' . $mins . ' min' : '')
            : $mins . ' min' . ($secs ? ' ' . $secs . ' sec' : '');
    }
}
