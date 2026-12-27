<?php

namespace App\Models\SuperAdmin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One salary transfer through RazorpayX (App\Support\SalaryPayouts). */
class SuperAdminSalaryPayout extends Model
{
    /** Asked for, and the money may still go out: nothing else is paid for that month meanwhile. */
    public const GOING = ['sending', 'pending', 'queued', 'scheduled', 'processing'];

    /** Ended without the money reaching the employee. */
    public const ENDED = ['failed', 'reversed', 'rejected', 'cancelled'];

    protected $fillable = [
        'super_admin_employee_id', 'month', 'amount', 'status', 'is_test', 'idempotency_key', 'key_id', 'from_account',
        'razorpay_id', 'utr', 'mode', 'beneficiary', 'error', 'attempts', 'salary_payment_id', 'requested_by_id',
        'requested_by', 'processed_at',
    ];

    protected $casts = [
        'amount'       => 'decimal:2',
        'is_test'      => 'boolean',
        'beneficiary'  => 'encrypted:array',
        'processed_at' => 'datetime',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(SuperAdminEmployee::class, 'super_admin_employee_id');
    }

    public function going(): bool
    {
        return in_array($this->status, self::GOING, true);
    }

    /** @return array{0: string, 1: string} its words and tone (ok | warn | bad) */
    public function stand(): array
    {
        return match ($this->status) {
            'processed'             => ['Paid', 'ok'],
            'sending'               => ['Being sent', 'warn'],
            'pending'               => ['Waiting for approval in Razorpay', 'warn'],
            'queued'                => ['Waiting for balance', 'warn'],
            'scheduled'             => ['Scheduled', 'warn'],
            'processing'            => ['With the bank', 'warn'],
            'reversed'              => ['Returned by the bank', 'bad'],
            'rejected'              => ['Rejected', 'bad'],
            'cancelled'             => ['Cancelled', 'bad'],
            default                 => ['Failed', 'bad'],
        };
    }
}
