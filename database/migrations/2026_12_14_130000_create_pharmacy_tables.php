<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $t) {
            $t->id();
            $t->string('supplier');
            $t->date('purchased_at');
            $t->string('payment'); // cash | credit
            $t->unsignedBigInteger('total');
            $t->foreignId('received_by')->constrained('users');
            $t->timestamps();
        });

        Schema::create('purchase_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('purchase_id')->constrained('purchases');
            $t->foreignId('medicine_id')->constrained('medicines');
            $t->unsignedInteger('quantity');
            $t->unsignedBigInteger('unit_cost');
            $t->timestamps();
        });

        // Append-only ledger: medicines.stock only ever changes together with a row here.
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('medicine_id')->constrained('medicines');
            $t->string('type'); // dispense | purchase | reversal
            $t->integer('quantity'); // signed: negative leaves stock
            $t->unsignedBigInteger('unit_cost');
            $t->string('source_type');
            $t->unsignedBigInteger('source_id');
            $t->timestamps();

            $t->index(['source_type', 'source_id']);
            $t->index('medicine_id');
        });
    }

    public function down(): void
    {
        foreach (['stock_movements', 'purchase_items', 'purchases'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
