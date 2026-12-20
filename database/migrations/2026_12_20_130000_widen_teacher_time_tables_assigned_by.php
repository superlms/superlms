<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * teacher_time_tables.assigned_by holds the id of the user who saved the
 * period, but it was made a TINYINT UNSIGNED (0–255). With MySQL in strict
 * mode every timetable save by an admin whose user id is over 255 was refused
 * ("Out of range value for column 'assigned_by'") and the panel only said
 * "Could not save" (2026-12-20: Khema Inter College could not save at all).
 * Now as wide as a user id; the rows already there keep their values.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('teacher_time_tables') || !Schema::hasColumn('teacher_time_tables', 'assigned_by')) {
            return;
        }

        Schema::table('teacher_time_tables', function (Blueprint $table) {
            $table->unsignedBigInteger('assigned_by')->default(0)->change();
        });
    }

    public function down(): void
    {
        // Not narrowed back: rows saved since may hold ids over 255.
    }
};
