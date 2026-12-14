<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('integration_logs', function (Blueprint $t) {
            $t->id();
            $t->string('service');
            $t->string('method', 10);
            $t->text('url');
            $t->unsignedSmallInteger('status_code')->nullable();
            $t->unsignedInteger('duration_ms');
            // JSON: headers (without signature / user key) and body.
            $t->longText('request');
            // Response with BPJS "response" already decrypted, or the raw body if unreadable.
            $t->longText('response')->nullable();
            $t->boolean('ok');
            $t->text('error')->nullable();
            $t->timestamps();

            $t->index(['service', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_logs');
    }
};
