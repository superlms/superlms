<?php

namespace App\Support;

use App\Models\AcademicSession;
use Carbon\Carbon;

/**
 * The school session runs April → March. Exports label their columns by it,
 * so the boundary lives in one place.
 */
class AcademicYear
{
    /** 1 April of the session that contains $on (defaults to today). */
    public static function start(?Carbon $on = null): Carbon
    {
        $on   = ($on ?: now())->copy();
        $year = $on->month >= 4 ? $on->year : $on->year - 1;

        return Carbon::create($year, 4, 1)->startOfDay();
    }

    /** 31 March that closes the same session. */
    public static function end(?Carbon $on = null): Carbon
    {
        return self::start($on)->addYear()->subDay()->endOfDay();
    }

    /** "2026-27" */
    public static function label(?Carbon $on = null): string
    {
        $start = self::start($on);

        return $start->year . '-' . substr((string) ($start->year + 1), -2);
    }

    /** "2026-2027" — the same session as exams, report cards and the SuperLMS fee write it. */
    public static function full(?Carbon $on = null): string
    {
        $start = self::start($on);

        return $start->year . '-' . ($start->year + 1);
    }

    /**
     * What a school's exam Academic Year is picked from (panel and app): the
     * year of the current session (Super Admin → Session). A session the super
     * admin has only added, not made current, is not offered to schools
     * (user's ask of 2026-12-05). One made current before its first day comes
     * after the running April → March year, which is still on until then.
     * With no current session: the running year alone.
     */
    public static function choices(?Carbon $on = null): array
    {
        $running = self::full($on);
        $current = AcademicSession::current()?->feeYear();

        if (!$current || $current === $running) {
            return [$running];
        }

        return (int) substr($current, 0, 4) > (int) substr($running, 0, 4)
            ? [$running, $current]
            : [$current];
    }

    /**
     * The twelve months of the session in order, as
     * ['key' => '2026-04', 'label' => 'Apr'] — key matches the
     * DATE_FORMAT(date, '%Y-%m') the attendance aggregates group by.
     */
    public static function months(?Carbon $on = null): array
    {
        $cursor = self::start($on);
        $months = [];

        for ($i = 0; $i < 12; $i++) {
            $months[] = [
                'key'   => $cursor->format('Y-m'),
                'label' => $cursor->format('M'),
            ];
            $cursor = $cursor->copy()->addMonth();
        }

        return $months;
    }
}
