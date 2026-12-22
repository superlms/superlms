<?php

namespace App\Services;

use App\Models\AccountSetupLink;
use App\Models\Organization;
use App\Models\Student\StudentDetail;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * The WhatsApp message a new student or teacher gets, beside the welcome email
 * (which is unchanged). It carries their admission number or username and a
 * button to a page with their password and the app to download.
 *
 *   student  admission_confirmed        {{1}} name  {{2}} class  {{3}} school  {{4}} admission no.
 *   teacher  teacher_joining_confirmed  {{1}} name  {{2}} school  {{3}} username
 *   both     button "View details" → /account-setup/{token}
 *
 * Sent after the response, like the email, so saving never waits on it; and
 * nothing here can make a save fail.
 *
 * A school the super admin has turned SMS on for gets none of this: the
 * welcome goes by SMS instead (App\Services\WelcomeSms), and only by SMS.
 */
class WelcomeWhatsApp
{
    /**
     * $feature is what the message counts as (App\Services\SchoolWhatsApp):
     * 'welcome' — on adding someone, free; 'credentials' — Send Credentials,
     * charged to the school.
     */
    public static function student(int $userId, string $feature = 'welcome'): void
    {
        if (WelcomeSms::forUser($userId)) {
            WelcomeSms::student($userId, $feature);
            return;
        }

        if (!WhatsAppService::enabled()) {
            return;
        }

        dispatch(function () use ($userId, $feature) {
            try {
                $user   = User::find($userId);
                $detail = StudentDetail::with(['standard', 'section'])->where('user_id', $userId)->first();
                if (!$user || !$detail) {
                    return;
                }

                $class = trim(($detail->standard->name ?? '') . ($detail->section ? ' - ' . $detail->section->name : ''));

                SchoolWhatsApp::send(
                    (int) $user->organization_id ?: null,
                    $feature,
                    $detail->phone ?: $user->mobile_number,
                    config('services.whatsapp.templates.student', 'admission_confirmed'),
                    [
                        $detail->full_name ?: $user->name,
                        $class !== '' ? $class : '-',
                        self::school($user),
                        $detail->admission_no ?: '-',
                    ],
                    self::buttons(AccountSetupLink::issue($user)),
                    ['user_id' => $user->id, 'student_detail_id' => $detail->id],
                );
            } catch (\Throwable $e) {
                Log::error('WelcomeWhatsApp student failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
            }
        })->afterResponse();
    }

    public static function teacher(int $userId, string $feature = 'welcome'): void
    {
        if (WelcomeSms::forUser($userId)) {
            WelcomeSms::teacher($userId, $feature);
            return;
        }

        if (!WhatsAppService::enabled()) {
            return;
        }

        dispatch(function () use ($userId, $feature) {
            try {
                $user = User::find($userId);
                if (!$user || !$user->username) {
                    return;
                }

                SchoolWhatsApp::send(
                    (int) $user->organization_id ?: null,
                    $feature,
                    $user->mobile_number,
                    config('services.whatsapp.templates.teacher', 'teacher_joining_confirmed'),
                    [
                        $user->name,
                        self::school($user),
                        $user->username,
                    ],
                    self::buttons(AccountSetupLink::issue($user)),
                    ['user_id' => $user->id],
                );
            } catch (\Throwable $e) {
                Log::error('WelcomeWhatsApp teacher failed', ['user_id' => $userId, 'error' => $e->getMessage()]);
            }
        })->afterResponse();
    }

    /**
     * Send a student's or teacher's welcome again — Send Credentials on the
     * Students / Teachers view: the same message, with a fresh "View details"
     * link to their admission number or username and password (the password
     * itself is not changed). Says why when it cannot go: Send Credentials
     * off for the school (the super admin's switch), WhatsApp not set up, no
     * usable mobile, a teacher without a username.
     *
     * $kind is 'student' or 'teacher'. Returns ['ok' => bool, 'message' => string].
     */
    public static function resend(User $user, string $kind): array
    {
        if (!SchoolWhatsApp::credentialsOn((int) $user->organization_id)) {
            return ['ok' => false, 'message' => 'Send Credentials is off for this school, so nothing was sent.'];
        }

        // A school on SMS gets its credentials by SMS, as its welcome.
        if (WelcomeSms::on((int) $user->organization_id)) {
            return WelcomeSms::resend($user, $kind);
        }

        if (!WhatsAppService::enabled()) {
            return ['ok' => false, 'message' => 'WhatsApp is not set up, so nothing was sent.'];
        }

        if ($kind === 'student') {
            $detail = StudentDetail::where('user_id', $user->id)->first();
            if (!$detail) {
                return ['ok' => false, 'message' => 'Student details not found.'];
            }
            $phone = $detail->phone ?: $user->mobile_number;   // as student() picks it
        } else {
            if (!$user->username) {
                return ['ok' => false, 'message' => 'This teacher has no username yet, so there is nothing to send.'];
            }
            $phone = $user->mobile_number;
        }

        $to = WhatsAppService::normalizePhone($phone);
        if ($to === null) {
            return ['ok' => false, 'message' => 'No valid mobile number to send the credentials to.'];
        }

        // Charged to the school, as Send Credentials (SchoolWhatsApp).
        $kind === 'student' ? self::student((int) $user->id, 'credentials') : self::teacher((int) $user->id, 'credentials');

        return ['ok' => true, 'message' => 'Credentials sent on WhatsApp to +' . $to . '.'];
    }

    /**
     * The welcome sent straight away, for a queued job (App\Jobs\SendImportWelcomes):
     * student() and teacher() wait for the web page's answer to go out first,
     * and a worker has none. The same message, free to the school. A dedupe
     * key already used sends nothing. Returns whether it went.
     */
    public static function sendNow(User $user, string $kind, string $dedupeKey): bool
    {
        // Off: no message, and no sign-in link made for one (as student() and teacher()).
        if (!WhatsAppService::enabled()) {
            return false;
        }

        if ($kind === 'student') {
            $detail = StudentDetail::with(['standard', 'section'])->where('user_id', $user->id)->first();
            if (!$detail) {
                return false;
            }
            $class = trim(($detail->standard->name ?? '') . ($detail->section ? ' - ' . $detail->section->name : ''));

            return SchoolWhatsApp::send(
                (int) $user->organization_id ?: null,
                'welcome',
                $detail->phone ?: $user->mobile_number,
                config('services.whatsapp.templates.student', 'admission_confirmed'),
                [$detail->full_name ?: $user->name, $class !== '' ? $class : '-', self::school($user), $detail->admission_no ?: '-'],
                self::buttons(AccountSetupLink::issue($user)),
                ['user_id' => $user->id, 'student_detail_id' => $detail->id],
                $dedupeKey,
            );
        }

        return $user->username && SchoolWhatsApp::send(
            (int) $user->organization_id ?: null,
            'welcome',
            $user->mobile_number,
            config('services.whatsapp.templates.teacher', 'teacher_joining_confirmed'),
            [$user->name, self::school($user), $user->username],
            self::buttons(AccountSetupLink::issue($user)),
            ['user_id' => $user->id],
            $dedupeKey,
        );
    }

    /**
     * Whether an edit moved the person to a different mobile — the new one
     * gets the message too. The same number written another way ("98765
     * 43210", "+91…") is not a change.
     */
    public static function numberChanged(?string $old, ?string $new): bool
    {
        $new = WhatsAppService::normalizePhone($new);

        return $new !== null && $new !== WhatsAppService::normalizePhone($old);
    }

    /**
     * What the buttons' links end with: View details takes the link's token.
     * The approved templates' second button, Download Now, was saved as a
     * dynamic link too (…&pcampaignid=web_share{{1}}), so Meta refuses the
     * message unless it gets a value as well; it gets a short campaign tag,
     * which leaves the Play Store link working. Set the tag empty should that
     * button be made a plain link again.
     */
    private static function buttons(string $token): array
    {
        $buttons = [0 => $token];

        $tag = (string) config('services.whatsapp.download_button_suffix', '');
        if ($tag !== '') {
            $buttons[1] = $tag;
        }

        return $buttons;
    }

    private static function school(User $user): string
    {
        return Organization::find($user->organization_id)?->name ?? 'your school';
    }
}
