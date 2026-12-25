<?php

namespace App\Livewire\Admin;

use App\Models\Admin\Iti\ItiFeePayment;
use App\Models\Admin\Iti\ItiInstitute;
use App\Models\Admin\Iti\ItiStudent;
use App\Models\Admin\Iti\ItiStudentFee;
use App\Models\Admin\Iti\ItiTrade;
use App\Models\Organization;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;
use WireUi\Traits\WireUiActions;

/**
 * More → ITI, for a school the Super Admin ticked ITI for (Schools → a school
 * → Other). Four tabs:
 *
 *   Analytics    how many students, in which year, and all of the ITI's fee.
 *   Students     added with their photo, name, parents, ITI and trade, in the
 *                1st or 2nd year.
 *   Fees         a student searched or filtered, the fee taken there, and the
 *                receipt of each payment.
 *   Master Data  the ITI — its name, code and logo, as the receipts carry them
 *                — and its trades, with their years and each year's fee.
 *
 * What a student owes is a row per year (iti_student_fees): added in a year,
 * they are charged their trade's fee for it; moved from the 1st to the 2nd, the
 * 2nd's as well. A fee changed in Master Data reaches the trade's students in
 * that year now; one who has moved on or completed keeps what they were charged.
 *
 * Nothing here touches the school's own students and fees.
 */
class Iti extends Component
{
    use WithFileUploads, WithPagination, WireUiActions;

    public const TABS = [
        'analytics' => ['Analytics', 'chart-bar'],
        'students'  => ['Students', 'academic-cap'],
        'fees'      => ['Fees', 'banknotes'],
        'master'    => ['Master Data', 'cog-6-tooth'],
    ];

    public string $tab = 'analytics';

    // ─── Filters (Students and Fees) ─────────────────────────────────────────
    public string $search       = '';
    public string $filterYear   = '';
    public string $filterTrade  = '';
    public string $filterStatus = '';   // Students: active | completed
    public string $filterFee    = '';   // Fees: due | paid | none

    // ─── Add / edit a student ────────────────────────────────────────────────
    public bool $formOpen = false;
    #[Locked]
    public ?int $editingId = null;
    public string $year           = '1';
    public string $status         = 'active';
    public string $name           = '';
    public string $fatherName     = '';
    public string $motherName     = '';
    public string $dob            = '';
    public string $gender         = '';
    public string $caste          = '';
    public string $mobile         = '';
    public string $state          = '';
    public string $district       = '';
    public string $instituteId    = '';
    public string $tradeId        = '';
    public string $registrationNo = '';
    public string $pnrNo          = '';
    public string $aadhaarNo      = '';
    public string $admissionDate  = '';
    public         $photo         = null;   // a new upload
    #[Locked]
    public ?string $existingPhoto = null;
    public bool $removePhoto      = false;
    /** Moving a student from the 1st to the 2nd year: the 1st year's fee stays theirs. */
    public bool $keepFirstYear = true;

    // ─── View / delete ───────────────────────────────────────────────────────
    #[Locked]
    public ?int $viewingId = null;
    #[Locked]
    public ?int $deletingId = null;

    // ─── Take a fee ──────────────────────────────────────────────────────────
    #[Locked]
    public ?int $payStudentId = null;
    #[Locked]
    public ?int $lastPaymentId = null;
    #[Locked]
    public ?int $deletingPaymentId = null;
    public string $payYear        = '';
    public string $payAmount      = '';
    public string $payDate        = '';
    public string $payMode        = 'cash';
    public string $payCollectedBy = '';
    public string $payRemark      = '';

    // ─── Master data ─────────────────────────────────────────────────────────
    public bool $masterOpen = false;
    #[Locked]
    public ?int $masterId = null;
    #[Locked]
    public ?int $deletingItiId = null;
    public string $itiName = '';
    public string $itiCode = '';
    public        $logo    = null;   // a new upload
    #[Locked]
    public ?string $existingLogo = null;
    public bool $removeLogo = false;
    /** [['id' => ?int, 'name' => string, 'years' => '1'|'2', 'fee1' => string, 'fee2' => string]] */
    public array $tradeRows = [];

    /** Every request, not only the page's: ITI turned off closes a page left open. */
    public function boot(): void
    {
        abort_unless((bool) Organization::find($this->orgId())?->hasModule('iti'), 403);
    }

    private function orgId(): int
    {
        return (int) Auth::user()?->organization_id;
    }

    private function students()
    {
        return ItiStudent::where('organization_id', $this->orgId());
    }

    private function payments()
    {
        return ItiFeePayment::where('organization_id', $this->orgId());
    }

    private function institutes()
    {
        return ItiInstitute::where('organization_id', $this->orgId());
    }

    private function trades()
    {
        return ItiTrade::where('organization_id', $this->orgId());
    }

    /** Put a picture on S3 for all to see (as the students' photos are); its URL, or null with the error shown. */
    private function upload($file, string $folder, string $field): ?string
    {
        try {
            $path = $file->store("admin/iti/{$folder}", 's3');
            Storage::disk('s3')->setVisibility($path, 'public');

            return Storage::disk('s3')->url($path);
        } catch (\Throwable $e) {
            Log::error('ITI picture upload failed', ['school' => $this->orgId(), 'folder' => $folder, 'error' => $e->getMessage()]);
            $this->addError($field, 'The picture could not be uploaded. Please try again.');

            return null;
        }
    }

    private function forget(?string $url): void
    {
        if ($url) {
            rescue(fn () => Storage::disk('s3')->delete(ltrim((string) parse_url($url, PHP_URL_PATH), '/')), null, false);
        }
    }

    // ─── Tabs and filters ────────────────────────────────────────────────────

    public function showTab(string $tab): void
    {
        $this->tab = array_key_exists($tab, self::TABS) ? $tab : 'analytics';
        $this->closeForm();
        $this->closePay();
        $this->closeMaster();
        $this->viewingId = $this->deletingId = $this->deletingItiId = null;
        $this->clearFilters();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'filterYear', 'filterTrade', 'filterStatus', 'filterFee'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'filterYear', 'filterTrade', 'filterStatus', 'filterFee']);
        $this->resetPage();
    }

    // ─── Students ────────────────────────────────────────────────────────────

    public function openAdd(): void
    {
        $this->resetForm();
        $this->admissionDate = now()->toDateString();
        // A school with one ITI has it picked already.
        $only = $this->institutes()->limit(2)->pluck('id');
        $this->instituteId = $only->count() === 1 ? (string) $only->first() : '';
        $this->formOpen      = true;
    }

    public function openEdit(int $id): void
    {
        $s = $this->students()->find($id);
        if (!$s) {
            return;
        }
        $this->resetForm();
        $this->editingId      = $s->id;
        $this->year           = (string) $s->year;
        $this->status         = $s->status;
        $this->name           = $s->name;
        $this->fatherName     = $s->father_name;
        $this->motherName     = $s->mother_name;
        $this->dob            = $s->dob?->toDateString() ?? '';
        $this->gender         = (string) $s->gender;
        $this->caste          = (string) $s->caste;
        $this->mobile         = (string) $s->mobile;
        $this->state          = (string) $s->state;
        $this->district       = (string) $s->district;
        $this->instituteId    = (string) $s->iti_institute_id;
        $this->tradeId        = (string) $s->iti_trade_id;
        $this->registrationNo = (string) $s->registration_no;
        $this->pnrNo          = (string) $s->pnr_no;
        $this->aadhaarNo      = (string) $s->aadhaar_no;
        $this->admissionDate  = $s->admission_date?->toDateString() ?? '';
        $this->existingPhoto  = $s->image;
        $this->viewingId      = null;
        $this->formOpen       = true;
    }

    public function closeForm(): void
    {
        $this->formOpen = false;
        $this->resetForm();
    }

    private function resetForm(): void
    {
        $this->reset([
            'editingId', 'year', 'status', 'name', 'fatherName', 'motherName', 'dob', 'gender', 'caste', 'mobile', 'state',
            'district', 'instituteId', 'tradeId', 'registrationNo', 'pnrNo', 'aadhaarNo', 'admissionDate', 'photo', 'existingPhoto', 'removePhoto',
            'keepFirstYear',
        ]);
        $this->resetErrorBag();
    }

    /** Another ITI: its own trades to pick from. */
    public function updatedInstituteId(): void
    {
        $this->tradeId = '';
        $this->year    = '1';
    }

    /** A one-year trade has no 2nd year. */
    public function updatedTradeId(): void
    {
        if ($this->year === '2' && (int) $this->trades()->whereKey($this->tradeId)->value('years') === 1) {
            $this->year = '1';
        }
    }

    public function clearPhoto(): void
    {
        $this->photo       = null;
        $this->removePhoto = true;
    }

    public function saveStudent(): void
    {
        foreach (['name', 'fatherName', 'motherName', 'mobile', 'district', 'registrationNo', 'pnrNo'] as $field) {
            $this->$field = trim($this->$field);
        }
        $this->aadhaarNo = preg_replace('/[\s-]+/', '', $this->aadhaarNo);   // "1234 5678 9012"

        $orgId = $this->orgId();
        $this->validate([
            'year'           => 'required|in:1,2',
            'status'         => 'required|in:' . implode(',', array_keys(ItiStudent::STATUSES)),
            'name'           => 'required|string|max:120',
            'fatherName'     => 'required|string|max:120',
            'motherName'     => 'required|string|max:120',
            'dob'            => 'nullable|date_format:Y-m-d|before:today',
            'gender'         => 'nullable|in:' . implode(',', ItiStudent::GENDERS),
            'caste'          => 'nullable|in:' . implode(',', ItiStudent::CASTES),
            'mobile'         => ['required', 'regex:/^\+?[0-9][0-9 \-]{6,18}$/'],
            'state'          => ['nullable', Rule::in(ItiStudent::STATES)],
            'district'       => 'nullable|string|max:80',
            'instituteId'    => ['required', Rule::exists('iti_institutes', 'id')->where('organization_id', $orgId)],
            'tradeId'        => ['required', Rule::exists('iti_trades', 'id')->where('organization_id', $orgId)
                ->where('iti_institute_id', (int) $this->instituteId)],
            'photo'          => 'nullable|image|max:1024',
            'registrationNo' => ['nullable', 'string', 'max:60', Rule::unique('iti_students', 'registration_no')
                ->where('organization_id', $orgId)->ignore($this->editingId)],
            'pnrNo'          => 'nullable|string|max:60',
            'aadhaarNo'      => 'nullable|digits:12',
            'admissionDate'  => 'nullable|date_format:Y-m-d',
        ], [
            'name.required'         => 'Please enter the student\'s name.',
            'fatherName.required'   => 'Please enter the father\'s name.',
            'motherName.required'   => 'Please enter the mother\'s name.',
            'mobile.required'       => 'Please enter the mobile number.',
            'instituteId.required'  => 'Please choose the ITI.',
            'tradeId.required'      => 'Please choose the trade.',
            'tradeId.exists'        => 'Please choose a trade of this ITI.',
            'photo.image'           => 'Please pick an image.',
            'photo.max'             => 'The photo must be 1 MB or smaller.',
            'mobile.regex'          => 'Enter a valid mobile number.',
            'dob.before'            => 'The date of birth must be before today.',
            'aadhaarNo.digits'      => 'An Aadhaar number has 12 digits.',
            'registrationNo.unique' => 'Another ITI student has this registration number.',
        ]);

        $student = $this->editingId
            ? $this->students()->find($this->editingId)
            : new ItiStudent(['organization_id' => $orgId, 'added_by' => Auth::id()]);
        if (!$student) {
            $this->closeForm();

            return;
        }

        $trade = $this->trades()->find((int) $this->tradeId);
        $year  = (int) $this->year;
        if ($year > $trade->years) {
            $this->addError('year', $trade->name . ' is a one-year trade.');

            return;
        }
        $was  = $student->exists ? (int) $student->year : null;
        if ($was === 2 && $year === 1 && $student->hasPaidFor(2)) {
            $this->addError('year', 'This student has paid 2nd year fee, so they cannot go back to the 1st year.');

            return;
        }

        $oldPhoto = $student->image;
        $photo    = $this->removePhoto ? null : $oldPhoto;
        if ($this->photo && !($photo = $this->upload($this->photo, 'students', 'photo'))) {
            return;
        }
        $newTrade = $student->exists && (int) $student->iti_trade_id !== $trade->id;

        $student->fill([
            'iti_institute_id' => $trade->iti_institute_id,
            'iti_trade_id'    => $trade->id,
            'image'           => $photo,
            'year'            => $year,
            'status'          => $this->status,
            'name'            => $this->name,
            'father_name'     => $this->fatherName,
            'mother_name'     => $this->motherName,
            'dob'             => $this->dob ?: null,
            'gender'          => $this->gender ?: null,
            'caste'           => $this->caste ?: null,
            'mobile'          => $this->mobile ?: null,
            'state'           => $this->state ?: null,
            'district'        => $this->district ?: null,
            'registration_no' => $this->registrationNo ?: null,
            'pnr_no'          => $this->pnrNo ?: null,
            'aadhaar_no'      => $this->aadhaarNo ?: null,
            'admission_date'  => $this->admissionDate ?: null,
        ]);

        DB::transaction(function () use ($student, $year, $was, $trade, $newTrade) {
            $student->save();
            $student->charge($year, $trade->feeOf($year));
            // Another trade: this year is charged at its fee.
            if ($newTrade) {
                ItiStudentFee::where('iti_student_id', $student->id)->where('year', $year)->update(['amount' => $trade->feeOf($year)]);
            }

            // Back to the 1st year: the 2nd's fee (nothing paid on it) goes.
            // To the 2nd, put in the 1st by mistake: the 1st's goes, if nothing is paid on it.
            $drop = match (true) {
                $was === 2 && $year === 1                         => 2,
                $was === 1 && $year === 2 && !$this->keepFirstYear => 1,
                default                                           => null,
            };
            if ($drop && !$student->hasPaidFor($drop)) {
                ItiStudentFee::where('iti_student_id', $student->id)->where('year', $drop)->delete();
            }
        });

        if ($oldPhoto !== $photo) {
            $this->forget($oldPhoto);
        }

        $this->notification()->success($was ? 'Student updated' : 'Student added');
        $this->closeForm();
    }

    public function view(int $id): void
    {
        $this->viewingId = $id;
    }

    public function closeView(): void
    {
        $this->viewingId = null;
    }

    public function confirmDelete(int $id): void
    {
        $this->deletingId = $id;
    }

    public function cancelDelete(): void
    {
        $this->deletingId = null;
    }

    /** A student whose fee was taken is not deleted: the receipts are the school's record. */
    public function deleteStudent(): void
    {
        $s = $this->students()->find($this->deletingId);
        $this->deletingId = null;
        if (!$s) {
            return;
        }

        $deleted = DB::transaction(function () use ($s) {
            ItiStudent::whereKey($s->id)->lockForUpdate()->first();
            if (ItiFeePayment::where('iti_student_id', $s->id)->exists()) {
                return false;
            }
            ItiStudentFee::where('iti_student_id', $s->id)->delete();

            return (bool) $s->delete();
        });

        if (!$deleted) {
            $this->notification()->error('This student has fee receipts', 'Mark them Completed instead, so the receipts stay.');

            return;
        }
        $this->forget($s->image);
        if ($this->viewingId === $s->id) {
            $this->viewingId = null;
        }
        $this->notification()->success('Student deleted');
    }

    // ─── Fees ────────────────────────────────────────────────────────────────

    public function openPay(int $id): void
    {
        $student = $this->students()->find($id);
        if (!$student) {
            return;
        }
        $this->closePay();
        $this->viewingId      = null;
        $this->payStudentId   = $student->id;
        $this->payDate        = now()->toDateString();
        $this->payCollectedBy = (string) Auth::user()?->name;
        $this->pickDueYear($student);
    }

    /** The first year with something due, and that much. */
    private function pickDueYear(ItiStudent $student): void
    {
        $ledger = $student->ledger();
        $due    = array_filter($ledger, fn ($y) => $y['balance'] > 0);

        $this->payYear   = (string) (array_key_first($due) ?? array_key_last($ledger) ?? $student->year);
        $this->payAmount = $due ? (string) reset($due)['balance'] : '';
    }

    public function updatedPayYear(): void
    {
        $balance = $this->students()->find($this->payStudentId)?->ledger()[(int) $this->payYear]['balance'] ?? 0;
        $this->payAmount = $balance > 0 ? (string) $balance : '';
        $this->resetErrorBag('payAmount');
    }

    public function closePay(): void
    {
        $this->reset([
            'payStudentId', 'lastPaymentId', 'deletingPaymentId', 'payYear', 'payAmount', 'payDate', 'payMode',
            'payCollectedBy', 'payRemark',
        ]);
        $this->resetErrorBag();
    }

    public function savePayment(): void
    {
        $this->validate([
            'payYear'        => 'required|in:1,2',
            'payAmount'      => 'required|numeric|min:1|max:99999999',
            'payDate'        => 'required|date_format:Y-m-d|before_or_equal:today',
            'payMode'        => 'required|in:' . implode(',', array_keys(ItiFeePayment::MODES)),
            'payCollectedBy' => 'required|string|max:255',
            'payRemark'      => 'nullable|string|max:255',
        ], [
            'payAmount.required'      => 'Enter the amount.',
            'payDate.before_or_equal' => 'The date cannot be after today.',
            'payCollectedBy.required' => 'Enter who collected it.',
        ]);

        $amount = round((float) $this->payAmount, 2);
        $year   = (int) $this->payYear;

        $payment = DB::transaction(function () use ($amount, $year) {
            // Locked, so two desks cannot take the same balance twice.
            $student = $this->students()->lockForUpdate()->find($this->payStudentId);
            if (!$student) {
                return null;
            }
            $due = $student->ledger()[$year]['balance'] ?? 0;
            if ($amount > $due + 0.001) {
                $this->addError('payAmount', $due > 0
                    ? 'Only ₹' . number_format($due, 2) . ' is due for the ' . ItiStudent::YEARS[$year] . '.'
                    : 'Nothing is due for the ' . ItiStudent::YEARS[$year] . '.');

                return null;
            }

            return ItiFeePayment::create([
                'organization_id' => $student->organization_id,
                'iti_student_id'  => $student->id,
                'year'            => $year,
                'amount'          => $amount,
                'payment_mode'    => $this->payMode,
                'payment_date'    => $this->payDate,
                'submitted_by'    => trim($this->payCollectedBy),
                'remark'          => trim($this->payRemark) ?: null,
                'created_by'      => Auth::id(),
            ]);
        });
        if (!$payment) {
            return;
        }

        // The panel stays, with the new receipt ready to print.
        $this->lastPaymentId = $payment->id;
        $this->payRemark     = '';
        $this->pickDueYear($payment->student);
        $this->notification()->success('₹' . number_format($amount, 2) . ' received · ' . $payment->receipt_number);
    }

    /** As the school's own fee: a payment is deleted only where Delete Fee is on (Schools → Other). */
    public function canDeletePayments(): bool
    {
        return (bool) Organization::find($this->orgId())?->hasModule('fee_delete');
    }

    public function askDeletePayment(int $id): void
    {
        $this->deletingPaymentId = $this->canDeletePayments() ? $id : null;
    }

    public function cancelDeletePayment(): void
    {
        $this->deletingPaymentId = null;
    }

    public function deletePayment(): void
    {
        $payment = $this->deletingPaymentId && $this->canDeletePayments()
            ? $this->payments()->with('student')->find($this->deletingPaymentId)
            : null;
        $this->deletingPaymentId = null;
        if (!$payment) {
            return;
        }
        $payment->delete();
        if ($this->lastPaymentId === $payment->id) {
            $this->lastPaymentId = null;
        }
        if ($payment->student && $this->payStudentId === $payment->student->id) {
            $this->pickDueYear($payment->student);
        }
        $this->notification()->success('Payment ' . $payment->receipt_number . ' deleted');
    }

    // ─── Master data ─────────────────────────────────────────────────────────

    public function openMaster(?int $id = null): void
    {
        $this->closeMaster();
        if ($id !== null) {
            $iti = $this->institutes()->with('trades')->find($id);
            if (!$iti) {
                return;
            }
            $this->masterId     = $iti->id;
            $this->itiName      = $iti->name;
            $this->itiCode      = (string) $iti->code;
            $this->existingLogo = $iti->logo;
            $this->tradeRows    = $iti->trades->map(fn (ItiTrade $t) => [
                'id'    => $t->id,
                'name'  => $t->name,
                'years' => (string) $t->years,
                'fee1'  => (string) (float) $t->first_year_fee,
                'fee2'  => (string) (float) $t->second_year_fee,
            ])->all();
        } else {
            foreach (ItiTrade::USUAL as $name) {
                $this->addTrade($name);
            }
        }
        $this->masterOpen = true;
    }

    public function closeMaster(): void
    {
        $this->reset(['masterOpen', 'masterId', 'itiName', 'itiCode', 'logo', 'existingLogo', 'removeLogo', 'tradeRows']);
        $this->resetErrorBag();
    }

    public function addTrade(string $name = ''): void
    {
        $this->tradeRows[] = ['id' => null, 'name' => $name, 'years' => '2', 'fee1' => '', 'fee2' => ''];
    }

    public function removeTrade(int $index): void
    {
        $id = $this->tradeRows[$index]['id'] ?? null;
        if ($id && $this->students()->where('iti_trade_id', (int) $id)->exists()) {
            $this->addError("tradeRows.{$index}.name", 'It has students, so it cannot be removed.');

            return;
        }
        unset($this->tradeRows[$index]);
        $this->tradeRows = array_values($this->tradeRows);
        $this->resetErrorBag();
    }

    public function clearLogo(): void
    {
        $this->logo       = null;
        $this->removeLogo = true;
    }

    public function saveMaster(): void
    {
        $this->itiName = trim($this->itiName);
        $this->itiCode = trim($this->itiCode);
        // A row left wholly blank is ignored, not an error.
        $this->tradeRows = array_values(array_filter(array_map(fn ($r) => [
            'id'    => isset($r['id']) ? (int) $r['id'] ?: null : null,
            'name'  => trim((string) ($r['name'] ?? '')),
            'years' => (string) ($r['years'] ?? '2'),
            'fee1'  => trim((string) ($r['fee1'] ?? '')),
            'fee2'  => trim((string) ($r['fee2'] ?? '')),
        ], $this->tradeRows), fn ($r) => $r['id'] || $r['name'] !== '' || $r['fee1'] !== '' || $r['fee2'] !== ''));

        $rules = [
            'itiName'           => 'required|string|max:255',
            'itiCode'           => 'nullable|string|max:60',
            'logo'              => 'nullable|image|max:2048',
            'tradeRows'         => 'required|array|min:1|max:50',
            'tradeRows.*.name'  => 'required|string|max:120|distinct:ignore_case',
            'tradeRows.*.years' => 'required|in:1,2',
            'tradeRows.*.fee1'  => 'required|numeric|min:0|max:99999999',
            'tradeRows.*.fee2'  => 'nullable|numeric|min:0|max:99999999',
        ];
        foreach ($this->tradeRows as $i => $row) {
            if ($row['years'] === '2') {
                $rules["tradeRows.{$i}.fee2"] = 'required|numeric|min:0|max:99999999';
            }
        }
        $this->validate($rules, [
            'itiName.required'          => 'Please enter the ITI\'s name.',
            'logo.image'                => 'The logo must be an image.',
            'logo.max'                  => 'The logo may not be larger than 2 MB.',
            'tradeRows.required'        => 'Add at least one trade.',
            'tradeRows.*.name.required' => 'Enter the trade.',
            'tradeRows.*.name.distinct' => 'This trade is already listed.',
            'tradeRows.*.fee1.required' => 'Enter the fee.',
            'tradeRows.*.fee2.required' => 'Enter the fee.',
            'tradeRows.*.fee1.numeric'  => 'Enter a number.',
            'tradeRows.*.fee2.numeric'  => 'Enter a number.',
        ]);

        $orgId = $this->orgId();
        $iti   = $this->masterId
            ? $this->institutes()->with('trades')->find($this->masterId)
            : new ItiInstitute(['organization_id' => $orgId]);
        if (!$iti) {
            $this->closeMaster();

            return;
        }

        $had  = $iti->exists ? $iti->trades->keyBy('id') : collect();
        $kept = array_filter(array_column($this->tradeRows, 'id'), fn ($id) => $had->has($id));
        $gone = $had->keys()->diff($kept);
        if ($gone->isNotEmpty() && $this->students()->whereIn('iti_trade_id', $gone)->exists()) {
            $this->addError('tradeRows', 'A trade with students cannot be removed.');

            return;
        }
        foreach ($this->tradeRows as $i => $row) {
            if ($row['years'] === '1' && $row['id'] && $this->students()->where('iti_trade_id', $row['id'])->where('year', 2)->exists()) {
                $this->addError("tradeRows.{$i}.years", 'It has 2nd year students.');

                return;
            }
        }

        $oldLogo = $iti->logo;
        $logo    = $this->removeLogo ? null : $oldLogo;
        if ($this->logo && !($logo = $this->upload($this->logo, 'logos', 'logo'))) {
            return;
        }

        DB::transaction(function () use ($iti, $logo, $had, $gone, $orgId) {
            $iti->fill(['name' => $this->itiName, 'code' => $this->itiCode ?: null, 'logo' => $logo, 'updated_by' => Auth::id()])->save();
            if ($gone->isNotEmpty()) {
                $this->trades()->whereIn('id', $gone)->delete();
            }

            foreach ($this->tradeRows as $row) {
                $trade = $had->get($row['id']) ?? new ItiTrade(['organization_id' => $orgId, 'iti_institute_id' => $iti->id]);
                $was   = $trade->exists ? [1 => $trade->feeOf(1), 2 => $trade->feeOf(2)] : null;
                $trade->fill([
                    'name'            => $row['name'],
                    'years'           => (int) $row['years'],
                    'first_year_fee'  => round((float) $row['fee1'], 2),
                    'second_year_fee' => $row['years'] === '2' ? round((float) $row['fee2'], 2) : 0,
                ])->save();

                // A changed fee reaches the students in that year now.
                foreach ($was ?? [] as $year => $old) {
                    if (abs($old - $trade->feeOf($year)) >= 0.005) {
                        ItiStudentFee::where('organization_id', $orgId)->where('year', $year)
                            ->whereIn('iti_student_id', $this->students()->where('iti_trade_id', $trade->id)
                                ->where('status', 'active')->where('year', $year)->select('id'))
                            ->update(['amount' => $trade->feeOf($year)]);
                    }
                }
            }
        });
        if ($oldLogo !== $logo) {
            $this->forget($oldLogo);
        }

        $this->closeMaster();
        $this->notification()->success('Master data saved');
    }

    public function confirmDeleteIti(int $id): void
    {
        $this->deletingItiId = $id;
    }

    public function cancelDeleteIti(): void
    {
        $this->deletingItiId = null;
    }

    public function deleteIti(): void
    {
        $iti = $this->institutes()->find($this->deletingItiId);
        $this->deletingItiId = null;
        if (!$iti) {
            return;
        }
        if ($this->students()->where('iti_institute_id', $iti->id)->exists()) {
            $this->notification()->error('This ITI has students', 'It can be edited, but not deleted.');

            return;
        }
        DB::transaction(function () use ($iti) {
            $this->trades()->where('iti_institute_id', $iti->id)->delete();
            $iti->delete();
        });
        $this->forget($iti->logo);
        $this->notification()->success('ITI deleted');
    }

    // ─── What the tabs show ──────────────────────────────────────────────────

    private function analytics(): array
    {
        $orgId    = $this->orgId();
        $students = $this->students()->with('trade:id,name')->withFee()->get();
        $active   = $students->where('status', 'active');

        $owed = ItiStudentFee::where('organization_id', $orgId)->groupBy('year')->selectRaw('year, sum(amount) as total')->pluck('total', 'year');
        $paid = $this->payments()->groupBy('year')->selectRaw('year, sum(amount) as total')->pluck('total', 'year');

        $years = [];
        foreach (ItiStudent::YEARS as $year => $label) {
            $fee = (float) ($owed[$year] ?? 0);
            $got = (float) ($paid[$year] ?? 0);
            $years[$year] = [
                'label'     => $label,
                'students'  => $active->where('year', $year)->count(),
                'fee'       => $fee,
                'collected' => $got,
                'balance'   => max(0, $fee - $got),
                'rate'      => $fee > 0 ? min(100, (int) round($got / $fee * 100)) : 0,
            ];
        }

        $from   = now()->startOfMonth()->subMonths(11);
        $recent = $this->payments()->where('payment_date', '>=', $from->toDateString())->get(['amount', 'payment_date']);
        $months = collect(range(0, 11))->map(fn ($i) => $from->copy()->addMonths($i));

        // The cards' sparklines: how each figure stood at the end of the last 12
        // months. A student counts from the day of admission (else the day added).
        $upTo   = fn ($rows, callable $on, ?callable $of = null) => $months->map(function (Carbon $m) use ($rows, $on, $of) {
            $in = $rows->filter(fn ($r) => $on($r) && $on($r)->lte($m->copy()->endOfMonth()));

            return $of ? (float) $in->sum($of) : $in->count();
        })->all();
        $joined = fn ($s) => $s->admission_date ? Carbon::parse($s->admission_date) : $s->created_at;
        $feeUp  = $upTo(ItiStudentFee::where('organization_id', $orgId)->get(['amount', 'created_at']), fn ($r) => $r->created_at, fn ($r) => (float) $r->amount);
        $paidUp = $upTo($this->payments()->get(['amount', 'payment_date']), fn ($p) => $p->payment_date, fn ($p) => (float) $p->amount);

        $charged  = $students->filter(fn ($s) => $s->fee_total > 0);
        $total    = (float) $owed->sum();
        $received = (float) $paid->sum();
        $balance  = (float) $students->sum(fn ($s) => max(0, $s->fee_total - $s->fee_paid));

        return [
            'total'     => $active->count(),
            'completed' => $students->where('status', 'completed')->count(),
            'years'     => $years,
            'fee'       => $total,
            'collected' => $received,
            'balance'   => $balance,
            'rate'      => $total > 0 ? min(100, (int) round($received / $total * 100)) : 0,
            'today'     => (float) $recent->filter(fn ($p) => $p->payment_date->isToday())->sum('amount'),
            'thisMonth' => (float) $recent->filter(fn ($p) => $p->payment_date->isSameMonth(now()))->sum('amount'),
            'months'    => [
                'labels' => $months->map(fn (Carbon $m) => $m->format('M'))->all(),
                'values' => $months->map(fn (Carbon $m) => (float) $recent->filter(fn ($p) => $p->payment_date->isSameMonth($m))->sum('amount'))->all(),
            ],
            'series'    => [
                'students'  => $upTo($active, $joined),
                'year1'     => $upTo($active->where('year', 1), $joined),
                'year2'     => $upTo($active->where('year', 2), $joined),
                'completed' => $upTo($students->where('status', 'completed'), $joined),
                'fee'       => $feeUp,
                'collected' => $paidUp,
                'balance'   => array_map(fn ($f, $p) => max(0, $f - $p), $feeUp, $paidUp),
                'months'    => $months->map(fn (Carbon $m) => (float) $recent->filter(fn ($p) => $p->payment_date->isSameMonth($m))->sum('amount'))->all(),
            ],
            'standing'  => [
                'full' => $charged->filter(fn ($s) => $s->fee_paid >= $s->fee_total)->count(),
                'part' => $charged->filter(fn ($s) => $s->fee_paid > 0 && $s->fee_paid < $s->fee_total)->count(),
                'none' => $charged->filter(fn ($s) => $s->fee_paid <= 0)->count(),
            ],
            'trades'    => $active->groupBy(fn ($s) => $s->trade?->name ?? 'Not given')
                ->map(fn ($g, $trade) => ['label' => $trade, 'count' => $g->count()])->sortByDesc('count')->values()->all(),
            'modes'     => $this->payments()->groupBy('payment_mode')->selectRaw('payment_mode, sum(amount) as total, count(*) as receipts')
                ->get()->sortByDesc('total')->values(),
            'latest'    => $this->payments()->with('student:id,name,year')->orderByDesc('payment_date')->orderByDesc('id')->limit(8)->get(),
            'topDue'    => $students->filter(fn ($s) => $s->fee_total > $s->fee_paid)
                ->sortByDesc(fn ($s) => $s->fee_total - $s->fee_paid)->take(8)->values(),
        ];
    }

    public function render()
    {
        $data = ['rows' => null, 'tradeNames' => collect(), 'counts' => [], 'hasMaster' => $this->trades()->exists()];

        if ($this->tab === 'analytics') {
            $data['stats'] = $this->analytics();
        }

        if (in_array($this->tab, ['students', 'fees'], true)) {
            $data['rows'] = $this->students()->withFee()->with(['trade:id,name', 'institute:id,name'])
                ->search($this->search)
                ->when($this->filterYear !== '', fn ($q) => $q->where('year', (int) $this->filterYear))
                ->when($this->filterTrade !== '', fn ($q) => $q->whereIn('iti_trade_id', $this->trades()->where('name', $this->filterTrade)->select('id')))
                ->when($this->tab === 'students' && $this->filterStatus !== '', fn ($q) => $q->where('status', $this->filterStatus))
                ->when($this->tab === 'fees' && $this->filterFee !== '', fn ($q) => $q->feeStatus($this->filterFee))
                ->orderBy('name')->orderBy('id')
                ->paginate(20);
            $data['tradeNames'] = $this->trades()->distinct()->orderBy('name')->pluck('name');
            $data['counts'] = $this->students()->where('status', 'active')->groupBy('year')
                ->selectRaw('year, count(*) as total')->pluck('total', 'year')->all();
            $data['anyStudents'] = $this->students()->exists();
        }

        if ($this->tab === 'master') {
            $data['itis'] = $this->institutes()->with('trades')->withCount('students')->orderBy('id')->get();
        }

        if ($this->formOpen) {
            $data['formItis']   = $this->institutes()->orderBy('name')->get(['id', 'name', 'code']);
            $data['formTrades'] = $this->instituteId !== ''
                ? $this->trades()->where('iti_institute_id', (int) $this->instituteId)->orderBy('id')->get()
                : collect();
        }

        $paying = $this->payStudentId ? $this->students()->with(['payments', 'trade'])->find($this->payStudentId) : null;
        $viewed = $this->viewingId ? $this->students()->with(['payments', 'trade', 'institute'])->find($this->viewingId) : null;

        return view('livewire.admin.iti', $data + [
            'paying'       => $paying,
            'payLedger'    => $paying?->ledger() ?? [],
            'viewed'       => $viewed,
            'viewLedger'   => $viewed?->ledger() ?? [],
            'moveToSecond' => $this->formOpen && $this->editingId && $this->year === '2'
                && (int) $this->students()->whereKey($this->editingId)->value('year') === 1
                && !ItiStudent::find($this->editingId)?->hasPaidFor(1),
        ]);
    }
}
