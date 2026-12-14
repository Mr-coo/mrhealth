<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();
            $t->string('name');
            $t->string('type'); // asset | liability | equity | revenue | expense
            $t->boolean('is_active')->default(true);
            $t->timestamps();
        });

        Schema::create('journal_entries', function (Blueprint $t) {
            $t->id();
            $t->string('number')->unique(); // JU-YYYYMM-0001
            $t->date('date')->index();
            $t->string('description');
            $t->nullableMorphs('source');
            $t->string('source_key')->nullable()->unique(); // idempotency
            $t->foreignId('reverses_id')->nullable()->constrained('journal_entries');
            $t->foreignId('posted_by')->nullable()->constrained('users');
            $t->timestamps();
        });

        Schema::create('journal_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('journal_entry_id')->constrained('journal_entries');
            $t->foreignId('account_id')->constrained('accounts');
            $t->unsignedBigInteger('debit')->default(0);
            $t->unsignedBigInteger('credit')->default(0);
            $t->string('memo')->nullable();
            $t->timestamps();
        });

        Schema::create('closed_periods', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('year');
            $t->unsignedTinyInteger('month');
            $t->foreignId('closed_by')->constrained('users');
            $t->timestamp('closed_at');
            $t->timestamps();
            $t->unique(['year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('closed_periods');
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('accounts');
    }
};
