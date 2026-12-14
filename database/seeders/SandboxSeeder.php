<?php

namespace Database\Seeders;

use App\Models\Patient;
use App\Models\Poli;
use App\Models\Practitioner;
use Illuminate\Database\Seeder;

/**
 * Sandbox profile: swaps the fictional demo NIKs for the dummy identities that exist in the
 * SatuSehat sandbox, so a visit can be sent for real. Run after DemoSeeder:
 *
 *   php artisan db:seed --class=SandboxSeeder
 *
 * The values come from .env as comma separated lists. The owner finds them in the SatuSehat
 * developer portal (sandbox data: dummy patients and practitioners with their NIK, and the
 * Location ids created for the organization):
 *
 *   SATUSEHAT_SANDBOX_PATIENT_NIKS       first N demo patients (by id) get these NIKs
 *   SATUSEHAT_SANDBOX_PRACTITIONER_NIKS  demo doctors in poli order INT, ANA, BDM, SAR
 *   SATUSEHAT_SANDBOX_LOCATION_IDS       Location ids for the same four polis, same order
 *
 * A changed NIK invalidates the stored IHS number, so it is cleared and looked up again on the next sync.
 */
class SandboxSeeder extends Seeder
{
    private const POLI_ORDER = ['INT', 'ANA', 'BDM', 'SAR'];

    public function run(): void
    {
        $config = config('satusehat.sandbox');

        foreach (Patient::orderBy('id')->limit(count($config['patient_niks']))->get() as $i => $patient) {
            $patient->update(['nik' => $config['patient_niks'][$i], 'ihs_number' => null]);
        }

        foreach (self::POLI_ORDER as $i => $code) {
            $poli = Poli::where('code', $code)->first();
            if (! $poli) {
                continue;
            }

            if (isset($config['location_ids'][$i])) {
                $poli->update(['satusehat_location_id' => $config['location_ids'][$i]]);
            }

            if (isset($config['practitioner_niks'][$i])) {
                Practitioner::where('poli_id', $poli->id)->orderBy('id')->first()
                    ?->update(['nik' => $config['practitioner_niks'][$i], 'ihs_number' => null]);
            }
        }
    }
}
