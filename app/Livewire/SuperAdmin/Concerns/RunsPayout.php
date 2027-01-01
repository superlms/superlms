<?php

namespace App\Livewire\SuperAdmin\Concerns;

use App\Models\SuperAdmin\StaffBiometricDevice;
use App\Support\AcademicYear;
use App\Support\StaffBiometric;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Super Admin → Payroll, the part that runs the month (2026-12-26): the Payout
 * tab (who is owed what, and by when), paying one or everyone, the month's
 * extra earnings and deductions, salary slips, the payments' own edit and
 * delete, and the pay fields of the employee form. The sums are
 * App\Support\StaffPayroll's.
 *
 * The school's Payroll (App\Livewire\Admin\Payroll) uses this very trait: pay()
 * names whose payroll it is, and every record is read through it, so a school
 * only ever reaches its own.
 */
trait RunsPayout
{
    use ChangesSalaries;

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

    // Payroll settings: what is in them is the page's own (KeepsOfficeSettings, or the school's).
    public bool   $showPaySettings = false;

    public const MODES = ['bank_transfer' => 'Bank Transfer', 'online' => 'UPI / Online', 'cash' => 'Cash', 'cheque' => 'Cheque'];

    public function mountRunsPayout(): void
    {
        $this->payoutMonth = now()->format('Y-m');
    }

    // ─── Employee form ────────────────────────────────────────────────────────

    private function fillPayFields(?Model $emp): void
    {
        if (!$this->pay()::payFieldsReady()) {
            return;
        }
        if (!$emp) {
            $this->empBiometricNo = $this->pay()::MACHINE ? (string) StaffBiometric::nextNumber() : '';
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
        if (!$this->pay()::payFieldsReady()) {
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
        ] + ($this->pay()::MACHINE ? [
            'empBiometricNo' => ['nullable', 'integer', 'min:1', 'max:9999999', Rule::unique('super_admin_employees', 'biometric_no')->ignore($this->editEmpId)],
        ] : []);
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
        if (!$this->pay()::payFieldsReady()) {
            return [];
        }

        $own = $this->editEmpId && ($e = $this->pay()::staff()->find($this->editEmpId))
            ? collect($this->pay()::ownHeads($e))->where('kind', 'earning')->sum('amount') : 0;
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
        ] + ($this->pay()::MACHINE ? [
            'biometric_no'      => $this->empBiometricNo !== '' && $this->empBiometricNo !== null ? (int) $this->empBiometricNo : null,
        ] : []);
    }

    /** The dot on a card: someone who left stays in the records, off the payouts. */
    public function toggleEmployee(int $id): void
    {
        $emp = $this->pay()::staff()->find($id);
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
        if (!$this->pay()::isMonth($this->payoutMonth) || $this->payoutMonth > now()->format('Y-m')) {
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
        $emp = $this->pay()::staff()->whereKey($empId)->get();

        return $emp->isEmpty() || !$this->pay()::isMonth($month) ? null : $this->pay()::payout($emp, $month)->first();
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
        $p = $this->pay()::rows('payments')->find($id);
        if (!$p || $this->madeByRazorpay($id)) {
            return;
        }

        $this->closePayoutPanels();
        $this->poPaymentId = $p->id;
        $this->poEmpId     = $p->{$this->pay()::KEY};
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

        $emp = $this->pay()::staff()->find($this->poEmpId);
        if (!$emp || !$this->pay()::isMonth($this->poMonth)) {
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
            $this->pay()::rows('payments')->whereKey($this->poPaymentId)->first()?->update($values);
        } else {
            DB::transaction(function () use ($emp, $values) {
                $this->pay()::rows('payments')->create($values + $this->pay()::own() + [$this->pay()::KEY => $emp->id, 'month' => $this->poMonth]);
                $this->pay()::fix($emp, $this->poMonth);
            });
        }

        $edited = (bool) $this->poPaymentId;
        $amount = number_format((float) $this->poAmount, 0);
        $this->closePayoutPanels();
        $this->notification()->success($edited ? 'Payment updated' : 'Payment recorded', "₹{$amount} to {$emp->name}.");
    }

    public function deletePayment(int $id): void
    {
        $p = $this->pay()::rows('payments')->with('employee')->find($id);
        if ($p && !$this->madeByRazorpay($id)) {
            $p->delete();
            $this->notification()->success('Payment deleted', '₹' . number_format((float) $p->amount, 0) . ' to ' . ($p->employee?->name ?? 'staff') . ' is off Payroll and the Ledger.');
        }
    }

    // ─── Pay everyone due ─────────────────────────────────────────────────────

    public function openPayAll(): void
    {
        if (!$this->pay()::over($this->payoutMonth)) {
            $this->notification()->error('Not yet', 'Everyone can be paid together once the month is over.');
            return;
        }
        $due = $this->pay()::payout($this->pay()::staff()->orderBy('name')->get(), $this->payoutMonth)->where('left', '>', 0)->where('going', '<=', 0);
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
        if (!$this->pay()::isMonth($this->poMonth) || !$this->pay()::over($this->poMonth)) {
            $this->closePayoutPanels();
            return;
        }

        // What is due is read again here: a second click pays nobody twice.
        [$count, $total] = DB::transaction(function () {
            $people = $this->pay()::staff()->whereIn('id', $this->payAllIds)->lockForUpdate()->get();
            $n = 0;
            $sum = 0.0;
            foreach ($this->pay()::payout($people, $this->poMonth) as $row) {
                if ($row['left'] <= 0 || $row['going'] > 0) {
                    continue;
                }
                $this->pay()::rows('payments')->create($this->pay()::own() + [
                    $this->pay()::KEY => $row['emp']->id,
                    'month'                   => $this->poMonth,
                    'amount'                  => $row['left'],
                    'payment_mode'            => $this->poMode,
                    'paid_by'                 => $this->poBy,
                    'status'                  => 'paid',
                    'payment_date'            => $this->poDate,
                    'transaction_id'          => $this->poRef ?: null,
                    'remark'                  => $this->poRemark ?: null,
                ]);
                $this->pay()::fix($row['emp'], $this->poMonth);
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
        $rows = $this->pay()::payout($this->pay()::staff()->orderBy('name')->get(), $this->payoutMonth)->where('left', '>', 0)->where('going', '<=', 0);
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
        if (!$this->pay()::ready() || !$this->pay()::isMonth($this->poMonth) || !$this->pay()::staff()->whereKey($this->poEmpId)->exists()) {
            return;
        }

        $this->pay()::rows('adjustments')->create($this->pay()::own() + [
            $this->pay()::KEY => $this->poEmpId,
            'month'                   => $this->poMonth,
            'kind'                    => $this->exKind,
            'label'                   => trim($this->exLabel),
            'amount'                  => $this->exAmount,
        ]);
        $this->pay()::release((int) $this->poEmpId, $this->poMonth);
        $this->exLabel  = '';
        $this->exAmount = '';
    }

    public function removeExtra(int $id): void
    {
        $x = $this->pay()::rows('adjustments')->find($id);
        if ($x) {
            $x->delete();
            $this->pay()::release((int) $x->{$this->pay()::KEY}, $x->month);
        }
    }

    /** The kept figures let go: salary, attendance and extras as they are now. */
    public function recalculate(int $empId): void
    {
        $this->pay()::release($empId, $this->payoutMonth);
        $this->notification()->success('Worked out again', 'From the salary and attendance as they are now.');
    }

    /** The same from a month's own screen. */
    public function recalculateMonth(int $empId, string $month): void
    {
        if ($this->pay()::isMonth($month)) {
            $this->pay()::release($empId, $month);
            $this->notification()->success('Worked out again', 'From the salary and attendance as they are now.');
        }
    }

    // ─── Salary slip ──────────────────────────────────────────────────────────

    public function downloadSlip(int $empId, string $month)
    {
        $emp = $this->pay()::staff()->find($empId);
        if (!$emp || !$this->pay()::isMonth($month)) {
            return null;
        }
        if (!$this->pay()::over($month)) {
            $this->notification()->error('Not yet', 'The slip for ' . Carbon::parse($month . '-01')->format('F Y') . ' is ready once the month is over.');
            return null;
        }
        [$bytes, $name] = $this->pay()::slip($emp, $month);

        return response()->streamDownload(fn () => print($bytes), $name, ['Content-Type' => 'application/pdf']);
    }

    // ─── What the page needs ──────────────────────────────────────────────────

    private function payoutView($all): array
    {
        $out = ['P' => $this->pay(), 'payoutTrend' => [], 'payoutRows' => collect(), 'payoutSum' => [], 'olderDues' => [], 'poRow' => null, 'poExtras' => collect(), 'payAllRows' => collect(), 'machines' => collect(), 'machinePeople' => collect()];

        $out += $this->raiseView();
        if (!$this->pay()::isMonth($this->payoutMonth)) {
            $this->payoutMonth = now()->format('Y-m');
        }

        if ($this->activeTab === 'payout') {
            // Everyone's figures once, for the month, the ones before it and the older dues.
            $from    = min(AcademicYear::start()->format('Y-m'), Carbon::parse($this->payoutMonth . '-01')->subMonthsNoOverflow(5)->format('Y-m'));
            $figures = $this->pay()::figures($all, $from, $this->payoutMonth);
            $rows    = $this->pay()::payout($all, $this->payoutMonth, $figures);
            $out['payoutTrend'] = $this->pay()::trend($all, $this->payoutMonth, $figures);
            $out['payoutSum'] = [
                'net'    => $rows->sum(fn ($r) => $r['f']['net']),
                'paid'   => $rows->sum('paid'),
                'left'   => $rows->sum('left'),
                'people' => $rows->count(),
                'done'   => $rows->whereIn('status', ['paid', 'nil'])->count(),
                'gross'  => $rows->sum(fn ($r) => $r['f']['gross']),
                'cut'    => $rows->sum(fn ($r) => $r['f']['cut']),
                'due'    => $this->pay()::dueDate($this->payoutMonth),
                'over'   => $this->pay()::over($this->payoutMonth),
                'states' => $rows->countBy(fn ($r) => $r['going'] > 0 ? 'going' : $r['status'])->all(),
            ];
            $term = mb_strtolower(trim($this->payoutSearch));
            $out['payoutRows'] = $rows
                ->when($this->payoutStatus === 'due', fn ($c) => $c->where('left', '>', 0))
                ->when($this->payoutStatus === 'paid', fn ($c) => $c->where('left', '<=', 0))
                ->when($this->payoutType !== '', fn ($c) => $c->whereIn('emp.id', $this->pay()::ofType($all, $this->payoutType)->pluck('id')))
                ->when($term !== '', fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtolower($r['emp']->name . ' ' . $r['emp']->designation . ' ' . $r['emp']->code), $term)))
                ->sortBy(fn ($r) => [$r['left'] > 0 ? 0 : 1, mb_strtolower($r['emp']->name)])->values();
            $out['olderDues'] = $this->pay()::olderDues($all, $this->payoutMonth, $figures);
        }

        if (($this->showPayout || $this->showExtras) && $this->poEmpId) {
            $out['poRow'] = $this->payoutRow((int) $this->poEmpId, $this->poMonth);
            if ($this->showExtras && $this->pay()::ready()) {
                $out['poExtras'] = $this->pay()::rows('adjustments')->where($this->pay()::KEY, $this->poEmpId)->where('month', $this->poMonth)->orderBy('id')->get();
            }
        }
        if ($this->showPayAll) {
            $out['payAllRows'] = $this->pay()::payout($all, $this->poMonth)->where('left', '>', 0)->where('going', '<=', 0)->values();
        }
        if ($this->showPaySettings && $this->pay()::MACHINE && StaffBiometric::ready()) {
            $out['machines'] = StaffBiometricDevice::orderBy('id')->get();
            $out['machinePeople'] = $all->where('is_active', true)->whereNotNull('biometric_no')->sortBy('biometric_no')->values();
        }

        return $out;
    }
}
