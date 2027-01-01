<?php

namespace App\Http\Controllers\v1;

use App\Models\Admin\Exam;
use App\Models\Admin\ExamDatesheet;
use App\Models\Admin\ExamSyllabusChapter;
use App\Models\Admin\TeacherTimeTable;
use App\Models\Student\AdmitCard;
use App\Models\Student\Chapter;
use App\Models\Student\StudentDetail;
use App\Models\Student\Subject;
use App\Models\Teacher\TeacherDetail;
use App\Models\Teacher\TeacherSubject;
use App\Services\Seating\SeatLocator;
use App\Support\AdmitCardSchedule;
use App\Support\ExamClasses;
use App\Support\PdfFonts;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ExamController extends ApiController
{
    /**
     * GET /api/v1/exams
     *
     * List published exams for the school.
     * Filters: academic_year, exam_type, search
     */
    public function index(Request $request)
    {
        [$user, $err] = $this->authUser();
        if ($err) return $err;

        $query = Exam::where('organization_id', $user->organization_id)
            ->where('is_published', true)
            ->when($request->filled('academic_year'), fn($q) => $q->where('academic_year', $request->academic_year))
            ->when($request->filled('exam_type'),     fn($q) => $q->where('exam_type', $request->exam_type))
            ->when($request->filled('term'),          fn($q) => $q->where('term', $request->term))
            ->when($request->filled('search'),        fn($q) => $q->where('exam_name', 'like', '%' . $request->search . '%'))
            ->latest('start_date');

        // Students/teachers only see exams that include their own assigned
        // subjects (student class+section, teacher timetable subjects). Exams
        // are not directly tied to a class — the link is via the syllabus rows.
        $scopedIds = $this->scopedExamIds($user);
        if (is_array($scopedIds)) {
            // An exam added for some classes goes by those classes alone, with
            // or without a syllabus; one for every class by its syllabus, as above.
            $query->where(fn ($q) => $q->whereIn('id', $scopedIds)
                ->when(ExamClasses::ready(), fn ($w) => $w->orWhereNotNull('class_ids')));
            ExamClasses::scopeFor($query, $user);
        }

        $exams = $query->paginate((int) $request->get('per_page', 20));

        $items = $exams->getCollection()->map(fn($e) => $this->formatExam($e));

        return $this->paginated($items, $this->paginationMeta($exams), 'Exams fetched successfully.');
    }

    /**
     * GET /api/v1/exams/{id}
     *
     * Single exam detail + syllabus scoped to caller (student class/section or teacher assignments).
     */
    public function show(int $id, Request $request)
    {
        [$user, $err] = $this->authUser();
        if ($err) return $err;

        $exam = Exam::where('organization_id', $user->organization_id)
            ->where('is_published', true)
            ->find($id);

        if (!$exam) {
            return $this->error('Exam not found.', 404);
        }

        $data             = $this->formatExam($exam, full: true);
        $data['syllabus'] = $this->getExamSyllabusForUser($exam, $user, $request);

        return $this->success($data, 'Exam fetched successfully.');
    }

    /**
     * GET /api/v1/exams/{id}/syllabus
     *
     * Just the syllabus chapters+topics for an exam, scoped to the caller.
     * Optional ?subject_id= to filter to one subject.
     */
    public function syllabus(int $id, Request $request)
    {
        [$user, $err] = $this->authUser();
        if ($err) return $err;

        $exam = Exam::where('organization_id', $user->organization_id)
            ->where('is_published', true)
            ->find($id);

        if (!$exam) {
            return $this->error('Exam not found.', 404);
        }

        return $this->success(
            $this->getExamSyllabusForUser($exam, $user, $request),
            'Exam syllabus fetched successfully.'
        );
    }

    /**
     * GET /api/v1/exams/{id}/admit-card
     *
     * Student-only. Returns the admit card the admin has *issued* for this
     * student + the selected exam — including the subject schedule (with each
     * subject's total / passing marks), the exam-level total/passing marks and a
     * `pdf_url` the app can preview (book-style) or download.
     *
     * 404 "Admit card has not been issued…" when no active card exists yet.
     */
    public function admitCard(int $id)
    {
        [$user, $err] = $this->authUser();
        if ($err) return $err;

        if ($user->role !== 'user') {
            return $this->error('Only students can access admit cards.', 403);
        }

        $exam = Exam::where('organization_id', $user->organization_id)
            ->where('is_published', true)
            ->find($id);
        if (!$exam) {
            return $this->error('Exam not found.', 404);
        }

        $student = StudentDetail::with(['standard', 'section', 'organization', 'user'])
            ->where('user_id', $user->id)
            ->where('organization_id', $user->organization_id)
            ->first();
        if (!$student) {
            return $this->error('Student details not found.', 404);
        }

        $admitCard = AdmitCard::with(['organization'])
            ->where('student_detail_id', $student->id)
            ->where('exam_id', $exam->id)
            ->where('status', 'active')
            ->latest()
            ->first();
        if (!$admitCard) {
            return $this->error('Admit card has not been issued for this exam yet.', 404);
        }

        $this->attachSeating($admitCard);

        return $this->success(
            $this->formatAdmitCard($admitCard, $exam, $student),
            'Admit card fetched successfully.'
        );
    }

    /**
     * GET /api/v1/exams/{id}/admit-card/pdf
     *
     * Student-only. Streams the issued admit card as a PDF (reuses the same
     * dompdf layout the admin panel prints). The app opens this URL in its
     * in-app PDF reader (with the Sanctum bearer header) for a full,
     * book-style preview, and downloads the same bytes to the device.
     */
    public function admitCardPdf(int $id)
    {
        [$user, $err] = $this->authUser();
        if ($err) return $err;

        if ($user->role !== 'user') {
            return $this->error('Only students can access admit cards.', 403);
        }

        $exam = Exam::where('organization_id', $user->organization_id)
            ->where('is_published', true)
            ->find($id);
        if (!$exam) {
            return $this->error('Exam not found.', 404);
        }

        $student = StudentDetail::where('user_id', $user->id)
            ->where('organization_id', $user->organization_id)
            ->first();
        if (!$student) {
            return $this->error('Student details not found.', 404);
        }

        $admitCard = AdmitCard::with([
            'studentDetail.standard',
            'studentDetail.section',
            'organization',
            'exam',
        ])
            ->where('student_detail_id', $student->id)
            ->where('exam_id', $exam->id)
            ->where('status', 'active')
            ->latest()
            ->first();
        if (!$admitCard) {
            return $this->error('Admit card has not been issued for this exam yet.', 404);
        }

        $this->attachSeating($admitCard);

        $fontCache = PdfFonts::cacheDir();

        $load = fn (string $fontCss) => Pdf::loadView('admin.admit-card-page', [
            'admitCard'    => $admitCard,
            'organization' => $admitCard->organization,
            'isPdf'        => true,
            'fontCss'      => $fontCss,
        ])->setPaper('a4', 'portrait')
            ->setOption('isRemoteEnabled', true)
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isFontSubsettingEnabled', true)
            ->setOption('fontDir', $fontCache)
            ->setOption('fontCache', $fontCache)
            ->setOption('defaultFont', 'DejaVu Sans');

        try {
            $pdf = $load(PdfFonts::faceCss());
        } catch (\Throwable $e) {
            logger()->warning('Admit card font embedding failed: ' . $e->getMessage());
            $pdf = $load('');
        }

        $name = str_replace(' ', '_', $admitCard->student_name ?: ($student->full_name ?? 'admit_card'));

        return $pdf->stream("Admit_Card_{$name}.pdf");
    }

    /**
     * GET /api/v1/exams/{id}/datesheet
     *
     * The exam's date sheet, paper by paper, as the admin panel set it. A
     * student gets their class's: the section's own sheet, else the class-wide
     * one, else any the class has — as the admit card picks it. A teacher gets
     * one block per class and section they teach, holding the papers of the
     * subjects they teach there; blocks without papers are left out.
     */
    public function datesheet(int $id)
    {
        [$user, $err] = $this->authUser();
        if ($err) return $err;

        if (!in_array($user->role, ['user', 'teacher'], true)) {
            return $this->error('Access denied for your role.', 403);
        }

        $orgId = $user->organization_id;
        $exam  = Exam::where('organization_id', $orgId)->where('is_published', true)->find($id);
        if (!$exam) {
            return $this->error('Exam not found.', 404);
        }

        $classes = [];

        if ($user->role === 'user') {
            $student = StudentDetail::with(['standard:id,name', 'section:id,name'])
                ->where('user_id', $user->id)
                ->where('organization_id', $orgId)
                ->first(['id', 'standard_id', 'section_id']);
            if (!$student) {
                return $this->error('Student details not found.', 404);
            }

            $sheet = $this->datesheetFor($orgId, $exam->id, (int) $student->standard_id, $student->section_id ? (int) $student->section_id : null);
            $classes[] = [
                'standard_id'   => $student->standard_id,
                'standard_name' => $student->standard?->name,
                'section_id'    => $student->section_id,
                'section_name'  => $student->section?->name,
                'papers'        => $sheet ? $this->formatPapers($sheet->papers) : [],
            ];
        } else {
            $teacher = TeacherDetail::where('user_id', $user->id)->first(['id']);
            $rows = $teacher
                ? TeacherTimeTable::with(['standard:id,name,order', 'section:id,name'])
                    ->where('teacher_detail_id', $teacher->id)
                    ->where('organization_id', $orgId)
                    ->get(['standard_id', 'section_id', 'subject_id'])
                    ->filter(fn($r) => $r->standard && $r->subject_id)
                : collect();

            $groups = $rows
                ->groupBy(fn($r) => $r->standard_id . '-' . ($r->section_id ?? 0))
                ->sortBy([
                    fn($a, $b) => [(int) $a->first()->standard->order, $a->first()->standard_id]
                        <=> [(int) $b->first()->standard->order, $b->first()->standard_id],
                    fn($a, $b) => strnatcasecmp((string) $a->first()->section?->name, (string) $b->first()->section?->name),
                ]);

            foreach ($groups as $group) {
                $first = $group->first();
                $sheet = $this->datesheetFor($orgId, $exam->id, (int) $first->standard_id, $first->section_id ? (int) $first->section_id : null);
                if (!$sheet) continue;

                $papers = $sheet->papers->whereIn('subject_id', $group->pluck('subject_id')->unique()->all());
                if ($papers->isEmpty()) continue;

                $classes[] = [
                    'standard_id'   => $first->standard_id,
                    'standard_name' => $first->standard->name,
                    'section_id'    => $first->section_id,
                    'section_name'  => $first->section?->name,
                    'papers'        => $this->formatPapers($papers),
                ];
            }
        }

        return $this->success([
            'exam'    => $this->formatExam($exam),
            'classes' => $classes,
        ], 'Date sheet fetched successfully.');
    }

    /**
     * GET /api/v1/exams/{id}/seating
     *
     * Student-only. Where the student sits for each paper of the exam: the
     * papers of their class's date sheet (as the date sheet picks it), each
     * with the room and seat of that paper's own session from the seating
     * plans the school generated — a student can move rooms between papers.
     * A paper with no seat of its own falls back to the room and seat on the
     * student's admit card. With no date sheet, the sessions they are seated
     * in are listed on their own.
     */
    public function seating(int $id)
    {
        [$user, $err] = $this->authUser();
        if ($err) return $err;

        if ($user->role !== 'user') {
            return $this->error('Only students can see a seating plan.', 403);
        }

        $orgId = $user->organization_id;
        $exam  = Exam::where('organization_id', $orgId)->where('is_published', true)->find($id);
        if (!$exam) {
            return $this->error('Exam not found.', 404);
        }

        $student = StudentDetail::with(['standard:id,name', 'section:id,name'])
            ->where('user_id', $user->id)
            ->where('organization_id', $orgId)
            ->first(['id', 'user_id', 'standard_id', 'section_id']);
        if (!$student) {
            return $this->error('Student details not found.', 404);
        }

        $sessions = app(SeatLocator::class)->forExam($orgId, $exam->id, [$user->id, $student->id]);
        $mine     = $sessions[(int) $user->id] ?? $sessions[(int) $student->id] ?? [];

        $admit = AdmitCard::where('student_detail_id', $student->id)
            ->where('exam_id', $exam->id)
            ->where('status', 'active')
            ->latest()
            ->first(['id', 'room_number', 'seat_number', 'exam_center', 'reporting_time']);

        // "A1 (1)" where the plan lettered the desk, else the seat as stored.
        $deskOf = fn(array $s) => ($s['desk'] ?? '—') !== '—' ? $s['desk'] : ($s['seat'] ?? null);

        $sheet  = $this->datesheetFor($orgId, $exam->id, (int) $student->standard_id, $student->section_id ? (int) $student->section_id : null);
        $papers = $sheet ? $this->formatPapers($sheet->papers) : [];

        if ($papers) {
            $papers = array_map(function ($p) use ($mine, $admit, $deskOf) {
                $seat = SeatLocator::seatFor($mine, $p['exam_date'], (int) $p['shift']);
                return $p + [
                    'room' => $seat ? $seat['room'] : ($admit?->room_number ?: null),
                    'seat' => $seat ? $deskOf($seat) : ($admit?->seat_number ?: null),
                ];
            }, $papers);
        } else {
            $papers = collect($mine)->values()->map(fn($s, $i) => [
                'id'            => -($i + 1),
                'subject_id'    => null,
                'subject_name'  => null,
                'subject_image' => null,
                'exam_date'     => $s['date'] ?: null,
                'start_time'    => null,
                'end_time'      => null,
                'shift'         => (int) $s['shift'],
                'room'          => $s['room'],
                'seat'          => $deskOf($s),
            ])->all();
        }

        return $this->success([
            'exam'           => $this->formatExam($exam),
            'class'          => trim(($student->standard?->name ?? '') . ($student->section ? ' - ' . $student->section->name : '')),
            'exam_center'    => $admit?->exam_center ?: null,
            'reporting_time' => $admit?->reporting_time ?: null,
            'seated'         => collect($papers)->contains(fn($p) => !empty($p['room']) || !empty($p['seat'])),
            'papers'         => $papers,
        ], 'Seating plan fetched successfully.');
    }

    // ── Private ───────────────────────────────────────────────────────────────

    /** The date sheet a class and section sit by — the admit card's choice. */
    private function datesheetFor(int $orgId, int $examId, int $standardId, ?int $sectionId): ?ExamDatesheet
    {
        return AdmitCardSchedule::sheet($orgId, $examId, $standardId, $sectionId);
    }

    private function formatPapers($papers): array
    {
        $time = fn($t) => $t ? Carbon::parse($t)->format('H:i') : null;

        return collect($papers)
            ->sortBy(fn($p) => ($p->exam_date?->toDateString() ?? '9999-12-31') . ' ' . ($p->start_time ?? ''))
            ->map(fn($p) => [
                'id'            => $p->id,
                'subject_id'    => $p->subject_id,
                'subject_name'  => $p->subject?->name,
                'subject_image' => $p->subject?->iconUrl(),
                'exam_date'     => $p->exam_date?->format('Y-m-d'),
                'start_time'    => $time($p->start_time),
                'end_time'      => $time($p->end_time),
                'shift'         => (int) $p->shift,
            ])
            ->values()
            ->all();
    }

    /**
     * Exam IDs relevant to the caller.
     *
     * Scoping rule:
     *   - An exam that has NO syllabus rows in this org is treated as
     *     "school-wide" (admin hasn't added per-class syllabus yet) and is
     *     visible to every student/teacher. This is critical because admins
     *     usually publish the exam first and add syllabus later — otherwise
     *     freshly-added exams would be invisible to everyone.
     *   - An exam that HAS syllabus rows is filtered:
     *       Student → must have syllabus for their standard (+ section)
     *       Teacher → must have syllabus for one of their (class, subject)
     *                 pairs (from timetable or directly-assigned subjects)
     *
     * Returns null for non student/teacher roles (no scoping → all exams), or
     * an array of exam ids the caller is allowed to see.
     */
    private function scopedExamIds($user): ?array
    {
        $orgId = $user->organization_id;

        // Exams in this org that have at least one syllabus row. Exams NOT in
        // this set are unscoped → visible to everyone.
        $examsWithSyllabus = ExamSyllabusChapter::where('organization_id', $orgId)
            ->distinct()
            ->pluck('exam_id')
            ->all();

        $unboundExamIds = Exam::where('organization_id', $orgId)
            ->whereNotIn('id', $examsWithSyllabus)
            ->pluck('id')
            ->all();

        if ($user->role === 'user') {
            $student = StudentDetail::where('user_id', $user->id)->first(['standard_id', 'section_id']);
            if (!$student) return $unboundExamIds;

            $base = ExamSyllabusChapter::where('organization_id', $orgId)
                ->where('standard_id', $student->standard_id);
            if ($student->section_id) {
                $base->where(fn($q) => $q->where('section_id', $student->section_id)->orWhereNull('section_id'));
            }

            $matching = $base->distinct()->pluck('exam_id')->all();
            return array_values(array_unique(array_merge($matching, $unboundExamIds)));
        }

        if ($user->role === 'teacher') {
            $teacher = TeacherDetail::where('user_id', $user->id)->first(['id']);
            if (!$teacher) return $unboundExamIds;

            $pairs = collect()
                ->merge(TeacherTimeTable::where('teacher_detail_id', $teacher->id)->get(['standard_id', 'subject_id']))
                ->merge(TeacherSubject::where('teacher_detail_id', $teacher->id)->get(['standard_id', 'subject_id']));

            $assignments = $pairs
                ->filter(fn($r) => $r->standard_id && $r->subject_id)
                ->map(fn($r) => $r->standard_id . '-' . $r->subject_id)
                ->unique()
                ->values()
                ->toArray();

            if (empty($assignments)) return $unboundExamIds;

            $matching = ExamSyllabusChapter::where('organization_id', $orgId)
                ->whereIn(\DB::raw('CONCAT(standard_id, "-", subject_id)'), $assignments)
                ->distinct()
                ->pluck('exam_id')
                ->all();

            return array_values(array_unique(array_merge($matching, $unboundExamIds)));
        }

        return null; // admin / accounts / other → no scoping
    }

    private function formatExam(Exam $e, bool $full = false): array
    {
        $now    = now();
        $status = match (true) {
            $e->start_date > $now  => 'upcoming',
            $e->end_date   < $now  => 'completed',
            default                => 'ongoing',
        };

        $data = [
            'id'            => $e->id,
            'exam_name'     => $e->exam_name,
            'term'          => $e->term,
            'exam_type'     => $e->exam_type,
            'academic_year' => $e->academic_year,
            'start_date'    => $e->start_date?->format('Y-m-d'),
            'end_date'      => $e->end_date?->format('Y-m-d'),
            'status'        => $status,
            'total_marks'   => $e->total_marks,
            'passing_marks' => $e->passing_marks,
        ];

        if ($full) {
            $data['description']    = $e->description;
            $data['status_label']   = $status;
            $data['days_remaining'] = $e->start_date > $now ? (int) $now->diffInDays($e->start_date) : 0;
        }

        return $data;
    }

    /**
     * Build syllabus[] for an exam scoped to the caller:
     *   - Student → their standard_id + section_id
     *   - Teacher → the classes, sections and subjects of their timetable and
     *               assignments
     * Optional ?subject_id filter applies to both.
     *
     * Returns one block per class, section (null: the whole class) and subject:
     *   [ { standard_id, standard_name, section_id, section_name, subject_id,
     *       subject_name, subject_image, chapter_count,
     *       chapters: [ { id, name, description, order, topics: [ { id, topic_name } ] } ] } ]
     */
    private function getExamSyllabusForUser(Exam $exam, $user, Request $request): array
    {
        $orgId     = $user->organization_id;
        $subjectId = $request->query('subject_id');

        $base = ExamSyllabusChapter::where('organization_id', $orgId)
            ->where('exam_id', $exam->id);

        // The section(s) a row's chapters are listed under for this caller —
        // null for the whole class. One block per class, section and subject.
        $placesFor = fn($r) => [$r->section_id ?: null];

        if ($user->role === 'user') {
            $student = StudentDetail::where('user_id', $user->id)->first(['id', 'standard_id', 'section_id']);
            if (!$student) return [];

            $base->where('standard_id', $student->standard_id);
            if ($student->section_id) {
                $base->where(function ($q) use ($student) {
                    $q->where('section_id', $student->section_id)
                      ->orWhereNull('section_id');
                });
            }

            // The section's chapters and the whole class's make one block per subject.
            $placesFor = fn($r) => [$student->section_id ?: null];
        } elseif ($user->role === 'teacher') {
            $teacher = TeacherDetail::where('user_id', $user->id)->first(['id']);
            if (!$teacher) return [];

            // Teachers are assigned subjects primarily through the timetable, so
            // build the (standard_id, subject_id) pairs from the timetable AND any
            // directly-assigned subjects. Using only TeacherSubject left teachers
            // with no syllabus because assignments live in the timetable.
            $taught = collect()
                ->merge(TeacherTimeTable::where('teacher_detail_id', $teacher->id)
                    ->get(['standard_id', 'section_id', 'subject_id']))
                ->merge(TeacherSubject::where('teacher_detail_id', $teacher->id)
                    ->get(['standard_id', 'section_id', 'subject_id']))
                ->filter(fn($r) => $r->standard_id && $r->subject_id);

            $assignments = $taught
                ->map(fn($r) => $r->standard_id . '-' . $r->subject_id)
                ->unique()
                ->values()
                ->toArray();

            if (empty($assignments)) return [];

            $base->whereIn(\DB::raw('CONCAT(standard_id, "-", subject_id)'), $assignments);

            // The sections the teacher takes each class and subject in (null: the
            // whole class). A section's chapters show only to that section's
            // teacher; the whole class's show under each of the teacher's sections.
            $sectionsOf = $taught
                ->groupBy(fn($r) => $r->standard_id . '-' . $r->subject_id)
                ->map(fn($g) => $g->map(fn($r) => $r->section_id ?: null)->unique()->values());

            $placesFor = function ($r) use ($sectionsOf) {
                $mine = $sectionsOf->get($r->standard_id . '-' . $r->subject_id, collect());
                if ($mine->contains(null)) {
                    return [$r->section_id ?: null];
                }
                if ($r->section_id) {
                    return $mine->contains($r->section_id) ? [$r->section_id] : [];
                }
                return $mine->all();
            };
        }

        if ($subjectId) {
            $base->where('subject_id', $subjectId);
        }

        $rows = $base->with(['standard:id,name,order', 'subject:id,name'])
            ->get(['exam_id', 'standard_id', 'section_id', 'subject_id', 'chapter_id']);

        if ($rows->isEmpty()) return [];

        $blocks = [];
        foreach ($rows as $r) {
            foreach ($placesFor($r) as $sectionId) {
                $key = $r->standard_id . '-' . ($sectionId ?? 0) . '-' . $r->subject_id;
                $blocks[$key] ??= ['row' => $r, 'section_id' => $sectionId, 'chapter_ids' => []];
                $blocks[$key]['chapter_ids'][] = $r->chapter_id;
            }
        }

        if (!$blocks) return [];

        $sectionNames = \App\Models\Student\Section::whereIn('id', collect($blocks)->pluck('section_id')->filter()->unique())
            ->pluck('name', 'id');

        // In the syllabus's own order; topics too.
        $chapters = Chapter::labelled(Chapter::with(['topics' => fn($q) => $q->orderBy('order')->orderBy('id')->select('id', 'chapter_id', 'topic_name', 'order')])
            ->whereIn('id', $rows->pluck('chapter_id')->unique()->values())
            ->inOutline()
            ->orderBy('id')
            ->get(Chapter::cols(['id', 'name', 'description', 'order', 'subject_id', 'standard_id'])));

        return collect($blocks)
            ->sortBy([
                fn($a, $b) => [(int) ($a['row']->standard->order ?? 0), $a['row']->standard_id]
                    <=> [(int) ($b['row']->standard->order ?? 0), $b['row']->standard_id],
                fn($a, $b) => strnatcasecmp((string) ($sectionNames[$a['section_id']] ?? ''), (string) ($sectionNames[$b['section_id']] ?? '')),
                fn($a, $b) => strnatcasecmp((string) ($a['row']->subject->name ?? ''), (string) ($b['row']->subject->name ?? '')),
            ])
            ->map(function ($block) use ($chapters, $sectionNames) {
                $first = $block['row'];
                // A chapter set for a section and for the whole class is one chapter.
                $ids = collect($block['chapter_ids'])->unique();
                $chapterList = $chapters
                    ->filter(fn($ch) => $ids->contains($ch->id))
                    ->values()
                    ->map(fn($ch) => [
                        'id'          => $ch->id,
                        'name'        => $ch->name,
                        'description' => $ch->description,
                        'order'       => $ch->order,
                        'topics'      => $ch->topics->map(fn($t) => [
                            'id'         => $t->id,
                            'topic_name' => $t->topic_name,
                        ])->values(),
                    ]);

                return [
                    'standard_id'   => $first->standard_id,
                    'standard_name' => $first->standard->name ?? null,
                    'section_id'    => $block['section_id'],
                    'section_name'  => $block['section_id'] ? ($sectionNames[$block['section_id']] ?? null) : null,
                    'subject_id'    => $first->subject_id,
                    'subject_name'  => $first->subject->name ?? null,
                    'subject_image' => $first->subject?->iconUrl(),
                    'chapter_count' => $chapterList->count(),
                    'chapters'      => $chapterList,
                ];
            })
            ->values()
            ->toArray();
    }

    /**
     * Normalise an issued AdmitCard into the JSON the app renders: exam header,
     * subject schedule (each with its total/passing marks), student + center
     * details, and the PDF url. Marks fall back to the exam-level totals when a
     * subject row doesn't carry its own.
     */
    private function formatAdmitCard(AdmitCard $admitCard, Exam $exam, StudentDetail $student): array
    {
        $now = now();
        $examStatus = match (true) {
            $exam->start_date > $now => 'upcoming',
            $exam->end_date   < $now => 'completed',
            default                  => 'ongoing',
        };

        $examTotal   = $exam->total_marks;
        $examPassing = $exam->passing_marks;

        $sessions = $admitCard->seating_sessions ?? [];

        $subjects = collect($admitCard->subjects ?? [])->map(function ($subject) use ($examTotal, $examPassing, $sessions) {
            $subjectId   = $subject['subject_id'] ?? null;
            $subjectCode = $subject['subject_code'] ?? (Subject::find($subjectId)?->code);
            $date = $subject['exam_date'] ?? null;
            $time = $subject['exam_time'] ?? null;

            $seat = SeatLocator::seatFor($sessions, $date, $subject['shift'] ?? 1);

            $total   = $subject['total_marks']   ?? $subject['max_marks']  ?? $examTotal;
            $passing = $subject['passing_marks'] ?? $subject['pass_marks'] ?? $examPassing;

            return [
                'subject_id'          => $subjectId,
                'subject_name'        => $subject['subject_name'] ?? 'General',
                'subject_code'        => $subjectCode,
                'exam_date'           => $date,
                'exam_date_formatted' => $date ? Carbon::parse($date)->format('d M, Y') : null,
                'exam_day'            => $date ? Carbon::parse($date)->format('l') : null,
                'exam_time'           => $time,
                'exam_time_formatted' => $time ? Carbon::parse($time)->format('h:i A') : null,
                'exam_duration'       => $subject['exam_duration'] ?? '3 Hours',
                'total_marks'         => $total   !== null ? (float) $total   : null,
                'passing_marks'       => $passing !== null ? (float) $passing : null,
                'status'              => $subject['status'] ?? 'eligible',
                // Seat for this paper's own session — a student can move rooms
                // between dates, so it is resolved per subject, not per card.
                'room_name'           => $seat['room'] ?? null,
                'seat_number'         => $seat['seat'] ?? null,
                'seating_label'       => $seat ? SeatLocator::label($seat['room'], $seat['seat']) : null,
            ];
        })->values();

        // A school under two names: the name of the card's class (App\Support\SchoolBrand).
        $org = \App\Support\SchoolBrand::org($admitCard->organization, $admitCard->standard_id ?: $student->standard_id);

        return [
            'id'                   => $admitCard->id,
            'issued'               => true,
            'admit_card_number'    => $admitCard->admit_card_number,
            'issue_date'           => $admitCard->issue_date?->format('Y-m-d'),
            'issue_date_formatted' => $admitCard->issue_date?->format('d M, Y'),
            'status'               => $admitCard->status,
            'pdf_url'              => url("/api/v1/exams/{$exam->id}/admit-card/pdf"),

            'exam' => [
                'id'             => $exam->id,
                'name'           => $exam->exam_name,
                'academic_year'  => $exam->academic_year,
                'exam_type'      => $exam->exam_type,
                'term'           => $exam->term,
                'start_date'     => $exam->start_date?->format('Y-m-d'),
                'end_date'       => $exam->end_date?->format('Y-m-d'),
                'status'         => $examStatus,
                'total_marks'    => $examTotal,
                'passing_marks'  => $examPassing,
                'total_subjects' => $subjects->count(),
            ],

            'subjects' => $subjects,

            'student' => [
                'full_name'        => $student->full_name,
                'admission_no'     => $student->admission_no,
                'roll_no'          => $student->roll_no,
                'roll_number'      => $admitCard->roll_number,
                'exam_roll_number' => $admitCard->exam_roll_number,
                'father_name'      => $admitCard->father_name ?: $student->father_name,
                'mother_name'      => $admitCard->mother_name ?: $student->mother_name,
                'image_url'        => $student->image ? Storage::url($student->image) : ($student->user->image ?? null),
                'class'            => trim(($student->standard->name ?? '') . (($student->section->name ?? '') ? ' - ' . $student->section->name : '')),
            ],

            'exam_center' => [
                'name'           => $admitCard->exam_center,
                'address'        => $admitCard->exam_center_address,
                'reporting_time' => $admitCard->reporting_time ? Carbon::parse($admitCard->reporting_time)->format('h:i A') : null,
                'seat_number'    => $admitCard->seat_number,
                'room_number'    => $admitCard->room_number,
                'seating_label'  => $admitCard->seating_label ?? null,
            ],

            'organization' => [
                'name'     => $org->name ?? null,
                'address'  => $org->address ?? null,
                'phone'    => $org->phone ?? ($org->mobile_number ?? null),
                'email'    => $org->email ?? null,
                'logo_url' => $org->logo ?? null,
            ],

            'exam_rules' => [
                'allowed_items'        => $admitCard->allowed_items ?? [],
                'prohibited_items'     => $admitCard->prohibited_items ?? [],
                'general_instructions' => $admitCard->instructions,
            ],
        ];
    }

    /**
     * Hang the seating plan on the card: `seating_sessions` maps "date|shift"
     * to the room/seat for that paper, so the PDF prints the right seat against
     * each subject. `seating_label` stays as the card-wide fallback.
     */
    private function attachSeating(AdmitCard $admitCard): void
    {
        // The schedule as the datesheet has it now, not as it was at issue.
        AdmitCardSchedule::refresh([$admitCard]);

        $sessions = app(SeatLocator::class)->forExam(
            (int) $admitCard->organization_id,
            (int) $admitCard->exam_id,
            [$admitCard->studentDetail?->user_id, $admitCard->student_detail_id],
        );

        $mine = $sessions[(int) $admitCard->studentDetail?->user_id]
            ?? $sessions[(int) $admitCard->student_detail_id]
            ?? [];

        $admitCard->seating_sessions = $mine;

        $first = $mine ? reset($mine) : null;
        $admitCard->seating_label = $first
            ? SeatLocator::label($first['room'], $first['seat'])
            : SeatLocator::label($admitCard->room_number, $admitCard->seat_number);
    }
}
