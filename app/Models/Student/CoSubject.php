<?php

namespace App\Models\Student;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * A part of a subject with a syllabus of its own — Hindi's Hindi Vyakaran
 * (user's ask of 2026-12-25). Not a subject: exams, dates, marks, the time
 * table and teachers know the main subject only; the chapters say whose they
 * are by co_subject_id (none = the main subject's).
 */
class CoSubject extends Model
{
    protected $fillable = ['organization_id', 'subject_id', 'name'];

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    public function chapters()
    {
        return $this->hasMany(Chapter::class);
    }

    /** Whether the table and the chapters' column are there (looked up once a request). */
    public static function ready(): bool
    {
        $key = 'co_subjects.ready';
        if (!app()->bound($key)) {
            app()->instance($key, (bool) rescue(
                fn () => Schema::hasTable('co_subjects') && Schema::hasColumn('chapters', 'co_subject_id'), false, false));
        }

        return (bool) app($key);
    }

    /** @return Collection<int, self> the co-subjects of these subjects, in the order they were added */
    public static function of(iterable $subjectIds): Collection
    {
        $ids = collect($subjectIds)->filter()->unique()->values()->all();

        return $ids && self::ready() ? self::whereIn('subject_id', $ids)->orderBy('id')->get() : new Collection();
    }

    /** "Hindi (Hindi Vyakaran)": how a co-subject is listed. */
    public static function title(string $subject, string $coSubject): string
    {
        return "{$subject} ({$coSubject})";
    }

    /** A picker's value for a subject or its co-subject: "12", "12-5". */
    public static function key(int $subjectId, ?int $coSubjectId = null): string
    {
        return $coSubjectId ? "{$subjectId}-{$coSubjectId}" : (string) $subjectId;
    }

    /** @return array{0: int, 1: ?int} the subject and co-subject a picker's value names */
    public static function parse($key): array
    {
        [$subject, $co] = array_pad(explode('-', (string) $key, 2), 2, null);

        return [(int) $subject, (int) $co ?: null];
    }
}
