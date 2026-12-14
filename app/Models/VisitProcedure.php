<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VisitProcedure extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['price' => 'integer'];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(MedicalService::class, 'medical_service_id');
    }
}
