<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BpjsClaimSettlement extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'period' => 'date',
            'claimed_total' => 'integer',
            'paid_total' => 'integer',
            'paid_at' => 'date',
            'difference' => 'integer',
        ];
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function settler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by');
    }
}
