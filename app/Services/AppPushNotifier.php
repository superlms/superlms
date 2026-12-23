<?php

namespace App\Services;

use App\Models\Admin\Announcement;
use App\Models\Admin\HomeWork;
use App\Models\Chat\Call;
use App\Models\Chat\Message;
use App\Models\Student\StudentDetail;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * High-level "when does which notification fire, to whom" for the mobile app.
 *
 * Each public method maps a domain event to its audience and hands a data-only
 * payload to {@see FirebaseNotificationService}. Everything is fail-open: a
 * notification failure must never break the originating action (saving an
 * announcement, marking attendance, etc.).
 *
 * Role column on `users`: student = 'user', teacher = 'teacher'.
 */
class AppPushNotifier
{
    private const STUDENT = 'user';
    private const TEACHER = 'teacher';

    /**
     * Resolve the FCM transport lazily. When Firebase isn't configured yet (no
     * service-account key), this throws — but it's only ever called inside
     * {@see safe()}, so the originating action (saving the announcement, marking
     * attendance, …) is never broken.
     */
    private function fcm(): FirebaseNotificationService
    {
        return app(FirebaseNotificationService::class);
    }

    // ── Events ────────────────────────────────────────────────────────────────

    /**
     * A new announcement was posted by admin. Audience follows its `type`:
     * all → students + teachers, user → students, teacher → teachers. One aimed
     * at a class (`standard_id`) goes only to that class's students — the same
     * people who can see it in the app.
     */
    public function announcement(Announcement $a): void
    {
        $this->safe(function () use ($a) {
            if ($a->standard_id) {
                $ids = $this->classStudentUserIds($a->organization_id, (int) $a->standard_id);
            } else {
                $roles = match ($a->type) {
                    'user'    => [self::STUDENT],
                    'teacher' => [self::TEACHER],
                    default   => [self::STUDENT, self::TEACHER], // 'all'
                };
                $ids = $this->orgUserIds($a->organization_id, $roles);
            }

            $this->fcm()->notifyUserIds(
                $ids,
                'announcement',
                [
                    'title'  => $a->announcement_name ?: 'New Announcement',
                    // Full content so it can be read on expand; capped well within
                    // FCM's ~4KB message limit.
                    'body'   => Str::limit(trim(strip_tags((string) $a->announcement_content)), 1500),
                    'screen' => 'ViewAnnouncement',
                    'params' => ['item' => ['id' => $a->id]],
                ]
            );
        });
    }

    /**
     * A school-info / policy / legal page changed. Notifies students + teachers
     * (of the org when org-scoped, else everyone) and deep-links to the page.
     */
    public function settingUpdated(string $screen, string $label, ?int $orgId): void
    {
        $this->safe(function () use ($screen, $label, $orgId) {
            $roles = [self::STUDENT, self::TEACHER];
            $ids = $orgId !== null
                ? $this->orgUserIds($orgId, $roles)
                : $this->allUserIds($roles);

            $this->fcm()->notifyUserIds($ids, 'general', [
                'title'  => "{$label} updated",
                'body'   => "{$label} has been updated. Tap to view.",
                'screen' => $screen,
            ]);
        });
    }

    /**
     * Attendance was marked/updated for a set of students. Each student gets
     * their own notification with the recorded status, and the day when it is
     * not today.
     *
     * @param  array<int, array{user_id?: int|null, status?: mixed, date?: string|null}>  $rows
     */
    public function attendanceMarked(array $rows): void
    {
        $this->safe(function () use ($rows) {
            foreach ($rows as $row) {
                $userId = $row['user_id'] ?? null;
                if (!$userId) {
                    continue;
                }

                $status = $this->statusLabel($row['status'] ?? null);
                $date = !empty($row['date']) ? \Carbon\Carbon::parse($row['date']) : null;
                $for = $date && !$date->isToday() ? ' for ' . $date->format('d M Y') : '';

                $this->fcm()->notifyUserIds([(int) $userId], 'attendance_marked', [
                    'title'  => 'Attendance Marked',
                    'body'   => $status
                        ? "Your attendance{$for} has been marked as {$status}."
                        : "Your attendance{$for} has been marked.",
                    'screen' => 'Attendance',
                ]);
            }
        });
    }

    /**
     * A punch on a school's attendance machine marked the day (App\Support\BiometricPunches):
     * the student (and so the parent's app) or the teacher hears it at once,
     * as an attendance notice — the app opens Attendance on it.
     */
    public function biometricPunch(int $userId, string $title, string $body): void
    {
        $this->safe(function () use ($userId, $title, $body) {
            $this->fcm()->notifyUserIds([$userId], 'attendance_marked', [
                'title'  => $title,
                'body'   => $body,
                'screen' => 'Attendance',
            ]);
        });
    }

    /**
     * A call in Messages is ringing for someone of a school (admin, sub-admin,
     * accounts). Calls are taken in the web panel; the phone app has none, so
     * with the panel shut nothing told them (user's report of 2026-12-21). The
     * app shows this as any other notification, and says where to answer. The
     * words stay true when the phone only gets it later.
     */
    public function incomingCall(User $caller, User $callee, string $kind, ?Call $call = null): void
    {
        if (!$callee->organization_id) {
            return;     // the super admin's side has no app
        }

        $this->safe(function () use ($caller, $callee, $kind, $call) {
            $panel = preg_replace('#^https?://#', '', route($callee->role === 'accounts' ? 'accounts.login' : 'admin.login'));

            // An app that takes calls rings with the call (since 2026-12-22); an
            // older one shows the words, as it always has.
            $this->fcm()->notifyUserIds([(int) $callee->id], $call ? 'incoming_call' : 'general', [
                'title'  => ($kind === 'video' ? 'Video call' : 'Voice call') . ' from ' . ($caller->name ?: 'SuperLMS'),
                'body'   => "To answer, open your panel in this phone's browser: {$panel}",
                'params' => $call ? $this->callParams($call, $caller, $callee) + [
                    // Rings no longer than the server lets a call ring.
                    'ring_until' => $call->created_at->copy()->addSeconds((int) config('calls.ring_seconds'))->getTimestampMs(),
                ] : [],
            ]);
        });
    }

    /**
     * A call that rang on the callee's phone stopped ringing: answered (maybe on
     * another device), declined, given up by the caller, or not answered. The
     * app stops ringing; a missed one stays as a notification that opens the chat.
     */
    public function callUpdate(Call $call): void
    {
        $callee = User::find($call->callee_id);
        if (!$callee?->organization_id) {
            return;
        }

        $this->safe(function () use ($call, $callee) {
            $caller = User::find($call->caller_id);
            $what   = $call->kind === 'video' ? 'video call' : 'voice call';
            $missed = in_array($call->status, ['cancelled', 'missed'], true);

            [$title, $body] = match (true) {
                $missed                      => ['Missed ' . $what, ($caller?->name ?: 'Someone') . ' called you.'],
                $call->status === 'declined' => ['Call declined', 'The call was declined on another device.'],
                default                      => ['Call answered', 'The call was answered on another device.'],
            };

            $this->fcm()->notifyUserIds([(int) $callee->id], 'call_update', [
                'title'  => $title,
                'body'   => $body,
                // Tapping a missed call opens the chat with the caller.
                'screen' => $missed && $caller ? 'UserChats' : null,
                'params' => $this->callParams($call, $caller, $callee) + ['status' => $call->status]
                    + ($missed && $caller ? ['contact' => \App\Http\Controllers\v1\AdminChatController::card($caller), 'userRole' => 'admin'] : []),
            ]);
        });
    }

    /**
     * The Super Admin (or a sub super admin) wrote to a school's admin, sub-admin
     * or accounts login: their phone gets it as a chat message of the app's
     * Messages, as a student gets a teacher's. Tapping it opens that chat.
     */
    public function platformMessage(Message $message, User $sender, ?User $to): void
    {
        if (!$to?->organization_id || !in_array($to->role, ['admin', 'sub-admin', 'accounts'], true)) {
            return;
        }

        $this->safe(function () use ($message, $sender, $to) {
            $preview = $message->body
                ? Str::limit($message->body, 120)
                : ($message->attachment_type === 'image' ? 'Sent a photo' : 'Sent a file');

            $this->fcm()->notifyUserIds([(int) $to->id], 'chat_message', [
                'title'  => $sender->name ?: 'SuperLMS',
                'body'   => $preview,
                'screen' => 'UserChats',
                'params' => [
                    'contact'   => \App\Http\Controllers\v1\AdminChatController::card($sender),
                    'userRole'  => 'admin',
                    // Which of the phone's signed-in accounts it is for.
                    'accountId' => (int) $to->id,
                ],
            ]);
        });
    }

    /** What the app needs of a call to ring for it and answer it. */
    private function callParams(Call $call, ?User $caller, User $callee): array
    {
        return [
            'call_id'         => (int) $call->id,
            'conversation_id' => (int) $call->conversation_id,
            'kind'            => $call->kind,
            'person'          => \App\Http\Controllers\Chat\CallController::person($caller, $callee),
            'accountId'       => (int) $callee->id,
        ];
    }

    /** New homework was created → notify the students of that class & section. */
    public function homeworkAssigned(HomeWork $hw): void
    {
        $this->safe(function () use ($hw) {
            $studentUserIds = StudentDetail::where('organization_id', $hw->organization_id)
                ->where('standard_id', $hw->standard_id)
                ->where('section_id', $hw->section_id)
                ->whereNotNull('user_id')
                ->pluck('user_id')
                ->all();

            // Keep only active student accounts.
            $ids = User::whereIn('id', $studentUserIds)
                ->where('role', self::STUDENT)
                ->pluck('id')
                ->all();

            $subject = optional($hw->subject)->name;
            $title   = $hw->title ?: 'Homework';

            $this->fcm()->notifyUserIds($ids, 'homework_assigned', [
                'title'  => 'New Homework Assigned',
                'body'   => $subject ? "New {$subject} homework: {$title}" : "New homework: {$title}",
                'screen' => 'Homework',
                'params' => ['homeworkId' => $hw->id],
            ]);
        });
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /** @return array<int> */
    private function orgUserIds(?int $orgId, array $roles): array
    {
        if (!$orgId) {
            return [];
        }

        return User::where('organization_id', $orgId)
            ->whereIn('role', $roles)
            ->pluck('id')
            ->all();
    }

    /**
     * The student accounts in one class of the org.
     *
     * @return array<int>
     */
    private function classStudentUserIds(?int $orgId, int $standardId): array
    {
        if (!$orgId) {
            return [];
        }

        $studentUserIds = StudentDetail::where('organization_id', $orgId)
            ->where('standard_id', $standardId)
            ->whereNotNull('user_id')
            ->pluck('user_id');

        return User::whereIn('id', $studentUserIds)
            ->where('role', self::STUDENT)
            ->pluck('id')
            ->all();
    }

    /** @return array<int> */
    private function allUserIds(array $roles): array
    {
        return User::whereIn('role', $roles)->pluck('id')->all();
    }

    private function statusLabel($code): ?string
    {
        // As the panel stores them (2 half day, 3 holiday); the teacher app
        // writes 4 for a holiday.
        return match ((int) $code) {
            0 => 'Absent',
            1 => 'Present',
            2 => 'Half Day',
            3, 4 => 'Holiday',
            default => null,
        };
    }

    private function safe(callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            // Most common cause while rolling out: the Firebase service-account
            // key isn't configured yet, so resolving Messaging throws. Log it
            // clearly rather than as a scary stack trace, and never rethrow.
            logger()->warning('[push] dispatch failed (is FIREBASE_CREDENTIALS set?)', [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
