<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Super Admin → Payroll (user's ask of 2026-12-27): salaries sent to the
 * employee's bank through RazorpayX Payouts. One row per transfer asked for;
 * the salary payment itself is written only once Razorpay says it is processed.
 * No foreign keys: the record of money sent outlives the employee's.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('super_admin_salary_payouts')) {
            Schema::create('super_admin_salary_payouts', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('super_admin_employee_id');
                $t->string('month', 7);                          // YYYY-MM
                $t->decimal('amount', 12, 2);
                $t->string('status', 20)->default('sending');    // App\Models\SuperAdmin\SuperAdminSalaryPayout
                $t->boolean('is_test')->default(false);          // sent with test keys: no money moved
                $t->string('idempotency_key', 36)->unique();     // also Razorpay's reference_id
                $t->string('key_id')->nullable();                // the Razorpay key it was sent with
                $t->string('from_account')->nullable();
                $t->string('razorpay_id')->nullable()->unique();
                $t->string('utr')->nullable();
                $t->string('mode', 10)->default('IMPS');
                $t->text('beneficiary');                         // encrypted: name, bank, account, ifsc, email, mobile
                $t->string('error', 500)->nullable();
                $t->unsignedInteger('attempts')->default(0);
                $t->unsignedBigInteger('salary_payment_id')->nullable()->index();
                $t->unsignedBigInteger('requested_by_id')->nullable();
                $t->string('requested_by')->nullable();
                $t->timestamp('processed_at')->nullable();
                $t->timestamps();
                $t->index(['super_admin_employee_id', 'month']);
                $t->index('status');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('super_admin_salary_payouts');
    }
};
