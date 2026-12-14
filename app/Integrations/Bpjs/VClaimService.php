<?php

namespace App\Integrations\Bpjs;

use App\Enums\IntegrationService;
use App\Models\Visit;
use Illuminate\Support\Carbon;

/** VClaim 2.0 endpoints used by an outpatient Klinik Utama (FKRTL). */
class VClaimService
{
    /** @var array<string, BpjsResponse> successful referral lookups, by number */
    private array $referrals = [];

    public function pesertaByCard(string $noKartu, Carbon $tglSep): BpjsResponse
    {
        return $this->client()->get("Peserta/nokartu/{$noKartu}/tglSEP/{$tglSep->format('Y-m-d')}");
    }

    public function pesertaByNik(string $nik, Carbon $tglSep): BpjsResponse
    {
        return $this->client()->get("Peserta/nik/{$nik}/tglSEP/{$tglSep->format('Y-m-d')}");
    }

    /** Referral (rujukan) from an FKTP, looked up by its number. */
    public function rujukan(string $noRujukan): BpjsResponse
    {
        if (isset($this->referrals[$noRujukan])) {
            return $this->referrals[$noRujukan];
        }

        $response = $this->client()->get("Rujukan/{$noRujukan}");
        if ($response->ok()) {
            $this->referrals[$noRujukan] = $response;
        }

        return $response;
    }

    /**
     * Create an outpatient SEP for the visit. Reads visit.bpjs_class and
     * visit.initial_icd10, and the referral's date and origin provider (the
     * visit only stores the referral number, so it is looked up here; a
     * lookup already made through this instance is reused).
     */
    public function insertSep(Visit $visit): BpjsResponse
    {
        $visit->loadMissing(['patient', 'poli', 'practitioner', 'registrar']);

        $referral = $this->rujukan((string) $visit->no_rujukan);
        if (! $referral->ok()) {
            return $referral;
        }
        $rujukan = $referral->data['rujukan'] ?? [];

        return $this->client()->post('SEP/2.0/insert', ['request' => ['t_sep' => [
            'noKartu' => $visit->patient->no_bpjs,
            'tglSep' => $visit->visit_date->format('Y-m-d'),
            'ppkPelayanan' => config('bpjs.ppk_code'),
            'jnsPelayanan' => '2', // 2 = rawat jalan
            'klsRawat' => ['klsRawatHak' => $visit->bpjs_class],
            'noMR' => $visit->patient->no_rm,
            'rujukan' => [
                'asalRujukan' => '1', // 1 = faskes tingkat 1
                'tglRujukan' => $rujukan['tglKunjungan'] ?? null,
                'noRujukan' => $visit->no_rujukan,
                'ppkRujukan' => $rujukan['provPerujuk']['kode'] ?? null,
            ],
            'catatan' => '',
            'diagAwal' => $visit->initial_icd10,
            'poli' => ['tujuan' => $visit->poli->bpjs_code, 'eksekutif' => '0'],
            'cob' => ['cob' => '0'],
            'katarak' => ['katarak' => '0'],
            'jaminan' => ['lakaLantas' => '0'],
            'tujuanKunj' => '0',
            'flagProcedure' => '',
            'kdPenunjang' => '',
            'assesmentPel' => '',
            'skdp' => ['noSurat' => '', 'kodeDPJP' => $visit->practitioner->bpjs_dpjp_code],
            'dpjpLayan' => $visit->practitioner->bpjs_dpjp_code,
            'noTelp' => $visit->patient->phone,
            'user' => $visit->registrar?->name ?? 'MrHealth',
        ]]]);
    }

    public function deleteSep(Visit $visit, string $user): BpjsResponse
    {
        return $this->client()->delete('SEP/2.0/delete', ['request' => ['t_sep' => [
            'noSep' => $visit->no_sep,
            'user' => $user,
        ]]]);
    }

    private function client(): BpjsClient
    {
        return BpjsClient::for(IntegrationService::BpjsVclaim);
    }
}
