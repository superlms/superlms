<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How a section's timetable is laid out (user's ask of 2026-12-17): Weekly —
 * Monday to Saturday, each day its own — or Simple: the periods only, each
 * with one subject and one teacher, the same every day. Only Simple sections
 * have a row here; a section without one is Weekly, as every timetable was.
 * What is taught when stays in teacher_time_tables (a Simple timetable is
 * stored there on each day, Monday to Saturday), so the teachers' weeks, the
 * app and the PDFs read it as they always have.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('timetable_layouts')) {
            return;
        }

        Schema::create('timetable_layouts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('organization_id');
            $table->unsignedBigInteger('standard_id');
            $table->unsignedBigInteger('section_id');
            $table->string('layout', 10)->default('simple');   // simple (weekly sections have no row)
            $table->timestamps();

            $table->unique(['organization_id', 'section_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('timetable_layouts');
    }
};
