<?php

namespace App\Models;

use App\Enums\SyncStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One FHIR resource of a visit sent to SatuSehat, with the id SatuSehat gave it. */
class SatuSehatSync extends Model
{
    protected $table = 'satusehat_syncs';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => SyncStatus::class,
            'request' => 'array',
            'attempts' => 'integer',
        ];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }
}
