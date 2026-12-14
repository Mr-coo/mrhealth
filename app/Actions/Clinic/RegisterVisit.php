<?php

namespace App\Actions\Clinic;

use App\Enums\Payer;
use App\Enums\VisitStatus;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RegisterVisit
{
    public function handle(
        Patient $patient,
        Poli $poli,
        Practitioner $practitioner,
        Payer $payer,
        User $by,
        ?string $noRujukan = null,
    ): Visit {
        $noRujukan = $noRujukan !== null && trim($noRujukan) !== '' ? trim($noRujukan) : null;

        if ($practitioner->poli_id !== $poli->id) {
            throw ValidationException::withMessages(['practitioner_id' => 'Dokter tidak bertugas di poli ini.']);
        }

        if ($payer === Payer::Bpjs) {
            if ($noRujukan === null) {
                throw ValidationException::withMessages(['no_rujukan' => 'Nomor rujukan wajib diisi untuk pasien BPJS.']);
            }
            if (blank($patient->no_bpjs)) {
                throw ValidationException::withMessages(['payer' => 'Pasien belum memiliki nomor BPJS.']);
            }
            // Task 12 adds the BPJS steps here (eligibility, SEP, antrean), before the visit insert.
        } else {
            $noRujukan = null;
        }

        // A unique-index collision means another desk took the same number; recompute once.
        try {
            return $this->create($patient, $poli, $practitioner, $payer, $by, $noRujukan);
        } catch (UniqueConstraintViolationException) {
            try {
                return $this->create($patient, $poli, $practitioner, $payer, $by, $noRujukan);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['patient_id' => 'Nomor antrean sedang dipakai, coba daftar lagi.']);
            }
        }
    }

    private function create(Patient $patient, Poli $poli, Practitioner $practitioner, Payer $payer, User $by, ?string $noRujukan): Visit
    {
        return DB::transaction(function () use ($patient, $poli, $practitioner, $payer, $by, $noRujukan) {
            $today = today();

            $active = Visit::query()
                ->where('patient_id', $patient->id)
                ->where('poli_id', $poli->id)
                ->whereDate('visit_date', $today)
                ->whereNotIn('status', array_map(fn (VisitStatus $s) => $s->value, VisitStatus::closed()))
                ->lockForUpdate()
                ->exists();

            if ($active) {
                throw ValidationException::withMessages([
                    'patient' => 'Pasien sudah terdaftar di poli ini hari ini dan kunjungannya masih berjalan.',
                ]);
            }

            $number = ((int) Visit::query()
                ->where('poli_id', $poli->id)
                ->whereDate('visit_date', $today)
                ->lockForUpdate()
                ->max('queue_number')) + 1;

            $queueCode = $poli->code.'-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT);

            return Visit::create([
                'patient_id' => $patient->id,
                'poli_id' => $poli->id,
                'practitioner_id' => $practitioner->id,
                'payer' => $payer,
                'status' => VisitStatus::Terdaftar,
                'visit_date' => $today,
                'queue_number' => $number,
                'queue_code' => $queueCode,
                'no_rujukan' => $noRujukan,
                'booking_code' => 'MRH'.$today->format('Ymd').str_replace('-', '', $queueCode),
                'registered_by' => $by->id,
            ]);
        });
    }
}
