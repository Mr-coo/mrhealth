<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('visits', function (Blueprint $t) {
            $t->id();
            $t->foreignId('patient_id')->constrained('patients');
            $t->foreignId('poli_id')->constrained('polis');
            $t->foreignId('practitioner_id')->constrained('practitioners');
            $t->string('payer');
            $t->string('status')->default('terdaftar');
            $t->date('visit_date');
            $t->unsignedInteger('queue_number');
            $t->string('queue_code');
            $t->string('no_rujukan')->nullable();
            $t->string('no_sep')->nullable();
            $t->string('booking_code')->unique();
            $t->foreignId('registered_by')->constrained('users');
            $t->string('cancelled_reason')->nullable();
            $t->timestamps();

            $t->unique(['poli_id', 'visit_date', 'queue_number']);
            $t->index(['visit_date', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visits');
    }
};
