<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per resource of the visit's last SatuSehat bundle.
        Schema::create('satusehat_syncs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('visit_id')->constrained('visits');
            $t->string('resource_type', 40);
            // Bundle entry fullUrl (urn:uuid:...); null when the bundle could not be built.
            $t->string('local_ref')->nullable();
            // Id SatuSehat assigned, parsed from the entry's response.location.
            $t->string('remote_id')->nullable();
            $t->string('status')->default('pending');
            $t->longText('request')->nullable();
            // Entry response, OperationOutcome or error message.
            $t->longText('response')->nullable();
            $t->unsignedSmallInteger('attempts')->default(1);
            $t->timestamps();

            $t->index(['visit_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('satusehat_syncs');
    }
};
