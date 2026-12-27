<?php

namespace App\Livewire\Admin;

use App\Models\Admin\AdminEmployee;
use App\Models\Admin\EmployeeIdCard;
use App\Models\Admin\IdCardGenerationSetting;
use App\Models\Admin\StudentIdCard;
use App\Models\Admin\TeacherIdCard;
use App\Models\Student\StudentDetail;
use App\Models\Teacher\TeacherDetail;
use App\Services\IdCardService;
use App\Support\IdCardExport;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;
use WireUi\Traits\WireUiActions;

class IdCard extends Component
{
    use WithPagination, WireUiActions;

    // Active tab / listing type
    public $cardType = 'student'; // student | teacher | employee

    // Filters
    public $search = '';
    public $standardFilter = '';
    public $sectionFilter  = '';
    public $statusFilter   = '';
    /** '' both, 'issued' (holds an active card) or 'not_issued' (holds none) — as the header counts them. */
    public $issueFilter    = '';
    /** Rows a page: fixed at 100 (the filter bar no longer offers a choice). */
    public $perPage = 100;

    // Generate flow
    public $showGenerateModal = false;
    public $genType = 'student';
    public $genStandardIds = [];
    public $genExpiryDate = '';

    // Edit
    public $showEditModal = false;
    public $cardId;
    public $editExpiryDate;
    public $editStatus = 'active';

    // View
    public $showViewModal = false;
    public $viewCard = null;
    public $viewType = 'student';

    // Delete
    public $showDeleteModal = false;

    // Export — the data (with photos) as a spreadsheet, columns picked and
    // ordered here (App\Support\IdCardExport)
    public bool $showExportPanel = false;
    public string $exportType    = '';        // '' until whose data is picked
    /** The classes picked (ids); none = every class. */
    public array $exportStandards = [];
    /** A section, only while one class is picked. */
    public $exportSection        = '';
    /** The students ticked in the classes picked (ids); none = all of them. */
    public array $exportStudents = [];
    public string $exportWhich   = 'all';   // all | issued | not_issued
    /** Active, inactive or both (IdCardExport::STATUS); '' until picked — step 2, before anything else. */
    public string $exportStatus  = '';
    /** With or without the photos (IdCardExport::PHOTOS); '' until picked — step 3. */
    public string $exportPhotos  = '';
    public string $exportFormat  = 'xlsx';  // xlsx | zip
    /** The sheet's columns, first to last. */
    public array $exportColumns  = [];

    public function updatedStandardFilter() { $this->sectionFilter = ''; $this->resetPage(); }
    public function updatedSectionFilter()  { $this->resetPage(); }
    public function updatedStatusFilter()   { $this->resetPage(); }
    public function updatedIssueFilter()    { $this->resetPage(); }
    public function updatedSearch()         { $this->resetPage(); }

    public function switchCardType($type)
    {
        if (!in_array($type, IdCardService::TYPES, true)) {
            return;
        }
        $this->cardType = $type;
        $this->resetFilters();
    }

    private function service(): IdCardService
    {
        return app(IdCardService::class);
    }

    private function modelFor(string $type): string
    {
        return $this->service()->modelClassFor($type);
    }

    /**
     * The Employees tab's people: the staff who are not teachers — management,
     * employees and drivers. A teacher has a staff (payroll) row as well, but
     * teachers have a tab and a card of their own, so they are left out here.
     */
    private function staff(int $orgId)
    {
        return AdminEmployee::where('organization_id', $orgId)->where('type', '!=', 'teacher');
    }

    /* ───────────────────────── Analytics ───────────────────────── */

    public function getAnalyticsProperty(): array
    {
        $orgId = Auth::user()->organization_id;

        switch ($this->cardType) {
            case 'student':
                $total  = StudentDetail::where('organization_id', $orgId)->count();
                // Only cards of students still here: deleting a student leaves
                // their card behind, and counting it made Issued exceed Total.
                $issued = StudentIdCard::where('organization_id', $orgId)->where('status', 'active')
                    ->whereIn('student_detail_id', StudentDetail::where('organization_id', $orgId)->select('id'))
                    ->distinct('student_detail_id')->count('student_detail_id');
                break;
            case 'teacher':
                $total  = TeacherDetail::where('organization_id', $orgId)->count();
                $issued = TeacherIdCard::where('organization_id', $orgId)->where('status', 'active')
                    ->whereIn('teacher_detail_id', TeacherDetail::where('organization_id', $orgId)->select('id'))
                    ->distinct('teacher_detail_id')->count('teacher_detail_id');
                break;
            default:
                $total  = $this->staff($orgId)->count();
                $issued = EmployeeIdCard::where('organization_id', $orgId)->where('status', 'active')
                    ->whereIn('admin_employee_id', $this->staff($orgId)->select('id'))
                    ->distinct('admin_employee_id')->count('admin_employee_id');
        }

        return [
            'total'     => $total,
            'issued'    => $issued,
            'remaining' => max(0, $total - $issued),
        ];
    }

    /* ───────────────────────── Generate ───────────────────────── */

    public function openGenerate()
    {
        $this->genType = $this->cardType;
        $this->genStandardIds = [];
        // Cards run to the end of the session: 31 March.
        $this->genExpiryDate = \App\Support\AcademicYear::end()->format('Y-m-d');
        $this->resetValidation();
        $this->showGenerateModal = true;
    }

    public function closeGenerate()
    {
        $this->showGenerateModal = false;
        $this->genStandardIds = [];
        $this->resetValidation();
    }

    public function updatedGenType()
    {
        $this->genStandardIds = [];
    }

    public function generateCards()
    {
        $this->validate([
            'genType'        => 'required|in:student,teacher,employee',
            'genExpiryDate'  => 'required|date|after:today',
            'genStandardIds' => 'array',
        ], [
            'genExpiryDate.after' => 'Expiry date must be in the future.',
        ]);

        try {
            $organization = Auth::user()->organization;
            if (!$organization) {
                throw new \Exception('Organization not found');
            }

            $standardIds = $this->genType === 'student' ? array_values(array_filter($this->genStandardIds)) : null;

            $result = $this->service()->generateForType(
                $organization,
                $this->genType,
                $this->genExpiryDate,
                $standardIds,
                Auth::id(),
                // QR codes only for so long — the rest are drawn when a card is opened.
                IdCardService::QR_SECONDS_PER_REQUEST,
            );

            // Once any cards are issued for this type, switch on the daily
            // auto-generation for late joiners and remember the expiry to reuse.
            IdCardGenerationSetting::updateOrCreate(
                ['organization_id' => $organization->id, 'type' => $this->genType],
                ['auto_enabled' => true, 'expiry_date' => $this->genExpiryDate],
            );

            $this->closeGenerate();
            $this->cardType = $this->genType;
            $this->resetPage();

            if ($result['generated'] > 0) {
                $this->notification()->success(
                    $title = 'Success!',
                    $description = "Generated {$result['generated']} ID card(s)."
                );
            } else {
                $this->notification()->info(
                    $title = 'Nothing to generate',
                    $description = 'All selected ' . $this->genType . 's already have an active ID card.'
                );
            }

            if (!empty($result['errors'])) {
                $this->notification()->warning(
                    $title = 'Some errors occurred',
                    $description = implode('<br>', array_slice($result['errors'], 0, 5))
                );
            }
        } catch (\Throwable $e) {
            $this->notification()->error(
                $title = 'Error!',
                $description = 'Failed to generate cards: ' . $e->getMessage()
            );
        }
    }

    /* ───────────────────────── View ───────────────────────── */

    public function showCard($id)
    {
        $orgId = Auth::user()->organization_id;
        $type = $this->cardType;

        if ($type === 'student') {
            $card = StudentIdCard::with(['studentDetail.user', 'studentDetail.standard', 'studentDetail.section', 'organization'])
                ->where('organization_id', $orgId)->find($id);
            $person = $card?->studentDetail;
        } elseif ($type === 'teacher') {
            $card = TeacherIdCard::with(['teacherDetail.user', 'teacherDetail.assignedClasses.standard', 'teacherDetail.assignedClasses.section', 'organization'])
                ->where('organization_id', $orgId)->find($id);
            $person = $card?->teacherDetail;
        } else {
            $card = EmployeeIdCard::with(['adminEmployee.teacherDetail.user', 'organization'])
                ->where('organization_id', $orgId)->find($id);
            $person = $card?->adminEmployee;
        }

        if (!$card) {
            $this->notification()->error($title = 'Error!', $description = 'Card not found!');
            return;
        }

        if (!$card->qr_code && $person) {
            $qr = $this->service()->generateQrCode($card, $person, $card->organization, $type);
            if ($qr) {
                $card->update(['qr_code' => $qr]);
            }
        }

        $this->viewCard = $card;
        $this->viewType = $type;
        $this->showViewModal = true;
    }

    public function closeViewModal()
    {
        $this->showViewModal = false;
        $this->viewCard = null;
    }

    /* ───────────────────────── Edit (expiry / status) ───────────────────────── */

    public function editCard($id)
    {
        $model = $this->modelFor($this->cardType);
        $card = $model::where('organization_id', Auth::user()->organization_id)->find($id);

        if (!$card) {
            $this->notification()->error($title = 'Error!', $description = 'Card not found!');
            return;
        }

        $this->cardId = $card->id;
        $this->editExpiryDate = optional($card->expiry_date)->format('Y-m-d');
        $this->editStatus = $card->status;
        $this->resetValidation();
        $this->showEditModal = true;
    }

    public function saveEdit()
    {
        $this->validate([
            'editExpiryDate' => 'required|date',
            'editStatus'     => 'required|in:active,inactive',
        ]);

        $model = $this->modelFor($this->cardType);
        $card = $model::where('organization_id', Auth::user()->organization_id)->find($this->cardId);

        if ($card) {
            $card->update([
                'expiry_date' => $this->editExpiryDate,
                'status'      => $this->editStatus,
            ]);
            $this->notification()->success($title = 'Saved!', $description = 'ID card updated.');
        }

        $this->closeEditModal();
    }

    public function closeEditModal()
    {
        $this->showEditModal = false;
        $this->cardId = null;
        $this->resetValidation();
    }

    /* ───────────────────────── Delete ───────────────────────── */

    public function confirmDelete($id)
    {
        $this->cardId = $id;
        $this->showDeleteModal = true;
    }

    public function closeDeleteModal()
    {
        $this->showDeleteModal = false;
        $this->cardId = null;
    }

    public function deleteCard()
    {
        try {
            $model = $this->modelFor($this->cardType);
            $card = $model::where('organization_id', Auth::user()->organization_id)->find($this->cardId);

            if ($card) {
                $card->delete();
                $this->notification()->success($title = 'Deleted!', $description = 'ID card deleted successfully!');
            }
        } catch (\Throwable $e) {
            $this->notification()->error($title = 'Error!', $description = 'Failed to delete card: ' . $e->getMessage());
        } finally {
            $this->closeDeleteModal();
        }
    }

    /* ───────────────────────── Export ───────────────────────── */

    /**
     * The header's Export, a step at a time: whose data (students, teachers,
     * management & staff), then Active or Inactive, then with or without the
     * photos; its filters and its columns — as this school last left them —
     * and Download come once all three are picked.
     */
    public function openExport(): void
    {
        $this->exportType      = '';
        $this->exportStandards = [];
        $this->exportSection   = '';
        $this->exportStudents  = [];
        $this->exportWhich     = 'all';
        $this->exportStatus    = '';
        $this->exportPhotos    = '';
        $this->exportFormat    = 'xlsx';
        $this->exportColumns   = [];
        $this->showExportPanel = true;
    }

    /** Whose data, Active / Inactive and with / without photos are all picked. */
    public function exportReady(): bool
    {
        return in_array($this->exportType, IdCardExport::TYPES, true)
            && in_array($this->exportStatus, IdCardExport::STATUS, true)
            && in_array($this->exportPhotos, IdCardExport::PHOTOS, true);
    }

    /** The columns as the file will have them: without photos, no Photo column (it stays in the pick for next time). */
    private function shownExportColumns(): array
    {
        return $this->exportPhotos === 'without'
            ? array_values(array_diff($this->exportColumns, ['photo']))
            : $this->exportColumns;
    }

    public function closeExport(): void
    {
        $this->showExportPanel = false;
    }

    public function updatedExportType(): void
    {
        $this->exportStudents = [];
        if (!in_array($this->exportType, IdCardExport::TYPES, true)) {
            $this->exportType    = '';
            $this->exportColumns = [];
            return;
        }
        // A student export starts on the class (and section) the list is filtered to.
        $this->exportStandards = $this->exportType === 'student' && filled($this->standardFilter) ? [(string) $this->standardFilter] : [];
        $this->exportSection   = $this->exportType === 'student' ? (string) $this->sectionFilter : '';
        $this->exportWhich     = 'all';
        $this->exportColumns   = IdCardExport::savedColumns((int) Auth::user()->organization_id, $this->exportType);
    }

    /** A class ticked or unticked: the section goes, as it belongs to one class. */
    public function updatedExportStandards(): void
    {
        $this->exportStandards = array_map('strval', IdCardExport::standardIds($this->exportStandards));
        $this->exportSection   = '';
        $this->keepListedStudents();
    }

    /** "All classes": nothing ticked. */
    public function clearExportStandards(): void
    {
        $this->exportStandards = [];
        $this->exportSection   = '';
        $this->exportStudents  = [];
    }

    public function updatedExportSection(): void
    {
        $this->keepListedStudents();
    }

    public function updatedExportStudents(): void
    {
        $this->keepListedStudents();
    }

    /** "All" in the students' list: nothing ticked. */
    public function clearExportStudents(): void
    {
        $this->exportStudents = [];
    }

    /** The students to tick from: those the other filters leave, once a class is picked. */
    private function exportStudentList(): \Illuminate\Support\Collection
    {
        $classes = $this->exportClassIds();
        if (!$classes || !$this->exportReady()) {
            return collect();
        }

        return IdCardExport::students((int) Auth::user()->organization_id, $classes,
            count($classes) === 1 && $this->exportSection ? (int) $this->exportSection : null,
            $this->exportWhich, $this->exportStatus, $this->exportPhotos);
    }

    /** A filter changed: a tick on a student no longer in the list goes. */
    private function keepListedStudents(): void
    {
        if ($this->exportStudents) {
            $listed = $this->exportStudentList()->pluck('id')->all();
            $this->exportStudents = array_map('strval', array_values(array_intersect(IdCardExport::standardIds($this->exportStudents), $listed)));
        }
    }

    public function updatedExportWhich(): void
    {
        if (!in_array($this->exportWhich, IdCardExport::WHICH, true)) {
            $this->exportWhich = 'all';
        }
        $this->keepListedStudents();
    }

    public function updatedExportStatus(): void
    {
        if (!in_array($this->exportStatus, IdCardExport::STATUS, true)) {
            $this->exportStatus = '';
        }
        $this->keepListedStudents();
    }

    /** Without photos there is nothing for the zip to carry: the plain Excel. */
    public function updatedExportPhotos(): void
    {
        if (!in_array($this->exportPhotos, IdCardExport::PHOTOS, true)) {
            $this->exportPhotos = '';
        }
        if ($this->exportPhotos === 'without') {
            $this->exportFormat = 'xlsx';
        }
        $this->keepListedStudents();
    }

    public function updatedExportFormat(): void
    {
        $this->exportFormat = $this->exportFormat === 'zip' && $this->exportPhotos !== 'without' ? 'zip' : 'xlsx';
    }

    public function removeExportColumn(string $key): void
    {
        $this->setExportColumns(array_values(array_diff($this->exportColumns, [$key])));
    }

    /**
     * ↑ / ↓ beside a column: one place earlier or later among the columns
     * shown — without photos it steps over the hidden Photo column.
     */
    public function moveExportColumn(string $key, int $by): void
    {
        $shown = $this->shownExportColumns();
        $from  = array_search($key, $shown, true);
        if ($from === false) {
            return;
        }
        $to = max(0, min(count($shown) - 1, $from + $by));
        if ($to === $from) {
            return;
        }
        // Taken out, then put just before (moving up) or after (moving down) the one whose place it takes.
        $cols = array_values(array_diff($this->exportColumns, [$key]));
        $at   = array_search($shown[$to], $cols, true);
        array_splice($cols, $by > 0 ? $at + 1 : $at, 0, [$key]);
        $this->setExportColumns($cols);
    }

    /** A column dragged onto another's place (its place among the columns shown). */
    public function dropExportColumn(string $key, int $to): void
    {
        $from = array_search($key, $this->shownExportColumns(), true);
        if ($from === false) {
            return;
        }
        $this->moveExportColumn($key, $to - $from);
    }

    public function resetExportColumns(): void
    {
        if ($this->exportType !== '') {
            $this->setExportColumns(IdCardExport::defaults($this->exportType));
        }
    }

    /** The order is kept as it changes, so the next export opens on it. */
    private function setExportColumns(array $columns): void
    {
        if (!in_array($this->exportType, IdCardExport::TYPES, true)) {
            return;
        }
        $this->exportColumns = IdCardExport::clean($this->exportType, $columns);
        IdCardExport::saveColumns((int) Auth::user()->organization_id, $this->exportType, $this->exportColumns);
    }

    /** The classes picked, as ids (students only). */
    private function exportClassIds(): array
    {
        return $this->exportType === 'student' ? IdCardExport::standardIds($this->exportStandards) : [];
    }

    /**
     * Where the panel starts the file for what is picked. The panel then steps
     * it along a few seconds at a time (IdCardExportController), so a whole
     * school's photos never run into the gateway's time limit.
     */
    private function exportStartUrl(): string
    {
        $classes = $this->exportClassIds();

        return route('admin.id-card.export.start', array_filter([
            'organization' => Auth::user()->organization_id,
            'type'         => $this->exportType,
            'cols'         => implode(',', $this->shownExportColumns()),
            'class'        => implode(',', $classes),
            'section'      => count($classes) === 1 ? $this->exportSection : null,
            'which'        => $this->exportWhich,
            'status'       => $this->exportStatus,
            'photos'       => $this->exportPhotos,
            'format'       => $this->exportPhotos === 'without' ? 'xlsx' : $this->exportFormat,
        ], fn ($v) => $v !== null && $v !== ''));
    }

    /** What the panel shows: the fields, the columns the file will have, and how many people. */
    private function exportViewData(int $orgId): array
    {
        if (!$this->exportReady()) {
            // Whose data, Active / Inactive or with / without photos not picked yet: nothing to count or list.
            return ['exportFields' => [], 'exportShown' => [], 'exportCount' => 0, 'exportSections' => collect(), 'exportStudentList' => collect(), 'exportStartUrl' => ''];
        }

        $classes   = $this->exportClassIds();
        $oneClass  = count($classes) === 1 ? $classes[0] : null;
        $sectionId = $oneClass && $this->exportSection ? (int) $this->exportSection : null;

        return [
            'exportFields'   => IdCardExport::fields($this->exportType),
            'exportShown'    => $this->shownExportColumns(),
            // As the file will have them: With Photo / Without Photo narrow it too.
            'exportCount'    => IdCardExport::count($orgId, $this->exportType, $classes, $sectionId, $this->exportWhich, $this->exportStatus, $this->exportPhotos,
                $classes && $this->exportStudents ? IdCardExport::standardIds($this->exportStudents) : null),
            'exportStudentList' => $this->exportStudentList(),
            'exportSections' => $oneClass
                ? \App\Models\Student\Section::where('standard_id', $oneClass)->orderBy('id')->get(['id', 'name'])
                : collect(),
            'exportStartUrl' => $this->exportStartUrl(),
        ];
    }

    public function resetFilters()
    {
        $this->reset(['search', 'standardFilter', 'sectionFilter', 'statusFilter', 'issueFilter']);
        $this->resetPage();
    }

    /* ───────────────────────── Render ───────────────────────── */

    /**
     * Students are listed a class at a time. A school has hundreds of them and
     * the whole roll is never the answer to anything, so the table waits until
     * a class is picked. Teachers and employees are few enough to just list.
     */
    public function awaitingClass(): bool
    {
        // Issued / Not issued works on its own too: it lists the whole school.
        return $this->cardType === 'student' && blank($this->standardFilter) && blank($this->issueFilter);
    }

    /** Not issued lists people (without an active card), not cards. */
    public function listingPeople(): bool
    {
        return $this->issueFilter === 'not_issued';
    }

    /**
     * Everyone of this tab's kind who holds no active card — the header's
     * "Remaining" — narrowed by the search and, for students, class and section.
     */
    private function peopleWithoutCard(int $orgId)
    {
        $like = '%' . $this->search . '%';

        if ($this->cardType === 'student') {
            return StudentDetail::with(['user', 'standard', 'section'])
                ->where('organization_id', $orgId)
                ->whereNotIn('id', StudentIdCard::where('organization_id', $orgId)->where('status', 'active')->select('student_detail_id'))
                ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                    ->where('full_name', 'like', $like)
                    ->orWhere('admission_no', 'like', $like)
                    ->orWhere('email', 'like', $like)))
                ->when($this->standardFilter, fn ($q) => $q->where('standard_id', $this->standardFilter))
                ->when($this->sectionFilter, fn ($q) => $q->where('section_id', $this->sectionFilter))
                ->orderBy('full_name')
                ->orderBy('id');
        }

        if ($this->cardType === 'teacher') {
            return TeacherDetail::with('user')
                ->where('organization_id', $orgId)
                ->whereNotIn('id', TeacherIdCard::where('organization_id', $orgId)->where('status', 'active')->select('teacher_detail_id'))
                ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                    ->where('employee_id', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like))))
                ->orderBy(\App\Models\User::select('name')->whereColumn('users.id', 'teacher_details.user_id')->limit(1))
                ->orderBy('id');
        }

        return $this->staff($orgId)
            ->whereNotIn('id', EmployeeIdCard::where('organization_id', $orgId)->where('status', 'active')->select('admin_employee_id'))
            ->when($this->search, fn ($q) => $q->where(fn ($w) => $w
                ->where('name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('mobile', 'like', $like)
                ->orWhere('designation', 'like', $like)))
            ->orderBy('name')
            ->orderBy('id');
    }

    public function render()
    {
        $orgId = Auth::user()->organization_id;
        // The Export panel's own figures, only while it is open.
        $export = $this->showExportPanel ? $this->exportViewData((int) $orgId) : [];

        if ($this->awaitingClass()) {
            return view('livewire.admin.id-card', [
                'cards'     => new \Illuminate\Pagination\LengthAwarePaginator(
                    [], 0, $this->perPage, 1,
                    ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath()]
                ),
                'standards' => \App\Models\Student\Standard::where('organization_id', $orgId)
                    ->where('is_active', true)->inClassOrder()->get(['id', 'name']),
                'sections'  => collect(),
            ] + $export);
        }

        $standards = \App\Models\Student\Standard::where('organization_id', $orgId)
            ->where('is_active', true)->inClassOrder()->get(['id', 'name']);
        $sections = $this->standardFilter
            ? \App\Models\Student\Section::where('standard_id', $this->standardFilter)->orderBy('id')->get(['id', 'name'])
            : collect();

        if ($this->listingPeople()) {
            return view('livewire.admin.id-card', [
                'cards'     => $this->peopleWithoutCard($orgId)->paginate($this->perPage),
                'standards' => $standards,
                'sections'  => $sections,
            ] + $export);
        }

        if ($this->cardType === 'student') {
            $query = StudentIdCard::with(['studentDetail.user', 'studentDetail.standard', 'studentDetail.section', 'organization'])
                ->where('organization_id', $orgId);

            if ($this->search) {
                $query->where(function ($q) {
                    $q->where('card_number', 'like', '%' . $this->search . '%')
                        ->orWhereHas('studentDetail', function ($q2) {
                            $q2->where('full_name', 'like', '%' . $this->search . '%')
                                ->orWhere('admission_no', 'like', '%' . $this->search . '%')
                                ->orWhere('email', 'like', '%' . $this->search . '%');
                        });
                });
            }
            if ($this->standardFilter) {
                $query->whereHas('studentDetail', fn($q) => $q->where('standard_id', $this->standardFilter));
            }
            if ($this->sectionFilter) {
                $query->whereHas('studentDetail', fn($q) => $q->where('section_id', $this->sectionFilter));
            }
        } elseif ($this->cardType === 'teacher') {
            $query = TeacherIdCard::with(['teacherDetail.user', 'organization'])
                ->where('organization_id', $orgId);

            if ($this->search) {
                $query->where(function ($q) {
                    $q->where('card_number', 'like', '%' . $this->search . '%')
                        ->orWhereHas('teacherDetail', function ($q2) {
                            $q2->where('employee_id', 'like', '%' . $this->search . '%')
                                ->orWhere('phone', 'like', '%' . $this->search . '%')
                                ->orWhereHas('user', function ($q3) {
                                    $q3->where('name', 'like', '%' . $this->search . '%')
                                        ->orWhere('email', 'like', '%' . $this->search . '%');
                                });
                        });
                });
            }
        } else {
            // Teachers' staff rows carry employee cards too; those are not listed
            // here (a card whose holder was deleted still is, as on the other tabs).
            $query = EmployeeIdCard::with(['adminEmployee', 'organization'])
                ->where('organization_id', $orgId)
                ->whereNotIn('admin_employee_id', AdminEmployee::where('organization_id', $orgId)->where('type', 'teacher')->select('id'));

            if ($this->search) {
                $query->where(function ($q) {
                    $q->where('card_number', 'like', '%' . $this->search . '%')
                        ->orWhereHas('adminEmployee', function ($q2) {
                            $q2->where('name', 'like', '%' . $this->search . '%')
                                ->orWhere('email', 'like', '%' . $this->search . '%')
                                ->orWhere('mobile', 'like', '%' . $this->search . '%')
                                ->orWhere('designation', 'like', '%' . $this->search . '%');
                        });
                });
            }
        }

        if ($this->statusFilter) {
            $query->where('status', $this->statusFilter);
        }

        // Issued: the active cards of people still here — what the header counts.
        if ($this->issueFilter === 'issued') {
            $query->where('status', 'active');
            match ($this->cardType) {
                'student' => $query->whereIn('student_detail_id', StudentDetail::where('organization_id', $orgId)->select('id')),
                'teacher' => $query->whereIn('teacher_detail_id', TeacherDetail::where('organization_id', $orgId)->select('id')),
                default   => $query->whereIn('admin_employee_id', $this->staff($orgId)->select('id')),
            };
        }

        // A to Z by the holder's name, on every tab.
        $holderName = match ($this->cardType) {
            'student' => StudentDetail::select('full_name')
                ->whereColumn('student_details.id', 'student_id_cards.student_detail_id')->limit(1),
            'teacher' => \App\Models\User::select('users.name')
                ->join('teacher_details', 'teacher_details.user_id', '=', 'users.id')
                ->whereColumn('teacher_details.id', 'teacher_id_cards.teacher_detail_id')->limit(1),
            default   => AdminEmployee::select('name')
                ->whereColumn('admin_employees.id', 'employee_id_cards.admin_employee_id')->limit(1),
        };
        $cards = $query->orderBy($holderName)->orderBy('id')->paginate($this->perPage);

        return view('livewire.admin.id-card', [
            'cards'     => $cards,
            'standards' => $standards,
            'sections'  => $sections,
        ] + $export);
    }
}
