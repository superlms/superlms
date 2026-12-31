<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Daily clean-up: drop admin announcements older than 60 days (incl. S3 files).
// Supervisor runs `php artisan schedule:run` every 60s, so this fires at 03:15
// server time every day. Adjust the cutoff with --days=N if ever needed.
Schedule::command('announcements:purge-old')
    ->dailyAt('03:15')
    ->withoutOverlapping();

// Daily clean-up: permanently delete homework older than 30 days (incl. S3
// files) — homework added today is gone 30 days later. Adjust with --days=N.
Schedule::command('homework:purge-old')
    ->dailyAt('03:20')
    ->withoutOverlapping();

// Every midnight (IST): in each school that issues ID cards, give a card to the
// students, teachers and employees added during the day — anyone without one.
// Every other school's people added since 4 Oct 2026 get theirs the same night.
// See App\Console\Commands\GenerateMissingIdCards.
//
// It runs again every half hour until 5:30 am. The command only fills gaps, so
// a second run costs nothing — but a single run at 00:00 was lost whenever that
// one minute was missed (the scheduler restarts with every deploy), and its
// day-long overlap lock, left behind by a run that was cut short, then kept the
// next midnight's run out as well. The lock now lasts 20 minutes.
Schedule::command('id-cards:generate-missing')
    ->cron('0,30 0-5 * * *')
    ->timezone('Asia/Kolkata')
    ->withoutOverlapping(20);

// Every morning at 9am IST: fee reminders to students — an academic
// installment due in 10, 7, 3 or 1 day or today, or a day late (the late fee
// has started). See App\Services\StudentPushNotifier::sendFeeReminders().
Schedule::command('fees:remind')
    ->dailyAt('09:00')
    ->timezone('Asia/Kolkata')
    ->withoutOverlapping();

// Every 30 minutes: Fee Autopay — installments due in the next two days told
// to the parent through PhonePe, taken 24 hours later in PhonePe's debit hours,
// and settled into ordinary online fee payments. Only in schools the Super
// Admin turned Autopay on for. See App\Services\FeeAutopay.
Schedule::command('fees:autopay')
    ->everyThirtyMinutes()
    ->timezone('Asia/Kolkata')
    ->withoutOverlapping(25);

// Every minute, at any hour: WhatsApp the students marked absent today — by a
// teacher, the admin, a sub admin or the accounts desk — in schools that have
// "Absent alert" on: one message a student a day, two minutes after the mark
// was saved. Charged to the school.
// See App\Console\Commands\SendWhatsAppAbsentAlerts / App\Services\SchoolWhatsApp.
Schedule::command('whatsapp:absent-alerts')
    ->everyMinute()
    ->timezone('Asia/Kolkata')
    ->withoutOverlapping(10);

// Every evening at 8pm IST: send super-admins their end-of-day roll-up
// notifications (schools added to the listing, students/teachers added-edited-
// deleted, student fees updated, and the day's platform report). Each lands in
// the header bell + web push. See App\Console\Commands\SendSuperAdminDailyDigests.
Schedule::command('superadmin:daily-digests')
    ->dailyAt('20:00')
    ->timezone('Asia/Kolkata')
    ->withoutOverlapping();

// Every night: the files uploaded to Super Admin → Students / Teachers →
// Import more than a week ago. They hold children's details, so they are not
// kept; the students and teachers added from them stay.
// See App\Console\Commands\PurgeOldImports.
Schedule::command('imports:purge-old')
    ->dailyAt('03:25')
    ->withoutOverlapping();

// Every night at 11:45pm IST: SuperLMS's own staff who did not punch on the
// office's machine are Absent in Super Admin → Payroll (weekly off, a day
// nobody punched and those never enrolled are left alone).
// See App\Support\StaffBiometric::markAbsent().
Schedule::command('payroll:mark-absent')
    ->dailyAt('23:45')
    ->timezone('Asia/Kolkata')
    ->withoutOverlapping();

// Every 5 minutes: the salary transfers still on their way through Razorpay are
// asked about, in case a webhook was lost. See App\Support\SalaryPayouts.
Schedule::command('payroll:sync-payouts')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

// Every minute: teachers are told of each class of theirs five minutes before
// it starts, on the app. In the background, so a full minute of them does not
// hold up the other tasks. See App\Services\TeacherPushNotifier::classReminders().
Schedule::command('classes:remind')
    ->everyMinute()
    ->timezone('Asia/Kolkata')
    ->withoutOverlapping(5)
    ->runInBackground();
