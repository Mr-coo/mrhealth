<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $t) {
            $t->string('bpjs_class')->nullable()->after('no_sep');      // peserta.hakKelas.kode
            $t->string('initial_icd10')->nullable()->after('bpjs_class'); // rujukan diagnosa.kode, SEP diagAwal
            $t->timestamp('sep_created_at')->nullable()->after('initial_icd10');
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $t) {
            $t->dropColumn(['bpjs_class', 'initial_icd10', 'sep_created_at']);
        });
    }
};
