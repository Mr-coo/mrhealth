<?php

namespace App\Integrations\Bpjs;

use App\Enums\IntegrationService;
use App\Enums\Payer;
use App\Models\Visit;
use Illuminate\Support\Carbon;

/** Antrean RS (queue) endpoints: register a booking and report task id times. */
class AntreanService
{
    /** Demo daily quota per poli, for both JKN and non-JKN patients. */
    private const QUOTA = 30;

    /** Minutes the queue estimate assumes per patient, from 08:00. */
    private const MINUTES_PER_PATIENT = 10;

    public function add(Visit $visit): BpjsResponse
    {
        $visit->loadMissing(['patient', 'poli', 'practitioner']);
        $patient = $visit->patient;
        $remaining = max(0, self::QUOTA - $visit->queue_number);

        // Estimated service time: clinic hours start 08:00 WIB, epoch milliseconds.
        $estimate = Carbon::parse($visit->visit_date->format('Y-m-d').' 08:00', 'Asia/Jakarta')
            ->addMinutes(($visit->queue_number - 1) * self::MINUTES_PER_PATIENT);

        $isJkn = $visit->payer === Payer::Bpjs;
        $isNewPatient = ! $patient->visits()->whereKeyNot($visit->id)->exists();

        return $this->client()->post('antrean/add', [
            'kodebooking' => $visit->booking_code,
            'jenispasien' => $isJkn ? 'JKN' : 'NON JKN',
            'nomorkartu' => (string) $patient->no_bpjs,
            'nik' => $patient->nik,
            'nohp' => (string) $patient->phone,
            'kodepoli' => $visit->poli->bpjs_code,
            'namapoli' => $visit->poli->name,
            'pasienbaru' => $isNewPatient ? 1 : 0,
            'norm' => $patient->no_rm,
            'tanggalperiksa' => $visit->visit_date->format('Y-m-d'),
            'kodedokter' => (int) $visit->practitioner->bpjs_dpjp_code,
            'namadokter' => $visit->practitioner->name,
            'jampraktek' => '08:00-14:00',
            'jeniskunjungan' => 1, // 1 = rujukan FKTP
            'nomorreferensi' => (string) $visit->no_rujukan,
            'nomorantrean' => $visit->queue_code,
            'angkaantrean' => $visit->queue_number,
            'estimasidilayani' => $estimate->getTimestampMs(),
            'sisakuotajkn' => $isJkn ? $remaining : self::QUOTA,
            'kuotajkn' => self::QUOTA,
            'sisakuotanonjkn' => $isJkn ? self::QUOTA : $remaining,
            'kuotanonjkn' => self::QUOTA,
            'keterangan' => 'Peserta harap 30 menit lebih awal guna pencatatan administrasi.',
        ]);
    }

    /** Report when a task (3 = waiting, 4 = exam start, 5 = exam end, 6/7 = pharmacy, 99 = cancelled) happened. */
    public function updateTask(Visit $visit, int $taskId): BpjsResponse
    {
        return $this->client()->post('antrean/updatewaktu', [
            'kodebooking' => $visit->booking_code,
            'taskid' => $taskId,
            'waktu' => now()->getTimestampMs(),
        ]);
    }

    private function client(): BpjsClient
    {
        return BpjsClient::for(IntegrationService::BpjsAntrean);
    }
}
