<?php

namespace App\Models\Admin\Iti;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Admin → More → ITI: a student in the 1st or 2nd year. */
class ItiStudent extends Model
{
    public const YEARS        = [1 => '1st Year', 2 => '2nd Year'];
    public const STATUSES     = ['active' => 'Studying', 'completed' => 'Completed'];
    public const GENDERS      = ['Male', 'Female', 'Other'];
    public const CASTES       = ['General', 'OBC', 'SC', 'ST', 'EWS'];

    public const STATES = [
        'Andaman and Nicobar Islands', 'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chandigarh', 'Chhattisgarh',
        'Dadra and Nagar Haveli and Daman and Diu', 'Delhi', 'Goa', 'Gujarat', 'Haryana', 'Himachal Pradesh',
        'Jammu and Kashmir', 'Jharkhand', 'Karnataka', 'Kerala', 'Ladakh', 'Lakshadweep', 'Madhya Pradesh', 'Maharashtra',
        'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Puducherry', 'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu',
        'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand', 'West Bengal',
    ];

    /** What a student owes and has paid, as SQL on iti_students. */
    private const OWED = '(select coalesce(sum(f.amount), 0) from iti_student_fees f where f.iti_student_id = iti_students.id)';
    private const PAID = '(select coalesce(sum(p.amount), 0) from iti_fee_payments p where p.iti_student_id = iti_students.id)';

    protected $fillable = [
        'organization_id', 'iti_institute_id', 'iti_trade_id', 'year', 'status', 'name', 'father_name', 'mother_name',
        'dob', 'gender', 'caste', 'mobile', 'state', 'district', 'image', 'registration_no', 'pnr_no', 'aadhaar_no', 'admission_date', 'added_by',
    ];

    protected $casts = ['year' => 'integer', 'dob' => 'date', 'admission_date' => 'date'];

    public function institute()
    {
        return $this->belongsTo(ItiInstitute::class, 'iti_institute_id');
    }

    public function trade()
    {
        return $this->belongsTo(ItiTrade::class, 'iti_trade_id');
    }

    public function fees()
    {
        return $this->hasMany(ItiStudentFee::class)->orderBy('year');
    }

    public function payments()
    {
        return $this->hasMany(ItiFeePayment::class)->orderByDesc('payment_date')->orderByDesc('id');
    }

    /** Each row with fee_total and fee_paid. */
    public function scopeWithFee(Builder $q): Builder
    {
        return $q->select('iti_students.*')
            ->selectRaw(self::OWED . ' as fee_total')
            ->selectRaw(self::PAID . ' as fee_paid');
    }

    /** due | paid | none (nothing paid yet) */
    public function scopeFeeStatus(Builder $q, string $status): Builder
    {
        return match ($status) {
            'due'   => $q->whereRaw(self::OWED . ' > ' . self::PAID),
            'paid'  => $q->whereRaw(self::OWED . ' > 0')->whereRaw(self::OWED . ' <= ' . self::PAID),
            'none'  => $q->whereRaw(self::OWED . ' > 0')->whereRaw(self::PAID . ' = 0'),
            default => $q,
        };
    }

    public function scopeSearch(Builder $q, string $term): Builder
    {
        $term = trim($term);

        return $term === '' ? $q : $q->where(function ($w) use ($term) {
            foreach (['name', 'father_name', 'mobile', 'registration_no', 'pnr_no', 'aadhaar_no'] as $column) {
                $w->orWhere($column, 'like', "%{$term}%");
            }
        });
    }

    /** Year by year, read fresh: [1 => ['label', 'fee', 'paid', 'balance'], …] for the years charged. */
    public function ledger(): array
    {
        $paid = ItiFeePayment::where('iti_student_id', $this->id)
            ->groupBy('year')->selectRaw('year, sum(amount) as total')->pluck('total', 'year');

        return $this->fees()->get()->mapWithKeys(function (ItiStudentFee $fee) use ($paid) {
            $got = round((float) ($paid[$fee->year] ?? 0), 2);

            return [$fee->year => [
                'label'   => self::YEARS[$fee->year] ?? 'Year ' . $fee->year,
                'fee'     => (float) $fee->amount,
                'paid'    => $got,
                'balance' => round(max(0, (float) $fee->amount - $got), 2),
            ]];
        })->all();
    }

    /** Charge this year's fee, unless the student is charged for it already. */
    public function charge(int $year, float $amount): void
    {
        ItiStudentFee::firstOrCreate(
            ['iti_student_id' => $this->id, 'year' => $year],
            ['organization_id' => $this->organization_id, 'amount' => $amount],
        );
    }

    public function hasPaidFor(int $year): bool
    {
        return ItiFeePayment::where('iti_student_id', $this->id)->where('year', $year)->exists();
    }
}
