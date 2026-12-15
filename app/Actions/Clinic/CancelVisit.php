<?php

namespace App\Actions\Clinic;

use App\Accounting\JournalPoster;
use App\Enums\StockMovementType;
use App\Enums\VisitStatus;
use App\Integrations\Bpjs\AntreanReporter;
use App\Integrations\Bpjs\Exceptions\BpjsException;
use App\Integrations\Bpjs\VClaimService;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Medicine;
use App\Models\Payment;
use App\Models\Prescription;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancels a visit at any stage. Nothing posted is edited: every journal of the visit's
 * prescription, invoice and payment gets a reversing entry dated in the open period,
 * and dispensed medicine goes back to stock through reversal movements.
 */
class CancelVisit
{
    /**
     * @param  array<int, VisitStatus>|null  $allowedStatuses  when given, only a visit in one of these statuses may be
     *                                                         cancelled; checked again under the lock, so a visit that moved on meanwhile is refused
     */
    public function handle(Visit $visit, string $reason, User $by, ?array $allowedStatuses = null): Visit
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => 'Alasan pembatalan wajib diisi.']);
        }

        $this->deleteSep($visit, $by, $allowedStatuses);

        return DB::transaction(function () use ($visit, $reason, $by, $allowedStatuses) {
            $visit = Visit::query()->lockForUpdate()->findOrFail($visit->id);

            if ($visit->status === VisitStatus::Batal) {
                throw ValidationException::withMessages(['visit' => 'Kunjungan ini sudah dibatalkan.']);
            }

            if ($allowedStatuses !== null && ! in_array($visit->status, $allowedStatuses, true)) {
                throw ValidationException::withMessages(['visit' => 'Kunjungan sudah diproses dan tidak dapat dibatalkan dari layar ini. Pembatalan dilakukan di kasir.']);
            }

            $invoice = Invoice::query()->where('visit_id', $visit->id)->lockForUpdate()->first();
            if ($invoice?->bpjs_claim_settlement_id) {
                throw ValidationException::withMessages(['visit' => 'Klaim BPJS kunjungan ini sudah dilunasi dan tidak dapat dibatalkan.']);
            }

            $rx = Prescription::query()->where('visit_id', $visit->id)->lockForUpdate()->first();
            $payment = $invoice ? Payment::where('invoice_id', $invoice->id)->first() : null;

            $this->reverseJournals(array_filter([$rx, $invoice, $payment]), $reason);

            if ($rx?->status === 'dispensed') {
                $this->returnStock($rx);
            }
            if ($rx && $rx->status !== 'cancelled') {
                $rx->update(['status' => 'cancelled']);
            }
            $invoice?->update(['status' => 'cancelled']);

            $visit->update([
                'status' => VisitStatus::Batal,
                'cancelled_reason' => $reason,
                'cancelled_at' => now(),
                'cancelled_by' => $by->id,
            ]);

            AntreanReporter::task($visit, 99);

            return $visit;
        }, attempts: 3);
    }

    /**
     * A BPJS visit's SEP is deleted first, outside the transaction (no BPJS call may run
     * inside one). If BPJS refuses, the cancellation stops with BPJS's message.
     * A visit that cannot be cancelled anyway is left alone so its SEP survives.
     */
    private function deleteSep(Visit $visit, User $by, ?array $allowedStatuses): void
    {
        $current = Visit::query()->find($visit->id);
        if ($current === null || blank($current->no_sep) || $current->sep_deleted_at !== null || $current->status === VisitStatus::Batal) {
            return;
        }
        // Narrow window: the status is read here, before the BPJS delete; if the visit moves on before the
        // transaction, the refusal there leaves sep_deleted_at set on an active visit (BPJS calls stay outside the transaction, R33/R34).
        // Refused later inside the transaction, so the SEP must stay untouched.
        if ($allowedStatuses !== null && ! in_array($current->status, $allowedStatuses, true)) {
            return;
        }
        if (Invoice::query()->where('visit_id', $current->id)->whereNotNull('bpjs_claim_settlement_id')->exists()) {
            return;
        }

        try {
            $response = app(VClaimService::class)->deleteSep($current, $by->name);
        } catch (BpjsException $e) {
            throw ValidationException::withMessages(['visit' => $e->getMessage()]);
        }
        if (! $response->ok()) {
            throw ValidationException::withMessages(['visit' => $response->message]);
        }

        // Committed now, outside the cancel transaction: it mirrors BPJS, and a retry skips the delete.
        $current->update(['sep_deleted_at' => now()]);
    }

    /** @param  array<int, Model>  $sources */
    private function reverseJournals(array $sources, string $reason): void
    {
        $poster = app(JournalPoster::class);
        $date = $poster->postingDate(today());

        foreach ($sources as $source) {
            $entries = JournalEntry::query()
                ->where('source_type', $source->getMorphClass())
                ->where('source_id', $source->getKey())
                ->whereNull('reverses_id')
                ->whereDoesntHave('reversal')
                ->orderBy('id')
                ->get();

            foreach ($entries as $entry) {
                $poster->reverse($entry, $date, "Batal kunjungan: {$reason}");
            }
        }
    }

    private function returnStock(Prescription $rx): void
    {
        $dispensed = StockMovement::query()
            ->where('source_type', Prescription::class)
            ->where('source_id', $rx->id)
            ->where('type', StockMovementType::Dispense)
            ->get();

        // Same id-ordered locking as dispensing and purchasing.
        $medicines = Medicine::query()
            ->whereIn('id', $dispensed->pluck('medicine_id')->unique())
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($dispensed as $movement) {
            $quantity = -$movement->quantity; // dispense rows are negative
            $medicines[$movement->medicine_id]->increment('stock', $quantity);

            StockMovement::create([
                'medicine_id' => $movement->medicine_id,
                'type' => StockMovementType::Reversal,
                'quantity' => $quantity,
                'unit_cost' => $movement->unit_cost,
                'source_type' => Prescription::class,
                'source_id' => $rx->id,
            ]);
        }
    }
}
