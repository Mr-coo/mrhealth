<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prescriptions', function (Blueprint $t) {
            $t->string('declined_reason')->nullable();
            $t->foreignId('declined_by')->nullable()->constrained('users');
        });
    }

    public function down(): void
    {
        Schema::table('prescriptions', function (Blueprint $t) {
            $t->dropConstrainedForeignId('declined_by');
            $t->dropColumn('declined_reason');
        });
    }
};
