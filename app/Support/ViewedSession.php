<?php

namespace App\Support;

use App\Models\AcademicSession;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * The session whose SuperLMS fee a super admin is looking at — the live one
 * until they pick another on Fees, Home, Analytics or a phone's top bar. No
 * codes: it only changes what this login sees.
 *
 * It is kept in the login's own session and read by those Super Admin screens
 * alone. Whatever a school or the app goes by — the top bar's session, who
 * must pay, the fee locks — asks FeeAccess::academicYear(), which never reads
 * this. Making a session current (Super Admin → Session, behind its two
 * codes) is what moves the schools.
 */
class ViewedSession
{
    private const KEY = 'sa_viewed_session';

    /** Whoever may open Session may look at another one. */
    public static function allowed(): bool
    {
        return (bool) Auth::user()?->canAccessSuperAdminRoute('super-admin.sessions');
    }

    /** The session picked, or null while looking at the live one. */
    public static function picked(): ?AcademicSession
    {
        $id = self::allowed() ? (int) session(self::KEY, 0) : 0;

        return $id ? rescue(fn () => AcademicSession::find($id), null, false) : null;
    }

    /** Look at a session; the live one (or none) goes back to following the live session. */
    public static function pick(?int $id): void
    {
        $session = $id && self::allowed() ? AcademicSession::find($id) : null;

        $session && !self::isLive($session)
            ? session([self::KEY => $session->id])
            : session()->forget(self::KEY);
    }

    /** The fee year being looked at ("2027-2028"). */
    public static function year(): string
    {
        return self::picked()?->feeYear() ?? FeeAccess::academicYear();
    }

    /** Whether a session's fee is the one in force now. */
    public static function isLive(AcademicSession $session): bool
    {
        return $session->feeYear() === FeeAccess::academicYear();
    }

    /** Every session, the current one first and the next under it, for the switch. Empty for who may not switch. */
    public static function options(): Collection
    {
        return self::allowed() ? AcademicSession::switchable() : collect();
    }

    /** The session a fee year is of, or null when none is kept for it. */
    public static function ofYear(string $year): ?AcademicSession
    {
        return AcademicSession::switchable()->first(fn (AcademicSession $s) => $s->feeYear() === $year);
    }
}
