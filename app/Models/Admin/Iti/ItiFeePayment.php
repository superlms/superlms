<?php

namespace App\Models\Admin\Iti;

use App\Models\Organization;
use App\Support\ReceiptNumber;
use Illuminate\Database\Eloquent\Model;

/** An ITI fee payment, with its own receipt series: ITI-{school}-{year}-{00001}. */
class ItiFeePayment extends Model
{
    public const MODES = [
        'cash'          => 'Cash',
        'online'        => 'Online',
        'upi'           => 'UPI',
        'cheque'        => 'Cheque',
        'bank_transfer' => 'Bank Transfer',
    ];

    protected $fillable = [
        'organization_id', 'iti_student_id', 'year', 'amount', 'payment_mode',
        'payment_date', 'submitted_by', 'remark', 'receipt_number', 'created_by',
    ];

    protected $casts = ['year' => 'integer', 'amount' => 'decimal:2', 'payment_date' => 'date'];

    protected static function booted(): void
    {
        // Save it inside a transaction: the series is locked until it commits.
        static::creating(function (self $payment) {
            $payment->receipt_number = $payment->receipt_number
                ?: ReceiptNumber::next('ITI-' . $payment->organization_id . '-' . date('Y') . '-', ['iti_fee_payments']);
        });
    }

    public function modeLabel(): string
    {
        return self::MODES[$this->payment_mode] ?? ucfirst(str_replace('_', ' ', (string) $this->payment_mode));
    }

    public function student()
    {
        return $this->belongsTo(ItiStudent::class, 'iti_student_id');
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }
}
