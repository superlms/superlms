<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Super Admin → Payroll as a company runs it (user's ask of 2026-12-26): the
 * salary's break-up and monthly deductions on the employee, a month's extra
 * earnings / deductions, the salary slip's figures kept as they were given,
 * and the office's own biometric machine with its punches. The schools'
 * machines (biometric_*) are not touched.
 */
return new class extends Migration
{
    private const EMPLOYEE = ['hra', 'conveyance', 'special_allowance', 'pf', 'professional_tax', 'tds'];

    public function up(): void
    {
        foreach (self::EMPLOYEE as $c) {
            if (!Schema::hasColumn('super_admin_employees', $c)) {
                Schema::table('super_admin_employees', fn (Blueprint $t) => $t->decimal($c, 10, 2)->default(0));
            }
        }
        foreach (['pan', 'uan'] as $c) {
            if (!Schema::hasColumn('super_admin_employees', $c)) {
                Schema::table('super_admin_employees', fn (Blueprint $t) => $t->string($c, 20)->nullable());
            }
        }
        if (!Schema::hasColumn('super_admin_employees', 'biometric_no')) {
            Schema::table('super_admin_employees', fn (Blueprint $t) => $t->unsignedInteger('biometric_no')->nullable()->unique());
        }

        foreach (['punch_in', 'punch_out'] as $c) {
            if (!Schema::hasColumn('super_admin_attendances', $c)) {
                Schema::table('super_admin_attendances', fn (Blueprint $t) => $t->time($c)->nullable());
            }
        }
        if (!Schema::hasColumn('super_admin_attendances', 'source')) {
            // null = marked by hand, biometric = the office's machine
            Schema::table('super_admin_attendances', fn (Blueprint $t) => $t->string('source', 16)->nullable());
        }

        if (!Schema::hasTable('super_admin_salary_adjustments')) {
            Schema::create('super_admin_salary_adjustments', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('super_admin_employee_id');
                $t->string('month', 7);
                $t->string('kind', 10);          // earning | deduction
                $t->string('label', 100);
                $t->decimal('amount', 10, 2);
                $t->timestamps();
                $t->index(['month', 'super_admin_employee_id'], 'sa_salary_adj_month');
                $t->foreign('super_admin_employee_id', 'sa_salary_adj_emp')->references('id')->on('super_admin_employees')->cascadeOnDelete();
            });
        }

        if (!Schema::hasTable('super_admin_payslips')) {
            Schema::create('super_admin_payslips', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('super_admin_employee_id');
                $t->string('month', 7);
                $t->longText('data');            // the figures and the person's details as on the slip
                $t->timestamps();
                $t->unique(['super_admin_employee_id', 'month'], 'sa_payslip_once');
                $t->foreign('super_admin_employee_id', 'sa_payslip_emp')->references('id')->on('super_admin_employees')->cascadeOnDelete();
            });
        }

        if (!Schema::hasTable('staff_biometric_devices')) {
            Schema::create('staff_biometric_devices', function (Blueprint $t) {
                $t->id();
                $t->string('serial_number', 64)->unique();
                $t->string('name')->nullable();
                $t->string('protocol', 8)->nullable();
                $t->timestamp('last_seen_at')->nullable();
                $t->string('last_ip', 64)->nullable();
                $t->string('attlog_stamp', 32)->nullable();
                $t->timestamps();
            });
        }

        if (!Schema::hasTable('staff_biometric_punches')) {
            Schema::create('staff_biometric_punches', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('staff_biometric_device_id');
                $t->unsignedBigInteger('super_admin_employee_id')->nullable();
                $t->string('number', 20);
                $t->dateTime('punched_at');
                $t->timestamps();
                $t->unique(['staff_biometric_device_id', 'number', 'punched_at'], 'staff_punch_once');
                $t->index(['super_admin_employee_id', 'punched_at'], 'staff_punch_emp');
                $t->foreign('super_admin_employee_id', 'staff_punch_emp_fk')->references('id')->on('super_admin_employees')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (['staff_biometric_punches', 'staff_biometric_devices', 'super_admin_payslips', 'super_admin_salary_adjustments'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('super_admin_attendances', fn (Blueprint $t) => $t->dropColumn(['punch_in', 'punch_out', 'source']));
        Schema::table('super_admin_employees', function (Blueprint $t) {
            $t->dropUnique(['biometric_no']);
            $t->dropColumn([...self::EMPLOYEE, 'pan', 'uan', 'biometric_no']);
        });
    }
};
