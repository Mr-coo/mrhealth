<?php

namespace App\Actions\Pharmacy;

use App\Enums\VisitStatus;
use App\Integrations\Bpjs\AntreanReporter;
use App\Models\Prescription;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The patient did not collect the medicine. The prescription is cancelled with no stock
 * movement and no journal (nothing was dispensed), and the visit moves on to the cashier
 * so the services can still be billed.
 */
class DeclinePrescription
{
    public function handle(Prescription $rx, string $reason, User $by): Prescription
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['declineReason' => 'Alasan wajib diisi.']);
        }
        if (mb_strlen($reason) > 255) {
            throw ValidationException::withMessages(['declineReason' => 'Alasan terlalu panjang (maksimal 255 karakter).']);
        }

        return DB::transaction(function () use ($rx, $reason, $by) {
            $fresh = Prescription::query()->lockForUpdate()->findOrFail($rx->id);

            if ($fresh->status !== 'pending') {
                throw ValidationException::withMessages(['prescription' => 'Resep ini sudah diserahkan atau dibatalkan.']);
            }

            $visit = Visit::query()->lockForUpdate()->findOrFail($fresh->visit_id);
            if ($visit->status !== VisitStatus::Farmasi) {
                throw ValidationException::withMessages(['prescription' => 'Resep belum siap diserahkan atau kunjungan sudah dibatalkan.']);
            }

            $fresh->update(['status' => 'cancelled', 'declined_reason' => $reason, 'declined_by' => $by->id]);
            $visit->update(['status' => VisitStatus::SelesaiPeriksa]);

            // Same Antrean task as a dispense: the pharmacy step is over either way.
            AntreanReporter::task($visit, 7);

            return $fresh;
        }, attempts: 3);
    }
}
