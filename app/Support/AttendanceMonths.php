<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * A school year's attendance marks, month by month, read in one go. The
 * Analytics pages asked for every month's presents and absents one by one —
 * 24 questions over the same marks.
 */
class AttendanceMonths
{
    /**
     * How many marks of each of the two statuses the school has in each of the
     * twelve months from $yearStart (the 1st of April).
     *
     * @param  class-string  $model  StudentAttendance or TeacherAttendance
     * @return array{0: list<int>, 1: list<int>}  [present, absent], 12 months each
     */
    public static function counts(string $model, int $orgId, Carbon $yearStart, int $present = 1, int $absent = 0): array
    {
        $by   = [];
        $rows = $model::where('organization_id', $orgId)
            ->where('attendance_date', '>=', $yearStart->toDateString())
            ->where('attendance_date', '<', $yearStart->copy()->addMonths(12)->toDateString())
            ->whereIn('status', [$present, $absent])
            ->selectRaw('attendance_date as d, status, COUNT(*) as c')
            ->groupBy('attendance_date', 'status')
            ->toBase()->get();
        foreach ($rows as $r) {
            $month = substr((string) $r->d, 0, 7);
            $by[$month][(int) $r->status] = ($by[$month][(int) $r->status] ?? 0) + (int) $r->c;
        }

        $out = [[], []];
        for ($i = 0; $i < 12; $i++) {
            $month    = $yearStart->copy()->addMonths($i)->format('Y-m');
            $out[0][] = $by[$month][$present] ?? 0;
            $out[1][] = $by[$month][$absent] ?? 0;
        }

        return $out;
    }
}
