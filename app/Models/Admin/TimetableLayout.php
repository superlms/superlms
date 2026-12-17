<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;

/**
 * How a section's timetable is laid out (2026-12-17): Weekly — Monday to
 * Saturday, each day its own — or Simple — the periods only, one subject and
 * one teacher each, the same every day. Only Simple sections have a row; a
 * section without one is Weekly. The periods themselves stay in
 * teacher_time_tables, a Simple one saved on each day, Monday to Saturday.
 */
class TimetableLayout extends Model
{
    public const WEEKLY = 'weekly';
    public const SIMPLE = 'simple';

    /** The days a Simple timetable is the same on: Monday to Saturday. */
    public const DAYS = [1, 2, 3, 4, 5, 6];

    protected $fillable = [
        'organization_id',
        'standard_id',
        'section_id',
        'layout',
    ];

    /** A section's layout: 'simple' or 'weekly'. */
    public static function of(int $orgId, int $sectionId): string
    {
        if (!$orgId || !$sectionId) {
            return self::WEEKLY;
        }

        return static::where('organization_id', $orgId)->where('section_id', $sectionId)->value('layout') === self::SIMPLE
            ? self::SIMPLE
            : self::WEEKLY;
    }

    /** Keeps a section's layout: a row for Simple, none for Weekly. */
    public static function put(int $orgId, int $standardId, int $sectionId, string $layout): void
    {
        if ($layout === self::SIMPLE) {
            static::updateOrCreate(
                ['organization_id' => $orgId, 'section_id' => $sectionId],
                ['standard_id' => $standardId, 'layout' => self::SIMPLE]
            );
            return;
        }

        static::where('organization_id', $orgId)->where('section_id', $sectionId)->delete();
    }

    /**
     * What one period of a Simple timetable holds, out of what it has on each
     * day: $byDay[day] = [['subject' => id, 'teacher' => id, …], …]. The
     * subject and teacher it has on the most days (on a tie, the one on the
     * earlier day), with 'days' = the days it is on; null when it has nothing
     * on any day from Monday to Saturday. Anything else in an item comes back
     * as it was given (the first one of that subject and teacher).
     */
    public static function sameEveryDay(array $byDay): ?array
    {
        ksort($byDay);

        $found = [];
        foreach ($byDay as $day => $items) {
            if (!in_array((int) $day, self::DAYS, true)) {
                continue;
            }
            foreach ($items as $item) {
                $key = (int) ($item['subject'] ?? 0) . '|' . (int) ($item['teacher'] ?? 0);
                $found[$key] ??= $item + ['days' => []];
                if (!in_array((int) $day, $found[$key]['days'], true)) {
                    $found[$key]['days'][] = (int) $day;
                }
            }
        }
        if (!$found) {
            return null;
        }

        $best = null;
        foreach ($found as $item) {
            if ($best === null
                || count($item['days']) > count($best['days'])
                || (count($item['days']) === count($best['days']) && min($item['days']) < min($best['days']))) {
                $best = $item;
            }
        }
        sort($best['days']);

        return $best;
    }
}
