<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When a teacher marked the chapter complete in the app's Syllabus, and who
 * did; none = not taught yet. Existing chapters start as not complete.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['completed_at' => 'timestamp', 'completed_by' => 'unsignedBigInteger'] as $column => $type) {
            if (!Schema::hasColumn('chapters', $column)) {
                Schema::table('chapters', fn (Blueprint $table) => $table->{$type}($column)->nullable());
            }
        }
    }

    public function down(): void
    {
        foreach (['completed_at', 'completed_by'] as $column) {
            if (Schema::hasColumn('chapters', $column)) {
                Schema::table('chapters', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
