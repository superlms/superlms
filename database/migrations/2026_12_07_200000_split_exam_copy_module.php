<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Exam Copy left the Exam module for a module of its own (exam_copy, 2026-12-07:
 * every tile of the admin's More is a module). A school whose Super Admin had
 * turned Exam off had no Exam Copy either; it keeps it that way here, so the
 * split shows nothing new to it. Schools with Exam on (or nothing saved) get
 * exam_copy's default, on.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('module_organization')) {
            return;
        }

        $examOff = DB::table('module_organization')
            ->where('module_key', 'exam')
            ->where('enabled', false)
            ->pluck('organization_id')
            ->all();

        $already = DB::table('module_organization')
            ->where('module_key', 'exam_copy')
            ->pluck('organization_id')
            ->all();

        $now  = now();
        $rows = [];
        foreach (array_diff($examOff, $already) as $orgId) {
            $rows[] = [
                'organization_id' => $orgId,
                'module_key'      => 'exam_copy',
                'enabled'         => false,
                'created_at'      => $now,
                'updated_at'      => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('module_organization')->insert($chunk);
        }
    }

    public function down(): void
    {
        // Exam Copy back under Exam: its own rows mean nothing then.
        if (Schema::hasTable('module_organization')) {
            DB::table('module_organization')->where('module_key', 'exam_copy')->delete();
        }
    }
};
