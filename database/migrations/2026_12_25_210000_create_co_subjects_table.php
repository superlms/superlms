<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Co-subjects (App\Models\Student\CoSubject): Hindi's Hindi Vyakaran. One is
 * part of its subject — the same exam, date, marks, periods and teachers — and
 * only its syllabus is its own: a chapter with a co_subject_id is that
 * co-subject's, one without is the main subject's. Existing rows are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('co_subjects')) {
            Schema::create('co_subjects', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('organization_id')->index();
                $table->unsignedBigInteger('subject_id')->index();
                $table->string('name', 120);
                $table->timestamps();
            });
        }

        if (!Schema::hasColumn('chapters', 'co_subject_id')) {
            Schema::table('chapters', function (Blueprint $table) {
                $table->unsignedBigInteger('co_subject_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('chapters', 'co_subject_id')) {
            Schema::table('chapters', function (Blueprint $table) {
                $table->dropIndex(['co_subject_id']);
                $table->dropColumn('co_subject_id');
            });
        }
        Schema::dropIfExists('co_subjects');
    }
};
