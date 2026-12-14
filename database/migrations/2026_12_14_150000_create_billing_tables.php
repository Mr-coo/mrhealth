<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bpjs_claim_settlements', function (Blueprint $t) {
            $t->id();
            $t->date('period'); // first day of the claimed month
            $t->unsignedBigInteger('claimed_total');
            $t->unsignedBigInteger('paid_total');
            $t->date('paid_at');
            $t->bigInteger('difference'); // claimed_total - paid_total; positive means BPJS paid less
            $t->foreignId('settled_by')->constrained('users');
            $t->timestamps();

            $t->index('period');
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('visit_id')->unique()->constrained('visits');
            $t->string('number')->unique(); // INV-YYYYMMDD-0001
            $t->string('payer');
            $t->string('status')->default('open'); // open | paid | claimed | cancelled
            $t->unsignedBigInteger('total');
            $t->timestamp('claimed_at')->nullable();
            $t->foreignId('claimed_by')->nullable()->constrained('users');
            $t->foreignId('bpjs_claim_settlement_id')->nullable()->constrained('bpjs_claim_settlements');
            $t->timestamps();

            $t->index(['status', 'claimed_at']);
        });

        Schema::create('invoice_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->constrained('invoices');
            $t->string('kind'); // service | medicine | admin
            $t->string('description');
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('unit_price');
            $t->unsignedBigInteger('amount');
            $t->timestamps();
        });

        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('invoice_id')->unique()->constrained('invoices'); // one payment settles an invoice
            $t->string('method'); // cash | transfer
            $t->unsignedBigInteger('amount');
            $t->timestamp('paid_at');
            $t->foreignId('received_by')->constrained('users');
            $t->timestamps();
        });

        Schema::table('visits', function (Blueprint $t) {
            $t->timestamp('cancelled_at')->nullable();
            $t->foreignId('cancelled_by')->nullable()->constrained('users');
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $t) {
            $t->dropConstrainedForeignId('cancelled_by');
            $t->dropColumn('cancelled_at');
        });
        foreach (['payments', 'invoice_items', 'invoices', 'bpjs_claim_settlements'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
