<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * whereDate('attendance_date', …) on the attendance tables, without DATE().
 *
 * MySQL cannot use an index through DATE(attendance_date), so "today's marks"
 * read every mark the school ever made. The column is a DATE there, so
 * DATE(attendance_date) = '2026-12-27' and attendance_date = '2026-12-27' are
 * the same question, and the second is answered from the index at once.
 *
 * Only for that column, on MySQL, with a plain Y-m-d day; anything else (and
 * SQLite, where the column is text) goes the usual way.
 */
class AttendanceBuilder extends Builder
{
    public function whereDate($column, $operator, $value = null, $boolean = 'and')
    {
        [$day, $op] = func_num_args() === 2 ? [$operator, '='] : [$value, $operator];
        $day = $day instanceof \DateTimeInterface ? $day->format('Y-m-d') : $day;

        if (is_string($column) && preg_match('/^(\w+\.)?attendance_date$/', $column)
            && in_array($op, ['=', '<', '<=', '>', '>=', '!=', '<>'], true)
            && is_string($day) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day)
            && $this->getQuery()->getConnection()->getDriverName() === 'mysql') {
            return $this->where($column, $op, $day, $boolean);
        }

        $this->getQuery()->whereDate($column, $op, $day, $boolean);

        return $this;
    }
}
