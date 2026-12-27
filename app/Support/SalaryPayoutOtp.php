<?php

namespace App\Support;

use App\Models\User;
use App\Services\OtpMailService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Sending salaries through Razorpay takes two codes (2026-12-27), as making a
 * session current does (SessionChangeOtp, whose approver and addresses these
 * are): one to the Super Admin's email, another on WhatsApp to their mobile.
 *
 * What is to be paid — who, how much, into which account — is kept here with
 * the codes when they are sent, never taken from the page again, so the codes
 * approve exactly that and only once. The codes are never logged.
 */
class SalaryPayoutOtp
{
    public const CODE_TTL_SECONDS = 600;
    public const RESEND_SECONDS   = 60;
    public const MAX_WRONG        = 5;
    public const CHANNELS         = ['email', 'whatsapp'];

    /** Requests one person can open in ten minutes. */
    private const MAX_STARTS = 6;

    private const GONE = 'These codes have expired. Send new ones.';

    /**
     * @param  array{month: string, items: list<array>}  $order
     * @return array{0: string, 1: array<string, array{ok: bool, error: ?string}>} the token and each delivery
     *
     * @throws \RuntimeException when the codes can't go
     */
    public static function start(User $actor, array $order, string $for): array
    {
        $where = SessionChangeOtp::destinations($actor);
        if ($where['error']) {
            throw new \RuntimeException($where['error']);
        }
        $limit = 'salary_payout_otp:' . $actor->id;
        if (RateLimiter::tooManyAttempts($limit, self::MAX_STARTS)) {
            throw new \RuntimeException('Too many codes asked for. Try again in ' . max(1, (int) ceil(RateLimiter::availableIn($limit) / 60)) . ' minutes.');
        }
        RateLimiter::hit($limit, 600);

        $token   = Str::random(40);
        $request = [
            'actor_id'    => (int) $actor->id,
            'approver_id' => (int) SessionChangeOtp::approver($actor)->id,
            'order'       => $order,
            'for'         => $for,
            'wrong'       => 0,
            'email'       => null,
            'whatsapp'    => null,
            'verified'    => ['email' => false, 'whatsapp' => false],
        ];
        $delivery = [];
        foreach (self::CHANNELS as $channel) {
            $delivery[$channel] = self::send($request, $channel);
        }
        self::put($token, $request);

        return [$token, $delivery];
    }

    /** A new code on one channel. @return array{ok: bool, error: ?string, wait: int} */
    public static function resend(User $actor, ?string $token, string $channel): array
    {
        return self::locked($token, function () use ($actor, $token, $channel) {
            $request = self::request($actor, $token);
            if (!$request || !in_array($channel, self::CHANNELS, true) || $request['verified'][$channel]) {
                return ['ok' => false, 'error' => self::GONE, 'wait' => 0];
            }
            $wait = max(0, ($request[$channel]['sent_at'] ?? 0) + self::RESEND_SECONDS - now()->timestamp);
            if ($wait) {
                return ['ok' => false, 'error' => null, 'wait' => $wait];
            }
            $result = self::send($request, $channel);
            self::put($token, $request);

            return $result + ['wait' => 0];
        });
    }

    /** Unix time each channel's code may be sent again at. */
    public static function resendAt(User $actor, ?string $token): array
    {
        $request = self::request($actor, $token);

        return collect(self::CHANNELS)->mapWithKeys(fn ($c) => [$c => ($sent = $request[$c]['sent_at'] ?? 0) ? $sent + self::RESEND_SECONDS : 0])->all();
    }

    /** Check one channel's code. [] when right, else ['email' | 'whatsapp' | 'request' => why]. */
    public static function verify(User $actor, ?string $token, string $channel, string $entered): array
    {
        return self::locked($token, function () use ($actor, $token, $channel, $entered) {
            $request = self::request($actor, $token);
            if (!$request || !in_array($channel, self::CHANNELS, true)) {
                return ['request' => self::GONE];
            }
            if ($request['verified'][$channel]) {
                return [];
            }

            $code  = $request[$channel];
            $error = match (true) {
                !$code                                            => 'No code has gone yet. Click Resend.',
                now()->timestamp > $code['expires_at']            => 'This code has expired. Click Resend for a new one.',
                !hash_equals($code['hash'], self::hash($entered)) => 'Wrong code.',
                default                                           => null,
            };
            if ($error === null) {
                $request['verified'][$channel] = true;
                self::put($token, $request);
                return [];
            }

            if (++$request['wrong'] >= self::MAX_WRONG) {
                Cache::forget(self::key($token));
                return ['request' => 'Too many wrong codes. Send new ones.'];
            }
            self::put($token, $request);
            $left = self::MAX_WRONG - $request['wrong'];

            return [$channel => $error . ' ' . $left . ($left === 1 ? ' try' : ' tries') . ' left.'];
        });
    }

    /** @return array{email: bool, whatsapp: bool} */
    public static function verified(User $actor, ?string $token): array
    {
        return self::request($actor, $token)['verified'] ?? ['email' => false, 'whatsapp' => false];
    }

    /** What was approved, given once and only when both codes are verified; null otherwise. */
    public static function take(User $actor, ?string $token): ?array
    {
        return self::locked($token, function () use ($actor, $token) {
            $request = self::request($actor, $token);
            if (!$request || in_array(false, $request['verified'], true)) {
                return null;
            }
            Cache::forget(self::key($token));

            return $request['order'];
        });
    }

    public static function forget(?string $token): void
    {
        if ($token) {
            Cache::forget(self::key($token));
        }
    }

    // ─── Inside ───────────────────────────────────────────────────────────────

    private static function send(array &$request, string $channel): array
    {
        $approver = User::find($request['approver_id']);
        if (!$approver) {
            return ['ok' => false, 'error' => 'The Super Admin account is no longer there.'];
        }

        $other = $request[$channel === 'email' ? 'whatsapp' : 'email']['hash'] ?? null;
        do {
            $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while ($other !== null && hash_equals($other, self::hash($otp)));     // never the same two

        $request[$channel] = [
            'hash'       => self::hash($otp),
            'sent_at'    => now()->timestamp,
            'expires_at' => now()->addSeconds(self::CODE_TTL_SECONDS)->timestamp,
        ];

        if ($channel === 'email') {
            $approver->email = User::cleanEmail((string) $approver->email);     // not saved
            return OtpMailService::deliverByEmail($approver, 'Super Admin (' . $request['for'] . ')', $otp);
        }
        $phone = OtpNumbers::primary($approver);

        return $phone ? OtpMailService::deliverByWhatsApp($phone, $otp) : ['ok' => false, 'error' => 'The Super Admin account has no WhatsApp number.'];
    }

    /** One step on a request at a time, so wrong tries are all counted and an approval is taken once. */
    private static function locked(?string $token, \Closure $do): mixed
    {
        return Cache::lock('salary_payout_lock:' . $token, 40)->block(10, $do);
    }

    private static function request(User $actor, ?string $token): ?array
    {
        $request = $token ? Cache::get(self::key($token)) : null;

        return is_array($request) && $request['actor_id'] === (int) $actor->id ? $request : null;
    }

    private static function put(string $token, array $request): void
    {
        Cache::put(self::key($token), $request, now()->addSeconds(self::CODE_TTL_SECONDS + self::RESEND_SECONDS));
    }

    private static function key(string $token): string
    {
        return 'salary_payout_otp:' . $token;
    }

    private static function hash(string $otp): string
    {
        return hash_hmac('sha256', 'salary-payout|' . trim($otp), (string) config('app.key'));
    }
}
