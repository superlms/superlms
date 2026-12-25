<?php

namespace App\Livewire\Admin;

use App\Models\Student\Chapter;
use App\Models\Student\CoSubject;
use App\Models\Student\Topic;
use App\Models\Student\Subject;
use App\Models\Student\Standard;
use App\Models\Student\Section;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;
use WireUi\Traits\WireUiActions;

class Syllabus extends Component
{
    use WireUiActions, WithPagination;

    // ─── Tabs ────────────────────────────────────────────────────────────
    public string $activeTab = 'view';

    // ─── Chapter Modal (add + edit unified) ──────────────────────────────
    public $openChapterModal   = false;
    public $chapterStandardId  = '';
    public $chapterSectionId   = '';
    public $chapterSubjectId   = '';
    public $chapterSections    = [];
    public $chapterSubjects    = [];
    public $chapterRows        = []; // [{id, name, order}]  id=null → new
    public array $deletedChapterIds = [];

    // ─── Topic Modal (add + edit unified) ────────────────────────────────
    public $openTopicModal    = false;
    public $topicStandardId   = '';
    public $topicSectionId    = '';
    public $topicSubjectId    = '';
    public $topicChapterId    = '';
    public $topicSections     = [];
    public $topicSubjects     = [];
    public $topicChapters     = [];
    public $topicRows         = []; // [{id, name, order}]  id=null → new
    public array $deletedTopicIds = [];

    // ─── Topic quick actions (view / edit / delete from the listing) ─────
    public bool   $showTopicView   = false;
    public array  $topicViewData   = [];
    public bool   $showTopicEdit   = false;
    public ?int   $editTopicId     = null;
    public string $editTopicName   = '';
    public bool   $showTopicDelete = false;
    public ?int   $deleteTopicId   = null;

    // ─── Filters ─────────────────────────────────────────────────────────
    public string $search         = '';
    public string $filterStandard = '';
    public string $filterSection  = '';
    public string $filterSubject  = '';
    public $filterSections        = [];
    public $filterSubjectsList    = [];
    public int    $perPage        = 15;

    // ─── Lookup data ─────────────────────────────────────────────────────
    public $standards = [];

    // ─── Stats ───────────────────────────────────────────────────────────
    public $totalStandards = 0;
    public $totalSubjects  = 0;
    public $totalChapters  = 0;
    public $totalTopics    = 0;

    // ─── Expanded state (Alpine) — which subject cards are opened via View ─
    public array $expandedSubjects = [];

    protected $queryString = [
        'search'         => ['except' => '', 'history' => false],
        'filterStandard' => ['except' => '', 'history' => false],
        'filterSection'  => ['except' => '', 'history' => false],
        'filterSubject'  => ['except' => '', 'history' => false],
        'activeTab'      => ['except' => 'view'],
    ];

    public function mount(): void
    {
        $org = Auth::user()->organization_id;
        $this->standards = Standard::where('organization_id', $org)->where('is_active', true)->inClassOrder()->get();
        $this->loadStats();

        // Filters come back from the URL (refresh, back): fill their lists too.
        if ($this->filterStandard) {
            $this->filterSections = Section::where('standard_id', $this->filterStandard)->where('is_active', true)->get();
            $this->loadFilterSubjects();
        }
    }

    private function loadStats(): void
    {
        $org = Auth::user()->organization_id;
        $this->totalStandards = $this->standards->count();
        $this->totalSubjects  = Subject::where('organization_id', $org)->where('is_active', true)->count();
        $this->totalChapters  = Chapter::where('organization_id', $org)->count();
        $this->totalTopics    = Topic::where('organization_id', $org)->count();
    }

    public function showTab(string $tab): void
    {
        $this->activeTab = $tab;
        $this->resetPage();
    }

    // ─── Filter handlers ─────────────────────────────────────────────────
    public function updatedSearch(): void
    {
        $this->resetPage();
    }
    public function updatedFilterSubject(): void
    {
        $this->resetPage();
    }

    public function updatedFilterStandard(): void
    {
        $this->resetPage();
        $this->filterSection      = '';
        $this->filterSubject      = '';
        $this->filterSections     = $this->filterStandard
            ? Section::where('standard_id', $this->filterStandard)->where('is_active', true)->get() : [];
        $this->loadFilterSubjects();
    }

    public function updatedFilterSection(): void
    {
        $this->resetPage();
        $this->filterSubject = '';
        $this->loadFilterSubjects();
    }

    private function loadFilterSubjects(): void
    {
        if (!$this->filterStandard) {
            $this->filterSubjectsList = [];
            return;
        }
        $org = Auth::user()->organization_id;
        $query = Subject::where('organization_id', $org)->where('is_active', true);

        $query->taughtIn($this->filterStandard, $this->filterSection ?: null);

        $this->filterSubjectsList = $query->orderBy('id')->get();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'filterStandard', 'filterSection', 'filterSubject']);
        $this->filterSections    = [];
        $this->filterSubjectsList = [];
        $this->resetPage();
    }

    // ═══════════════════════════════════════════════════════════════════════
    //  CHAPTER MODAL
    // ═══════════════════════════════════════════════════════════════════════

    /** Header "Add Chapter" — blank form; existing chapters appear once a subject is picked. */
    public function onAddChapter(): void
    {
        $this->resetChapterForm();
        $this->openChapterModal = true;
    }

    /**
     * Subject-card "Edit"/"Delete" — open the chapter manager preloaded for that subject,
     * with its existing chapters as editable rows (edit inline, add more, or remove).
     */
    public function onManageChapters($subjectId): void
    {
        $this->resetChapterForm();
        $this->chapterStandardId = (string) $this->filterStandard;
        $this->chapterSections   = $this->chapterStandardId
            ? Section::where('standard_id', $this->chapterStandardId)->where('is_active', true)->get() : [];
        $this->chapterSectionId  = (string) $this->filterSection;
        $this->loadChapterSubjects();
        $this->chapterSubjectId  = (string) $subjectId;
        $this->loadChapterRowsFromExisting();
        $this->openChapterModal  = true;
    }

    public function closeChapterModal(): void
    {
        $this->openChapterModal = false;
        $this->resetChapterForm();
    }

    private function resetChapterForm(): void
    {
        $this->reset(['chapterStandardId', 'chapterSectionId', 'chapterSubjectId', 'chapterRows', 'deletedChapterIds']);
        $this->chapterSections = [];
        $this->chapterSubjects = [];
    }

    public function updatedChapterStandardId(): void
    {
        $this->chapterSectionId   = '';
        $this->chapterSubjectId   = '';
        $this->chapterRows        = [];
        $this->deletedChapterIds  = [];
        $this->chapterSections    = $this->chapterStandardId
            ? Section::where('standard_id', $this->chapterStandardId)->where('is_active', true)->get() : [];
        $this->loadChapterSubjects();
    }

    public function updatedChapterSectionId(): void
    {
        $this->chapterSubjectId  = '';
        $this->chapterRows       = [];
        $this->deletedChapterIds = [];
        $this->loadChapterSubjects();
    }

    public function updatedChapterSubjectId(): void
    {
        $this->loadChapterRowsFromExisting();
    }

    private function loadChapterSubjects(): void
    {
        if (!$this->chapterStandardId) {
            $this->chapterSubjects = [];
            return;
        }
        $org   = Auth::user()->organization_id;
        $query = Subject::where('organization_id', $org)->where('is_active', true);

        $query->taughtIn($this->chapterStandardId, $this->chapterSectionId ?: null);
        $this->chapterSubjects = $query->orderBy('id')->get();
    }

    /** Load the subject's existing chapters as editable rows (empty when none). */
    private function loadChapterRowsFromExisting(): void
    {
        $this->chapterRows       = [];
        $this->deletedChapterIds = [];
        if (!$this->chapterSubjectId) return;

        $org = Auth::user()->organization_id;
        [$subjectId, $coId] = CoSubject::parse($this->chapterSubjectId);
        Chapter::where('organization_id', $org)
            ->where('subject_id', $subjectId)
            // The main subject's own, or the co-subject's.
            ->when(CoSubject::ready(), fn ($q) => $q->where('co_subject_id', $coId))
            ->orderBy('order')
            ->get()
            ->each(function ($ch) {
                $this->chapterRows[] = [
                    'id'    => $ch->id,
                    'name'  => $ch->name,
                    'order' => $ch->order,
                ];
            });
    }

    public function addChapterRow(): void
    {
        $maxOrder = collect($this->chapterRows)->max('order') ?? 0;
        $this->chapterRows[] = ['id' => null, 'name' => '', 'order' => $maxOrder + 1];
    }

    public function removeChapterRow($index): void
    {
        $row = $this->chapterRows[$index] ?? null;
        if ($row && !empty($row['id'])) {
            $this->deletedChapterIds[] = (int) $row['id'];
        }
        unset($this->chapterRows[$index]);
        $this->chapterRows = array_values($this->chapterRows);

        // The numbers close up behind it: a chapter taken off from the middle
        // moves every later number down by one (7, 8, 9 → 6, 7, 8), unless
        // another row still carries the number that went.
        $gone = $row !== null && is_numeric($row['order'] ?? null) ? (int) $row['order'] : null;
        if ($gone === null) {
            return;
        }
        foreach ($this->chapterRows as $other) {
            if (is_numeric($other['order'] ?? null) && (int) $other['order'] === $gone) {
                return;
            }
        }
        foreach ($this->chapterRows as $i => $other) {
            if (is_numeric($other['order'] ?? null) && (int) $other['order'] > $gone) {
                $this->chapterRows[$i]['order'] = (int) $other['order'] - 1;
            }
        }
    }

    public function onSaveChapters(): void
    {
        if (!$this->chapterStandardId || !$this->chapterSubjectId) {
            $this->notification()->error('Please select class and subject.');
            return;
        }
        if (empty($this->chapterRows) && empty($this->deletedChapterIds)) {
            $this->notification()->error('Please add at least one chapter.');
            return;
        }

        foreach ($this->chapterRows as $i => $row) {
            if (empty(trim($row['name'] ?? ''))) {
                $this->notification()->error('Chapter ' . ($i + 1) . ': Name is required.');
                return;
            }
        }

        $org = Auth::user()->organization_id;
        // "12" is a subject, "12-5" its co-subject 5 (its own syllabus).
        [$subjectId, $coId] = CoSubject::parse($this->chapterSubjectId);
        if ($coId && !CoSubject::of([$subjectId])->where('organization_id', $org)->contains('id', $coId)) {
            $this->notification()->error('Co-subject not found!', 'It may have been removed. Please pick the subject again.');
            return;
        }
        // The subject's chapters as they were, so its teachers hear what changed.
        $push = app(\App\Services\TeacherPushNotifier::class);
        $before = $push->outlineSnapshot((int) $org, $subjectId);

        try {
            DB::beginTransaction();

            // Removed existing chapters (staged via the row × buttons) — drop their topics too.
            if (!empty($this->deletedChapterIds)) {
                $ids = array_unique($this->deletedChapterIds);
                Topic::whereIn('chapter_id', $ids)->where('organization_id', $org)->delete();
                Chapter::whereIn('id', $ids)->where('organization_id', $org)->delete();
            }

            $created = 0;
            $updated = 0;
            foreach ($this->chapterRows as $row) {
                if (!empty($row['id'])) {
                    Chapter::where('id', $row['id'])->where('organization_id', $org)->update([
                        'name'  => trim($row['name']),
                        'order' => (int) ($row['order'] ?? 1),
                    ]);
                    $updated++;
                } else {
                    Chapter::create([
                        'organization_id' => $org,
                        'standard_id'     => $this->chapterStandardId,
                        // No section = the whole class: 0, the column's default (it takes no NULL).
                        'section_id'      => $this->chapterSectionId ?: 0,
                        'subject_id'      => $subjectId,
                        'user_id'         => Auth::id(),
                        'name'            => trim($row['name']),
                        'order'           => (int) ($row['order'] ?? 1),
                        'is_published'    => true,
                    ] + ($coId ? ['co_subject_id' => $coId] : []));
                    $created++;
                }
            }
            DB::commit();
            $push->outlineSaved($before);

            $deleted = count(array_unique($this->deletedChapterIds));
            $this->notification()->success(
                'Chapters saved!',
                trim(($created ? "{$created} added. " : '') . ($updated ? "{$updated} updated. " : '') . ($deleted ? "{$deleted} deleted." : '')) ?: 'No changes.'
            );
            $this->closeChapterModal();
            $this->loadStats();
            $this->resetPage();
        } catch (\Exception $e) {
            DB::rollBack();
            $this->notification()->error('Error: ' . $e->getMessage());
            logger()->error('Chapter save error: ' . $e->getMessage());
        }
    }

    // ═══════════════════════════════════════════════════════════════════════
    //  TOPIC MODAL
    // ═══════════════════════════════════════════════════════════════════════

    public function onAddTopic(): void
    {
        $this->resetTopicForm();
        $this->openTopicModal = true;
    }

    public function closeTopicModal(): void
    {
        $this->openTopicModal = false;
        $this->resetTopicForm();
    }

    private function resetTopicForm(): void
    {
        $this->reset(['topicStandardId', 'topicSectionId', 'topicSubjectId', 'topicChapterId', 'topicRows', 'deletedTopicIds']);
        $this->topicSections = [];
        $this->topicSubjects = [];
        $this->topicChapters = [];
    }

    public function updatedTopicStandardId(): void
    {
        $this->topicSectionId = '';
        $this->topicSubjectId = '';
        $this->topicChapterId = '';
        $this->topicSections  = $this->topicStandardId
            ? Section::where('standard_id', $this->topicStandardId)->where('is_active', true)->get() : [];
        $this->loadTopicSubjects();
        $this->topicChapters = [];
    }

    public function updatedTopicSectionId(): void
    {
        $this->topicSubjectId = '';
        $this->topicChapterId = '';
        $this->loadTopicSubjects();
        $this->topicChapters = [];
    }

    private function loadTopicSubjects(): void
    {
        if (!$this->topicStandardId) {
            $this->topicSubjects = [];
            return;
        }
        $org   = Auth::user()->organization_id;
        $query = Subject::where('organization_id', $org)->where('is_active', true);

        $query->taughtIn($this->topicStandardId, $this->topicSectionId ?: null);
        $this->topicSubjects = $query->orderBy('id')->get();
    }

    public function updatedTopicSubjectId(): void
    {
        $this->topicChapterId = '';
        $this->topicChapters  = $this->topicSubjectId
            ? Chapter::where('subject_id', $this->topicSubjectId)
            ->where('organization_id', Auth::user()->organization_id)
            ->orderBy('order')->get()
            : [];
    }

    /** When a chapter is chosen, preload its existing topics as editable rows. */
    public function updatedTopicChapterId(): void
    {
        $this->loadTopicRowsFromExisting();
        if (empty($this->topicRows)) {
            $this->addTopicRow();
        }
    }

    private function loadTopicRowsFromExisting(): void
    {
        $this->topicRows       = [];
        $this->deletedTopicIds = [];
        if (!$this->topicChapterId) return;

        $org = Auth::user()->organization_id;
        Topic::where('organization_id', $org)
            ->where('chapter_id', $this->topicChapterId)
            ->orderBy('order')
            ->orderBy('id')
            ->get()
            ->each(function ($t) {
                $this->topicRows[] = [
                    'id'    => $t->id,
                    'name'  => $t->topic_name,
                    'order' => $t->order ?: (count($this->topicRows) + 1),
                ];
            });
    }

    public function addTopicRow(): void
    {
        $maxOrder = collect($this->topicRows)->max('order') ?? 0;
        $this->topicRows[] = ['id' => null, 'name' => '', 'order' => $maxOrder + 1];
    }

    public function removeTopicRow($index): void
    {
        $row = $this->topicRows[$index] ?? null;
        if ($row && !empty($row['id'])) {
            $this->deletedTopicIds[] = (int) $row['id'];
        }
        unset($this->topicRows[$index]);
        $this->topicRows = array_values($this->topicRows);
    }

    public function onSaveTopics(): void
    {
        if (!$this->topicStandardId || !$this->topicSubjectId || !$this->topicChapterId) {
            $this->notification()->error('Please select class, subject and chapter.');
            return;
        }
        if (empty($this->topicRows) && empty($this->deletedTopicIds)) {
            $this->notification()->error('Please add at least one topic.');
            return;
        }

        foreach ($this->topicRows as $i => $row) {
            if (empty(trim($row['name'] ?? ''))) {
                $this->notification()->error('Topic ' . ($i + 1) . ': Name is required.');
                return;
            }
        }

        $org = Auth::user()->organization_id;
        $push = app(\App\Services\TeacherPushNotifier::class);
        $before = $push->outlineSnapshotOfChapter((int) $this->topicChapterId);

        try {
            DB::beginTransaction();

            if (!empty($this->deletedTopicIds)) {
                Topic::whereIn('id', array_unique($this->deletedTopicIds))
                    ->where('organization_id', $org)->delete();
            }

            $created = 0;
            $updated = 0;
            foreach ($this->topicRows as $row) {
                if (!empty($row['id'])) {
                    Topic::where('id', $row['id'])->where('organization_id', $org)->update([
                        'topic_name' => trim($row['name']),
                        'order'      => (int) ($row['order'] ?? 1),
                    ]);
                    $updated++;
                } else {
                    Topic::create([
                        'organization_id' => $org,
                        'chapter_id'      => $this->topicChapterId,
                        'topic_name'      => trim($row['name']),
                        'order'           => (int) ($row['order'] ?? 1),
                    ]);
                    $created++;
                }
            }
            DB::commit();
            $push->outlineSaved($before);

            $deleted = count(array_unique($this->deletedTopicIds));
            $this->notification()->success(
                'Topics saved!',
                trim(($created ? "{$created} added. " : '') . ($updated ? "{$updated} updated. " : '') . ($deleted ? "{$deleted} deleted." : '')) ?: 'No changes.'
            );
            $this->closeTopicModal();
            $this->loadStats();
            $this->resetPage();
        } catch (\Exception $e) {
            DB::rollBack();
            $this->notification()->error('Error: ' . $e->getMessage());
            logger()->error('Topic save error: ' . $e->getMessage());
        }
    }

    // ─── View expand (subject cards) ─────────────────────────────────────
    public function toggleSubject(int $id): void
    {
        $this->expandedSubjects = in_array($id, $this->expandedSubjects)
            ? array_values(array_diff($this->expandedSubjects, [$id]))
            : array_merge($this->expandedSubjects, [$id]);
    }

    /** Subject-card "View" — ensure the card is expanded to show all chapters. */
    public function onViewSubject(int $id): void
    {
        if (!in_array($id, $this->expandedSubjects)) {
            $this->expandedSubjects[] = $id;
        }
    }

    // ─── Topic view / edit / delete (inline from the listing) ────────────
    public function onViewTopic(int $id): void
    {
        // The class / section / subject all hang off the chapter, and a topic is
        // meaningless without them — load the whole chain in one go.
        $topic = Topic::with(['chapter.standard', 'chapter.section', 'chapter.subject'])
            ->where('organization_id', Auth::user()->organization_id)->find($id);
        if (!$topic) return;

        $chapter = $topic->chapter;
        $class   = $chapter?->standard?->name;
        $section = $chapter?->section?->name;

        $this->topicViewData = [
            'name'    => $topic->topic_name,
            'class'   => $class ?: '—',
            'section' => $section ?: 'All sections',
            'subject' => $chapter?->subject?->name ?: '—',
            'chapter' => $chapter?->name ?: '—',
            'order'   => $topic->order,
            // One line that places the topic: Class 5 / A · Maths · Chapter 3
            'path'    => implode(' · ', array_filter([
                $class ? $class . ($section ? ' / ' . $section : '') : null,
                $chapter?->subject?->name,
                $chapter?->name,
            ])),
        ];
        $this->showTopicView = true;
    }

    public function closeTopicView(): void
    {
        $this->showTopicView = false;
        $this->topicViewData = [];
    }

    public function onEditTopic(int $id): void
    {
        $topic = Topic::where('organization_id', Auth::user()->organization_id)->find($id);
        if (!$topic) return;

        $this->editTopicId   = $topic->id;
        $this->editTopicName = $topic->topic_name;
        $this->showTopicEdit = true;
    }

    public function closeTopicEdit(): void
    {
        $this->showTopicEdit = false;
        $this->editTopicId   = null;
        $this->editTopicName = '';
    }

    public function onUpdateTopic(): void
    {
        if (!$this->editTopicId || !trim($this->editTopicName)) {
            $this->notification()->error('Topic name is required.');
            return;
        }
        $push = app(\App\Services\TeacherPushNotifier::class);
        $before = $push->outlineSnapshotOfChapter((int) Topic::whereKey($this->editTopicId)->value('chapter_id'));
        Topic::where('id', $this->editTopicId)
            ->where('organization_id', Auth::user()->organization_id)
            ->update(['topic_name' => trim($this->editTopicName)]);
        $push->outlineSaved($before);
        $this->notification()->success('Topic updated!');
        $this->closeTopicEdit();
    }

    public function onDeleteTopic(int $id): void
    {
        $this->deleteTopicId   = $id;
        $this->showTopicDelete = true;
    }

    public function cancelTopicDelete(): void
    {
        $this->showTopicDelete = false;
        $this->deleteTopicId   = null;
    }

    public function confirmTopicDelete(): void
    {
        if ($this->deleteTopicId) {
            $push = app(\App\Services\TeacherPushNotifier::class);
            $before = $push->outlineSnapshotOfChapter((int) Topic::whereKey($this->deleteTopicId)->value('chapter_id'));
            Topic::where('id', $this->deleteTopicId)
                ->where('organization_id', Auth::user()->organization_id)
                ->delete();
            $push->outlineSaved($before);
            $this->notification()->success('Topic deleted!');
            $this->loadStats();
        }
        $this->cancelTopicDelete();
    }

    // ─── Render ──────────────────────────────────────────────────────────
    public function render()
    {
        // Syllabus view is gated: require class + subject (section optional).
        if (!$this->filterStandard || !$this->filterSubject) {
            $empty = new \Illuminate\Pagination\LengthAwarePaginator(
                collect(), 0, $this->perPage, 1,
                ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath()]
            );
            return view('livewire.admin.syllabus', ['subjects' => $empty, 'coSubjects' => $this->coSubjectsListed(), 'pickedCo' => null]);
        }

        $org = Auth::user()->organization_id;
        [$subjectId, $pickedCo] = CoSubject::parse($this->filterSubject);

        $subjects = Subject::with([
            'chapters' => fn($q) => $q->where('organization_id', $org)->inOutline()->with([
                'topics' => fn($tq) => $tq->orderBy('id')
            ]),
            'standards:id,name',
        ])
            ->where('organization_id', $org)
            ->where('is_active', true)
            ->when($this->search, function ($q) {
                $term = '%' . $this->search . '%';
                $q->where(
                    fn($q) => $q->where('name', 'like', $term)
                        ->orWhereHas(
                            'chapters',
                            fn($cq) => $cq->where('name', 'like', $term)
                                ->orWhereHas('topics', fn($tq) => $tq->where('topic_name', 'like', $term))
                        )
                );
            })
            // Only this class's (or section's) own subjects — see Subject::taughtIn.
            ->taughtIn($this->filterStandard, $this->filterSection ?: null)
            ->where('id', $subjectId)
            ->orderBy('id')
            ->paginate($this->perPage);

        return view('livewire.admin.syllabus', compact('subjects', 'pickedCo') + ['coSubjects' => $this->coSubjectsListed()]);
    }

    /** The co-subjects of the subjects in the filter's and the form's lists, by subject. */
    private function coSubjectsListed()
    {
        return CoSubject::of(collect($this->filterSubjectsList)->merge($this->chapterSubjects)->pluck('id'))->groupBy('subject_id');
    }
}
