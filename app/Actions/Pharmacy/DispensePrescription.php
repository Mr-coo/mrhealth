<?php

namespace App\Actions\Pharmacy;

use App\Accounting\AutoJournal;
use App\Enums\StockMovementType;
use App\Enums\VisitStatus;
use App\Integrations\Bpjs\AntreanReporter;
use App\Models\Medicine;
use App\Models\Prescription;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DispensePrescription
{
    public function handle(Prescription $rx, User $by): Prescription
    {
        return DB::transaction(function () use ($rx, $by) {
            $fresh = Prescription::query()->lockForUpdate()->findOrFail($rx->id);

            if ($fresh->status !== 'pending') {
                throw ValidationException::withMessages(['prescription' => 'Resep ini sudah diserahkan atau dibatalkan.']);
            }

            // Only visits waiting at the pharmacy: not cancelled, not still in the exam room.
            $visit = Visit::query()->lockForUpdate()->findOrFail($fresh->visit_id);
            if ($visit->status !== VisitStatus::Farmasi) {
                throw ValidationException::withMessages(['prescription' => 'Resep belum siap diserahkan atau kunjungan sudah dibatalkan.']);
            }

            $items = $fresh->items()->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['prescription' => 'Resep tidak memiliki obat.']);
            }

            // Lock every medicine row in id order so two dispenses cannot deadlock or oversell.
            $medicines = Medicine::query()
                ->whereIn('id', $items->pluck('medicine_id')->unique())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            // Check every medicine before touching anything; the same medicine may appear on two lines.
            foreach ($items->groupBy('medicine_id') as $medicineId => $lines) {
                $medicine = $medicines[$medicineId];
                $needed = $lines->sum('quantity');
                if ($medicine->stock < $needed) {
                    throw ValidationException::withMessages([
                        'stock' => "Stok {$medicine->name} tidak cukup: tersedia {$medicine->stock}, dibutuhkan {$needed}.",
                    ]);
                }
            }

            foreach ($items as $item) {
                $medicines[$item->medicine_id]->decrement('stock', $item->quantity);

                StockMovement::create([
                    'medicine_id' => $item->medicine_id,
                    'type' => StockMovementType::Dispense,
                    'quantity' => -$item->quantity,
                    'unit_cost' => $item->unit_cost,
                    'source_type' => Prescription::class,
                    'source_id' => $fresh->id,
                ]);
            }

            $fresh->update(['status' => 'dispensed', 'dispensed_at' => now(), 'dispensed_by' => $by->id]);
            $visit->update(['status' => VisitStatus::SelesaiPeriksa]);

            app(AutoJournal::class)->forDispense($fresh);
            AntreanReporter::task($visit, 7);

            return $fresh;
        }, attempts: 3);
    }
}
