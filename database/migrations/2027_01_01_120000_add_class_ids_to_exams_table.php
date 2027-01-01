<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Multi Exam (App\Support\ExamClasses): the classes an exam is for, as a list
 * of their ids. None (null) = every class, which is what every exam already
 * there is, so nothing changes for them.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('exams') && !Schema::hasColumn('exams', 'class_ids')) {
            Schema::table('exams', function (Blueprint $table) {
                $table->json('class_ids')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('exams', 'class_ids')) {
            Schema::table('exams', function (Blueprint $table) {
                $table->dropColumn('class_ids');
            });
        }
    }
};
