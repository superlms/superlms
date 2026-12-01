<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who a Per Student Super Admin fee is for (Super Admin → Fees → Fee
 * Structure, "Fee Applies To"):
 *   all    — every student of the school (as before, and the default);
 *   active — only students whose status is Active.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('super_admin_fee_structures', 'applies_to')) {
            Schema::table('super_admin_fee_structures', function (Blueprint $table) {
                $table->string('applies_to', 10)->default('all')->after('fee_type');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('super_admin_fee_structures', 'applies_to')) {
            Schema::table('super_admin_fee_structures', function (Blueprint $table) {
                $table->dropColumn('applies_to');
            });
        }
    }
};
