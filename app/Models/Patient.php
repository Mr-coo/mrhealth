<?php

namespace App\Models;

use App\Enums\Gender;
use Database\Factories\PatientFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Patient extends Model
{
    /** @use HasFactory<PatientFactory> */
    use HasFactory;

    protected $guarded = [];

    protected static function booted(): void
    {
        // Assign the number at save time so batch-created patients get distinct values.
        static::creating(function (Patient $patient) {
            $patient->no_rm ??= static::nextNoRm();
        });
    }

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'gender' => Gender::class,
        ];
    }

    /** Next medical record number: RM- plus 6 digits, max existing + 1. */
    public static function nextNoRm(): string
    {
        $max = static::query()->max('no_rm');
        $next = $max ? ((int) substr($max, 3)) + 1 : 1;

        return 'RM-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }

    public function visits(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Visit::class);
    }
}
