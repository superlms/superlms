<?php

namespace App\Livewire\SuperAdmin\Concerns;

use App\Models\SuperAdmin\SuperAdminEmployee;
use App\Models\SuperAdmin\SuperAdminSalaryChange;
use App\Models\SuperAdmin\SuperAdminSalaryPayment;
use App\Support\AcademicYear;
use App\Support\StaffPayroll;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Payroll → Payout: an increment or decrement of someone's salary, from a month on. */
trait ChangesSalaries
{
    public bool   $showRaise = false;
    public string $rsKind    = 'increment';     // increment | decrement
    public string $rsBy      = 'amount';        // amount | percent
    public        $rsValue   = '';
    public string $rsFrom    = '';
    public string $rsNote    = '';

    public function openRaise(int $empId): void
    {
        if (!StaffPayroll::changesReady() || !SuperAdminEmployee::whereKey($empId)->exists()) {
            return;
        }
        $this->closePayoutPanels();
        $this->poEmpId = $empId;
        $this->poMonth = $this->payoutMonth;
        $this->reset(['rsKind', 'rsBy', 'rsValue', 'rsNote']);
        $months       = $this->raiseMonths();
        $this->rsFrom = isset($months[$this->payoutMonth]) ? $this->payoutMonth : now()->format('Y-m');
        $this->showRaise = true;
    }

    /** The salary it comes to, or null while there is no amount. */
    private function raisedSalary(float $salary): ?float
    {
        if (!is_numeric($this->rsValue) || (float) $this->rsValue <= 0) {
            return null;
        }
        $by = $this->rsBy === 'percent' ? $salary * (float) $this->rsValue / 100 : (float) $this->rsValue;

        return round($this->rsKind === 'decrement' ? $salary - $by : $salary + $by);
    }

    /**
     * The months it can start from: this session's, up to the running one, not
     * before the last change, and not a month already paid or one before it.
     *
     * @return array<string, string>
     */
    private function raiseMonths(): array
    {
        $now  = now()->format('Y-m');
        $last = SuperAdminSalaryChange::where('super_admin_employee_id', $this->poEmpId)->max('from_month');
        $paid = SuperAdminSalaryPayment::where('super_admin_employee_id', $this->poEmpId)->where('status', 'paid')->where('month', '<', $now)->max('month');
        $from = max(
            AcademicYear::start()->format('Y-m'),
            (string) $last,
            $paid ? Carbon::parse($paid . '-01')->addMonthNoOverflow()->format('Y-m') : '',
        );

        $out = [];
        for ($m = now()->startOfMonth(); $m->format('Y-m') >= $from; $m->subMonthNoOverflow()) {
            $out[$m->format('Y-m')] = $m->format('F Y');
        }

        return $out;
    }

    public function saveRaise(): void
    {
        $this->validate([
            'rsKind'  => 'required|in:increment,decrement',
            'rsBy'    => 'required|in:amount,percent',
            'rsValue' => 'required|numeric|min:0.01|max:99999999',
            'rsFrom'  => 'required|in:' . implode(',', array_keys($this->raiseMonths())),
            'rsNote'  => 'nullable|string|max:255',
        ], [], ['rsValue' => $this->rsBy === 'percent' ? 'percent' : 'amount', 'rsFrom' => 'month', 'rsNote' => 'reason']);

        $done = DB::transaction(function () {
            $emp = SuperAdminEmployee::whereKey($this->poEmpId)->lockForUpdate()->first();
            $old = (float) $emp?->salary;
            $new = $emp ? $this->raisedSalary($old) : null;
            if ($new === null || $new === $old || $new < 1 || $new > 99999999) {
                return null;
            }
            SuperAdminSalaryChange::create([
                'super_admin_employee_id' => $emp->id,
                'from_month'              => $this->rsFrom,
                'old_salary'              => $old,
                'new_salary'              => $new,
                'note'                    => trim($this->rsNote) ?: null,
                'changed_by'              => Auth::user()->name ?? null,
            ]);
            $emp->update(['salary' => $new]);
            $this->letGoFrom($emp->id, $this->rsFrom);

            return [$emp->name, $new];
        });
        if (!$done) {
            $this->addError('rsValue', 'This does not give a salary.');
            return;
        }

        $this->closePayoutPanels();
        $this->notification()->success('Salary changed', $done[0] . ': ₹' . number_format($done[1], 0) . ' a month from ' . Carbon::parse($this->rsFrom . '-01')->format('F Y') . '.');
    }

    /** The last change taken back: the salary before it returns. */
    public function undoRaise(int $id): void
    {
        $change = SuperAdminSalaryChange::find($id);
        $emp    = $change ? SuperAdminEmployee::find($change->super_admin_employee_id) : null;
        $last   = $change ? SuperAdminSalaryChange::where('super_admin_employee_id', $change->super_admin_employee_id)->max('id') : null;
        if (!$emp || $last != $id || (float) $emp->salary !== (float) $change->new_salary) {
            $this->notification()->error('Cannot undo', 'The salary was changed again after this.');
            return;
        }
        DB::transaction(function () use ($change, $emp) {
            // What was paid on the new salary keeps its figures.
            foreach (SuperAdminSalaryPayment::where('super_admin_employee_id', $emp->id)->where('status', 'paid')->where('month', '>=', $change->from_month)->distinct()->pluck('month') as $ym) {
                StaffPayroll::fix($emp, $ym);
            }
            $emp->update(['salary' => $change->old_salary]);
            $change->delete();
            $this->letGoFrom($emp->id, $change->from_month);
        });
        $this->notification()->success('Taken back', $emp->name . ' is on ₹' . number_format((float) $emp->salary, 0) . ' a month again.');
    }

    /** Slips made but not paid, from that month on, are worked out afresh. */
    private function letGoFrom(int $empId, string $from): void
    {
        $paid = SuperAdminSalaryPayment::where('super_admin_employee_id', $empId)->where('status', 'paid')->pluck('month')->all();
        \App\Models\SuperAdmin\SuperAdminPayslip::where('super_admin_employee_id', $empId)->where('month', '>=', $from)->whereNotIn('month', $paid)->delete();
    }

    private function raiseView(): array
    {
        $emp = $this->showRaise ? SuperAdminEmployee::find($this->poEmpId) : null;

        return [
            'rsEmp'     => $emp,
            'rsMonths'  => $emp ? $this->raiseMonths() : [],
            'rsNew'     => $emp ? $this->raisedSalary((float) $emp->salary) : null,
            'rsHistory' => $emp ? SuperAdminSalaryChange::where('super_admin_employee_id', $emp->id)->latest('id')->get() : collect(),
        ];
    }
}
