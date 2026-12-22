<?php

namespace App\Jobs;

use App\Models\Organization;
use App\Models\Student\StudentDetail;
use App\Models\SuperAdmin\DataImport;
use App\Models\SuperAdmin\DataImportRow;
use App\Models\User;
use App\Services\SchoolSms;
use App\Services\WelcomeSms;
use App\Services\WelcomeWhatsApp;
use App\Services\ZeptoMailService;
use App\Support\Credentials;
use App\Support\Import\ImportFields;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

/**
 * The welcome to everyone an import added, sent when whoever imported them
 * says so: with the import, or later from its page. What each gets is what
 * the Add forms send — WhatsApp and, with an address, email; in a school on
 * SMS, the SMS alone. Forty seconds' worth a run, then the rest in another.
 */
class SendImportWelcomes implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 110;

    private const RUN_SECONDS = 40;

    public function __construct(public int $importId)
    {
    }

    public function handle(): void
    {
        $lock = Cache::lock('data-import-welcome:' . $this->importId, 120);
        if (!$lock->get()) {
            return;
        }

        try {
            $more = $this->run();
        } finally {
            $lock->release();
        }

        if ($more) {
            self::dispatch($this->importId);
        }
    }

    private function run(): bool
    {
        $import = DataImport::find($this->importId);
        if (!$import || !in_array($import->welcome, ['queued', 'sending'], true)) {
            return false;
        }

        $import->update(['welcome' => 'sending']);
        $school  = Organization::find($import->organization_id)?->name ?? 'School';
        $started = microtime(true);

        while ($row = $import->rows()->where('status', 'added')->whereNull('welcomed_at')->orderBy('id')->first()) {
            if (microtime(true) - $started > self::RUN_SECONDS) {
                return true;
            }

            // Marked first: a run cut short here leaves one person without the
            // message (Send Credentials has it), never one with it twice.
            $row->update(['welcomed_at' => now()]);
            $import->touch();   // still at it (DataImport::stalled)

            try {
                $this->welcome($import, $row, $school);
            } catch (\Throwable $e) {
                logger()->error('import: welcome failed', ['import' => $import->id, 'user' => $row->user_id, 'error' => $e->getMessage()]);
            }
        }

        $import->update(['welcome' => 'sent']);

        return false;
    }

    private function welcome(DataImport $import, DataImportRow $row, string $school): void
    {
        $user = User::find($row->user_id);   // deleted since: nobody to welcome
        if (!$user) {
            return;
        }

        $student = $import->kind === ImportFields::STUDENTS
            ? StudentDetail::with(['standard', 'section'])->where('user_id', $user->id)->first()
            : null;
        $dedupe  = 'import-welcome:' . $user->id;

        if (WelcomeSms::on((int) $user->organization_id)) {
            SchoolSms::send(
                (int) $user->organization_id,
                'welcome',
                $student?->phone ?: $user->mobile_number,
                $student ? 'student_welcome' : 'teacher_welcome',
                $student ? WelcomeSms::studentVars($user, $student) : WelcomeSms::teacherVars($user),
                array_filter(['user_id' => $user->id, 'student_detail_id' => $student?->id]),
                ['dedupe_key' => $dedupe],
            );

            return;
        }

        if ($user->email) {
            try {
                $student ? $this->mailStudent($user, $student, $school) : $this->mailTeacher($user, $school);
            } catch (\Throwable $e) {
                logger()->error('import: welcome email failed', ['user' => $user->id, 'error' => $e->getMessage()]);
            }
        }

        WelcomeWhatsApp::sendNow($user, $student ? 'student' : 'teacher', $dedupe);
    }

    private function mailStudent(User $user, StudentDetail $student, string $school): void
    {
        $template = config('services.zeptomail.student_password_template_key');
        if (!$template) {
            return;
        }

        ZeptoMailService::sendTemplate($template, $user->email, $user->name, [
            'password'         => Credentials::sendablePassword($user),
            'school_name'      => $school,
            'admission_number' => $student->admission_no,
            'username'         => $user->name,
            'name'             => $user->name,
            'email'            => $user->email,
            'login_url'        => url('/login'),
        ]);
    }

    /**
     * As Super Admin → Teachers → Add sends it (its template); where that is
     * not set, the school admin's own email with the username they sign in with.
     */
    private function mailTeacher(User $user, string $school): void
    {
        if ($template = config('services.zeptomail.teacher_password_template_key')) {
            ZeptoMailService::sendTemplate($template, $user->email, $user->name, [
                'password'      => Credentials::sendablePassword($user),
                'email_address' => $user->email,
                'school_name'   => $school,
                'username'      => $user->username ?: $user->name,
                'name'          => $user->name,
                'login_url'     => url('/login'),
            ]);

            return;
        }

        ZeptoMailService::sendRaw(
            $school . ' - Your SuperLMS login details',
            view('emails.teacher-credentials', [
                'schoolName' => $school,
                'name'       => $user->name,
                'username'   => $user->username ?: $user->name,
                'password'   => Credentials::sendablePassword($user),
            ])->render(),
            $user->email,
            $user->name,
        );
    }
}
