<?php

namespace App\Support;

use App\Models\Admin\Exam;
use App\Models\Admin\ExamCopy;
use App\Models\Admin\TeacherTimeTable;
use App\Models\Student\Standard;
use App\Models\Student\StudentDetail;
use App\Models\Teacher\TeacherDetail;
use App\Models\Teacher\TeacherSubject;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Multi Exam (Super Admin → Schools → a school → Other): the school picks the
 * classes an exam is for, so different classes can have different exams.
 *
 * exams.class_ids holds them; none there means every class — all exams made
 * before this, and those of a school without Multi Exam. The tick only decides
 * whether the exam form asks for classes: an exam keeps its classes when the
 * tick is taken off.
 */
class ExamClasses
{
    /** Whether the column is there (looked up once a request). */
    public static function ready(): bool
    {
        $key = 'exam_classes.ready';
        if (!app()->bound($key)) {
            app()->instance($key, (bool) rescue(fn () => Schema::hasColumn('exams', 'class_ids'), false, false));
        }

        return (bool) app($key);
    }

    /** Multi Exam is ticked for this school. */
    public static function on(?int $orgId): bool
    {
        return self::ready() && SchoolTools::multiExamOn($orgId);
    }

    /** @return array<int>|null the exam's classes; null = every class */
    public static function of(Exam|int|string|null $exam): ?array
    {
        if (!$exam || !self::ready()) {
            return null;
        }
        if (!$exam instanceof Exam || !array_key_exists('class_ids', $exam->getAttributes())) {
            $exam = Exam::find($exam instanceof Exam ? $exam->getKey() : (int) $exam, ['id', 'class_ids']);
        }
        $ids = $exam?->class_ids;

        return $ids ? array_values(array_map('intval', $ids)) : null;
    }

    /** Whether the exam is for this class. */
    public static function has(Exam|int|string|null $exam, $standardId): bool
    {
        $ids = self::of($exam);

        return $ids === null || in_array((int) $standardId, $ids, true);
    }

    /**
     * Of these classes, the ones the exam is for (all of them while no exam is
     * picked). Rows may be models or arrays; what came in is what goes out.
     */
    public static function only($standards, Exam|int|string|null $exam)
    {
        $ids = self::of($exam);
        if ($ids === null) {
            return $standards;
        }
        $mine = fn ($s) => in_array((int) data_get($s, 'id'), $ids, true);

        return $standards instanceof Collection
            ? $standards->filter($mine)->values()
            : array_values(array_filter((array) $standards, $mine));
    }

    /**
     * What to save for the classes ticked: only the school's own, and null
     * (every class) when all its active classes are ticked. Classes the exam
     * already had that the form does not list (not active now) are kept.
     *
     * @return array<int>|null
     */
    public static function clean(int $orgId, iterable $ticked, ?array $had = null): ?array
    {
        $ticked = collect($ticked)->map(fn ($id) => (int) $id)->unique();
        $own    = Standard::where('organization_id', $orgId)->get(['id', 'is_active']);
        $active = $own->where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id);

        if ($active->isNotEmpty() && $active->diff($ticked)->isEmpty()) {
            return null;
        }
        $picked = $active->intersect($ticked);
        if ($picked->isEmpty()) {
            return null;
        }
        $hidden = $own->where('is_active', false)->pluck('id')->map(fn ($id) => (int) $id)->intersect($had ?? []);

        return $picked->merge($hidden)->sort()->values()->all();
    }

    /** "Class 1, Class 2", or "All classes". $names: id => name of the school's classes. */
    public static function label(Exam $exam, $names): string
    {
        $ids = self::of($exam);
        if ($ids === null) {
            return 'All classes';
        }

        return collect($names)->only($ids)->implode(', ') ?: 'No class';
    }

    /**
     * Keep the exams this student or teacher has to do with: one for every
     * class, or one for a class of theirs. A student also keeps an exam they
     * have marks in (their class may have changed since). Others see all.
     */
    public static function scopeFor($query, $user)
    {
        if (!self::ready() || !in_array($user?->role, ['user', 'teacher'], true)) {
            return $query;
        }

        $mine = self::classesOf($user);
        $done = [];
        if ($user->role === 'user' && ($student = StudentDetail::where('user_id', $user->id)->first(['id']))) {
            $done = ExamCopy::where('student_detail_id', $student->id)->distinct()->pluck('exam_id')->all();
        }

        return $query->where(fn ($q) => $q->forClass($mine)->when($done, fn ($w) => $w->orWhereIn('exams.id', $done)));
    }

    /** @return array<int> the class a student is in, or the classes a teacher teaches */
    private static function classesOf($user): array
    {
        if ($user->role === 'user') {
            return StudentDetail::where('user_id', $user->id)->pluck('standard_id')->filter()->map(fn ($id) => (int) $id)->all();
        }
        $teacher = TeacherDetail::where('user_id', $user->id)->value('id');

        return $teacher
            ? TeacherTimeTable::where('teacher_detail_id', $teacher)->pluck('standard_id')
                ->merge(TeacherSubject::where('teacher_detail_id', $teacher)->pluck('standard_id'))
                ->filter()->map(fn ($id) => (int) $id)->unique()->values()->all()
            : [];
    }
}
