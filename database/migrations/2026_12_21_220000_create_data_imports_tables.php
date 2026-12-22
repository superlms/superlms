<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Super Admin → Students / Teachers → Import: one row per file uploaded, and
 * one per line of it. What a line holds (names, Aadhaar, dates of birth) is
 * kept encrypted, and only until the line is added or the import is old
 * (App\Models\SuperAdmin\DataImportRow, imports:purge-old).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('data_imports')) {
            Schema::create('data_imports', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('organization_id')->index();
                $table->unsignedBigInteger('created_by')->nullable()->index();
                $table->string('kind', 20);                      // students | teachers
                $table->string('file_name')->nullable();
                $table->string('status', 20)->default('draft');  // draft | queued | running | done
                $table->json('columns')->nullable();             // the file's headings, in order
                $table->json('mapping')->nullable();             // field => column number
                $table->json('options')->nullable();             // class_map, active, welcome, sheets
                $table->unsignedInteger('total')->default(0);    // lines this run adds
                $table->unsignedInteger('done')->default(0);     // of those, gone through
                $table->string('welcome', 20)->default('none');  // none | queued | sending | sent
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('data_import_rows')) {
            Schema::create('data_import_rows', function (Blueprint $table) {
                $table->id();
                $table->foreignId('data_import_id')->constrained('data_imports')->cascadeOnDelete();
                $table->unsignedInteger('row_no');               // the line's number in its sheet
                $table->string('sheet', 100)->nullable();
                $table->longText('raw')->nullable();             // encrypted: the cells as they came
                $table->longText('edits')->nullable();           // encrypted: what was corrected on screen
                $table->longText('data')->nullable();            // encrypted: what will be saved
                $table->json('errors')->nullable();              // field => what is wrong
                $table->json('notes')->nullable();               // things to know that stop nothing
                $table->string('status', 20)->default('error');  // ready | error | duplicate | skipped | added | failed
                $table->boolean('skip')->default(false);
                $table->string('class_key', 150)->nullable();    // the class and section as the file writes them
                $table->string('match_key', 64)->nullable();     // the same person in the file twice (keyed hash)
                $table->string('second_key', 64)->nullable();    // the same Aadhaar / Employee ID twice (keyed hash)
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->timestamp('welcomed_at')->nullable();
                $table->timestamps();

                $table->index(['data_import_id', 'status']);
                $table->index(['data_import_id', 'match_key']);
                $table->index(['data_import_id', 'second_key']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('data_import_rows');
        Schema::dropIfExists('data_imports');
    }
};
