<?php

namespace App\Models;

use Database\Factories\PoliFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Poli extends Model
{
    /** @use HasFactory<PoliFactory> */
    use HasFactory;

    protected $guarded = [];

    public function practitioners(): HasMany
    {
        return $this->hasMany(Practitioner::class);
    }
}
