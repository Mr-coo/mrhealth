<?php

namespace Database\Seeders;

use App\Accounting\AccountCodes;
use App\Accounting\JournalPoster;
use App\Models\MedicalService;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoSeeder extends Seeder
{
    use ReadsCsv;

    public function run(): void
    {
        $polis = [
            ['Penyakit Dalam', 'INT', 'dr. Anindya Pratama, Sp.PD', '10001'],
            ['Anak', 'ANA', 'dr. Bagas Wicaksono, Sp.A', '10002'],
            ['Bedah Mulut', 'BDM', 'drg. Citra Lestari, Sp.BM', '10003'],
            ['Saraf', 'SAR', 'dr. Dimas Hartono, Sp.N', '10004'],
        ];
        $doctorUser = User::where('email', 'dokter@mrhealth.test')->first();

        foreach ($polis as $i => [$name, $code, $doctor, $dpjp]) {
            $poli = Poli::updateOrCreate(['code' => $code], ['name' => $name, 'bpjs_code' => $code]);
            Practitioner::updateOrCreate(['nik' => '99010100000000'.sprintf('%02d', $i + 1)], [
                'name' => $doctor,
                'sip' => sprintf('SIP/%04d/DEMO', $i + 1),
                'poli_id' => $poli->id,
                'bpjs_dpjp_code' => $dpjp,
                // Only the first doctor is tied to the demo login.
                'user_id' => $i === 0 ? $doctorUser?->id : null,
            ]);
        }

        if (Patient::count() === 0) {
            Patient::factory()->count(20)->create();
            Patient::factory()->withBpjs()->count(20)->create();
        }

        foreach ($this->rows('medicines.csv') as $row) {
            Medicine::updateOrCreate(['kfa_code' => $row['kfa_code']], $row);
        }

        // Opening stock enters the ledger once, against capital, so the balance sheet balances.
        $openingValue = (int) Medicine::all()->sum(fn (Medicine $m) => $m->stock * $m->cost_price);
        if ($openingValue > 0) {
            app(JournalPoster::class)->post(now()->startOfMonth(), 'Saldo awal persediaan obat', [
                ['account' => AccountCodes::PERSEDIAAN_OBAT, 'debit' => $openingValue, 'credit' => 0],
                ['account' => AccountCodes::MODAL, 'debit' => 0, 'credit' => $openingValue],
            ], null, 'opening-stock');
        }

        $services = [
            ['Konsultasi Dokter Umum', 50000, '89.03'],
            ['Konsultasi Dokter Spesialis', 75000, '89.03'],
            ['Pemeriksaan EKG', 100000, '89.52'],
            ['Nebulisasi', 60000, '93.94'],
            ['Perawatan Luka', 85000, '86.28'],
            ['Insisi dan Drainase Abses', 250000, '86.04'],
            ['Pencabutan Gigi', 150000, '23.09'],
            ['Scaling Gigi', 200000, '96.54'],
        ];
        foreach ($services as [$name, $price, $icd9]) {
            MedicalService::updateOrCreate(['name' => $name], ['price' => $price, 'icd9cm_code' => $icd9]);
        }

        Setting::put('clinic_name', 'Klinik Utama MrHealth');
        Setting::put('satusehat_organization_id', 'DEMO-ORG-0001');
        Setting::put('bpjs_ppk_code', '0000R001');
        Setting::put('admin_fee', 10000);
    }
}
