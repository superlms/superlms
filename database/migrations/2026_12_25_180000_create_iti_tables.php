<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Admin → More → ITI (App\Livewire\Admin\Iti), for a school the Super Admin
 * turns it on for. Kept wholly apart from the school's own students and fees:
 *
 * - iti_institutes: an ITI's name, code and logo, as its receipts carry them.
 * - iti_trades: its trades, one or two years long, with each year's fee.
 * - iti_students: a student in the 1st or 2nd year, with the ITI registration.
 * - iti_student_fees: what each student owes for each year they are charged.
 * - iti_fee_payments: what was paid for which year, each with its receipt.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('iti_institutes')) {
            Schema::create('iti_institutes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->string('name');
                $table->string('code', 60)->nullable();
                $table->text('logo')->nullable();   // URL on S3
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('iti_trades')) {
            Schema::create('iti_trades', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('iti_institute_id')->constrained('iti_institutes')->cascadeOnDelete();
                $table->string('name', 120);
                $table->unsignedTinyInteger('years')->default(2);       // 1 | 2
                $table->decimal('first_year_fee', 12, 2)->default(0);
                $table->decimal('second_year_fee', 12, 2)->default(0);
                $table->timestamps();

                $table->unique(['iti_institute_id', 'name']);
            });
        }

        if (!Schema::hasTable('iti_students')) {
            Schema::create('iti_students', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                // Checked in the screen: an ITI or a trade with students is never deleted.
                $table->unsignedBigInteger('iti_institute_id')->index();
                $table->unsignedBigInteger('iti_trade_id')->index();
                $table->unsignedTinyInteger('year')->default(1);        // 1 | 2
                $table->string('status', 20)->default('active');        // active | completed
                $table->string('name', 120);
                $table->string('father_name', 120);
                $table->string('mother_name', 120);
                $table->date('dob')->nullable();
                $table->string('gender', 20)->nullable();
                $table->string('caste', 20)->nullable();
                $table->string('mobile', 20)->nullable();
                $table->string('state', 60)->nullable();
                $table->string('district', 80)->nullable();
                $table->text('image')->nullable();                      // URL on S3
                $table->string('registration_no', 60)->nullable();
                $table->string('pnr_no', 60)->nullable();
                $table->string('aadhaar_no', 12)->nullable();
                $table->date('admission_date')->nullable();
                $table->unsignedBigInteger('added_by')->nullable();
                $table->timestamps();

                $table->index(['organization_id', 'status', 'year']);
                $table->unique(['organization_id', 'registration_no']);
            });
        }

        if (!Schema::hasTable('iti_student_fees')) {
            Schema::create('iti_student_fees', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('iti_student_id')->constrained('iti_students')->cascadeOnDelete();
                $table->unsignedTinyInteger('year');
                $table->decimal('amount', 12, 2)->default(0);
                $table->timestamps();

                $table->unique(['iti_student_id', 'year']);
            });
        }

        if (!Schema::hasTable('iti_fee_payments')) {
            Schema::create('iti_fee_payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
                $table->foreignId('iti_student_id')->constrained('iti_students')->cascadeOnDelete();
                $table->unsignedTinyInteger('year');                    // the year's fee it was paid for
                $table->decimal('amount', 12, 2);
                $table->string('payment_mode', 30)->default('cash');
                $table->date('payment_date');
                $table->string('submitted_by')->nullable();             // the collector's name, as typed
                $table->string('remark')->nullable();
                $table->string('receipt_number', 40)->unique();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->index(['organization_id', 'payment_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('iti_fee_payments');
        Schema::dropIfExists('iti_student_fees');
        Schema::dropIfExists('iti_students');
        Schema::dropIfExists('iti_trades');
        Schema::dropIfExists('iti_institutes');
    }
};
