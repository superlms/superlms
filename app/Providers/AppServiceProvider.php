<?php

namespace App\Providers;

use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One each per request: they gather a request's teacher and student
        // pushes and send them when the request ends.
        $this->app->singleton(\App\Services\TeacherPushNotifier::class);
        $this->app->singleton(\App\Services\StudentPushNotifier::class);

        // Every PDF (Pdf::loadView / loadHTML) prints Hindi as it is typed:
        // the wrapper shapes it before dompdf reads the HTML.
        $this->app->extend('dompdf.wrapper', fn ($pdf, $app) => new \App\Support\Pdf\ShapedPdf(
            $pdf->getDomPDF(), $app['config'], $app['files'], $app['view'],
        ));
    }

    public function boot(): void
    {
        // A refresh keeps the panel page where it was — its tab, filters,
        // picked student and open slide-in panel (user's ask of 2026-11-25).
        \App\Support\KeepStateOnReload::register();

        // In-app activity feed: notify school admins about every meaningful
        // create/update/delete across the app — including actions taken by
        // accountants, teachers and student/user accounts — with who did what.
        \App\Support\ActivityNotifier::boot();

        // ── Mobile-app push notifications: domain event → student/teacher push ──
        // (Attendance is wired in its controller/Livewire because the bulk path
        //  uses raw inserts that don't fire model events.)
        $this->bootAppPushNotifications();

        // The teacher app's pushes: profile, attendance, homework, timetable,
        // chapters, exams, Contact School. (Saves that write through the query
        // builder — a class's timetable, the panel's Syllabus lists, exam
        // syllabus, date sheets — report themselves from where they save.)
        $this->bootTeacherPushNotifications();

        // The student app's pushes: profile, fees paid, bus timings, admit
        // cards, report cards, marks, Contact School. (Syllabus, exam syllabus
        // and date sheets go with the teacher's; fee reminders are a daily
        // command — fees:remind.)
        $this->bootStudentPushNotifications();

        // In-app notifications for the accounts desk (money + messages).
        $this->bootAccountsNotifications();

        // WhatsApp to the student when a fee is booked — counter, panel, admin
        // app, school QR or online — for a school that has "Fee received" on;
        // charged to the school (App\Services\SchoolWhatsApp). Absent alerts
        // go from the whatsapp:absent-alerts command. Never stops a save.
        $feeWhatsApp = function ($payment) {
            try {
                \App\Services\SchoolWhatsApp::feeReceived($payment);
            } catch (\Throwable $e) {
                report($e);
            }
        };
        \App\Models\Admin\Fee\FeePayment::created($feeWhatsApp);
        \App\Models\Admin\TransportFeePayment::created($feeWhatsApp);

        // A student or teacher added to a school on biometric attendance goes
        // onto its machines straight away (App\Support\Biometric). Never stops a save.
        $toMachines = function ($detail) {
            try {
                if (\App\Support\Biometric::enabled((int) $detail->organization_id)) {
                    \App\Support\Biometric::queueHolder((int) $detail->organization_id, $detail->fresh('user') ?? $detail);
                }
            } catch (\Throwable $e) {
                report($e);
            }
        };
        \App\Models\Student\StudentDetail::created($toMachines);
        \App\Models\Teacher\TeacherDetail::created($toMachines);

        // A student made active or inactive: a Super Admin fee for active
        // students only follows (Super Admin → Students says so itself, as it
        // saves without events). Never stops a save.
        \App\Models\User::updated(function ($user) {
            if ($user->role === 'user' && $user->wasChanged('is_active')) {
                \App\Support\SuperAdminFeeAllocator::studentStatusChanged((int) $user->organization_id);
            }
        });

        // Record last login timestamp on every successful authentication
        Event::listen(Login::class, function (Login $event) {
            $user = $event->user;
            if ($user && \Illuminate\Support\Facades\Schema::hasColumn($user->getTable(), 'last_login_at')) {
                $user->forceFill(['last_login_at' => now()])->saveQuietly();
            }

            // Super Admin panel: who signed in, with which email, when and how
            // (Profile → Login Activity). Never stops a sign-in.
            if ($event->guard === 'superadmin' && $user instanceof \App\Models\User) {
                try {
                    \App\Support\SuperAdminLogins::record($user, (bool) $event->remember);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        });

        // Per-email login throttle (6/min). Stops password brute-force
        // against a single account without locking out unrelated users
        // sharing an IP (e.g. school computer labs).
        RateLimiter::for('login', function (Request $request) {
            $email = strtolower((string) $request->input('email', ''));
            $key = $email !== '' ? 'login:' . sha1($email) : 'login:ip:' . $request->ip();

            return Limit::perMinute(6)->by($key)->response(function () {
                return response()->json([
                    'success' => false,
                    'message' => 'Too many login attempts. Please try again in a minute.',
                ], 429);
            });
        });

        // OTP / password reset throttle (4/min per email or IP fallback).
        RateLimiter::for('otp', function (Request $request) {
            $email = strtolower((string) $request->input('email', ''));
            $key = $email !== '' ? 'otp:' . sha1($email) : 'otp:ip:' . $request->ip();

            return Limit::perMinute(4)->by($key)->response(function () {
                return response()->json([
                    'success' => false,
                    'message' => 'Too many OTP requests. Please wait a minute before retrying.',
                ], 429);
            });
        });

        // Online fee payment throttle (5/min per authenticated user, IP fallback).
        // Prevents accidental double-taps and abusive order creation.
        RateLimiter::for('payments', function (Request $request) {
            $key = $request->user()?->id
                ? 'pay:user:' . $request->user()->id
                : 'pay:ip:' . $request->ip();

            return Limit::perMinute(5)->by($key)->response(function () {
                return response()->json([
                    'success' => false,
                    'message' => 'Too many payment attempts. Please wait a minute and try again.',
                ], 429);
            });
        });
    }

    /**
     * Wire the events an accountant has to hear about to their in-app bell.
     *
     * Only the events that genuinely go through a model `create` live here —
     * a payment row, a chat message. The fee structure / cycle / concession
     * screens write in bulk through the query builder (no model events at
     * all), so those announce themselves from their own save methods in
     * App\Livewire\Concerns\HandlesFee*.
     */
    private function bootAccountsNotifications(): void
    {
        $accounts = \App\Support\AccountsNotifier::class;

        // Fee collected — the counter, the admin panel and a student paying
        // online all end up in one of these two tables.
        \App\Models\Admin\Fee\FeePayment::created(fn ($payment) => $accounts::feePayment($payment));
        \App\Models\Admin\TransportFeePayment::created(fn ($payment) => $accounts::feePayment($payment));

        // A message from an admin, a teacher or a student lands in the bell as
        // well as the live chat toast.
        \App\Models\Chat\Message::created(fn ($message) => $accounts::chatMessage($message));
    }

    /**
     * Wire model events to mobile-app push notifications. Centralised here so the
     * triggers stay in one place as the rule list grows.
     */
    private function bootAppPushNotifications(): void
    {
        $push = fn () => app(\App\Services\AppPushNotifier::class);

        // New announcement → its audience (all / students / teachers) of the org.
        \App\Models\Admin\Announcement::created(function ($announcement) use ($push) {
            $push()->announcement($announcement);
        });

        // New homework → students of that class & section. Both the teacher API
        // and the admin panel create via HomeWork::create(), so this covers both.
        \App\Models\Admin\HomeWork::created(function ($homework) use ($push) {
            $push()->homeworkAssigned($homework);
        });

        // Info / policy / legal pages changed → students + teachers, deep-linked
        // to the matching "More" screen. `org` = per-school vs app-wide.
        $settingPages = [
            \App\Models\AboutApp::class                  => ['AboutAppMore',          'About App',          false],
            \App\Models\PrivacyPolicy::class             => ['PrivacyPolicyMore',      'Privacy Policy',     false],
            \App\Models\TermOfUse::class                 => ['TermsOfUseMore',         'Terms of Use',       false],
            \App\Models\Admin\TermAndCondition::class    => ['TermsConditionsMore',    'Terms & Conditions', false],
            \App\Models\Admin\RulesAndRegulation::class  => ['RulesRegulationsMore',   'Rules & Regulations', true],
            \App\Models\Admin\SchoolInfo::class          => ['SchoolInfoMore',         'School Info',        true],
        ];

        foreach ($settingPages as $model => [$screen, $label, $orgScoped]) {
            $model::saved(function ($row) use ($push, $screen, $label, $orgScoped) {
                $push()->settingUpdated(
                    $screen,
                    $label,
                    $orgScoped ? ($row->organization_id ?? null) : null
                );
            });
        }
    }

    /** Model events → the teacher's pushes ({@see \App\Services\TeacherPushNotifier}). */
    private function bootTeacherPushNotifications(): void
    {
        $teacher = fn () => app(\App\Services\TeacherPushNotifier::class);

        // Profile edited — the users row and the teacher_details row.
        \App\Models\User::updated(fn ($user) => $teacher()->userUpdated($user));
        \App\Models\Teacher\TeacherDetail::updated(fn ($detail) => $teacher()->teacherDetailUpdated($detail));

        // Attendance marked — the admin panel, the admin app and the accounts desk.
        \App\Models\Teacher\TeacherAttendance::saved(fn ($a) => $teacher()->attendanceSaved($a));

        // Homework the school adds or edits in a teacher's class and subject
        // (deleting is reported where it deletes — the 30-day purge deletes too).
        \App\Models\Admin\HomeWork::created(fn ($hw) => $teacher()->homeworkBySchool($hw, 'created'));
        \App\Models\Admin\HomeWork::updated(fn ($hw) => $teacher()->homeworkBySchool($hw, 'updated'));

        // A substitute put on, changed on or taken off a period.
        foreach (['created', 'updated', 'deleted'] as $verb) {
            \App\Models\Admin\TeacherArrangement::$verb(fn ($a) => $teacher()->arrangementChanged($a, $verb));
            \App\Models\Student\Chapter::$verb(fn ($c) => $teacher()->chapterChanged($c, $verb));
            \App\Models\Student\Topic::$verb(fn ($t) => $teacher()->topicChanged($t, $verb));
        }

        // An exam added or edited (deleting is reported where it deletes, while
        // its syllabus still says who teaches it).
        \App\Models\Admin\Exam::created(fn ($exam) => $teacher()->examSaved($exam, 'created'));
        \App\Models\Admin\Exam::updated(fn ($exam) => $teacher()->examSaved($exam, 'updated'));

        // The school's reply to a teacher's Contact School query.
        \App\Models\Admin\ContactAdminTeacher::updated(fn ($c) => $teacher()->contactReplied($c));
    }

    /** Model events → the student's pushes ({@see \App\Services\StudentPushNotifier}). */
    private function bootStudentPushNotifications(): void
    {
        $student = fn () => app(\App\Services\StudentPushNotifier::class);

        // Profile edited — the users row and the student_details row.
        \App\Models\User::updated(fn ($user) => $student()->userUpdated($user));
        \App\Models\Student\StudentDetail::updated(fn ($detail) => $student()->studentDetailUpdated($detail));

        // A fee or transport fee booked — counter, panel, admin app or online.
        \App\Models\Admin\Fee\FeePayment::created(fn ($p) => $student()->feePaid($p));
        \App\Models\Admin\TransportFeePayment::created(fn ($p) => $student()->transportFeePaid($p));

        // Their bus's pickup / drop time changed.
        \App\Models\Admin\Transportation::updated(fn ($t) => $student()->routeTimesChanged($t));

        // Admit card and report card issued, marks entered or changed.
        \App\Models\Student\AdmitCard::created(fn ($card) => $student()->admitCardIssued($card));
        \App\Models\Admin\ReportCard::created(fn ($rc) => $student()->reportCardIssued($rc));
        \App\Models\Admin\ExamCopy::saved(fn ($copy) => $student()->marksSaved($copy));

        // The school's reply to a student's Contact School query.
        \App\Models\Admin\ContactAdminStudent::updated(fn ($c) => $student()->contactReplied($c));
    }
}
