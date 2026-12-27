<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Analytics and the dashboards count attendance by school, day and status, and
 * read each student's marks by status. The indexes of 2026-10-01 found the
 * rows but did not hold the status, so every count still opened each row —
 * hundreds of thousands for a school. These hold every column those counts
 * read, so they are answered from the index alone; the two they replace began
 * with the same columns and are dropped, so a save writes no more than before.
 *
 * Indexes only — no row is changed.
 */
return new class extends Migration
{
    /** table => new index => [its columns, the shorter index it replaces, that one's columns] */
    private const INDEXES = [
        'student_attendances' => [
            'student_attendances_org_date_status_index' => [
                ['organization_id', 'attendance_date', 'status', 'student_detail_id'],
                'student_attendances_org_date_index', ['organization_id', 'attendance_date'],
            ],
            'student_attendances_student_date_status_index' => [
                ['student_detail_id', 'attendance_date', 'status'],
                'student_attendances_student_date_index', ['student_detail_id', 'attendance_date'],
            ],
        ],
        'users' => [
            'users_role_created_index' => [['role', 'created_at'], null, null],
        ],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach ($indexes as $name => [$columns, $old]) {
                if (array_filter($columns, fn ($column) => !Schema::hasColumn($table, $column))) {
                    continue;
                }

                if (!Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
                }
                // Only once the new one is there.
                if ($old && Schema::hasIndex($table, $old)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($old));
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            if (!Schema::hasTable($table)) {
                continue;
            }

            foreach ($indexes as $name => [, $old, $oldColumns]) {
                if ($old && !Schema::hasIndex($table, $old)) {
                    Schema::table($table, fn (Blueprint $t) => $t->index($oldColumns, $old));
                }
                if (Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                }
            }
        }
    }
};
