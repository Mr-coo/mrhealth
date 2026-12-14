<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $t) {
            $t->text('subjective')->nullable();
            $t->text('objective')->nullable();
            $t->text('assessment')->nullable();
            $t->text('plan')->nullable();
            $t->timestamp('exam_started_at')->nullable();
            $t->timestamp('exam_finished_at')->nullable();
        });

        Schema::create('vital_signs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('visit_id')->unique()->constrained('visits');
            $t->unsignedSmallInteger('systolic');
            $t->unsignedSmallInteger('diastolic');
            $t->unsignedSmallInteger('pulse');
            $t->decimal('temperature', 4, 1);
            $t->unsignedSmallInteger('respiration');
            $t->decimal('weight', 5, 1)->nullable();
            $t->decimal('height', 5, 1)->nullable();
            $t->timestamps();
        });

        Schema::create('diagnoses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('visit_id')->constrained('visits');
            $t->string('icd10_code', 10);
            $t->boolean('is_primary')->default(false);
            $t->timestamps();

            $t->unique(['visit_id', 'icd10_code']);
        });

        Schema::create('visit_procedures', function (Blueprint $t) {
            $t->id();
            $t->foreignId('visit_id')->constrained('visits');
            $t->foreignId('medical_service_id')->constrained('medical_services');
            $t->string('icd9cm_code', 10)->nullable();
            $t->unsignedBigInteger('price');
            $t->timestamps();
        });

        Schema::create('prescriptions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('visit_id')->unique()->constrained('visits');
            $t->string('status')->default('pending'); // pending | dispensed | cancelled
            $t->timestamp('dispensed_at')->nullable();
            $t->foreignId('dispensed_by')->nullable()->constrained('users');
            $t->timestamps();
        });

        Schema::create('prescription_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('prescription_id')->constrained('prescriptions');
            $t->foreignId('medicine_id')->constrained('medicines');
            $t->unsignedInteger('quantity');
            $t->string('dose');
            $t->string('instructions')->nullable();
            $t->unsignedBigInteger('unit_price'); // sell price when the item was added
            $t->unsignedBigInteger('unit_cost');  // cost price when the item was added
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['prescription_items', 'prescriptions', 'visit_procedures', 'diagnoses', 'vital_signs'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('visits', function (Blueprint $t) {
            $t->dropColumn(['subjective', 'objective', 'assessment', 'plan', 'exam_started_at', 'exam_finished_at']);
        });
    }
};
