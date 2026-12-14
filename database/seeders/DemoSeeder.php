<?php

namespace Database\Seeders;

use App\Accounting\AccountCodes;
use App\Accounting\JournalPoster;
use App\Actions\Billing\BuildInvoice;
use App\Actions\Billing\CloseBpjsInvoice;
use App\Actions\Billing\PayInvoice;
use App\Actions\Billing\SettleBpjsClaim;
use App\Actions\Clinic\CancelVisit;
use App\Actions\Clinic\FinishExam;
use App\Actions\Clinic\RegisterVisit;
use App\Actions\Clinic\StartExam;
use App\Actions\Pharmacy\DispensePrescription;
use App\Enums\Gender;
use App\Enums\Payer;
use App\Enums\StockMovementType;
use App\Enums\VisitStatus;
use App\Models\Diagnosis;
use App\Models\Invoice;
use App\Models\MedicalService;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\Prescription;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Visit;
use App\Models\VitalSign;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Master data plus about two weeks of clinic activity.
 *
 * The activity is not inserted row by row: every visit goes through the same actions the
 * screens use (register, exam, dispense, invoice, pay or claim), with the clock set to the
 * day it happened, so ledgers, stock movements, integration logs and SatuSehat syncs are
 * what the app itself would have produced. BPJS and SatuSehat run through their in-process
 * mocks. Re-running only tops up master data: stock and visits are left alone.
 */
class DemoSeeder extends Seeder
{
    use ReadsCsv;

    /** Medicines prescribed per poli, matched on the start of the medicine name. */
    private const MEDICINES = [
        'INT' => ['Amlodipine', 'Omeprazole', 'Metformin', 'Simvastatin'],
        'ANA' => ['Paracetamol', 'Cetirizine', 'Ambroxol', 'Oralit', 'Amoxicillin'],
        'BDM' => ['Asam Mefenamat', 'Amoxicillin', 'Metronidazole'],
        'SAR' => ['Gabapentin', 'Paracetamol', 'Vitamin B'],
    ];

    private const DIAGNOSES = [
        'INT' => ['I10', 'K29.7', 'E78.5', 'J06.9'],
        'ANA' => ['J06.9', 'A09', 'J45.9', 'J00'],
        'BDM' => ['K02.1', 'K04.0', 'K04.7'],
        'SAR' => ['G43.9', 'M54.5', 'R51'],
    ];

    /** Extra service next to the consultation, per poli. */
    private const EXTRA_SERVICE = [
        'INT' => 'Pemeriksaan EKG',
        'ANA' => 'Nebulisasi',
        'BDM' => 'Pencabutan Gigi',
        'SAR' => 'Perawatan Luka',
    ];

    /** @var array<string, User> */
    private array $actors = [];

    private Carbon $realNow;

    private int $counter = 0;

    private int $umumPointer = 0;

    private int $bpjsPointer = 0;

    public function run(): void
    {
        $simulate = $this->canSimulate();
        $this->seedMasterData($simulate);
        if ($simulate) {
            $this->seedActivity();
        }
    }

    private function seedMasterData(bool $simulate): void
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

        // The one patient SatuSehat does not know (the mock treats a NIK ending 0000 as unknown),
        // so the integration screen has a failed sync to show. Created explicitly, never by the factory.
        Patient::firstOrCreate(['nik' => '9901010101010000'], [
            'name' => 'Rina Maharani',
            'gender' => Gender::P,
            'birth_date' => '1990-05-17',
            'address' => 'Jl. Melati No. 4, Bandung',
            'phone' => '081200000001',
        ]);

        $this->seedMedicines($simulate);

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

    /**
     * A medicine is created once with its opening stock; later runs never touch the stock again
     * (R16: stock only changes through movements). The opening stock enters the ledger once, against capital.
     */
    private function seedMedicines(bool $simulate): void
    {
        // The stock must exist before the first simulated sale: when visits follow, the opening is
        // dated at the start of last month (the earliest visit is in it), otherwise this month.
        $openingDate = ($simulate ? now()->subMonthNoOverflow() : now())->startOfMonth();

        foreach ($this->rows('medicines.csv') as $row) {
            $medicine = Medicine::firstOrCreate(['kfa_code' => $row['kfa_code']], $row);

            if ($medicine->wasRecentlyCreated && $medicine->stock > 0) {
                StockMovement::create([
                    'medicine_id' => $medicine->id,
                    'type' => StockMovementType::Opening,
                    'quantity' => $medicine->stock,
                    'unit_cost' => $medicine->cost_price,
                    'source_type' => Medicine::class,
                    'source_id' => $medicine->id,
                    'created_at' => $openingDate,
                    'updated_at' => $openingDate,
                ]);
            }
        }

        $openingValue = (int) StockMovement::where('type', StockMovementType::Opening)->get()
            ->sum(fn (StockMovement $m) => $m->quantity * $m->unit_cost);

        if ($openingValue > 0) {
            // Idempotent on source_key: a second run returns the existing entry.
            app(JournalPoster::class)->post($openingDate->copy(), 'Saldo awal persediaan obat', [
                ['account' => AccountCodes::PERSEDIAAN_OBAT, 'debit' => $openingValue, 'credit' => 0],
                ['account' => AccountCodes::MODAL, 'debit' => 0, 'credit' => $openingValue],
            ], null, 'opening-stock');
        }
    }

    /** Whether to simulate clinic activity, and if so who acts. Fills $this->actors. */
    private function canSimulate(): bool
    {
        if (app()->isProduction()) {
            return false; // fictional clinic activity never goes into a production database
        }
        if (Visit::query()->exists()) {
            return false; // already simulated once
        }

        foreach (['pendaftaran', 'dokter', 'farmasi', 'kasir', 'akuntansi'] as $role) {
            $user = User::where('email', "{$role}@mrhealth.test")->first();
            if ($user === null) {
                return false; // no demo logins (non-local environment): nothing to act as
            }
            $this->actors[$role] = $user;
        }

        return true;
    }

    private function seedActivity(): void
    {
        $realNow = Carbon::getTestNow();
        $this->realNow = ($realNow ?? now())->copy();
        $queueDriver = config('queue.default');
        $demoConfig = $this->useDemoIntegrationConfig();

        // Jobs run in-process: the SatuSehat sync must finish inside the seeder, not wait for a worker.
        config(['queue.default' => 'sync']);

        try {
            $this->simulate(($realNow ?? now())->copy()->startOfDay());
        } finally {
            Carbon::setTestNow($realNow);
            config(['queue.default' => $queueDriver] + $demoConfig);
            auth()->forgetUser();
        }
    }

    /**
     * Mock mode still signs requests and needs an organization id; an unconfigured .env would
     * turn every sync into "ID organisasi belum diatur". Fill the gaps for this run only.
     *
     * @return array<string, mixed> the original values, to restore afterwards
     */
    private function useDemoIntegrationConfig(): array
    {
        $original = [];
        $defaults = [
            'satusehat.organization_id' => 'DEMO-ORG-0001',
            'satusehat.client_id' => 'demo-client',
            'satusehat.client_secret' => 'demo-secret',
            'bpjs.cons_id' => '1234',
            'bpjs.secret' => 's3cr3t',
            'bpjs.user_key' => 'demo-key',
        ];

        foreach ($defaults as $key => $value) {
            $original[$key] = config($key);
            if (blank(config($key))) {
                config([$key => $value]);
            }
        }

        return $original;
    }

    private function simulate(Carbon $today): void
    {
        $doctors = Practitioner::with('poli')->orderBy('id')->get()->keyBy(fn ($d) => $d->poli->code);
        $polis = $doctors->map(fn ($d) => $d->poli)->values();
        $umum = Patient::whereNull('no_bpjs')->where('nik', 'not like', '%0000')->orderBy('id')->get();
        $bpjs = Patient::whereNotNull('no_bpjs')->orderBy('id')->get();
        $unknown = Patient::where('nik', '9901010101010000')->firstOrFail();

        $pick = function (Payer $payer) use ($umum, $bpjs): Patient {
            return $payer === Payer::Bpjs
                ? $bpjs[$this->bpjsPointer++ % $bpjs->count()]
                : $umum[$this->umumPointer++ % $umum->count()];
        };
        $poliAt = fn (int $n): Poli => $polis[$n % $polis->count()];

        // Last month's BPJS claims, so there is something to settle for a past month.
        $lastMonth = $today->copy()->subMonthNoOverflow();
        foreach ([8, 11, 15] as $i => $day) {
            $date = $lastMonth->copy()->day($day)->setTime(9, 0);
            $this->visit($date, $pick(Payer::Bpjs), $poliAt($i), $doctors, Payer::Bpjs, 'closed', medicines: false);
        }

        // Thirteen past days, three visits each.
        for ($ago = 13; $ago >= 1; $ago--) {
            $day = $today->copy()->subDays($ago);
            $slots = [Payer::Umum, Payer::Bpjs, Payer::Umum];

            foreach ($slots as $slot => $payer) {
                $outcome = match (true) {
                    $ago === 9 && $slot === 2 => 'cancel_registered',
                    $ago === 6 && $slot === 0 => 'cancel_paid',
                    default => 'closed',
                };
                $this->visit($day->copy()->setTime(8, 0)->addMinutes($slot * 50), $pick($payer), $poliAt($this->counter), $doctors, $payer, $outcome);
            }
        }

        // The unknown NIK: the encounter is sent and recorded as a failed sync.
        $this->visit($today->copy()->subDays(3)->setTime(13, 0), $unknown, $doctors['INT']->poli, $doctors, Payer::Umum, 'closed');

        // Today: every stage a visit can be in.
        $todayPlan = [
            [Payer::Umum, 'closed'],
            [Payer::Bpjs, 'closed'],
            [Payer::Umum, 'selesai_periksa'],
            [Payer::Umum, 'farmasi'],
            [Payer::Bpjs, 'farmasi'],
            [Payer::Umum, 'diperiksa'],
            [Payer::Bpjs, 'diperiksa'],
            [Payer::Umum, 'terdaftar'],
            [Payer::Bpjs, 'terdaftar'],
            [Payer::Umum, 'cancel_registered'],
            [Payer::Bpjs, 'cancel_registered'],
        ];
        foreach ($todayPlan as $slot => [$payer, $outcome]) {
            $this->visit($today->copy()->setTime(7, 0)->addMinutes($slot * 20), $pick($payer), $poliAt($this->counter), $doctors, $payer, $outcome);
        }

        // BPJS paid last month's claims, a little short of what was claimed.
        Carbon::setTestNow($today->copy()->setTime(16, 0));
        $this->as('akuntansi');
        $monthStart = $lastMonth->copy()->startOfMonth();
        $claimed = (int) Invoice::where('status', 'claimed')->whereNull('bpjs_claim_settlement_id')
            ->where('claimed_at', '>=', $monthStart)->where('claimed_at', '<', $monthStart->copy()->addMonth())->sum('total');
        $paidAt = $today->copy()->startOfMonth()->addDays(4)->min($today);
        (new SettleBpjsClaim)->handle($monthStart, max($claimed - 15000, 0), $paidAt, $this->actors['akuntansi']);
    }

    /**
     * One visit through the real actions, stopping at the stage named by $outcome:
     * terdaftar, diperiksa, farmasi, selesai_periksa, closed (paid or claimed),
     * cancel_registered or cancel_paid.
     */
    private function visit(Carbon $start, Patient $patient, Poli $poli, Collection $doctors, Payer $payer, string $outcome, bool $medicines = true): void
    {
        $n = $this->counter++;
        $doctor = $doctors[$poli->code];
        // Never later than the real clock, so today's visits are not dated in the future.
        $limit = $this->realNow;
        $at = fn (int $minutes) => Carbon::setTestNow($start->copy()->addMinutes($minutes)->min($limit));

        $at(0);
        $this->as('pendaftaran');
        $rujukan = $payer === Payer::Bpjs ? sprintf('0999P0011226P%06d', 100 + $n) : null;
        $visit = (new RegisterVisit)->handle($patient, $poli, $doctor, $payer, $this->actors['pendaftaran'], $rujukan);

        if ($outcome === 'terdaftar') {
            return;
        }
        if ($outcome === 'cancel_registered') {
            $at(10);
            (new CancelVisit)->handle($visit, 'Pasien tidak hadir', $this->actors['pendaftaran'], [VisitStatus::Terdaftar]);

            return;
        }

        $at(10);
        $this->as('dokter');
        (new StartExam)->handle($visit, $this->actors['dokter']);

        if ($outcome === 'diperiksa') {
            return;
        }

        $at(25);
        $withRx = $outcome === 'farmasi' || ($medicines && $n % 4 !== 3);
        $rx = $this->examine($visit, $poli, $n, $withRx);
        (new FinishExam)->handle($visit, $this->actors['dokter']);

        if ($outcome === 'farmasi') {
            return;
        }

        if ($rx) {
            $at(35);
            $this->as('farmasi');
            (new DispensePrescription)->handle($rx, $this->actors['farmasi']);
        }

        if ($outcome === 'selesai_periksa') {
            return;
        }

        $at(45);
        $this->as('kasir');
        $invoice = (new BuildInvoice)->handle($visit);

        if ($payer === Payer::Bpjs) {
            (new CloseBpjsInvoice)->handle($invoice, $this->actors['kasir']);
        } else {
            (new PayInvoice)->handle($invoice, $n % 3 === 0 ? 'transfer' : 'cash', $this->actors['kasir']);
        }

        if ($outcome === 'cancel_paid') {
            $at(120);
            (new CancelVisit)->handle($visit, 'Pasien meminta pembatalan, tagihan dikembalikan', $this->actors['kasir']);
        }
    }

    /** Vitals, one primary diagnosis, services and (optionally) a prescription. */
    private function examine(Visit $visit, Poli $poli, int $n, bool $withRx): ?Prescription
    {
        $codes = self::DIAGNOSES[$poli->code];

        VitalSign::create([
            'visit_id' => $visit->id,
            'systolic' => 110 + ($n * 7) % 40,
            'diastolic' => 70 + ($n * 3) % 20,
            'pulse' => 68 + ($n * 5) % 30,
            'temperature' => 36.2 + (($n * 3) % 15) / 10,
            'respiration' => 16 + $n % 6,
            'weight' => 50 + ($n * 7) % 35,
            'height' => 150 + ($n * 5) % 30,
        ]);

        Diagnosis::create(['visit_id' => $visit->id, 'icd10_code' => $codes[$n % count($codes)], 'is_primary' => true]);

        $services = ['Konsultasi Dokter Spesialis'];
        if ($n % 2 === 0) {
            $services[] = self::EXTRA_SERVICE[$poli->code];
        }
        foreach ($services as $name) {
            $service = MedicalService::where('name', $name)->firstOrFail();
            $visit->procedures()->create(['medical_service_id' => $service->id, 'icd9cm_code' => $service->icd9cm_code, 'price' => $service->price]);
        }

        if (! $withRx) {
            return null;
        }

        $rx = Prescription::create(['visit_id' => $visit->id]);
        $names = self::MEDICINES[$poli->code];
        foreach ([0, 1] as $line) {
            $prefix = $names[($n + $line) % count($names)];
            $medicine = Medicine::where('name', 'like', $prefix.'%')->firstOrFail();
            $rx->items()->create([
                'medicine_id' => $medicine->id,
                'quantity' => [6, 10, 15, 20][($n + $line) % 4],
                'dose' => ['3 x 1', '2 x 1', '1 x 1'][($n + $line) % 3],
                'instructions' => $line === 0 ? 'sesudah makan' : null,
                'unit_price' => $medicine->sell_price,
                'unit_cost' => $medicine->cost_price,
            ]);
        }

        return $rx;
    }

    /** Journals and logs record who acted. */
    private function as(string $role): void
    {
        auth()->setUser($this->actors[$role]);
    }
}
