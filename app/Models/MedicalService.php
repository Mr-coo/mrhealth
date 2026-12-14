<?php

namespace App\Models;

use Database\Factories\MedicalServiceFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MedicalService extends Model
{
    /** @use HasFactory<MedicalServiceFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['price' => 'integer'];
    }
}
