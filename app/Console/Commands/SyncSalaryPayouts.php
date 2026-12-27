<?php

namespace App\Console\Commands;

use App\Models\SuperAdmin\SuperAdminSalaryPayout;
use App\Support\SalaryPayouts;
use Illuminate\Console\Command;

/** Ask Razorpay about the salary transfers still on their way (a webhook lost, an answer cut short). */
class SyncSalaryPayouts extends Command
{
    protected $signature = 'payroll:sync-payouts';

    protected $description = 'Update the salary transfers on their way through Razorpay';

    public function handle(): int
    {
        if (!SalaryPayouts::configured()) {
            return self::SUCCESS;
        }
        $n = 0;
        foreach (SuperAdminSalaryPayout::whereIn('status', SuperAdminSalaryPayout::GOING)->orderBy('updated_at')->limit(60)->get() as $p) {
            try {
                SalaryPayouts::sync($p);
                $p->touch();       // the longest unasked goes first next time
                $n++;
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $this->info("{$n} checked");

        return self::SUCCESS;
    }
}
