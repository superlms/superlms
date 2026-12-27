<?php

namespace App\Livewire\SuperAdmin\Concerns;

use App\Models\SuperAdmin\SuperAdminAttendance;
use App\Models\SuperAdmin\SuperAdminEmployee;
use App\Models\SuperAdmin\SuperAdminEmployeeDocument;
use App\Support\StaffPayroll;
use App\Support\StaffPayrollAnalytics;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Super Admin → Payroll, 2026-12-26 (second ask): the salary's split made on
 * the employee's View, the Documents tab, and what the Analytics tab, the
 * cards and a month's own screen need.
 */
trait KeepsStaffRecords
{
    /** The split's usual heads: column => [name, kind]. */
    public const SPLIT = [
        'hra'               => ['HRA', 'earning'],
        'conveyance'        => ['Conveyance', 'earning'],
        'special_allowance' => ['Special Allowance', 'earning'],
        'pf'                => ['Provident Fund (PF)', 'deduction'],
        'professional_tax'  => ['Professional Tax', 'deduction'],
        'tds'               => ['TDS (Income Tax)', 'deduction'],
    ];

    /** The View panel's split: column => amount, and the employee's own heads. */
    public array $split     = [];
    public array $splitMore = [];       // [['kind', 'label', 'amount'], …]

    // ─── Documents tab ────────────────────────────────────────────────────────
    public string $docType     = '';
    public string $docEmpId    = '';
    public string $docPanel    = '';        // the slide-in: '' | view | add | edit
    public ?int   $docPanelEmp = null;
    public array  $docRows      = [];       // Add: [['id' => 1, 'title' => ''], …], a document each
    public array  $docRowFiles  = [];       // row id => its file
    public ?int   $editDocId    = null;
    public string $editDocTitle = '';
    public        $editDocFile  = null;     // a new file in the old one's place (optional)

    private const MAX_DOC_ROWS = 20;

    // ─── The salary's split ───────────────────────────────────────────────────

    private function fillSplit(SuperAdminEmployee $emp): void
    {
        $this->split = [];
        foreach (array_keys(self::SPLIT) as $col) {
            $this->split[$col] = (float) $emp->$col > 0 ? (string) (float) $emp->$col : '';
        }
        $this->splitMore = array_map(
            fn ($x) => ['kind' => $x['kind'], 'label' => $x['label'], 'amount' => (string) (float) $x['amount']],
            StaffPayroll::ownHeads($emp)
        );
        $this->resetValidation();
    }

    public function addSplitHead(string $kind): void
    {
        if (count($this->splitMore) < 12) {
            $this->splitMore[] = ['kind' => $kind === 'deduction' ? 'deduction' : 'earning', 'label' => '', 'amount' => ''];
        }
    }

    public function removeSplitHead(int $i): void
    {
        unset($this->splitMore[$i]);
        $this->splitMore = array_values($this->splitMore);
        $this->resetValidation();
    }

    public function saveSplit(): void
    {
        $emp = $this->selectedEmployee ? SuperAdminEmployee::find($this->selectedEmployee->id) : null;
        if (!$emp || !StaffPayroll::splitReady()) {
            return;
        }

        $money = 'nullable|numeric|min:0|max:99999999';
        $rules = $names = [];
        foreach (self::SPLIT as $col => [$name]) {
            $rules["split.$col"] = $money;
            $names["split.$col"] = $name;
        }
        $this->validate($rules + [
            'splitMore'          => 'array|max:12',
            'splitMore.*.kind'   => 'required|in:earning,deduction',
            'splitMore.*.label'  => 'required|string|max:60',
            'splitMore.*.amount' => 'required|numeric|min:1|max:99999999',
        ], [], $names + ['splitMore.*.label' => 'name', 'splitMore.*.amount' => 'amount']);

        $sum  = ['earning' => 0.0, 'deduction' => 0.0];
        $cols = [];
        foreach (self::SPLIT as $col => [, $kind]) {
            $cols[$col] = (float) ($this->split[$col] ?? 0);
            $sum[$kind] += $cols[$col];
        }
        $own = [];
        foreach ($this->splitMore as $x) {
            $own[] = ['kind' => $x['kind'], 'label' => trim($x['label']), 'amount' => (float) $x['amount']];
            $sum[$x['kind']] += (float) $x['amount'];
        }
        if ($sum['earning'] > (float) $emp->salary) {
            $this->addError('split', 'The allowances come to ₹' . number_format($sum['earning'], 0) . ', more than the salary of ₹' . number_format((float) $emp->salary, 0) . '.');
            return;
        }

        $emp->update($cols + ['salary_split' => $own ?: null]);
        StaffPayroll::resplit($emp);
        $this->selectedEmployee = $emp->fresh();
        $this->fillSplit($this->selectedEmployee);
        $this->notification()->success('Salary split saved', 'The salary slip prints it from now on.');
    }

    // ─── Documents ────────────────────────────────────────────────────────────

    public function updatedDocType(): void
    {
        $this->docEmpId = '';
        $this->closeDocPanel();
    }

    public function clearDocFilters(): void
    {
        $this->reset(['docType', 'docEmpId']);
        $this->closeDocPanel();
    }

    /** The View slide-in of one employee's documents, or Add's with one empty row. */
    public function openDocPanel(int $empId, string $panel = 'view'): void
    {
        if (!StaffPayroll::docsReady() || !SuperAdminEmployee::whereKey($empId)->exists()) {
            return;
        }
        $this->closeDocPanel();
        $this->docPanel    = $panel === 'add' ? 'add' : 'view';
        $this->docPanelEmp = $empId;
        if ($this->docPanel === 'add') {
            $this->addDocRow();
        }
    }

    public function closeDocPanel(): void
    {
        $this->reset(['docPanel', 'docPanelEmp', 'docRows', 'docRowFiles', 'editDocId', 'editDocTitle', 'editDocFile']);
        $this->resetValidation();
    }

    /** The plus under the rows: one more document. */
    public function addDocRow(): void
    {
        if (count($this->docRows) < self::MAX_DOC_ROWS) {
            $this->docRows[] = ['id' => (int) max([0, ...array_column($this->docRows, 'id')]) + 1, 'title' => ''];
        }
    }

    public function removeDocRow(int $id): void
    {
        $this->docRows = array_values(array_filter($this->docRows, fn ($r) => (int) $r['id'] !== $id));
        unset($this->docRowFiles[$id]);
        $this->resetValidation();
        if (!$this->docRows) {
            $this->addDocRow();
        }
    }

    /** A file picked: too large is told at once; a row with no title takes the file's name. */
    public function updatedDocRowFiles($file, $key): void
    {
        $id = (int) $key;
        $this->resetErrorBag("docRowFiles.$id");
        if (!$file instanceof \Illuminate\Http\UploadedFile) {
            return;
        }
        if ($file->getSize() > 5 * 1024 * 1024) {
            unset($this->docRowFiles[$id]);
            $this->addError("docRowFiles.$id", 'This file is larger than 5 MB.');
            return;
        }
        foreach ($this->docRows as $i => $row) {
            if ((int) $row['id'] === $id && trim($row['title']) === '') {
                $name = str_replace(['_', '-', '.'], ' ', pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME));
                $this->docRows[$i]['title'] = Str::limit(Str::ucfirst(trim(preg_replace('/\s+/', ' ', $name))), 250, '');
                $this->resetErrorBag("docRows.$i.title");
            }
        }
    }

    /** Each row becomes a document of its own; a row left wholly empty is skipped. */
    public function saveStaffDocs(): void
    {
        $emp = SuperAdminEmployee::find($this->docPanelEmp);
        if (!$emp || $this->docPanel !== 'add' || !StaffPayroll::docsReady()) {
            $this->closeDocPanel();
            return;
        }

        $this->resetValidation();
        $full = array_filter($this->docRows, fn ($r) => trim($r['title']) !== '' || isset($this->docRowFiles[$r['id']]));
        if (!$full) {
            $this->addError('docRows', 'Add a title and its file.');
            return;
        }
        $rules = $names = [];
        foreach ($full as $i => $r) {
            $rules["docRows.$i.title"]        = 'required|string|max:255';
            $rules["docRowFiles.{$r['id']}"]  = 'required|file|max:5120';
            $names["docRows.$i.title"]        = 'title';
            $names["docRowFiles.{$r['id']}"]  = 'file';
        }
        $this->validate($rules, ['required' => 'The :attribute is needed.'], $names);

        $saved = $failed = 0;
        foreach ($full as $r) {
            $file = $this->docRowFiles[$r['id']];
            try {
                SuperAdminEmployeeDocument::create(['super_admin_employee_id' => $emp->id, 'title' => trim($r['title']), 'uploaded_by' => Auth::id() ?: null]
                    + $this->keepStaffFile($file, $emp->id));
                unset($this->docRowFiles[$r['id']]);
                $this->docRows = array_values(array_filter($this->docRows, fn ($x) => $x['id'] !== $r['id']));
                $saved++;
            } catch (\Throwable $e) {
                report($e);
                $failed++;
            }
        }
        if ($failed) {
            $this->addError('docRows', $failed . ' not saved. ' . ($failed === 1 ? 'It is' : 'They are') . ' still here, try again.');
            return;
        }

        $this->openDocPanel($emp->id);
        $this->notification()->success($saved === 1 ? 'Document added' : $saved . ' documents added', 'Kept for ' . $emp->name . '.');
    }

    /** Store a file privately (these are a person's own papers). @return array the document's file columns */
    private function keepStaffFile($file, int $empId): array
    {
        $key = $file->store('superadmin/payroll/documents/' . $empId, 's3');
        if (!$key || !Storage::disk('s3')->exists($key)) {
            throw new \RuntimeException('the file could not be stored');
        }

        return [
            'file_path' => $key,
            'file_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            'file_size' => (int) $file->getSize(),
            'mime_type' => $file->getMimeType(),
        ];
    }

    public function downloadStaffDoc(int $id)
    {
        $doc = SuperAdminEmployeeDocument::find($id);
        try {
            if ($doc) {
                return Storage::disk('s3')->download($doc->file_path, $doc->downloadName());
            }
        } catch (\Throwable $e) {
            report($e);
        }
        $this->notification()->error('Could not download', 'This document is not available.');

        return null;
    }

    public function editStaffDoc(int $id): void
    {
        $doc = SuperAdminEmployeeDocument::find($id);
        if ($doc) {
            $this->closeDocPanel();
            $this->docPanel     = 'edit';
            $this->docPanelEmp  = (int) $doc->super_admin_employee_id;
            $this->editDocId    = $doc->id;
            $this->editDocTitle = (string) $doc->title;
        }
    }

    public function saveStaffDoc(): void
    {
        $doc = SuperAdminEmployeeDocument::find($this->editDocId);
        if (!$doc) {
            $this->closeDocPanel();
            return;
        }
        $this->validate(['editDocTitle' => 'required|string|max:255', 'editDocFile' => 'nullable|file|max:5120'],
            ['editDocFile.max' => 'The file may be up to 5 MB.'], ['editDocTitle' => 'title', 'editDocFile' => 'file']);

        $old = null;
        $new = ['title' => trim($this->editDocTitle)];
        if ($this->editDocFile) {
            try {
                $new += $this->keepStaffFile($this->editDocFile, (int) $doc->super_admin_employee_id);
                $old  = $doc->file_path;
            } catch (\Throwable $e) {
                report($e);
                $this->addError('editDocFile', 'The file could not be saved. Try again.');
                return;
            }
        }
        $doc->update($new);
        $this->dropStaffFiles([$old]);
        $this->openDocPanel((int) $doc->super_admin_employee_id);
        $this->notification()->success('Document updated', $doc->title);
    }

    public function deleteStaffDoc(int $id): void
    {
        $doc = SuperAdminEmployeeDocument::find($id);
        if ($doc) {
            $this->dropStaffFiles([$doc->file_path]);
            $doc->delete();
            $this->notification()->success('Document deleted', $doc->title);
        }
    }

    /** The files of someone being deleted (their rows go with them). */
    private function dropStaffDocsOf(int $empId): void
    {
        if (StaffPayroll::docsReady()) {
            $docs = SuperAdminEmployeeDocument::where('super_admin_employee_id', $empId)->get();
            $this->dropStaffFiles($docs->pluck('file_path')->all());
            SuperAdminEmployeeDocument::whereKey($docs->modelKeys())->delete();
        }
    }

    private function dropStaffFiles(array $keys): void
    {
        foreach (array_filter($keys) as $key) {
            try {
                Storage::disk('s3')->delete($key);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    // ─── What the page needs ──────────────────────────────────────────────────

    private function recordsView($all, $salaryPerson): array
    {
        $out = ['stats' => null, 'nowPay' => [], 'attNow' => [], 'monthDays' => null, 'docPeople' => collect(), 'docList' => collect(), 'docEmp' => null, 'docs' => collect(), 'docCounts' => collect()];
        $now = now()->format('Y-m');

        if ($this->activeTab === 'analytics') {
            $out['stats'] = StaffPayrollAnalytics::build($all);
        }

        // Everyone's running month: on the cards, and in Salary Account before anyone is picked.
        if ($this->activeTab === 'employees' || ($this->activeTab === 'salary' && !$salaryPerson)) {
            foreach (StaffPayroll::figures($all, $now, $now) as $id => $months) {
                $out['nowPay'][$id] = StaffPayroll::soFar($months[$now]);
            }
        }

        // Attendance with nobody and no date picked: everyone's today.
        if ($this->activeTab === 'attendance' && $this->attEmpId === '' && $this->attendanceDate === '') {
            $out['attNow'] = $this->dayMarks(now()->toDateString(), $all);
        }

        if ($salaryPerson && StaffPayroll::isMonth($this->salaryMonthView)) {
            $out['monthDays'] = $this->monthDays($salaryPerson->id, $this->salaryMonthView);
        }

        if ($this->activeTab === 'documents' && StaffPayroll::docsReady()) {
            $out['docPeople'] = $all->when($this->docType !== '', fn ($c) => $c->where('type', $this->docType))->values();
            $out['docCounts'] = SuperAdminEmployeeDocument::selectRaw('super_admin_employee_id, COUNT(*) as n, MAX(created_at) as last')
                ->groupBy('super_admin_employee_id')->get()->keyBy('super_admin_employee_id');
            $out['docList'] = $this->docEmpId !== '' ? $out['docPeople']->where('id', (int) $this->docEmpId)->values() : $out['docPeople'];
            $out['docEmp'] = $this->docPanel !== '' ? $all->firstWhere('id', (int) $this->docPanelEmp) : null;
            if ($out['docEmp']) {
                $out['docs'] = SuperAdminEmployeeDocument::where('super_admin_employee_id', $out['docEmp']->id)->latest('id')->get();
            }
        }

        return $out;
    }

    /** A month's calendar for its own screen: the blank days before the 1st, then every day's mark. */
    private function monthDays(int $empId, string $ym): array
    {
        $first = Carbon::parse($ym . '-01');
        $marks = SuperAdminAttendance::where('super_admin_employee_id', $empId)
            ->whereDate('date', '>=', $first->toDateString())
            ->whereDate('date', '<=', $first->copy()->endOfMonth()->toDateString())
            ->get()->keyBy(fn ($r) => (int) Carbon::parse($r->date)->format('j'));

        $days = [];
        for ($n = 1; $n <= $first->daysInMonth; $n++) {
            $r = $marks->get($n);
            $days[$n] = ['status' => $r ? (string) $r->status : '', 'note' => (string) ($r->note ?? '')];
        }

        return ['lead' => (int) $first->dayOfWeek, 'days' => $days];
    }
}
