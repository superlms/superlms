<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Super Admin → Payroll (user's ask of 2026-12-26): an employee's own heads in
 * the salary's split (beside HRA, PF …), printed on the slip, and the
 * documents kept for them, each a file with a title.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('super_admin_employees', 'salary_split')) {
            Schema::table('super_admin_employees', fn (Blueprint $t) => $t->text('salary_split')->nullable());
        }

        if (!Schema::hasTable('super_admin_employee_documents')) {
            Schema::create('super_admin_employee_documents', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('super_admin_employee_id');
                $t->string('title');
                $t->string('file_path');         // S3 key; private, opened through a signed link
                $t->string('file_name');
                $t->unsignedBigInteger('file_size')->default(0);
                $t->string('mime_type')->nullable();
                $t->unsignedBigInteger('uploaded_by')->nullable();
                $t->timestamps();
                $t->foreign('super_admin_employee_id', 'sa_emp_doc_emp')->references('id')->on('super_admin_employees')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('super_admin_employee_documents');
        if (Schema::hasColumn('super_admin_employees', 'salary_split')) {
            Schema::table('super_admin_employees', fn (Blueprint $t) => $t->dropColumn('salary_split'));
        }
    }
};
