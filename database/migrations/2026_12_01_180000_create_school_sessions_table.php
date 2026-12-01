<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Super Admin → Session → Fee Plan: the coming sessions planned ahead.
     *
     * school_sessions — what the super admin noted for a school in a session:
     * whether it goes on (a record only: it switches nothing off) and a note.
     * A school's fee for a session stays in super_admin_fee_structures, one
     * row a year as before.
     *
     * super_admin_fee_structures.pay_from — for a fee each student pays in the
     * app: the day the payment screen starts (null: the session's first day).
     */
    public function up(): void
    {
        if (!Schema::hasTable('school_sessions')) {
            Schema::create('school_sessions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('academic_session_id')->constrained('academic_sessions')->cascadeOnDelete();
                $table->string('status', 20)->default('undecided');
                $table->text('note')->nullable();
                $table->timestamps();
                $table->unique(['organization_id', 'academic_session_id'], 'school_sessions_school_session');
            });
        }

        if (Schema::hasTable('super_admin_fee_structures') && !Schema::hasColumn('super_admin_fee_structures', 'pay_from')) {
            Schema::table('super_admin_fee_structures', function (Blueprint $table) {
                $table->date('pay_from')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('school_sessions');

        if (Schema::hasColumn('super_admin_fee_structures', 'pay_from')) {
            Schema::table('super_admin_fee_structures', function (Blueprint $table) {
                $table->dropColumn('pay_from');
            });
        }
    }
};
