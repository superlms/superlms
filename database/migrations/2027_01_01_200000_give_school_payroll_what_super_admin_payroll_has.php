<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin → Payroll like the Super Admin's (user's ask of 2027-01-01): the
 * salary's split and monthly deductions on the employee, a month's extra
 * earnings / deductions, the salary slips kept as given, increments, the
 * employees' documents, and each school's own payroll settings. Nothing that
 * is there already changes: every new column is empty or 0.
 */
return new class extends Migration
{
    private const MONEY = ['hra', 'conveyance', 'special_allowance', 'pf', 'professional_tax', 'tds'];

    public function up(): void
    {
        foreach (self::MONEY as $c) {
            if (!Schema::hasColumn('admin_employees', $c)) {
                Schema::table('admin_employees', fn (Blueprint $t) => $t->decimal($c, 10, 2)->default(0));
            }
        }
        foreach (['pan', 'uan'] as $c) {
            if (!Schema::hasColumn('admin_employees', $c)) {
                Schema::table('admin_employees', fn (Blueprint $t) => $t->string($c, 20)->nullable());
            }
        }
        if (!Schema::hasColumn('admin_employees', 'salary_split')) {
            Schema::table('admin_employees', fn (Blueprint $t) => $t->text('salary_split')->nullable());
        }

        $whose = function (Blueprint $t, string $key) {
            $t->id();
            $t->unsignedBigInteger('organization_id');
            $t->unsignedBigInteger('admin_employee_id');
            $t->foreign('organization_id', $key . '_org')->references('id')->on('organizations')->cascadeOnDelete();
            $t->foreign('admin_employee_id', $key . '_emp')->references('id')->on('admin_employees')->cascadeOnDelete();
        };

        if (!Schema::hasTable('admin_salary_adjustments')) {
            Schema::create('admin_salary_adjustments', function (Blueprint $t) use ($whose) {
                $whose($t, 'adm_sal_adj');
                $t->string('month', 7);
                $t->string('kind', 10);          // earning | deduction
                $t->string('label', 100);
                $t->decimal('amount', 10, 2);
                $t->timestamps();
                $t->index(['organization_id', 'month'], 'adm_sal_adj_month');
            });
        }

        if (!Schema::hasTable('admin_salary_changes')) {
            Schema::create('admin_salary_changes', function (Blueprint $t) use ($whose) {
                $whose($t, 'adm_sal_chg');
                $t->string('from_month', 7);     // YYYY-MM, the first month on the new salary
                $t->decimal('old_salary', 12, 2);
                $t->decimal('new_salary', 12, 2);
                $t->string('note')->nullable();
                $t->string('changed_by')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('admin_employee_documents')) {
            Schema::create('admin_employee_documents', function (Blueprint $t) use ($whose) {
                $whose($t, 'adm_emp_doc');
                $t->string('title');
                $t->string('file_path');         // S3 key; private, opened through a signed link
                $t->string('file_name');
                $t->unsignedBigInteger('file_size')->default(0);
                $t->string('mime_type')->nullable();
                $t->unsignedBigInteger('uploaded_by')->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('admin_payroll_settings')) {
            Schema::create('admin_payroll_settings', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('organization_id')->unique('adm_pay_set_once');
                $t->unsignedTinyInteger('paid_leaves')->default(1);
                $t->unsignedTinyInteger('pay_day')->default(7);
                $t->string('weekly_offs', 20)->default('0');      // "0,6" (0 Sunday … 6 Saturday), or "none"
                $t->timestamps();
                $t->foreign('organization_id', 'adm_pay_set_org')->references('id')->on('organizations')->cascadeOnDelete();
            });
        }

        // Last: the page takes the slips' table as the sign that all of it is here.
        if (!Schema::hasTable('admin_payslips')) {
            Schema::create('admin_payslips', function (Blueprint $t) use ($whose) {
                $whose($t, 'adm_payslip');
                $t->string('month', 7);
                $t->longText('data');            // the figures and the person's details as on the slip
                $t->timestamps();
                $t->unique(['admin_employee_id', 'month'], 'adm_payslip_once');
            });
        }
    }

    public function down(): void
    {
        foreach (['admin_payslips', 'admin_payroll_settings', 'admin_employee_documents', 'admin_salary_changes', 'admin_salary_adjustments'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('admin_employees', fn (Blueprint $t) => $t->dropColumn([...self::MONEY, 'pan', 'uan', 'salary_split']));
    }
};
