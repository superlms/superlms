<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Super Admin → Payroll → Payout (user's ask of 2026-12-26): an employee's
 * salary increments and decrements, each from a month on, so the months before
 * it keep the salary they had.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('super_admin_salary_changes')) {
            Schema::create('super_admin_salary_changes', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('super_admin_employee_id');
                $t->string('from_month', 7);     // YYYY-MM, the first month on the new salary
                $t->decimal('old_salary', 12, 2);
                $t->decimal('new_salary', 12, 2);
                $t->string('note')->nullable();
                $t->string('changed_by')->nullable();
                $t->timestamps();
                $t->foreign('super_admin_employee_id', 'sa_sal_chg_emp')->references('id')->on('super_admin_employees')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('super_admin_salary_changes');
    }
};
