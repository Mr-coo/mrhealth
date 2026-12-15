<?php

use App\Actions\Clinic\CancelVisit;
use App\Actions\Clinic\FinishExam;
use App\Actions\Clinic\RegisterVisit;
use App\Actions\Clinic\StartExam;
use App\Actions\Pharmacy\DispensePrescription;
use App\Enums\Payer;
use App\Enums\VisitStatus;
use App\Integrations\Bpjs\Mock\BpjsMockResponder;
use App\Livewire\Registration\Create;
use App\Models\Diagnosis;
use App\Models\Icd10;
use App\Models\IntegrationLog;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\Prescription;
use App\Models\User;
use App\Models\Visit;
use App\Models\VitalSign;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ChartOfAccountsSeeder::class]);
    $this->by = User::factory()->create();
    $this->by->assignRole('pendaftaran');
    $this->poli = Poli::factory()->create(['code' => 'INT', 'bpjs_code' => 'INT']);
    $this->doc = Practitioner::factory()->create(['poli_id' => $this->poli->id]);
});

function registerBpjs(Patient $patient, string $rujukan = '0999P0011226P000123'): Visit
{
    return app(RegisterVisit::class)->handle($patient, test()->poli, test()->doc, Payer::Bpjs, test()->by, $rujukan);
}

/** Paths (after the base URL) of every BPJS call logged so far. */
function loggedPaths(): array
{
    return IntegrationLog::orderBy('id')->pluck('url')->map(fn ($u) => preg_replace('#^.*/mock/bpjs/(vclaim|antrean)/#', '', $u))->all();
}

function taskIdsSent(): array
{
    return IntegrationLog::where('url', 'like', '%antrean/updatewaktu')->orderBy('id')->get()
        ->map(fn ($l) => $l->request['body']['taskid'])->all();
}

it('checking eligibility shows participant name and class', function () {
    $this->actingAs($this->by);
    $withCard = Patient::factory()->withBpjs()->create(['name' => 'Siti Aminah', 'no_bpjs' => '0001234567890']);
    $noCard = Patient::factory()->create(['name' => 'Budi Santoso']);

    Livewire::test(Create::class)
        ->call('selectPatient', $withCard->id)
        ->call('checkEligibility')
        ->assertSee('SITI AMINAH')->assertSee('KELAS I')->assertSee('AKTIF');

    Livewire::test(Create::class)
        ->call('selectPatient', $noCard->id)
        ->call('checkEligibility')
        ->assertSee('BUDI SANTOSO')->assertSee('KELAS');

    expect(loggedPaths())->toBe([
        'Peserta/nokartu/0001234567890/tglSEP/'.today()->format('Y-m-d'),
        "Peserta/nik/{$noCard->nik}/tglSEP/".today()->format('Y-m-d'),
    ]);
});

it('registering a bpjs visit validates rujukan, creates a SEP and adds the antrean', function () {
    $patient = Patient::factory()->withBpjs()->create();

    $visit = registerBpjs($patient)->fresh();

    expect($visit->no_sep)->not->toBeEmpty()
        ->and($visit->bpjs_class)->toBeIn(['1', '2', '3'])
        ->and($visit->initial_icd10)->not->toBeEmpty()
        ->and($visit->sep_created_at)->not->toBeNull();

    $paths = loggedPaths();
    expect(collect($paths)->contains(fn ($p) => str_starts_with($p, 'Rujukan/')))->toBeTrue()
        ->and($paths)->toContain('SEP/2.0/insert', 'antrean/add', 'antrean/updatewaktu')
        ->and(taskIdsSent())->toBe([3]);
});

it('registering an umum visit also adds the antrean but makes no VClaim call', function () {
    $visit = app(RegisterVisit::class)->handle(Patient::factory()->create(), $this->poli, $this->doc, Payer::Umum, $this->by);

    expect($visit->fresh()->no_sep)->toBeNull()
        ->and(loggedPaths())->toBe(['antrean/add', 'antrean/updatewaktu']);
});

it('inactive participant blocks registration with the BPJS message', function () {
    $patient = Patient::factory()->create(['no_bpjs' => '0001234567899']);

    try {
        registerBpjs($patient);
        $this->fail('expected a ValidationException');
    } catch (ValidationException $e) {
        expect($e->errors()['patient_id'][0])->toBe('Status Kepesertaan Tidak Aktif');
    }

    expect(Visit::count())->toBe(0)
        ->and(IntegrationLog::where('ok', false)->count())->toBeGreaterThan(0);
});

it('invalid rujukan blocks registration', function () {
    $patient = Patient::factory()->withBpjs()->create();

    try {
        registerBpjs($patient, 'X123456');
        $this->fail('expected a ValidationException');
    } catch (ValidationException $e) {
        expect($e->errors()['no_rujukan'][0])->toBe('Data rujukan tidak ditemukan');
    }

    expect(Visit::count())->toBe(0);
});

it('undecryptable response blocks registration with a clear message', function () {
    app(BpjsMockResponder::class)->undecryptable = true;
    $patient = Patient::factory()->withBpjs()->create();

    try {
        registerBpjs($patient);
        $this->fail('expected a ValidationException');
    } catch (ValidationException $e) {
        expect($e->errors()['patient_id'][0])->toStartWith('Respons BPJS tidak dapat dibaca');
    }

    expect(Visit::count())->toBe(0);
});

it('registration screen shows BPJS failures as field errors', function () {
    $this->actingAs($this->by);
    $patient = Patient::factory()->withBpjs()->create();

    Livewire::test(Create::class)
        ->call('selectPatient', $patient->id)
        ->set('poli_id', $this->poli->id)->set('practitioner_id', $this->doc->id)
        ->set('payer', 'bpjs')->set('no_rujukan', 'X999')
        ->call('register')
        ->assertHasErrors('no_rujukan')
        ->assertSee('Data rujukan tidak ditemukan');
});

it('compensates with a SEP delete when the visit insert fails after SEP creation', function () {
    $patient = Patient::factory()->withBpjs()->create();
    Visit::creating(fn () => throw new RuntimeException('db down'));

    expect(fn () => registerBpjs($patient))->toThrow(RuntimeException::class);

    expect(Visit::count())->toBe(0)
        ->and(loggedPaths())->toContain('SEP/2.0/insert', 'SEP/2.0/delete');
});

it('a duplicate registration is refused before any SEP is created', function () {
    $patient = Patient::factory()->withBpjs()->create();
    registerBpjs($patient);
    IntegrationLog::query()->delete();

    expect(fn () => registerBpjs($patient))->toThrow(ValidationException::class);
    expect(IntegrationLog::count())->toBe(0);
});

it('exam start and finish send task ids 4 and 5', function () {
    $visit = registerBpjs(Patient::factory()->withBpjs()->create());
    IntegrationLog::query()->delete();

    (new StartExam)->handle($visit, $this->by);
    Icd10::firstOrCreate(['code' => 'J00'], ['name' => 'Nasofaringitis akut']);
    Diagnosis::create(['visit_id' => $visit->id, 'icd10_code' => 'J00', 'is_primary' => true]);
    VitalSign::create(['visit_id' => $visit->id, 'systolic' => 120, 'diastolic' => 80, 'pulse' => 80, 'temperature' => 36.5, 'respiration' => 18]);
    (new FinishExam)->handle($visit, $this->by);

    expect(taskIdsSent())->toBe([4, 5]);
});

it('sends task 6 when the prescription enters pharmacy and 7 on dispense', function () {
    $visit = registerBpjs(Patient::factory()->withBpjs()->create());
    (new StartExam)->handle($visit, $this->by);
    Icd10::firstOrCreate(['code' => 'J00'], ['name' => 'Nasofaringitis akut']);
    Diagnosis::create(['visit_id' => $visit->id, 'icd10_code' => 'J00', 'is_primary' => true]);
    VitalSign::create(['visit_id' => $visit->id, 'systolic' => 120, 'diastolic' => 80, 'pulse' => 80, 'temperature' => 36.5, 'respiration' => 18]);
    $rx = Prescription::create(['visit_id' => $visit->id]);
    $medicine = Medicine::factory()->create(['sell_price' => 5000, 'cost_price' => 3000, 'stock' => 50]);
    $rx->items()->create(['medicine_id' => $medicine->id, 'quantity' => 2, 'dose' => '3 x 1', 'unit_price' => 5000, 'unit_cost' => 3000]);
    IntegrationLog::query()->delete();

    (new FinishExam)->handle($visit, $this->by);
    (new DispensePrescription)->handle($rx, $this->by);

    expect(taskIdsSent())->toBe([5, 6, 7]);
});

it('cancelling a bpjs visit deletes the SEP and sends task 99', function () {
    $visit = registerBpjs(Patient::factory()->withBpjs()->create());
    IntegrationLog::query()->delete();

    (new CancelVisit)->handle($visit, 'Pasien pulang', $this->by);

    expect(loggedPaths())->toBe(['SEP/2.0/delete', 'antrean/updatewaktu'])
        ->and(taskIdsSent())->toBe([99])
        ->and($visit->fresh()->status)->toBe(VisitStatus::Batal);
});

it('a refused SEP delete blocks the cancellation with the BPJS message', function () {
    $visit = Visit::factory()->create(['payer' => Payer::Bpjs, 'no_sep' => '0999R001V12142026000001']);
    app(BpjsMockResponder::class)->undecryptable = true;

    try {
        (new CancelVisit)->handle($visit, 'Salah daftar', $this->by);
        $this->fail('expected a ValidationException');
    } catch (ValidationException $e) {
        expect($e->errors()['visit'][0])->toStartWith('Respons BPJS tidak dapat dibaca');
    }

    expect($visit->fresh()->status)->not->toBe(VisitStatus::Batal);
});

it('an antrean failure after SEP creation does not lose the SEP', function () {
    // Antrean replies are garbage; VClaim replies are fine.
    app()->instance(BpjsMockResponder::class, new class extends BpjsMockResponder
    {
        public function respond(RequestInterface $request): ResponseInterface
        {
            $this->undecryptable = str_contains($request->getUri()->getPath(), '/antrean/');

            return parent::respond($request);
        }
    });
    $patient = Patient::factory()->withBpjs()->create();

    $visit = registerBpjs($patient)->fresh();

    expect($visit->no_sep)->not->toBeEmpty()
        ->and(IntegrationLog::where('url', 'like', '%antrean/add')->where('ok', false)->exists())->toBeTrue();
});

it('a successful cancel keeps the SEP number and records when it was deleted', function () {
    $visit = registerBpjs(Patient::factory()->withBpjs()->create());
    $noSep = $visit->fresh()->no_sep;

    (new CancelVisit)->handle($visit, 'Pasien pulang', $this->by);

    $fresh = $visit->fresh();
    expect($fresh->no_sep)->toBe($noSep)->and($fresh->sep_deleted_at)->not->toBeNull();
});

it('a failed cancel after the SEP delete can be retried without deleting the SEP twice', function () {
    $visit = registerBpjs(Patient::factory()->withBpjs()->create());
    $noSep = $visit->fresh()->no_sep;

    // Force the cancel transaction to fail once, after BPJS already deleted the SEP.
    $fail = true;
    Visit::updating(function (Visit $v) use (&$fail) {
        if ($fail && $v->status === VisitStatus::Batal) {
            throw new RuntimeException('db down');
        }
    });
    expect(fn () => (new CancelVisit)->handle($visit, 'Salah daftar', $this->by))->toThrow(RuntimeException::class);

    $after = $visit->fresh();
    expect($after->status)->not->toBe(VisitStatus::Batal)
        ->and($after->no_sep)->toBe($noSep)
        ->and($after->sep_deleted_at)->not->toBeNull();

    $fail = false;
    (new CancelVisit)->handle($visit, 'Salah daftar', $this->by);

    expect($visit->fresh()->status)->toBe(VisitStatus::Batal)
        ->and(IntegrationLog::where('url', 'like', '%SEP/2.0/delete')->count())->toBe(1);
});

it('a plain BPJS refusal of the SEP delete blocks the cancel', function () {
    $visit = Visit::factory()->create(['payer' => Payer::Bpjs, 'no_sep' => '0999R001V12142026000001']);
    app()->instance(BpjsMockResponder::class, new class extends BpjsMockResponder
    {
        public function respond(RequestInterface $request): ResponseInterface
        {
            if ($request->getMethod() === 'DELETE') {
                return new GuzzleHttp\Psr7\Response(200, [], json_encode(['metaData' => ['code' => '201', 'message' => 'SEP sudah dipakai klaim']]));
            }

            return parent::respond($request);
        }
    });

    try {
        (new CancelVisit)->handle($visit, 'Salah daftar', $this->by);
        $this->fail('expected a ValidationException');
    } catch (ValidationException $e) {
        expect($e->errors()['visit'][0])->toBe('SEP sudah dipakai klaim');
    }

    expect($visit->fresh()->status)->not->toBe(VisitStatus::Batal)->and($visit->fresh()->sep_deleted_at)->toBeNull();
});

it('registration refuses a participant whose status is not AKTIF', function () {
    // The mock answers 201 for inactive cards, so stub VClaim to reach the status check.
    $stub = new class extends App\Integrations\Bpjs\VClaimService
    {
        public function pesertaByCard(string $noKartu, Illuminate\Support\Carbon $tglSep): App\Integrations\Bpjs\BpjsResponse
        {
            return new App\Integrations\Bpjs\BpjsResponse('200', 'OK', ['peserta' => ['statusPeserta' => ['keterangan' => 'TIDAK AKTIF']]]);
        }
    };
    app()->instance(App\Integrations\Bpjs\VClaimService::class, $stub);

    try {
        registerBpjs(Patient::factory()->withBpjs()->create());
        $this->fail('expected a ValidationException');
    } catch (ValidationException $e) {
        expect($e->errors()['patient_id'][0])->toBe('Status peserta: TIDAK AKTIF');
    }
    expect(Visit::count())->toBe(0);
});

it('an OK SEP response without a SEP number blocks registration', function () {
    $fake = Mockery::mock(App\Integrations\Bpjs\VClaimService::class)->makePartial();
    $fake->shouldReceive('insertSep')->andReturn(new App\Integrations\Bpjs\BpjsResponse('200', 'Sukses', ['sep' => ['noSep' => '']]));
    app()->instance(App\Integrations\Bpjs\VClaimService::class, $fake);
    $patient = Patient::factory()->withBpjs()->create();

    try {
        registerBpjs($patient);
        $this->fail('expected a ValidationException');
    } catch (ValidationException $e) {
        expect($e->errors()['patient_id'][0])->toContain('nomor SEP');
    }

    expect(Visit::count())->toBe(0);
});

it('uses a 5 second timeout for Antrean and keeps 15 seconds for VClaim', function () {
    $timeout = function (App\Enums\IntegrationService $service) {
        $client = App\Integrations\Bpjs\BpjsClient::for($service);
        $method = new ReflectionMethod($client, 'http');

        return $method->invoke($client, [])->getOptions()['timeout'];
    };

    expect($timeout(App\Enums\IntegrationService::BpjsAntrean))->toBe(5)
        ->and($timeout(App\Enums\IntegrationService::BpjsVclaim))->toBe(15);
});
