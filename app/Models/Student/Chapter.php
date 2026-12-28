<?php

namespace App\Models\Student;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use App\Support\AcademicYear;
use App\Support\Cascade;

class Chapter extends Model
{
    protected $fillable = ['organization_id', 'standard_id', 'section_id', 'user_id', 'subject_id', 'co_subject_id', 'name', 'description', 'image_path', 'pdf_path', 'content_type', 'file_path', 'thumbnail', 'duration', 'order', 'is_published', 'is_free', 'metadata'];

    protected $casts = ['completed_at' => 'datetime'];

    /** Marked complete by its teacher this session (April to March): a new session's syllabus starts again. */
    public function isCompleted(): bool
    {
        return $this->completed_at !== null && $this->completed_at->gte(AcademicYear::start());
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function standard()
    {
        return $this->belongsTo(Standard::class);
    }

    public function section()
    {
        return $this->belongsTo(Section::class);
    }

    public function subject()
    {
        return $this->belongsTo(Subject::class);
    }

    /** The co-subject whose syllabus it is in; none = the main subject's. */
    public function coSubject()
    {
        return $this->belongsTo(CoSubject::class);
    }

    /** These columns, with the co-subject's when the school's chapters have it. */
    public static function cols(array $columns): array
    {
        return CoSubject::ready() ? [...$columns, 'co_subject_id'] : $columns;
    }

    /** The syllabus's order: the main subject's chapters, then each co-subject's, by their numbers. */
    public function scopeInOutline($query)
    {
        return $query->when(CoSubject::ready(), fn ($q) => $q->orderByRaw('COALESCE(co_subject_id, 0)'))->orderBy('order');
    }

    /**
     * For lists of a whole subject: a co-subject's chapter reads
     * "Sandhi (Hindi Vyakaran)". For showing only — never save these models.
     */
    public static function labelled($chapters)
    {
        $ids = collect($chapters)->pluck('co_subject_id')->filter()->unique()->values()->all();
        if ($ids && CoSubject::ready()) {
            $names = CoSubject::whereIn('id', $ids)->pluck('name', 'id');
            foreach ($chapters as $chapter) {
                if ($co = $names[$chapter->co_subject_id] ?? null) {
                    $chapter->name = self::withCo((string) $chapter->name, $co);
                }
            }
        }

        return $chapters;
    }

    private static function withCo(string $name, string $co): string
    {
        return str_ends_with($name, " ({$co})") ? $name : "{$name} ({$co})";
    }

    /** A name sent back by a screen that was given labelled ones: without its own co-subject's label. */
    public function plainName(string $name): string
    {
        $name = trim($name);
        $co   = $this->co_subject_id && CoSubject::ready() ? $this->coSubject?->name : null;

        return $co && str_ends_with($name, " ({$co})") && $name !== " ({$co})"
            ? rtrim(substr($name, 0, -strlen(" ({$co})"))) : $name;
    }

    public function topics()
    {
        return $this->hasMany(Topic::class);
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    /** Deleted: its topics, questions and exam-syllabus rows (Cascade::children) goes with it. */
    protected static function booted(): void
    {
        static::deleting(fn (self $m) => Cascade::children($m->getTable(), (int) $m->getKey()));
    }
}
