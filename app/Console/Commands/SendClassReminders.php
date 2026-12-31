<?php

namespace App\Console\Commands;

use App\Services\TeacherPushNotifier;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Every minute (routes/console.php): push each teacher their next class, with
 * its subject, class and time, five minutes before it starts. A class is told
 * once however often this runs.
 */
class SendClassReminders extends Command
{
    protected $signature = 'classes:remind {--at= : Remind as if it were this time (Y-m-d H:i)}';

    protected $description = 'Push teachers their next class five minutes before it starts';

    public function handle(TeacherPushNotifier $push): int
    {
        $now  = $this->option('at') ? Carbon::parse($this->option('at')) : now();
        $sent = $push->classReminders($now);

        $this->info("Class reminders for {$now->format('Y-m-d H:i')}: {$sent} sent.");

        return self::SUCCESS;
    }
}
