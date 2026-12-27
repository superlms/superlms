<?php

namespace App\Console\Commands;

use App\Support\SalaryPayouts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/**
 * The RazorpayX account salaries go out from (Super Admin → Payroll), kept from
 * the server's terminal and shown on no page. The secrets are typed hidden and
 * saved encrypted; Enter keeps what is saved.
 */
class ConnectRazorpayPayouts extends Command
{
    protected $signature = 'payroll:razorpay {--status : Only say what is saved}';

    protected $description = 'Save the RazorpayX keys that salaries are paid with';

    public function handle(): int
    {
        if (!SalaryPayouts::ready()) {
            $this->error('The payouts table is missing. Run the migrations first.');

            return self::FAILURE;
        }
        $c = SalaryPayouts::config();
        if ($this->option('status')) {
            return $this->status($c);
        }

        $kept = fn (string $v) => $v !== '' ? ' (Enter keeps the one saved)' : '';
        $new  = [
            'key_id'         => trim((string) $this->ask('Key ID, rzp_live_… or rzp_test_…', $c['key_id'] ?: null)),
            'key_secret'     => trim((string) $this->secret('Key secret' . $kept($c['key_secret']))),
            'account'        => trim((string) $this->ask('RazorpayX account number', $c['account'] ?: null)),
            'webhook_secret' => trim((string) $this->secret('Webhook secret' . $kept($c['webhook_secret']))),
        ];
        $newKey = $new['key_id'] !== $c['key_id'];

        $check = Validator::make($new, [
            'key_id'         => ['required', 'regex:/^rzp_(test|live)_[A-Za-z0-9]+$/'],
            'account'        => ['required', 'regex:/^[A-Za-z0-9]{5,35}$/'],
            'key_secret'     => [$newKey || $c['key_secret'] === '' ? 'required' : 'nullable', 'string', 'max:200'],
            'webhook_secret' => [$c['webhook_secret'] === '' ? 'required' : 'nullable', 'string', 'min:8', 'max:200'],
        ], ['key_id.regex' => 'The key ID starts with rzp_live_ or rzp_test_.']);
        if ($check->fails()) {
            foreach ($check->errors()->all() as $e) {
                $this->error($e);
            }
            $this->line('Nothing was saved.');

            return self::FAILURE;
        }
        if (($newKey || $new['account'] !== $c['account']) && SalaryPayouts::anyGoing()) {
            $this->error('A transfer is still on its way with the present keys. Change them once it is done.');

            return self::FAILURE;
        }

        SalaryPayouts::saveConfig($new['key_id'], $new['key_secret'], $new['account'], $new['webhook_secret']);
        $this->info('Saved.');

        return $this->status(SalaryPayouts::config());
    }

    private function status(array $c): int
    {
        $this->line('Razorpay: ' . (!SalaryPayouts::configured() ? 'not connected' : (SalaryPayouts::isTest() ? 'connected with test keys, no money moves' : 'connected')));
        $this->line('Key ID: ' . ($c['key_id'] ?: '-'));
        $this->line('Account: ' . ($c['account'] !== '' ? '••' . substr($c['account'], -4) : '-'));
        $this->line('Key secret: ' . ($c['key_secret'] !== '' ? 'saved' : '-') . ', webhook secret: ' . ($c['webhook_secret'] !== '' ? 'saved' : '-'));
        $this->line('Webhook URL for RazorpayX (all payout events): ' . SalaryPayouts::webhookUrl());

        return self::SUCCESS;
    }
}
