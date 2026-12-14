<?php

namespace App\Models;

use App\Enums\Payer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Invoice extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['payer' => Payer::class, 'total' => 'integer', 'claimed_at' => 'datetime'];
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(Visit::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(BpjsClaimSettlement::class, 'bpjs_claim_settlement_id');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'open' => 'Belum dibayar',
            'paid' => 'Lunas',
            'claimed' => $this->bpjs_claim_settlement_id ? 'Klaim BPJS diselesaikan' : 'Diklaim ke BPJS',
            'cancelled' => 'Dibatalkan',
            default => $this->status,
        };
    }
}
