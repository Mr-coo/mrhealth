<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('polis', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('code', 10)->unique();
            $t->string('bpjs_code', 10);
            $t->string('satusehat_location_id')->nullable();
            $t->timestamps();
        });

        Schema::create('practitioners', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('nik', 16)->unique();
            $t->string('sip');
            $t->foreignId('poli_id')->constrained('polis');
            $t->string('bpjs_dpjp_code', 10)->nullable();
            $t->string('ihs_number')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('patients', function (Blueprint $t) {
            $t->id();
            $t->string('no_rm', 20)->unique();
            $t->string('nik', 16)->unique();
            $t->string('no_bpjs', 13)->nullable()->unique();
            $t->string('name');
            $t->string('gender', 1);
            $t->date('birth_date');
            $t->string('address');
            $t->string('phone', 20);
            $t->string('ihs_number')->nullable();
            $t->timestamps();
        });

        // Money columns are bigint rupiah, never decimals.
        Schema::create('medicines', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('kfa_code', 20)->unique();
            $t->string('unit', 30);
            $t->unsignedBigInteger('sell_price');
            $t->unsignedBigInteger('cost_price');
            $t->integer('stock')->default(0);
            $t->integer('min_stock')->default(0);
            $t->timestamps();
        });

        Schema::create('medical_services', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->unsignedBigInteger('price');
            $t->string('icd9cm_code', 10)->nullable();
            $t->timestamps();
        });

        Schema::create('icd10s', function (Blueprint $t) {
            $t->id();
            $t->string('code', 10)->unique();
            $t->string('name');
        });

        Schema::create('icd9cms', function (Blueprint $t) {
            $t->id();
            $t->string('code', 10)->unique();
            $t->string('name');
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['settings', 'icd9cms', 'icd10s', 'medical_services', 'medicines', 'patients', 'practitioners', 'polis'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
