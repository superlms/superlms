<?php

namespace App\Models\Admin;

use App\Models\Organization;
use App\Models\Student\Section;
use App\Models\Student\Standard;
use App\Models\Student\Subject;
use Illuminate\Database\Eloquent\Model;

class Book extends Model
{
    protected $fillable = ['organization_id', 'standard_id', 'section_id', 'subject_id', 'title', 'book_logo', 'pdf_file', 'is_active'];

    /**
     * Another book still uses this file — a book added for several sections at
     * once is a row a section sharing one uploaded PDF, so the file is taken
     * off storage only with the last of them.
     */
    public static function fileShared(?string $url, int $exceptId): bool
    {
        return $url !== null && $url !== ''
            && static::where('id', '!=', $exceptId)
                ->where(fn ($q) => $q->where('pdf_file', $url)->orWhere('book_logo', $url))
                ->exists();
    }

    /**
     * The title a book saves under when the form has none (the admin's forms
     * no longer ask for it): its subject's name, numbered when the class and
     * section already has a book of that name — "Hindi", "Hindi 2". A book
     * being edited keeps its title, unless that was its old subject's name.
     */
    public static function titleFor(int $orgId, $standardId, $sectionId, $subjectId, ?self $book = null): string
    {
        $nameOf = fn ($id) => mb_substr(trim((string) Subject::whereKey($id)->value('name')), 0, 90);
        $base = $nameOf($subjectId) ?: 'Book';
        $title = $base;

        $current = trim((string) $book?->title);
        if ($current !== '') {
            $old = $nameOf($book->subject_id);
            $named = $old !== '' && preg_match('/^' . preg_quote($old, '/') . '( \d+)?$/u', $current) === 1;
            if (!$named) {
                $base = mb_substr($current, 0, 90);
                $title = $current;
            } elseif ((int) $book->subject_id === (int) $subjectId) {
                $title = $current;
            }
        }

        $sectionKey = (int) ($sectionId ?: 0);
        $taken = fn (string $name) => static::where('organization_id', $orgId)
            ->where('standard_id', $standardId)
            // "Whole class" rows may be 0 or, on older data, null.
            ->where(fn ($q) => $sectionKey === 0
                ? $q->where('section_id', 0)->orWhereNull('section_id')
                : $q->where('section_id', $sectionKey))
            ->where('title', $name)
            ->when($book, fn ($q) => $q->where('id', '!=', $book->id))
            ->exists();

        for ($n = 2; $taken($title); $n++) {
            $title = "{$base} {$n}";
        }

        return $title;
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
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
}
