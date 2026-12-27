<?php

namespace App\Support;

use App\Models\SuperAdmin\SuperAdminEmployee;
use App\Models\SuperAdmin\SuperAdminSalaryPayment;
use App\Models\SuperAdmin\SuperAdminSalaryPayout;
use App\Models\User;
use App\Services\ActivityNotifier;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Salaries sent to the employee's bank account through RazorpayX Payouts
 * (Super Admin → Payroll, 2026-12-27).
 *
 * How no salary goes out twice:
 *  - create() writes a row ('sending') before Razorpay is called, with the
 *    employees locked, and only when the month still has that much left and
 *    nothing else is on its way;
 *  - every call for a row carries the row's own X-Payout-Idempotency key, so a
 *    retry after a lost answer gets the first payout back, not a second one;
 *  - an unclear answer (time-out, 5xx, 429) is never "failed": the row stays on
 *    its way and is asked about again (payroll:sync-payouts, every 5 minutes);
 *  - while a row is on its way the month takes no other payment.
 *
 * The salary payment (Payments, Ledger, slip) is written when Razorpay says
 * 'processed', and taken back if the bank later returns the money. Test keys
 * (rzp_test_…) never write one.
 */
class SalaryPayouts
{
    private const API = 'https://api.razorpay.com/v1';

    /** IMPS goes up to ₹5 lakh, any hour; above it NEFT. */
    private const IMPS_MAX = 500000;

    /** The order a payout moves in; a late webhook never moves it back. */
    private const RANK = ['sending' => 0, 'pending' => 1, 'scheduled' => 2, 'queued' => 2, 'processing' => 3, 'processed' => 4];

    public static function ready(): bool
    {
        $key = 'staff.payroll.payouts';
        if (!app()->bound($key)) {
            try {
                $has = Schema::hasTable('super_admin_salary_payouts');
            } catch (\Throwable $e) {
                $has = false;
            }
            app()->instance($key, $has);
        }

        return (bool) app($key);
    }

    // ─── The account's keys ───────────────────────────────────────────────────

    /** Those saved by payroll:razorpay, else .env's. @return array{key_id: string, key_secret: string, account: string, webhook_secret: string} */
    public static function config(): array
    {
        $open = function (string $key): string {
            $kept = Platform::get($key);
            try {
                return $kept ? Crypt::decryptString($kept) : '';
            } catch (\Throwable $e) {
                return '';
            }
        };

        return [
            'key_id'         => (string) (Platform::get('razorpayx_key_id') ?: config('services.razorpayx.key_id')),
            'key_secret'     => (string) ($open('razorpayx_key_secret') ?: config('services.razorpayx.key_secret')),
            'account'        => (string) (Platform::get('razorpayx_account') ?: config('services.razorpayx.account_number')),
            'webhook_secret' => (string) ($open('razorpayx_webhook_secret') ?: config('services.razorpayx.webhook_secret')),
        ];
    }

    /** A blank secret keeps the one saved. */
    public static function saveConfig(string $keyId, string $keySecret, string $account, string $webhookSecret): void
    {
        Platform::set('razorpayx_key_id', $keyId);
        Platform::set('razorpayx_account', $account);
        if ($keySecret !== '') {
            Platform::set('razorpayx_key_secret', Crypt::encryptString($keySecret));
        }
        if ($webhookSecret !== '') {
            Platform::set('razorpayx_webhook_secret', Crypt::encryptString($webhookSecret));
        }
    }

    public static function configured(): bool
    {
        $c = self::config();

        return self::ready() && $c['key_id'] !== '' && $c['key_secret'] !== '' && $c['account'] !== '';
    }

    public static function isTest(): bool
    {
        return str_starts_with(self::config()['key_id'], 'rzp_test_');
    }

    public static function webhookUrl(): string
    {
        return url('/api/razorpay/payouts/webhook');
    }

    // ─── What is on its way ───────────────────────────────────────────────────

    /** Real transfers still on their way in a month, employee id => amount. */
    public static function goingIn(string $month): Collection
    {
        return self::ready()
            ? SuperAdminSalaryPayout::where('month', $month)->where('is_test', false)->whereIn('status', SuperAdminSalaryPayout::GOING)
                ->get()->groupBy('super_admin_employee_id')->map(fn ($g) => (float) $g->sum('amount'))
            : collect();
    }

    public static function isGoing(int $empId, ?string $month = null): bool
    {
        return self::ready() && SuperAdminSalaryPayout::where('super_admin_employee_id', $empId)->where('is_test', false)
            ->when($month, fn ($q) => $q->where('month', $month))
            ->whereIn('status', SuperAdminSalaryPayout::GOING)->exists();
    }

    public static function anyGoing(): bool
    {
        return self::ready() && SuperAdminSalaryPayout::whereIn('status', SuperAdminSalaryPayout::GOING)->exists();
    }

    /** Whether a salary payment came from here: Razorpay's word stands, it is not edited by hand. */
    public static function made(int $paymentId): bool
    {
        return self::ready() && SuperAdminSalaryPayout::where('salary_payment_id', $paymentId)->exists();
    }

    /** Why this person can't be paid this way, or null. */
    public static function problem(SuperAdminEmployee $emp): ?string
    {
        $to = self::beneficiary($emp);

        return match (true) {
            $to['account'] === '' || $to['ifsc'] === ''                  => 'Bank account or IFSC missing',
            !preg_match('/^[A-Za-z0-9]{5,35}$/', $to['account'])        => 'Account number is not valid',
            !preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $to['ifsc'])        => 'IFSC is not valid',
            mb_strlen($to['name']) < 4                                   => 'Account holder name is too short (4 letters or more)',
            default                                                      => null,
        };
    }

    /** @return array{name: string, bank: string, account: string, ifsc: string, email: string, mobile: string} */
    public static function beneficiary(SuperAdminEmployee $emp): array
    {
        $name = preg_replace("/[^A-Za-z0-9 \\-_\\/().]/", ' ', Str::ascii((string) ($emp->bank_holder_name ?: $emp->name)));

        return [
            'name'    => trim(mb_substr(trim(preg_replace('/\s+/', ' ', $name)), 0, 120)),
            'bank'    => (string) $emp->bank_name,
            'account' => preg_replace('/\s+/', '', (string) $emp->bank_account_no),
            'ifsc'    => strtoupper(trim((string) $emp->bank_ifsc)),
            'email'   => (string) $emp->email,
            'mobile'  => (string) $emp->mobile,
        ];
    }

    // ─── Sending ──────────────────────────────────────────────────────────────

    /**
     * Write the transfers an approved request asks for. Each is checked again
     * here, the employees locked: the bank account is still the one approved,
     * that much is still left, and nothing else is on its way.
     *
     * @param  list<array{id: int, amount: float, account: string, ifsc: string}>  $items
     * @return array{0: Collection<int, SuperAdminSalaryPayout>, 1: list<string>} the rows, and who was left out and why
     */
    public static function create(array $items, string $month, User $by): array
    {
        $config = self::config();

        return DB::transaction(function () use ($items, $month, $by, $config) {
            $people = SuperAdminEmployee::whereIn('id', array_column($items, 'id'))->orderBy('id')->lockForUpdate()->get();
            $rows   = StaffPayroll::payout($people, $month)->keyBy(fn ($r) => $r['emp']->id);
            $made   = collect();
            $left   = [];

            foreach ($items as $item) {
                $row = $rows->get($item['id']);
                $emp = $row['emp'] ?? null;
                $to  = $emp ? self::beneficiary($emp) : null;
                $why = match (true) {
                    !$emp                                                                => 'no longer on this month',
                    self::problem($emp) !== null                                         => self::problem($emp),
                    $to['account'] !== $item['account'] || $to['ifsc'] !== $item['ifsc'] => 'bank details changed after the codes were sent',
                    self::isGoing($emp->id, $month)                                      => 'a transfer is already on its way',
                    $item['amount'] < 1 || $item['amount'] > $row['left'] + 0.001        => 'less than this is left to pay now',
                    default                                                              => null,
                };
                if ($why) {
                    $left[] = ($emp->name ?? 'Employee') . ': ' . $why;
                    continue;
                }

                $made->push(SuperAdminSalaryPayout::create([
                    'super_admin_employee_id' => $emp->id,
                    'month'                   => $month,
                    'amount'                  => $item['amount'],
                    'status'                  => 'sending',
                    'is_test'                 => str_starts_with($config['key_id'], 'rzp_test_'),
                    'idempotency_key'         => (string) Str::uuid(),
                    'key_id'                  => $config['key_id'],
                    'from_account'            => $config['account'],
                    'mode'                    => $item['amount'] <= self::IMPS_MAX ? 'IMPS' : 'NEFT',
                    'beneficiary'             => $to,
                    'requested_by_id'         => $by->id,
                    'requested_by'            => (string) $by->name,
                ]));
            }

            return [$made, $left];
        });
    }

    /** Send a row, or ask again about one whose answer was lost: the key makes both the same call. */
    public static function send(SuperAdminSalaryPayout $p): SuperAdminSalaryPayout
    {
        $config = self::config();
        if ($p->status !== 'sending' || $p->razorpay_id) {
            return $p;
        }
        if ($config['key_id'] !== $p->key_id || $config['key_secret'] === '') {
            $p->update(['error' => 'The Razorpay keys were changed after this was sent. Put the earlier ones back to check it.']);
            return $p;
        }

        // Counted before the call, so a call cut short is still a call made.
        $p->increment('attempts');
        $first = $p->attempts === 1;
        $old   = $p->created_at->lt(now()->subDay());

        if (!$old) {
            $to = $p->beneficiary;
            try {
                $res = self::http($config)->withHeaders(['X-Payout-Idempotency' => $p->idempotency_key])
                    ->post(self::API . '/payouts', [
                        'account_number'       => $p->from_account,
                        'fund_account'         => [
                            'account_type' => 'bank_account',
                            'bank_account' => ['name' => $to['name'], 'ifsc' => $to['ifsc'], 'account_number' => $to['account']],
                            'contact'      => array_filter([
                                'name'         => trim(mb_substr($to['name'], 0, 50)),
                                'email'        => filter_var($to['email'], FILTER_VALIDATE_EMAIL) ? $to['email'] : null,
                                'contact'      => preg_match('/^\d{10}$/', $to['mobile']) ? $to['mobile'] : null,
                                'type'         => 'employee',
                                'reference_id' => 'EMP-' . $p->super_admin_employee_id,
                            ]),
                        ],
                        'amount'               => (int) round((float) $p->amount * 100),
                        'currency'             => 'INR',
                        'mode'                 => $p->mode,
                        'purpose'              => 'salary',
                        'queue_if_low_balance' => true,
                        'reference_id'         => $p->idempotency_key,
                        'narration'            => 'Salary ' . \Illuminate\Support\Carbon::parse($p->month . '-01')->format('M Y'),
                    ]);
            } catch (\Throwable $e) {
                Log::warning('Salary payout: no answer from Razorpay', ['payout' => $p->id, 'error' => $e->getMessage()]);
                $p->update(['error' => 'No answer from Razorpay yet. It is checked again on its own.']);
                return $p;
            }

            if ($res->successful() && $res->json('id')) {
                return self::apply($p, (array) $res->json());
            }

            $refused = in_array($res->status(), [400, 401, 403, 404, 422], true);
            Log::warning('Salary payout: Razorpay did not take it', ['payout' => $p->id, 'http' => $res->status(), 'error' => self::why($res)]);
            if ($refused && $first) {
                return self::end($p, 'failed', self::why($res));     // the only call made, and refused: nothing was sent
            }
            $p->update(['error' => self::why($res)]);
            if (!$refused) {
                return $p;
            }
        }

        // An earlier call may have got through: only Razorpay's own list settles it.
        try {
            $res = self::http($config)->get(self::API . '/payouts', ['account_number' => $p->from_account, 'reference_id' => $p->idempotency_key]);
        } catch (\Throwable $e) {
            return $p;
        }
        if ($res->successful() && is_array($res->json('items'))) {
            $found = collect($res->json('items'))->firstWhere('reference_id', $p->idempotency_key);
            if ($found) {
                return self::apply($p, $found);
            }
            if ($p->created_at->lt(now()->subMinutes(15))) {
                return self::end($p, 'failed', $p->error ?: 'Razorpay has no such payout: nothing was sent.');
            }
        }

        return $p;
    }

    /** Where a transfer stands now, asked of Razorpay. */
    public static function sync(SuperAdminSalaryPayout $p): SuperAdminSalaryPayout
    {
        if (!$p->razorpay_id) {
            return self::send($p);
        }
        $config = self::config();
        try {
            $res = self::http($config)->get(self::API . '/payouts/' . rawurlencode($p->razorpay_id));
            if ($res->successful() && $res->json('id') === $p->razorpay_id) {
                return self::apply($p, (array) $res->json());
            }
            Log::warning('Salary payout: status not read', ['payout' => $p->id, 'http' => $res->status(), 'error' => self::why($res)]);
        } catch (\Throwable $e) {
            Log::warning('Salary payout: status not read', ['payout' => $p->id, 'error' => $e->getMessage()]);
        }

        return $p;
    }

    /** Stop one waiting for balance; Razorpay takes back no other. Returns why not, or null. */
    public static function cancel(SuperAdminSalaryPayout $p): ?string
    {
        if ($p->status !== 'queued' || !$p->razorpay_id) {
            return 'Only a transfer waiting for balance can be cancelled.';
        }
        try {
            $res = self::http(self::config())->post(self::API . '/payouts/' . rawurlencode($p->razorpay_id) . '/cancel');
        } catch (\Throwable $e) {
            return 'No answer from Razorpay. Check its status in a minute.';
        }
        if (!$res->successful()) {
            return self::why($res);
        }
        self::sync($p);

        return $p->fresh()->going() ? 'Razorpay has not cancelled it yet. Check its status in a minute.' : null;
    }

    // ─── Razorpay's word ──────────────────────────────────────────────────────

    /** The webhook's payout, matched by its id or our reference. */
    public static function fromWebhook(array $entity): bool
    {
        if (!self::ready() || empty($entity['id'])) {
            return false;
        }
        $p = SuperAdminSalaryPayout::where('razorpay_id', $entity['id'])->first()
            ?: (!empty($entity['reference_id']) ? SuperAdminSalaryPayout::where('idempotency_key', $entity['reference_id'])->first() : null);
        if (!$p) {
            return false;
        }
        self::apply($p, $entity);

        return true;
    }

    /** Move a row to what Razorpay says of it, and write or take back the salary payment with it. */
    public static function apply(SuperAdminSalaryPayout $payout, array $entity): SuperAdminSalaryPayout
    {
        $status = (string) ($entity['status'] ?? '');
        $tell   = null;

        DB::transaction(function () use ($payout, $entity, $status, &$tell) {
            // The employee first, as create() does: a payment is never written while one is being worked out.
            $emp = SuperAdminEmployee::whereKey($payout->super_admin_employee_id)->lockForUpdate()->first();
            $p   = SuperAdminSalaryPayout::whereKey($payout->id)->lockForUpdate()->first();

            if (!$p || (int) ($entity['amount'] ?? 0) !== (int) round((float) $p->amount * 100)
                || ($p->razorpay_id && $p->razorpay_id !== $entity['id'])) {
                Log::error('Salary payout: Razorpay’s payout is not this one', ['payout' => $payout->id, 'razorpay' => $entity['id'] ?? null]);
                return;
            }

            // One we had given up on without Razorpay's id, and Razorpay has it after all: it counts.
            $was = $p->status === 'failed' && !$p->razorpay_id ? 'sending' : $p->status;
            $p->razorpay_id = $entity['id'];
            if (!empty($entity['utr'])) {
                $p->utr = (string) $entity['utr'];
            }

            $ended = in_array($status, SuperAdminSalaryPayout::ENDED, true);
            $moves = match (true) {
                in_array($was, ['reversed', 'rejected', 'cancelled'], true) => false,
                $was === 'failed'    => false,
                $was === 'processed' => $status === 'reversed',
                $ended               => true,
                default              => isset(self::RANK[$status]) && self::RANK[$status] >= self::RANK[$was],
            };
            if ($moves) {
                $p->status = $status;
                $said      = (string) ($entity['status_details']['description'] ?? $entity['error']['description'] ?? '');
                $p->error  = ($ended || $status === 'queued') && $said !== '' ? Str::limit($said, 490) : null;
            }

            if ($p->status === 'processed' && $was !== 'processed') {
                $p->processed_at = now();
                if (!$p->is_test && $emp && !$p->salary_payment_id) {
                    $p->salary_payment_id = SuperAdminSalaryPayment::create([
                        'super_admin_employee_id' => $emp->id,
                        'month'                   => $p->month,
                        'amount'                  => $p->amount,
                        'payment_mode'            => 'bank_transfer',
                        'paid_by'                 => $p->requested_by ?: 'Super Admin',
                        'status'                  => 'paid',
                        'payment_date'            => now()->toDateString(),
                        'transaction_id'          => $p->utr ?: $p->razorpay_id,
                        'remark'                  => 'Paid through Razorpay',
                    ])->id;
                    StaffPayroll::fix($emp, $p->month);
                }
            } elseif ($p->status === 'processed' && $p->utr && $p->salary_payment_id) {
                // The bank's number often comes after the money has gone.
                SuperAdminSalaryPayment::whereKey($p->salary_payment_id)->where('transaction_id', $p->razorpay_id)->update(['transaction_id' => $p->utr]);
            } elseif ($ended && $moves) {
                if ($p->salary_payment_id) {
                    SuperAdminSalaryPayment::whereKey($p->salary_payment_id)->delete();
                    $p->salary_payment_id = null;
                }
                $tell = $p;
            }
            $p->save();
        });

        if ($tell) {
            self::tell($tell);
        }

        return $payout->refresh();
    }

    private static function end(SuperAdminSalaryPayout $p, string $status, string $why): SuperAdminSalaryPayout
    {
        // Only from 'sending': a webhook may have moved it meanwhile.
        $done = SuperAdminSalaryPayout::whereKey($p->id)->where('status', 'sending')->whereNull('razorpay_id')
            ->update(['status' => $status, 'error' => Str::limit($why, 490)]);
        $p->refresh();
        if ($done) {
            self::tell($p);
        }

        return $p;
    }

    private static function tell(SuperAdminSalaryPayout $p): void
    {
        try {
            ActivityNotifier::toSuperAdmins(
                'Salary transfer not done',
                '₹' . number_format((float) $p->amount, 0) . ' to ' . ($p->beneficiary['name'] ?? 'staff') . ': '
                    . mb_strtolower($p->stand()[0]) . ($p->error ? '. ' . $p->error : '') . ' The salary is still to be paid.',
                ['type' => 'payroll_salary', 'id' => $p->id]
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private static function http(array $config): \Illuminate\Http\Client\PendingRequest
    {
        return Http::withBasicAuth($config['key_id'], $config['key_secret'])->acceptJson()->asJson()->connectTimeout(6)->timeout(20);
    }

    private static function why(Response $res): string
    {
        return Str::limit((string) ($res->json('error.description') ?: 'Razorpay answered with error ' . $res->status() . '.'), 490);
    }
}
