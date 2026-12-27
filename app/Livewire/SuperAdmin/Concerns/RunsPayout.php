<?php

namespace App\Livewire\SuperAdmin\Concerns;

use App\Models\SuperAdmin\StaffBiometricDevice;
use App\Models\SuperAdmin\SuperAdminEmployee;
use App\Models\SuperAdmin\SuperAdminSalaryAdjustment;
use App\Models\SuperAdmin\SuperAdminSalaryPayment;
use App\Support\AcademicYear;
use App\Support\Platform;
use App\Support\StaffBiometric;
use App\Support\StaffPayroll;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Super Admin → Payroll, the part that runs the month (2026-12-26): the Payout
 * tab (who is owed what, and by when), paying one or everyone, the month's
 * extra earnings and deductions, salary slips, the payments' own edit and
 * delete, the office's biometric machine, and the pay fields of the employee
 * form. The sums are App\Support\StaffPayroll's.
 */
trait RunsPayout
{
    use ChangesSalaries, PaysByRazorpay;

    // ─── Employee form: break-up, deductions, IDs ─────────────────────────────
    public $empHra = '';
    public $empConveyance = '';
    public $empSpecial = '';
    public $empPf = '';
    public $empPt = '';
    public $empTds = '';
    public string $empPan = '';
    public string $empUan = '';
    public $empBiometricNo = '';

    // ─── Payout tab ───────────────────────────────────────────────────────────
    public string $payoutMonth  = '';
    public string $payoutStatus = '';     // '' | due | paid
    public string $payoutType   = '';
    public string $payoutSearch = '';

    // Pay (or edit a payment): one person, one month.
    public bool   $showPayout   = false;
    public        $poEmpId      = null;
    public string $poMonth      = '';
    public        $poPaymentId  = null;
    public        $poAmount     = '';
    public string $poMode       = 'bank_transfer';
    public string $poDate       = '';
    public string $poRef        = '';
    public string $poBy         = '';
    public string $poRemark     = '';

    // Pay everyone still due.
    public bool  $showPayAll = false;
    public array $payAllIds  = [];

    // Extra earnings and deductions of a month.
    public bool   $showExtras = false;
    public string $exKind     = 'earning';
    public string $exLabel    = '';
    public        $exAmount   = '';

    // Payroll settings: the machine, its timings, the pay day.
    public bool   $showPaySettings = false;
    public string $bioSerial   = '';
    public string $bioName     = '';
    public string $setLate     = '';
    public string $setHalf     = '';
    public string $setIn       = '';
    public string $setOut      = '';
    public array  $setOffs     = ['0'];
    public        $setLeaves   = 1;
    public bool   $setAbsent   = true;
    public        $setPayDay   = 7;

    public const MODES = ['bank_transfer' => 'Bank Transfer', 'online' => 'UPI / Online', 'cash' => 'Cash', 'cheque' => 'Cheque'];

    public function mountRunsPayout(): void
    {
        $this->payoutMonth = now()->format('Y-m');
    }

    // ─── Employee form ────────────────────────────────────────────────────────

    private function fillPayFields(?SuperAdminEmployee $emp): void
    {
        if (!StaffBiometric::ready()) {
            return;
        }
        if (!$emp) {
            $this->empBiometricNo = (string) StaffBiometric::nextNumber();
            return;
        }
        $money = fn ($v) => (float) $v > 0 ? (string) (float) $v : '';
        $this->empHra         = $money($emp->hra);
        $this->empConveyance  = $money($emp->conveyance);
        $this->empSpecial     = $money($emp->special_allowance);
        $this->empPf          = $money($emp->pf);
        $this->empPt          = $money($emp->professional_tax);
        $this->empTds         = $money($emp->tds);
        $this->empPan         = (string) $emp->pan;
        $this->empUan         = (string) $emp->uan;
        $this->empBiometricNo = (string) $emp->biometric_no;
    }

    private function resetPayFields(): void
    {
        $this->reset(['empHra', 'empConveyance', 'empSpecial', 'empPf', 'empPt', 'empTds', 'empPan', 'empUan', 'empBiometricNo']);
    }

    private function payFieldRules(): array
    {
        if (!StaffBiometric::ready()) {
            return [];
        }
        $this->empPan = strtoupper(trim($this->empPan));
        $money = 'nullable|numeric|min:0|max:99999999';

        return [
            'empHra'         => $money,
            'empConveyance'  => $money,
            'empSpecial'     => $money,
            'empPf'          => $money,
            'empPt'          => $money,
            'empTds'         => $money,
            'empPan'         => 'nullable|regex:/^[A-Z]{5}\d{4}[A-Z]$/',
            'empUan'         => 'nullable|regex:/^\d{12}$/',
            'empBiometricNo' => ['nullable', 'integer', 'min:1', 'max:9999999', Rule::unique('super_admin_employees', 'biometric_no')->ignore($this->editEmpId)],
        ];
    }

    private function payFieldMessages(): array
    {
        return [
            'empPan.regex'          => 'Enter a valid PAN (e.g. ABCDE1234F).',
            'empUan.regex'          => 'UAN is 12 digits.',
            'empBiometricNo.unique' => 'Another employee has this machine number.',
        ];
    }

    private function payFieldNames(): array
    {
        return ['empHra' => 'HRA', 'empConveyance' => 'conveyance', 'empSpecial' => 'special allowance', 'empPf' => 'PF',
            'empPt' => 'professional tax', 'empTds' => 'TDS', 'empBiometricNo' => 'machine number'];
    }

    private function payFieldData(): array
    {
        if (!StaffBiometric::ready()) {
            return [];
        }

        $own = $this->editEmpId && ($e = SuperAdminEmployee::find($this->editEmpId))
            ? collect(StaffPayroll::ownHeads($e))->where('kind', 'earning')->sum('amount') : 0;
        if ((float) $this->empHra + (float) $this->empConveyance + (float) $this->empSpecial + $own > (float) $this->empSalary) {
            throw \Illuminate\Validation\ValidationException::withMessages(['empHra' => 'The allowances together cannot be more than the salary.']);
        }

        return [
            'hra'               => (float) $this->empHra,
            'conveyance'        => (float) $this->empConveyance,
            'special_allowance' => (float) $this->empSpecial,
            'pf'                => (float) $this->empPf,
            'professional_tax'  => (float) $this->empPt,
            'tds'               => (float) $this->empTds,
            'pan'               => $this->empPan ?: null,
            'uan'               => $this->empUan ?: null,
            'biometric_no'      => $this->empBiometricNo !== '' && $this->empBiometricNo !== null ? (int) $this->empBiometricNo : null,
        ];
    }

    /** The dot on a card: someone who left stays in the records, off the payouts. */
    public function toggleEmployee(int $id): void
    {
        $emp = SuperAdminEmployee::find($id);
        if ($emp) {
            $emp->update(['is_active' => !$emp->is_active]);
            $this->notification()->success($emp->name . ($emp->is_active ? ' is working' : ' is marked as left'), $emp->is_active ? '' : 'Not on the payouts any more. The records stay.');
        }
    }

    // ─── Payout tab ───────────────────────────────────────────────────────────

    public function closePayoutPanels(): void
    {
        $this->showPayout = $this->showPayAll = $this->showExtras = $this->showPaySettings = $this->showRaise = false;
        $this->poPaymentId = null;
        $this->closeRazorpay();
        $this->resetValidation();
    }

    public function updatedPayoutMonth(): void
    {
        if (!StaffPayroll::isMonth($this->payoutMonth) || $this->payoutMonth > now()->format('Y-m')) {
            $this->payoutMonth = now()->format('Y-m');
        }
    }

    /** The filters as they open: this month, everyone. */
    public function clearPayoutFilters(): void
    {
        $this->payoutMonth  = now()->format('Y-m');
        $this->payoutStatus = $this->payoutType = $this->payoutSearch = '';
    }

    public function shiftPayoutMonth(int $by): void
    {
        $this->payoutMonth = Carbon::parse($this->payoutMonth . '-01')->addMonthsNoOverflow($by <=> 0)->format('Y-m');
        $this->updatedPayoutMonth();
    }

    public function openPayoutMonth(string $month, string $status = ''): void
    {
        $this->activeTab    = 'payout';
        $this->payoutMonth  = $month;
        $this->payoutStatus = in_array($status, ['', 'due', 'paid'], true) ? $status : '';
        $this->updatedPayoutMonth();
    }

    /** This person's row of a month, or null when they are not on it. */
    private function payoutRow(int $empId, string $month): ?array
    {
        $emp = SuperAdminEmployee::whereKey($empId)->get();

        return $emp->isEmpty() || !StaffPayroll::isMonth($month) ? null : StaffPayroll::payout($emp, $month)->first();
    }

    // ─── Pay one ──────────────────────────────────────────────────────────────

    public function openPayout(int $empId, ?string $month = null): void
    {
        $month = $month ?: $this->payoutMonth;
        $row   = $month <= now()->format('Y-m') ? $this->payoutRow($empId, $month) : null;
        if (!$row) {
            return;
        }

        $this->closePayoutPanels();
        $this->poEmpId    = $empId;
        $this->poMonth    = $month;
        $this->poAmount   = $row['left'] > 0 ? (string) $row['left'] : '';
        $this->poMode     = $row['emp']->bank_account_no ? 'bank_transfer' : 'cash';
        $this->poDate     = now()->toDateString();
        $this->poRef      = $this->poRemark = '';
        $this->poBy       = (string) (Auth::user()->name ?? '');
        $this->showPayout = true;
    }

    public function editPayment(int $id): void
    {
        $p = SuperAdminSalaryPayment::find($id);
        if (!$p || $this->madeByRazorpay($id)) {
            return;
        }

        $this->closePayoutPanels();
        $this->poPaymentId = $p->id;
        $this->poEmpId     = $p->super_admin_employee_id;
        $this->poMonth     = $p->month;
        $this->poAmount    = (string) (float) $p->amount;
        $this->poMode      = $p->payment_mode ?: 'cash';
        $this->poDate      = $p->payment_date?->format('Y-m-d') ?? now()->toDateString();
        $this->poRef       = (string) $p->transaction_id;
        $this->poBy        = (string) $p->paid_by;
        $this->poRemark    = (string) $p->remark;
        $this->showPayout  = true;
    }

    private function paymentRules(): array
    {
        return [
            'poMode'   => 'required|in:' . implode(',', array_keys(self::MODES)),
            'poDate'   => 'required|date|before_or_equal:today',
            'poBy'     => 'required|string|max:255',
            'poRef'    => 'nullable|string|max:100',
            'poRemark' => 'nullable|string|max:500',
        ];
    }

    private const PAY_NAMES = ['poAmount' => 'amount', 'poMode' => 'mode', 'poDate' => 'date', 'poBy' => 'paid by', 'poRef' => 'reference', 'poRemark' => 'remark'];

    public function savePayout(): void
    {
        $this->validate(['poAmount' => 'required|numeric|min:1|max:99999999'] + $this->paymentRules(),
            ['poDate.before_or_equal' => 'The date cannot be after today.'], self::PAY_NAMES);

        $emp = SuperAdminEmployee::find($this->poEmpId);
        if (!$emp || !StaffPayroll::isMonth($this->poMonth)) {
            $this->closePayoutPanels();
            return;
        }

        if ($this->poPaymentId ? $this->madeByRazorpay((int) $this->poPaymentId) : $this->transferGoing($emp->id, $this->poMonth)) {
            return;
        }

        $values = [
            'amount'         => $this->poAmount,
            'payment_mode'   => $this->poMode,
            'paid_by'        => $this->poBy,
            'status'         => 'paid',
            'payment_date'   => $this->poDate,
            'transaction_id' => $this->poRef ?: null,
            'remark'         => $this->poRemark ?: null,
        ];
        if ($this->poPaymentId) {
            SuperAdminSalaryPayment::whereKey($this->poPaymentId)->first()?->update($values);
        } else {
            DB::transaction(function () use ($emp, $values) {
                SuperAdminSalaryPayment::create($values + ['super_admin_employee_id' => $emp->id, 'month' => $this->poMonth]);
                StaffPayroll::fix($emp, $this->poMonth);
            });
        }

        $edited = (bool) $this->poPaymentId;
        $amount = number_format((float) $this->poAmount, 0);
        $this->closePayoutPanels();
        $this->notification()->success($edited ? 'Payment updated' : 'Payment recorded', "₹{$amount} to {$emp->name}.");
    }

    public function deletePayment(int $id): void
    {
        $p = SuperAdminSalaryPayment::with('employee')->find($id);
        if ($p && !$this->madeByRazorpay($id)) {
            $p->delete();
            $this->notification()->success('Payment deleted', '₹' . number_format((float) $p->amount, 0) . ' to ' . ($p->employee?->name ?? 'staff') . ' is off Payroll and the Ledger.');
        }
    }

    // ─── Pay everyone due ─────────────────────────────────────────────────────

    public function openPayAll(): void
    {
        if (!StaffPayroll::over($this->payoutMonth)) {
            $this->notification()->error('Not yet', 'Everyone can be paid together once the month is over.');
            return;
        }
        $due = StaffPayroll::payout(SuperAdminEmployee::orderBy('name')->get(), $this->payoutMonth)->where('left', '>', 0)->where('going', '<=', 0);
        if ($due->isEmpty()) {
            $this->notification()->success('All paid', 'Nobody is due for this month.');
            return;
        }

        $this->closePayoutPanels();
        $this->payAllIds  = $due->map(fn ($r) => (string) $r['emp']->id)->values()->all();
        $this->poMonth    = $this->payoutMonth;
        $this->poMode     = 'bank_transfer';
        $this->poDate     = now()->toDateString();
        $this->poRef      = $this->poRemark = '';
        $this->poBy       = (string) (Auth::user()->name ?? '');
        $this->showPayAll = true;
    }

    public function savePayAll(): void
    {
        $this->validate($this->paymentRules() + ['payAllIds' => 'required|array|min:1'],
            ['payAllIds.required' => 'Pick at least one person.', 'poDate.before_or_equal' => 'The date cannot be after today.'], self::PAY_NAMES);
        if (!StaffPayroll::isMonth($this->poMonth) || !StaffPayroll::over($this->poMonth)) {
            $this->closePayoutPanels();
            return;
        }

        // What is due is read again here: a second click pays nobody twice.
        [$count, $total] = DB::transaction(function () {
            $people = SuperAdminEmployee::whereIn('id', $this->payAllIds)->lockForUpdate()->get();
            $n = 0;
            $sum = 0.0;
            foreach (StaffPayroll::payout($people, $this->poMonth) as $row) {
                if ($row['left'] <= 0 || $row['going'] > 0) {
                    continue;
                }
                SuperAdminSalaryPayment::create([
                    'super_admin_employee_id' => $row['emp']->id,
                    'month'                   => $this->poMonth,
                    'amount'                  => $row['left'],
                    'payment_mode'            => $this->poMode,
                    'paid_by'                 => $this->poBy,
                    'status'                  => 'paid',
                    'payment_date'            => $this->poDate,
                    'transaction_id'          => $this->poRef ?: null,
                    'remark'                  => $this->poRemark ?: null,
                ]);
                StaffPayroll::fix($row['emp'], $this->poMonth);
                $n++;
                $sum += $row['left'];
            }

            return [$n, $sum];
        });

        $this->closePayoutPanels();
        $this->notification()->success('Salaries recorded', '₹' . number_format($total, 0) . " to {$count} " . ($count === 1 ? 'person' : 'people') . '.');
    }

    /** Who to pay, how much and into which account, as a sheet to pay from. */
    public function bankSheet()
    {
        $rows = StaffPayroll::payout(SuperAdminEmployee::orderBy('name')->get(), $this->payoutMonth)->where('left', '>', 0)->where('going', '<=', 0);
        // A cell starting with = + - @ would run as a formula in Excel.
        $safe = fn ($v) => preg_match('/^[=+\-@\t]/', (string) $v) ? "'" . $v : (string) $v;

        return response()->streamDownload(function () use ($rows, $safe) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Employee ID', 'Name', 'Account Holder', 'Bank', 'Account Number', 'IFSC', 'Amount', 'Month'], escape: '');
            foreach ($rows as $r) {
                $e = $r['emp'];
                $line = array_map($safe, [
                    $e->code, $e->name, $e->bank_holder_name ?: $e->name, $e->bank_name, '',
                    $e->bank_ifsc, number_format($r['left'], 2, '.', ''), $this->payoutMonth,
                ]);
                // As text, or Excel turns a long account number into 1.2E+15.
                $line[4] = $e->bank_account_no ? '="' . preg_replace('/\D/', '', $e->bank_account_no) . '"' : '';
                fputcsv($out, $line, escape: '');
            }
            fclose($out);
        }, 'salary_bank_sheet_' . str_replace('-', '_', $this->payoutMonth) . '.csv', ['Content-Type' => 'text/csv']);
    }

    // ─── Extra earnings and deductions ────────────────────────────────────────

    public function openExtras(int $empId): void
    {
        $this->closePayoutPanels();
        $this->poEmpId    = $empId;
        $this->poMonth    = $this->payoutMonth;
        $this->exKind     = 'earning';
        $this->exLabel    = '';
        $this->exAmount   = '';
        $this->showExtras = true;
    }

    public function addExtra(): void
    {
        $this->validate([
            'exKind'   => 'required|in:earning,deduction',
            'exLabel'  => 'required|string|max:100',
            'exAmount' => 'required|numeric|min:1|max:99999999',
        ], [], ['exLabel' => 'name', 'exAmount' => 'amount']);
        if (!StaffPayroll::ready() || !StaffPayroll::isMonth($this->poMonth) || !SuperAdminEmployee::whereKey($this->poEmpId)->exists()) {
            return;
        }

        SuperAdminSalaryAdjustment::create([
            'super_admin_employee_id' => $this->poEmpId,
            'month'                   => $this->poMonth,
            'kind'                    => $this->exKind,
            'label'                   => trim($this->exLabel),
            'amount'                  => $this->exAmount,
        ]);
        StaffPayroll::release((int) $this->poEmpId, $this->poMonth);
        $this->exLabel  = '';
        $this->exAmount = '';
    }

    public function removeExtra(int $id): void
    {
        $x = SuperAdminSalaryAdjustment::find($id);
        if ($x) {
            $x->delete();
            StaffPayroll::release((int) $x->super_admin_employee_id, $x->month);
        }
    }

    /** The kept figures let go: salary, attendance and extras as they are now. */
    public function recalculate(int $empId): void
    {
        StaffPayroll::release($empId, $this->payoutMonth);
        $this->notification()->success('Worked out again', 'From the salary and attendance as they are now.');
    }

    /** The same from a month's own screen. */
    public function recalculateMonth(int $empId, string $month): void
    {
        if (StaffPayroll::isMonth($month)) {
            StaffPayroll::release($empId, $month);
            $this->notification()->success('Worked out again', 'From the salary and attendance as they are now.');
        }
    }

    // ─── Salary slip ──────────────────────────────────────────────────────────

    public function downloadSlip(int $empId, string $month)
    {
        $emp = SuperAdminEmployee::find($empId);
        if (!$emp || !StaffPayroll::isMonth($month)) {
            return null;
        }
        if (!StaffPayroll::over($month)) {
            $this->notification()->error('Not yet', 'The slip for ' . Carbon::parse($month . '-01')->format('F Y') . ' is ready once the month is over.');
            return null;
        }
        [$bytes, $name] = StaffPayroll::slip($emp, $month);

        return response()->streamDownload(fn () => print($bytes), $name, ['Content-Type' => 'application/pdf']);
    }

    // ─── Settings and the office machine ──────────────────────────────────────

    public function openPaySettings(): void
    {
        $this->closePayoutPanels();
        $s = StaffBiometric::settings();
        $this->setLate   = $s['late_after'];
        $this->setHalf   = $s['half_after'];
        $this->setIn     = $s['punch_in'];
        $this->setOut    = $s['punch_out'];
        $this->setOffs   = array_map('strval', $s['weekly_offs']);
        $this->setLeaves = StaffPayroll::paidLeaves();
        $this->setAbsent = $s['auto_absent'];
        $this->setPayDay = StaffPayroll::payDay();
        $this->bioSerial = $this->bioName = '';
        $this->fillRazorpaySettings();
        $this->showPaySettings = true;
    }

    public function savePaySettings(): void
    {
        $this->validate([
            'setIn'     => 'required|date_format:H:i',
            'setOut'    => 'required|date_format:H:i|after:setHalf',
            'setLate'   => 'required|date_format:H:i|after_or_equal:setIn',
            'setHalf'   => 'required|date_format:H:i|after:setLate',
            'setOffs'   => 'array|max:7',
            'setOffs.*' => 'in:0,1,2,3,4,5,6',
            'setLeaves' => 'required|integer|min:0|max:31',
            'setPayDay' => 'required|integer|min:1|max:28',
        ], ['setHalf.after' => 'Half day has to start after the late time.', 'setLate.after_or_equal' => 'Late cannot start before the punch in time.', 'setOut.after' => 'Punch out has to be after the half-day time.'],
            ['setLate' => 'late time', 'setHalf' => 'half-day time', 'setIn' => 'punch in time', 'setOut' => 'punch out time', 'setOffs' => 'weekly off', 'setLeaves' => 'paid leaves', 'setPayDay' => 'pay day']);

        Platform::set('payroll_late_after', $this->setLate);
        Platform::set('payroll_half_after', $this->setHalf);
        Platform::set('payroll_punch_in', $this->setIn);
        Platform::set('payroll_punch_out', $this->setOut);
        $offs = array_map('strval', array_unique(array_map('intval', $this->setOffs)));
        sort($offs);
        Platform::set('payroll_weekly_off', $offs ? implode(',', $offs) : 'none');
        if ((int) $this->setLeaves !== StaffPayroll::paidLeaves()) {
            // Months already paid keep the figures they were paid on.
            foreach (SuperAdminSalaryPayment::with('employee')->where('status', 'paid')->where('month', '<', now()->format('Y-m'))->get()->unique(fn ($p) => $p->super_admin_employee_id . '|' . $p->month) as $p) {
                if ($p->employee && StaffPayroll::isMonth($p->month)) {
                    StaffPayroll::fix($p->employee, $p->month);
                }
            }
            Platform::set('payroll_paid_leaves', (string) (int) $this->setLeaves);
        }
        Platform::set('payroll_auto_absent', $this->setAbsent ? '1' : '0');
        Platform::set('payroll_pay_day', (string) (int) $this->setPayDay);
        $this->closePayoutPanels();
        $this->notification()->success('Settings saved');
    }

    public function addMachine(): void
    {
        $this->bioSerial = strtoupper(trim($this->bioSerial));
        $this->validate([
            'bioSerial' => ['required', 'string', 'max:64', 'regex:/^[A-Z0-9_-]+$/', 'unique:staff_biometric_devices,serial_number', 'unique:biometric_devices,serial_number'],
            'bioName'   => 'nullable|string|max:100',
        ], ['bioSerial.unique' => 'This machine is already added, here or in a school.'], ['bioSerial' => 'serial number', 'bioName' => 'name']);

        StaffBiometricDevice::create(['serial_number' => $this->bioSerial, 'name' => trim($this->bioName) ?: null]);
        $this->bioSerial = $this->bioName = '';
        $this->notification()->success('Machine added', 'It shows as online when it next calls.');
    }

    public function removeMachine(int $id): void
    {
        StaffBiometricDevice::whereKey($id)->delete();
        $this->notification()->success('Machine removed', 'The attendance it marked stays.');
    }

    // ─── What the page needs ──────────────────────────────────────────────────

    private function payoutView($all): array
    {
        $out = ['payoutTrend' => [], 'payoutRows' => collect(), 'payoutSum' => [], 'olderDues' => [], 'cardPay' => [], 'poRow' => null, 'poExtras' => collect(), 'payAllRows' => collect(), 'machines' => collect()];

        $out += $this->raiseView();
        if (!StaffPayroll::isMonth($this->payoutMonth)) {
            $this->payoutMonth = now()->format('Y-m');
        }

        if ($this->activeTab === 'salary' && $this->salaryEmpId === '') {
            // On each person's card before one is picked: the month now payable.
            $out['cardPay'] = StaffPayroll::payout($all, now()->subMonthNoOverflow()->format('Y-m'))->keyBy(fn ($r) => $r['emp']->id)->all();
        }

        if ($this->activeTab === 'payout') {
            // Everyone's figures once, for the month, the ones before it and the older dues.
            $from    = min(AcademicYear::start()->format('Y-m'), Carbon::parse($this->payoutMonth . '-01')->subMonthsNoOverflow(5)->format('Y-m'));
            $figures = StaffPayroll::figures($all, $from, $this->payoutMonth);
            $rows    = StaffPayroll::payout($all, $this->payoutMonth, $figures);
            $out['payoutTrend'] = StaffPayroll::trend($all, $this->payoutMonth, $figures);
            $out['payoutSum'] = [
                'net'    => $rows->sum(fn ($r) => $r['f']['net']),
                'paid'   => $rows->sum('paid'),
                'left'   => $rows->sum('left'),
                'people' => $rows->count(),
                'done'   => $rows->whereIn('status', ['paid', 'nil'])->count(),
                'gross'  => $rows->sum(fn ($r) => $r['f']['gross']),
                'cut'    => $rows->sum(fn ($r) => $r['f']['cut']),
                'due'    => StaffPayroll::dueDate($this->payoutMonth),
                'over'   => StaffPayroll::over($this->payoutMonth),
                'states' => $rows->countBy(fn ($r) => $r['going'] > 0 ? 'going' : $r['status'])->all(),
            ];
            $term = mb_strtolower(trim($this->payoutSearch));
            $out['payoutRows'] = $rows
                ->when($this->payoutStatus === 'due', fn ($c) => $c->where('left', '>', 0))
                ->when($this->payoutStatus === 'paid', fn ($c) => $c->where('left', '<=', 0))
                ->when($this->payoutType !== '', fn ($c) => $c->filter(fn ($r) => $r['emp']->type === $this->payoutType))
                ->when($term !== '', fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtolower($r['emp']->name . ' ' . $r['emp']->designation . ' ' . $r['emp']->code), $term)))
                ->sortBy(fn ($r) => [$r['left'] > 0 ? 0 : 1, mb_strtolower($r['emp']->name)])->values();
            $out['olderDues'] = StaffPayroll::olderDues($all, $this->payoutMonth, $figures);
        }

        if (($this->showPayout || $this->showExtras) && $this->poEmpId) {
            $out['poRow'] = $this->payoutRow((int) $this->poEmpId, $this->poMonth);
            if ($this->showExtras && StaffPayroll::ready()) {
                $out['poExtras'] = SuperAdminSalaryAdjustment::where('super_admin_employee_id', $this->poEmpId)->where('month', $this->poMonth)->orderBy('id')->get();
            }
        }
        if ($this->showPayAll) {
            $out['payAllRows'] = StaffPayroll::payout($all, $this->poMonth)->where('left', '>', 0)->where('going', '<=', 0)->values();
        }
        if ($this->showPaySettings && StaffBiometric::ready()) {
            $out['machines'] = StaffBiometricDevice::orderBy('id')->get();
        }

        return $out;
    }
}
