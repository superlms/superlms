<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ask AI changes data now, not only reads it (user's ask, 2026-12-23): it
 * shows the change, and makes it once the Super Admin presses "Yes, do it".
 *
 * - users.ai_write_modules: the areas a sub super admin's Ask AI may change.
 *   Empty (the default, and every login there already is) = read only. The
 *   main Super Admin may change every area; school logins only read.
 * - assistant_changes: one row per change made that way — who, which school,
 *   what it was before and after — so every one can be traced.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('users') && !Schema::hasColumn('users', 'ai_write_modules')) {
            Schema::table('users', function (Blueprint $table) {
                $table->json('ai_write_modules')->nullable();
            });
        }

        if (!Schema::hasTable('assistant_changes')) {
            Schema::create('assistant_changes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->unsignedBigInteger('organization_id')->nullable()->index();
                $table->string('action', 10);             // update | create | delete
                $table->string('entity', 60);             // LmsDataMap key, e.g. students
                $table->text('summary')->nullable();      // the line the card showed
                $table->json('row_ids')->nullable();
                $table->json('before')->nullable();       // id => the fields as they were
                $table->json('after')->nullable();        // id => the fields as they are now
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_changes');

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'ai_write_modules')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('ai_write_modules');
            });
        }
    }
};
