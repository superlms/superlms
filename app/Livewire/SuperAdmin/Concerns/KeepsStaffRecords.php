<?php

namespace App\Livewire\SuperAdmin\Concerns;

use App\Livewire\Concerns\PicksManyDocuments;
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
    use PicksManyDocuments;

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
    public bool   $showDocPanel = false;
    public ?int   $renameDocId = null;
    public string $renameDocTitle = '';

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

    public function updatedDocEmpId(): void
    {
        $this->closeDocPanel();
    }

    public function clearDocFilters(): void
    {
        $this->reset(['docType', 'docEmpId']);
        $this->closeDocPanel();
    }

    public function openDocPanel(): void
    {
        if ($this->docEmpId !== '' && StaffPayroll::docsReady() && SuperAdminEmployee::whereKey((int) $this->docEmpId)->exists()) {
            $this->closeDocPanel();
            $this->showDocPanel = true;
        }
    }

    public function closeDocPanel(): void
    {
        $this->showDocPanel = false;
        $this->renameDocId  = null;
        $this->resetManyDocs();
        $this->resetValidation();
    }

    /** Each file picked becomes a document of its own, under its title. */
    public function saveStaffDocs(): void
    {
        $emp = SuperAdminEmployee::find((int) $this->docEmpId);
        if (!$emp || !StaffPayroll::docsReady()) {
            $this->closeDocPanel();
            return;
        }
        $this->validate($this->manyDocsRules(), $this->manyDocsMessages());

        $saved = 0;
        foreach ($this->docFiles as $i => $file) {
            try {
                // Not storeDoc(): that makes the file public, and these are a person's own papers.
                $key = $file->store('superadmin/payroll/documents/' . $emp->id, 's3');
                if (!$key || !Storage::disk('s3')->exists($key)) {
                    throw new \RuntimeException('the file could not be stored');
                }
                SuperAdminEmployeeDocument::create([
                    'super_admin_employee_id' => $emp->id,
                    'title'                   => trim($this->docTitles[$i]),
                    'file_path'               => $key,
                    'file_name'               => Str::limit($file->getClientOriginalName(), 250, ''),
                    'file_size'               => (int) $file->getSize(),
                    'mime_type'               => $file->getMimeType(),
                    'uploaded_by'             => Auth::id() ?: null,
                ]);
                $this->forgetDoc($i);
                $saved++;
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $this->docFiles  = array_values($this->docFiles);
        $this->docTitles = array_values($this->docTitles);
        if ($this->docFiles) {
            $this->addError('docFiles', count($this->docFiles) . ' not saved — they are still here, try again.');
            return;
        }
        $this->closeDocPanel();
        $this->notification()->success($saved === 1 ? 'Document added' : $saved . ' documents added', 'Kept for ' . $emp->name . '.');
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

    public function startRenameDoc(int $id): void
    {
        $doc = SuperAdminEmployeeDocument::find($id);
        $this->renameDocId    = $doc?->id;
        $this->renameDocTitle = (string) $doc?->title;
        $this->resetValidation();
    }

    public function saveRenameDoc(): void
    {
        $this->validate(['renameDocTitle' => 'required|string|max:255'], [], ['renameDocTitle' => 'title']);
        SuperAdminEmployeeDocument::whereKey($this->renameDocId)->update(['title' => trim($this->renameDocTitle)]);
        $this->renameDocId = null;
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
        $out = ['stats' => null, 'nowPay' => [], 'attNow' => [], 'monthDays' => null, 'docPeople' => collect(), 'docEmp' => null, 'docs' => collect(), 'docCounts' => collect()];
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
            $out['docEmp'] = $this->docEmpId !== '' ? $all->firstWhere('id', (int) $this->docEmpId) : null;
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
