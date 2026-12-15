<?php

namespace App\Actions\Clinic;

use App\Enums\Payer;
use App\Enums\VisitStatus;
use App\Integrations\Bpjs\AntreanReporter;
use App\Integrations\Bpjs\Exceptions\BpjsException;
use App\Integrations\Bpjs\VClaimService;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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
        } else {
            $noRujukan = null;
        }

        $this->guardNotAlreadyActive($patient, $poli);

        // BPJS calls never run inside a DB transaction (a rollback would erase their logs):
        // eligibility, referral and SEP first, then the visit insert.
        $bpjs = $payer === Payer::Bpjs ? $this->createSep($patient, $poli, $practitioner, $by, $noRujukan) : [];

        try {
            $visit = $this->insertWithRetry($patient, $poli, $practitioner, $payer, $by, $noRujukan, $bpjs);
        } catch (\Throwable $e) {
            // The SEP exists at BPJS but the visit was not saved: take it back.
            if (isset($bpjs['no_sep'])) {
                $this->compensate($bpjs['no_sep'], $patient, $poli, $practitioner, $by, $noRujukan);
            }
            throw $e;
        }

        AntreanReporter::registered($visit);

        return $visit;
    }

    /** A unique-index collision means another desk took the same number; recompute once. */
    private function insertWithRetry(Patient $patient, Poli $poli, Practitioner $practitioner, Payer $payer, User $by, ?string $noRujukan, array $bpjs): Visit
    {
        try {
            return $this->create($patient, $poli, $practitioner, $payer, $by, $noRujukan, $bpjs);
        } catch (UniqueConstraintViolationException) {
            try {
                return $this->create($patient, $poli, $practitioner, $payer, $by, $noRujukan, $bpjs);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['patient_id' => 'Nomor antrean sedang dipakai, coba daftar lagi.']);
            }
        }
    }

    private function activeToday(Patient $patient, Poli $poli): Builder
    {
        return Visit::query()
            ->where('patient_id', $patient->id)
            ->where('poli_id', $poli->id)
            ->whereDate('visit_date', today())
            ->whereNotIn('status', array_map(fn (VisitStatus $s) => $s->value, VisitStatus::closed()));
    }

    /** Early, unlocked check so no SEP is created for a registration that would be refused. The locked check in create() stays authoritative. */
    private function guardNotAlreadyActive(Patient $patient, Poli $poli): void
    {
        if ($this->activeToday($patient, $poli)->exists()) {
            throw ValidationException::withMessages([
                'patient' => 'Pasien sudah terdaftar di poli ini hari ini dan kunjungannya masih berjalan.',
            ]);
        }
    }

    /**
     * Eligibility, referral, then SEP. BPJS refusals become field errors with BPJS's own message;
     * an unreadable or unreachable BPJS blocks registration too.
     *
     * @return array{no_sep: string, bpjs_class: string, initial_icd10: ?string}
     */
    private function createSep(Patient $patient, Poli $poli, Practitioner $practitioner, User $by, string $noRujukan): array
    {
        $vclaim = app(VClaimService::class);

        try {
            $peserta = $vclaim->pesertaByCard($patient->no_bpjs, today());
            if (! $peserta->ok()) {
                throw ValidationException::withMessages(['patient_id' => $peserta->message]);
            }

            $status = $peserta->data['peserta']['statusPeserta']['keterangan'] ?? null;
            if ($status !== null && $status !== 'AKTIF') {
                throw ValidationException::withMessages(['patient_id' => "Status peserta: {$status}"]);
            }

            // Mock limitation: the referral is only checked for existence, not for matching this patient or poli.
            $rujukan = $vclaim->rujukan($noRujukan);
            if (! $rujukan->ok()) {
                throw ValidationException::withMessages(['no_rujukan' => $rujukan->message]);
            }

            $draft = $this->draft($patient, $poli, $practitioner, $by, $noRujukan);
            $draft->bpjs_class = $peserta->data['peserta']['hakKelas']['kode'] ?? null;
            $draft->initial_icd10 = $rujukan->data['rujukan']['diagnosa']['kode'] ?? null;

            $sep = $vclaim->insertSep($draft);
            if (! $sep->ok()) {
                throw ValidationException::withMessages(['patient_id' => $sep->message]);
            }
            // An OK reply without a SEP number is useless: a visit with no SEP would look like an umum one.
            if (blank($sep->data['sep']['noSep'] ?? null)) {
                throw ValidationException::withMessages(['patient_id' => 'BPJS tidak mengembalikan nomor SEP. Coba lagi nanti.']);
            }
        } catch (BpjsException $e) {
            throw ValidationException::withMessages(['patient_id' => $e->getMessage()]);
        }

        return [
            'no_sep' => (string) $sep->data['sep']['noSep'],
            'bpjs_class' => $draft->bpjs_class,
            'initial_icd10' => $draft->initial_icd10,
        ];
    }

    /** An unsaved Visit carrying what the SEP request reads. */
    private function draft(Patient $patient, Poli $poli, Practitioner $practitioner, User $by, ?string $noRujukan): Visit
    {
        $draft = new Visit([
            'visit_date' => today(),
            'no_rujukan' => $noRujukan,
            'registered_by' => $by->id,
        ]);
        $draft->setRelation('patient', $patient);
        $draft->setRelation('poli', $poli);
        $draft->setRelation('practitioner', $practitioner);
        $draft->setRelation('registrar', $by);

        return $draft;
    }

    private function compensate(string $noSep, Patient $patient, Poli $poli, Practitioner $practitioner, User $by, ?string $noRujukan): void
    {
        try {
            $draft = $this->draft($patient, $poli, $practitioner, $by, $noRujukan);
            $draft->no_sep = $noSep;
            app(VClaimService::class)->deleteSep($draft, $by->name);
        } catch (\Throwable $e) {
            // Nothing more can be done here; the SEP number is in the integration log.
            Log::error("SEP {$noSep} could not be deleted after a failed registration: {$e->getMessage()}");
        }
    }

    private function create(Patient $patient, Poli $poli, Practitioner $practitioner, Payer $payer, User $by, ?string $noRujukan, array $bpjs): Visit
    {
        return DB::transaction(function () use ($patient, $poli, $practitioner, $payer, $by, $noRujukan, $bpjs) {
            $today = today();

            $active = $this->activeToday($patient, $poli)->lockForUpdate()->exists();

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
                'no_sep' => $bpjs['no_sep'] ?? null,
                'bpjs_class' => $bpjs['bpjs_class'] ?? null,
                'initial_icd10' => $bpjs['initial_icd10'] ?? null,
                'sep_created_at' => isset($bpjs['no_sep']) ? now() : null,
            ]);
        }, attempts: 3);
    }
}
