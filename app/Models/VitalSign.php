<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VitalSign extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['temperature' => 'decimal:1', 'weight' => 'decimal:1', 'height' => 'decimal:1'];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }
}
