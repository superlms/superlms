<?php

namespace App\Console\Commands;

use App\Support\StaffBiometric;
use Illuminate\Console\Command;

class MarkStaffAbsent extends Command
{
    protected $signature = 'payroll:mark-absent {--date= : YYYY-MM-DD, today when left out}';

    protected $description = 'SuperLMS staff who did not punch on the office machine today are marked Absent in Payroll';

    public function handle(): int
    {
        $date = $this->option('date') ?: now()->toDateString();
        $this->info(StaffBiometric::markAbsent($date) . ' marked absent for ' . $date);

        return self::SUCCESS;
    }
}
