<?php

namespace App\Livewire\SuperAdmin\Concerns;

use App\Models\SuperAdmin\SuperAdminEmployee;
use App\Models\SuperAdmin\SuperAdminSalaryPayout;
use App\Support\SalaryPayoutOtp;
use App\Support\SalaryPayouts;
use App\Support\SessionChangeOtp;
use App\Support\StaffPayroll;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;

/**
 * Super Admin → Payroll: salaries paid into the bank through Razorpay
 * (2026-12-27). Review (who, how much, which account) → an email code and a
 * mobile code, each verified on its own → Pay. The rules are in
 * App\Support\SalaryPayouts and SalaryPayoutOtp.
 */
trait PaysByRazorpay
{
    public bool   $showRzp     = false;
    #[Locked]
    public string $rzpMonth    = '';
    #[Locked]
    public array  $rzpPeople   = [];       // the ids the panel was opened for
    #[Locked]
    public bool   $rzpMany     = false;
    public array  $rzpIds      = [];       // those ticked
    public        $rzpAmount   = '';       // one person: what to send, up to what is left

    #[Locked]
    public ?string $rzpToken   = null;
    #[Locked]
    public array  $rzpVerified = ['email' => false, 'whatsapp' => false];
    #[Locked]
    public array  $rzpResendAt = ['email' => 0, 'whatsapp' => 0];
    #[Locked]
    public array  $rzpOrder    = [];       // shown beside the codes: [['name', 'account', 'amount']]
    public string $rzpEmailOtp    = '';
    public string $rzpWhatsappOtp = '';

    // Payroll Settings: the account's keys. The secrets never come back to the page.
    public string $rzpKeyId         = '';
    public string $rzpAccount       = '';
    public string $rzpKeySecret     = '';
    public string $rzpWebhookSecret = '';

    // ─── The panel ────────────────────────────────────────────────────────────

    public function openRazorpay(int $empId, ?string $month = null): void
    {
        $this->startRazorpay([$empId], $month ?: $this->payoutMonth, false);
    }

    /** Everyone still due in the Payout tab's month. */
    public function openRazorpayAll(): void
    {
        $due = StaffPayroll::isMonth($this->payoutMonth)
            ? StaffPayroll::payout(SuperAdminEmployee::orderBy('name')->get(), $this->payoutMonth)->filter(fn ($r) => $r['left'] > 0 && $r['going'] <= 0) : collect();
        $this->startRazorpay($due->map(fn ($r) => $r['emp']->id)->values()->all(), $this->payoutMonth, true);
    }

    private function startRazorpay(array $ids, string $month, bool $many): void
    {
        if (!SalaryPayouts::ready() || !StaffPayroll::isMonth($month)) {
            return;
        }
        if (!StaffPayroll::over($month)) {
            $this->notification()->error('Not yet', 'A salary can be sent once its month is over.');
            return;
        }
        $rows = $this->razorpayRows($ids, $month)->filter(fn ($r) => $r['left'] > 0);
        if ($rows->isEmpty()) {
            $this->notification()->success('Nothing to pay', 'Nothing is due for ' . Carbon::parse($month . '-01')->format('F Y') . '.');
            return;
        }

        $this->closePayoutPanels();
        $this->rzpMonth  = $month;
        $this->rzpMany   = $many;
        $this->rzpPeople = $rows->map(fn ($r) => $r['emp']->id)->values()->all();
        $this->rzpIds    = $rows->filter(fn ($r) => !$r['problem'])->map(fn ($r) => (string) $r['emp']->id)->values()->all();
        $this->rzpAmount = $many ? '' : (string) $rows->first()['left'];
        $this->showRzp   = true;
    }

    /** The month's rows of these people, each with why they can't be paid this way (or null). */
    private function razorpayRows(array $ids, string $month)
    {
        return StaffPayroll::payout(SuperAdminEmployee::whereIn('id', $ids)->orderBy('name')->get(), $month)
            ->map(fn ($r) => $r + ['problem' => $r['going'] > 0 ? 'A transfer is already on its way' : SalaryPayouts::problem($r['emp']), 'to' => SalaryPayouts::beneficiary($r['emp'])]);
    }

    private function closeRazorpay(): void
    {
        $this->forgetRazorpayCodes();
        $this->showRzp = false;
        $this->reset(['rzpMonth', 'rzpPeople', 'rzpMany', 'rzpIds', 'rzpAmount', 'rzpKeyId', 'rzpAccount', 'rzpKeySecret', 'rzpWebhookSecret']);
    }

    /** Back to who and how much; the codes sent stop working. */
    public function forgetRazorpayCodes(): void
    {
        SalaryPayoutOtp::forget($this->rzpToken);
        $this->reset(['rzpToken', 'rzpVerified', 'rzpResendAt', 'rzpOrder', 'rzpEmailOtp', 'rzpWhatsappOtp']);
        $this->resetValidation();
    }

    // ─── The two codes ────────────────────────────────────────────────────────

    public function sendRazorpayCodes(): void
    {
        $this->resetValidation();
        if (!$this->showRzp || !SalaryPayouts::configured()) {
            $this->addError('rzp', 'Connect Razorpay in Payroll Settings first.');
            return;
        }

        $picked = array_intersect($this->rzpPeople, array_map('intval', $this->rzpIds));
        $rows   = $this->razorpayRows($picked, $this->rzpMonth)->filter(fn ($r) => $r['left'] > 0 && !$r['problem'])->values();
        if ($rows->isEmpty()) {
            $this->addError('rzp', $this->rzpMany ? 'Pick at least one person.' : 'This salary cannot be sent. See the note above.');
            return;
        }
        if (!$this->rzpMany) {
            $left = $rows[0]['left'];
            $this->validate(['rzpAmount' => 'required|numeric|min:1|max:' . $left], ['rzpAmount.max' => 'Only ₹' . number_format($left, 2) . ' is left to pay.'], ['rzpAmount' => 'amount']);
        }

        $items = $rows->map(fn ($r) => [
            'id'      => $r['emp']->id,
            'amount'  => round((float) ($this->rzpMany ? $r['left'] : $this->rzpAmount), 2),
            'account' => $r['to']['account'],
            'ifsc'    => $r['to']['ifsc'],
        ])->all();
        $total = '₹' . number_format(array_sum(array_column($items, 'amount')), 2);
        $for   = 'salary of ' . $total . ' to ' . (count($items) === 1 ? $rows[0]['emp']->name : count($items) . ' employees');

        try {
            [$token, $delivery] = SalaryPayoutOtp::start(Auth::user(), ['month' => $this->rzpMonth, 'items' => $items], $for);
        } catch (\RuntimeException $e) {
            $this->addError('rzp', $e->getMessage());
            return;
        }

        $this->forgetRazorpayCodes();
        $this->rzpToken    = $token;
        $this->rzpResendAt = SalaryPayoutOtp::resendAt(Auth::user(), $token);
        $this->rzpOrder    = $rows->map(fn ($r, $i) => ['name' => $r['emp']->name, 'account' => '••' . substr($r['to']['account'], -4), 'amount' => $items[$i]['amount']])->all();
        foreach ($delivery as $channel => $result) {
            if (!$result['ok']) {
                $this->addError($this->codeField($channel), 'The code could not be sent: ' . $result['error'] . '. Try Resend in a minute.');
            }
        }
    }

    private function codeField(string $channel): string
    {
        return $channel === 'email' ? 'rzpEmailOtp' : 'rzpWhatsappOtp';
    }

    public function resendRazorpayCode(string $channel): void
    {
        if (!$this->rzpToken || !in_array($channel, SalaryPayoutOtp::CHANNELS, true) || $this->rzpVerified[$channel]) {
            return;
        }
        $result = SalaryPayoutOtp::resend(Auth::user(), $this->rzpToken, $channel);
        $field  = $this->codeField($channel);
        $this->resetValidation([$field]);
        $this->rzpResendAt = SalaryPayoutOtp::resendAt(Auth::user(), $this->rzpToken);
        if ($result['wait']) {
            return;
        }
        if (!$result['ok']) {
            $this->addError($field, (string) $result['error']);
            return;
        }
        $this->$field = '';
        $this->notification()->success('Code sent', $channel === 'email' ? 'A new code is on its way to the email.' : 'A new code is on its way to the mobile, on WhatsApp.');
    }

    public function verifyRazorpayCode(string $channel): void
    {
        if (!$this->rzpToken || !in_array($channel, SalaryPayoutOtp::CHANNELS, true)) {
            return;
        }
        $field = $this->codeField($channel);
        $this->resetValidation([$field, 'rzp']);
        $code = preg_replace('/\D+/', '', (string) $this->$field);
        if (strlen($code) !== 6) {
            $this->addError($field, 'Enter the 6-digit code.');
            return;
        }

        $errors = SalaryPayoutOtp::verify(Auth::user(), $this->rzpToken, $channel, $code);
        if (isset($errors['request'])) {
            $this->forgetRazorpayCodes();
            $this->addError('rzp', $errors['request']);
            return;
        }
        if (isset($errors[$channel])) {
            $this->addError($field, $errors[$channel]);
            return;
        }
        $this->rzpVerified = SalaryPayoutOtp::verified(Auth::user(), $this->rzpToken);
    }

    // ─── Pay ──────────────────────────────────────────────────────────────────

    public function payByRazorpay(): void
    {
        $order = $this->rzpToken ? SalaryPayoutOtp::take(Auth::user(), $this->rzpToken) : null;
        if (!$order) {
            $this->forgetRazorpayCodes();
            $this->addError('rzp', 'Verify both codes first. If they have expired, send new ones.');
            return;
        }

        [$made, $left] = SalaryPayouts::create($order['items'], $order['month'], Auth::user());

        // A long list is not held up: what is not sent in this time goes with payroll:sync-payouts.
        $until = microtime(true) + 25;
        foreach ($made as $i => $p) {
            if ($i > 0 && microtime(true) > $until) {
                break;
            }
            try {
                SalaryPayouts::send($p);
            } catch (\Throwable $e) {
                report($e);        // the row stays on its way and is asked about again
            }
        }

        $this->closePayoutPanels();
        $made   = $made->map->fresh();
        $bad    = $made->filter(fn ($p) => in_array($p->status, SuperAdminSalaryPayout::ENDED, true));
        $good   = $made->count() - $bad->count();
        $paid   = $made->where('status', 'processed')->count();
        $test   = $made->contains('is_test', true) ? ' Test keys: no money moved and nothing is recorded.' : '';
        if ($good) {
            $sum = '₹' . number_format((float) $made->sum('amount') - (float) $bad->sum('amount'), 0);
            $this->notification()->success(
                $paid === $good ? 'Salary paid' : 'Salary sent',
                $sum . ' to ' . ($good === 1 ? ($made->first(fn ($p) => !in_array($p->status, SuperAdminSalaryPayout::ENDED, true))->beneficiary['name']) : $good . ' people')
                    . ($paid === $good ? '.' : '. It shows as paid once the bank confirms.') . $test
            );
        }
        foreach ($bad->take(3) as $p) {
            $this->notification()->error('Not sent to ' . $p->beneficiary['name'], (string) $p->error);
        }
        foreach (array_slice($left, 0, 3) as $why) {
            $this->notification()->error('Left out', $why . '.');
        }
    }

    public function checkPayout(int $id): void
    {
        $p = SalaryPayouts::ready() ? SuperAdminSalaryPayout::find($id) : null;
        if (!$p || !$p->going() || !SalaryPayouts::configured()) {
            return;
        }
        [$text, $tone] = SalaryPayouts::sync($p)->stand();
        $tone === 'bad' ? $this->notification()->error($text, (string) $p->error) : $this->notification()->success($text, (string) $p->error);
    }

    public function cancelPayout(int $id): void
    {
        $p = SalaryPayouts::ready() ? SuperAdminSalaryPayout::find($id) : null;
        if (!$p) {
            return;
        }
        $why = SalaryPayouts::cancel($p);
        $why ? $this->notification()->error('Not cancelled', $why) : $this->notification()->success('Transfer cancelled', 'The salary is still to be paid.');
    }

    // ─── What a payment by hand may not do ────────────────────────────────────

    /** While a transfer is on its way, the month takes no payment by hand: it could be paid twice. */
    private function transferGoing(int $empId, string $month): bool
    {
        if (!SalaryPayouts::isGoing($empId, $month)) {
            return false;
        }
        $this->notification()->error('A transfer is on its way', 'This salary was sent through Razorpay. Wait for the bank before recording another payment.');

        return true;
    }

    private function madeByRazorpay(int $paymentId): bool
    {
        if (!SalaryPayouts::made($paymentId)) {
            return false;
        }
        $this->notification()->error('Paid through Razorpay', 'This payment follows Razorpay’s record. It cannot be edited or deleted by hand.');

        return true;
    }

    // ─── Settings: the main Super Admin's alone ───────────────────────────────

    private function canSetRazorpay(): bool
    {
        return SalaryPayouts::ready() && Auth::user()?->role === 'super-admin';
    }

    private function fillRazorpaySettings(): void
    {
        $c = SalaryPayouts::config();
        $this->rzpKeyId     = $this->canSetRazorpay() ? $c['key_id'] : '';
        $this->rzpAccount   = $this->canSetRazorpay() ? $c['account'] : '';
        $this->rzpKeySecret = $this->rzpWebhookSecret = '';
    }

    public function saveRazorpaySettings(): void
    {
        if (!$this->canSetRazorpay()) {
            return;
        }
        foreach (['rzpKeyId', 'rzpAccount', 'rzpKeySecret', 'rzpWebhookSecret'] as $f) {
            $this->$f = trim($this->$f);
        }
        $c      = SalaryPayouts::config();
        $newKey = $this->rzpKeyId !== $c['key_id'];
        $this->validate([
            'rzpKeyId'         => ['required', 'regex:/^rzp_(test|live)_[A-Za-z0-9]+$/'],
            'rzpAccount'       => ['required', 'regex:/^[A-Za-z0-9]{5,35}$/'],
            'rzpKeySecret'     => ($newKey || $c['key_secret'] === '' ? 'required' : 'nullable') . '|string|max:200',
            'rzpWebhookSecret' => ($c['webhook_secret'] === '' ? 'required' : 'nullable') . '|string|min:8|max:200',
        ], ['rzpKeyId.regex' => 'It starts with rzp_live_ or rzp_test_.'],
            ['rzpKeyId' => 'key ID', 'rzpAccount' => 'account number', 'rzpKeySecret' => 'key secret', 'rzpWebhookSecret' => 'webhook secret']);

        if (($newKey || $this->rzpAccount !== $c['account']) && SalaryPayouts::anyGoing()) {
            $this->addError('rzpKeyId', 'A transfer is still on its way with the present keys. Change them once it is done.');
            return;
        }
        SalaryPayouts::saveConfig($this->rzpKeyId, $this->rzpKeySecret, $this->rzpAccount, $this->rzpWebhookSecret);
        $this->rzpKeySecret = $this->rzpWebhookSecret = '';
        $this->notification()->success('Razorpay connected', SalaryPayouts::isTest() ? 'Test keys: no money moves.' : 'Salaries can be sent to the bank.');
    }

    // ─── What the page needs ──────────────────────────────────────────────────

    private function razorpayView($salaryPerson): array
    {
        $out = [
            'rzpOn'       => SalaryPayouts::configured(),
            'rzpTest'     => SalaryPayouts::isTest(),
            'rzpRows'     => collect(),
            'rzpTo'       => null,
            'monthPayouts' => collect(),
        ];
        if ($this->showRzp && !StaffPayroll::isMonth($this->rzpMonth)) {
            $this->showRzp = false;        // a refresh keeps the page's state, never this panel's
        }
        if ($this->showRzp) {
            $out['rzpRows'] = $this->razorpayRows($this->rzpPeople, $this->rzpMonth)->values();
            $out['rzpTo']   = SessionChangeOtp::destinations(Auth::user());
        }
        if ($salaryPerson && $this->salaryMonthView !== '' && SalaryPayouts::ready()) {
            $out['monthPayouts'] = SuperAdminSalaryPayout::where('super_admin_employee_id', $salaryPerson->id)
                ->where('month', $this->salaryMonthView)->latest('id')->get();
        }

        return $out;
    }
}
