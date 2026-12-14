<?php

namespace App\Models;

use App\Enums\IntegrationService;
use Illuminate\Database\Eloquent\Model;

/** One outbound integration call (BPJS, SatuSehat): what was sent, what came back, how long it took. */
class IntegrationLog extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'service' => IntegrationService::class,
            'status_code' => 'integer',
            'duration_ms' => 'integer',
            'request' => 'array',
            'ok' => 'boolean',
        ];
    }
}
