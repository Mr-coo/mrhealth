<?php

namespace App\Models;

use Database\Factories\PractitionerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Practitioner extends Model
{
    /** @use HasFactory<PractitionerFactory> */
    use HasFactory;

    protected $guarded = [];

    public function poli(): BelongsTo
    {
        return $this->belongsTo(Poli::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
