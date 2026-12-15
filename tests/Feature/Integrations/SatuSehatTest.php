<?php

use App\Actions\Clinic\FinishExam;
use App\Enums\IntegrationService;
use App\Enums\SyncStatus;
use App\Enums\VisitStatus;
use App\Integrations\SatuSehat\EncounterBundleBuilder;
use App\Integrations\SatuSehat\FhirClient;
use App\Integrations\SatuSehat\IhsLookup;
use App\Integrations\SatuSehat\Mock\SatuSehatMockResponder;
use App\Integrations\SatuSehat\SatuSehatAuth;
use App\Jobs\SyncVisitToSatuSehat;
use App\Livewire\Master\Practitioners;
use App\Livewire\Patients\Form as PatientForm;
use App\Models\Diagnosis;
use App\Models\Icd10;
use App\Models\Icd9cm;
use App\Models\IntegrationLog;
use App\Models\MedicalService;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\Prescription;
use App\Models\SatuSehatSync;
use App\Models\User;
use App\Models\Visit;
use App\Models\VisitProcedure;
use App\Models\VitalSign;
use Database\Seeders\RoleSeeder;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

beforeEach(function () {
    Carbon::setTestNow('2026-12-14 03:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

const SS_NIK_SYSTEM = 'https://fhir.kemkes.go.id/id/nik';

function ssUser(string $role): User
{
    test()->seed(RoleSeeder::class);
    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

/** Logged SatuSehat calls as "METHOD path-after-mock-base STATUS". */
function ssCalls(): array
{
    return IntegrationLog::where('service', IntegrationService::SatuSehat)->orderBy('id')->get()
        ->map(fn ($l) => $l->method.' '.preg_replace('#^.*/mock/satusehat/(oauth2|fhir-r4)/v1/?#', '', $l->url).' '.$l->status_code)
        ->all();
}

/**
 * A finished visit with 2 diagnoses, all 7 vitals, one coded and one uncoded
 * procedure and a 2-item prescription.
 */
function ssVisit(array $patient = [], array $poli = ['satusehat_location_id' => 'b017aa54-f1df-4ec2-9d84-8823815d7228']): Visit
{
    $poliRow = Poli::factory()->create(['name' => 'Penyakit Dalam'] + $poli);
    $visit = Visit::factory()->create([
        'patient_id' => Patient::factory()->create(array_merge(['nik' => '9901020304050607', 'name' => 'Siti Aminah'], $patient))->id,
        'poli_id' => $poliRow->id,
        'practitioner_id' => Practitioner::factory()->create(['poli_id' => $poliRow->id, 'nik' => '9907060504030201', 'name' => 'dr. Budi'])->id,
        'status' => VisitStatus::Farmasi,
        'booking_code' => 'MRH20261214INT001',
        'created_at' => '2026-12-14 01:50:00',
        'exam_started_at' => '2026-12-14 02:10:00',
        'exam_finished_at' => '2026-12-14 02:30:00',
    ]);

    VitalSign::create(['visit_id' => $visit->id, 'systolic' => 130, 'diastolic' => 85, 'pulse' => 88, 'temperature' => 36.8, 'respiration' => 20, 'weight' => 65.5, 'height' => 160.0]);

    Icd10::firstOrCreate(['code' => 'I10'], ['name' => 'Essential (primary) hypertension']);
    Icd10::firstOrCreate(['code' => 'E11.9'], ['name' => 'Type 2 diabetes mellitus without complications']);
    Diagnosis::create(['visit_id' => $visit->id, 'icd10_code' => 'E11.9', 'is_primary' => false]);
    Diagnosis::create(['visit_id' => $visit->id, 'icd10_code' => 'I10', 'is_primary' => true]);

    Icd9cm::firstOrCreate(['code' => '89.52'], ['name' => 'Electrocardiogram']);
    $ekg = MedicalService::factory()->create(['name' => 'EKG', 'icd9cm_code' => '89.52']);
    $consult = MedicalService::factory()->create(['name' => 'Konsultasi']);
    VisitProcedure::create(['visit_id' => $visit->id, 'medical_service_id' => $ekg->id, 'icd9cm_code' => '89.52', 'price' => 75000]);
    VisitProcedure::create(['visit_id' => $visit->id, 'medical_service_id' => $consult->id, 'icd9cm_code' => null, 'price' => 50000]);

    $rx = Prescription::create(['visit_id' => $visit->id]);
    foreach ([['93000001', 'Amlodipine 5 mg', 30, '1 x 1'], ['93000002', 'Metformin 500 mg', 60, '2 x 1']] as [$kfa, $name, $qty, $dose]) {
        $medicine = Medicine::factory()->create(['kfa_code' => $kfa, 'name' => $name]);
        $rx->items()->create(['medicine_id' => $medicine->id, 'quantity' => $qty, 'dose' => $dose, 'instructions' => 'sesudah makan', 'unit_price' => 1000, 'unit_cost' => 500]);
    }

    return $visit;
}

function ssEntries(array $bundle, string $type): array
{
    return array_values(array_filter($bundle['entry'], fn ($e) => $e['resource']['resourceType'] === $type));
}

// --- Auth and FHIR client ---

it('token is cached until expiry', function () {
    $auth = app(SatuSehatAuth::class);

    $first = $auth->token();
    $second = $auth->token();

    expect($first)->not->toBeEmpty()->and($second)->toBe($first)
        ->and(ssCalls())->toBe(['POST accesstoken?grant_type=client_credentials 200']);

    // expires_in 14399 minus the 60 s safety margin.
    Carbon::setTestNow(now()->addSeconds(14399 - 59));
    $auth->token();
    expect(IntegrationLog::where('url', 'like', '%accesstoken%')->count())->toBe(2);
});

it('token log keeps neither the client secret nor the access token', function () {
    $token = app(SatuSehatAuth::class)->token();

    $log = IntegrationLog::sole();
    expect(json_encode($log->request))->not->toContain('test-secret')->toContain('test-client')
        ->and($log->response)->not->toContain($token)
        ->and($log->ok)->toBeTrue();
});

it('a wrong client secret fails authentication without caching anything', function () {
    // The server knows a different secret than the one the app sends.
    app()->instance(SatuSehatMockResponder::class, new class extends SatuSehatMockResponder
    {
        public function respond(RequestInterface $request): ResponseInterface
        {
            $sent = config('satusehat.client_secret');
            config(['satusehat.client_secret' => 'server-secret']);
            try {
                return parent::respond($request);
            } finally {
                config(['satusehat.client_secret' => $sent]);
            }
        }
    });

    expect(fn () => app(SatuSehatAuth::class)->token())
        ->toThrow(App\Integrations\SatuSehat\Exceptions\SatuSehatException::class, 'Autentikasi SatuSehat gagal (HTTP 401)');
    expect(Cache::has('satusehat.token'))->toBeFalse()
        ->and(IntegrationLog::sole()->ok)->toBeFalse();
});

it('401 triggers one token refresh and retry', function () {
    Cache::put('satusehat.token', 'stale-token', 3600);

    $result = app(FhirClient::class)->get('Patient', ['identifier' => SS_NIK_SYSTEM.'|9901020304050607']);

    expect($result['resourceType'])->toBe('Bundle')
        ->and(ssCalls())->toBe([
            'GET Patient?identifier='.urlencode(SS_NIK_SYSTEM.'|9901020304050607').' 401',
            'POST accesstoken?grant_type=client_credentials 200',
            'GET Patient?identifier='.urlencode(SS_NIK_SYSTEM.'|9901020304050607').' 200',
        ])
        ->and(Cache::get('satusehat.token'))->not->toBe('stale-token');

    $logged = json_encode(IntegrationLog::pluck('request')->all());
    expect($logged)->not->toContain('stale-token')->not->toContain(Cache::get('satusehat.token'));
});

it('a second 401 is not retried again', function () {
    $spy = new class extends SatuSehatMockResponder
    {
        public function respond(RequestInterface $request): ResponseInterface
        {
            return str_contains($request->getUri()->getPath(), 'accesstoken')
                ? parent::respond($request)
                : new GuzzleHttp\Psr7\Response(401, ['Content-Type' => 'application/json'], '{"resourceType":"OperationOutcome","issue":[{"severity":"error","code":"login","details":{"text":"Invalid access token"}}]}');
        }
    };
    app()->instance(SatuSehatMockResponder::class, $spy);

    expect(fn () => app(FhirClient::class)->get('Patient', ['identifier' => SS_NIK_SYSTEM.'|9901020304050607']))
        ->toThrow(App\Integrations\SatuSehat\Exceptions\SatuSehatException::class, 'Invalid access token');
    expect(IntegrationLog::where('method', 'GET')->count())->toBe(2);
});

// --- IHS lookup ---

it('patient lookup by nik returns the ihs number', function () {
    $ihs = app(IhsLookup::class)->patientByNik('9901020304050607');

    expect($ihs)->toMatch('/^P\d{11}$/')
        ->and(app(IhsLookup::class)->patientByNik('9901020304050607'))->toBe($ihs)
        ->and(app(IhsLookup::class)->practitionerByNik('9907060504030201'))->toMatch('/^N\d{11}$/');
});

it('unknown nik returns null', function () {
    expect(app(IhsLookup::class)->patientByNik('9901020304050000'))->toBeNull()
        ->and(app(IhsLookup::class)->practitionerByNik('9907060504030000'))->toBeNull();
});

// --- Bundle ---

it('bundle contains encounter, conditions, seven vital observations, procedures and medication requests with urn references', function () {
    $visit = ssVisit(['ihs_number' => 'P02478375538']);
    $visit->practitioner->update(['ihs_number' => 'N10000001']);

    $bundle = app(EncounterBundleBuilder::class)->build($visit);

    expect($bundle['resourceType'])->toBe('Bundle')->and($bundle['type'])->toBe('transaction');
    foreach ($bundle['entry'] as $entry) {
        expect($entry['fullUrl'])->toMatch('/^urn:uuid:[0-9a-f-]{36}$/')
            ->and($entry['request'])->toBe(['method' => 'POST', 'url' => $entry['resource']['resourceType']]);
    }

    $encounters = ssEntries($bundle, 'Encounter');
    $conditions = ssEntries($bundle, 'Condition');
    $observations = ssEntries($bundle, 'Observation');
    $procedures = ssEntries($bundle, 'Procedure');
    $medications = ssEntries($bundle, 'Medication');
    $requests = ssEntries($bundle, 'MedicationRequest');
    expect($encounters)->toHaveCount(1)->and($conditions)->toHaveCount(2)->and($observations)->toHaveCount(7)
        ->and($procedures)->toHaveCount(1)->and($medications)->toHaveCount(2)->and($requests)->toHaveCount(2)
        ->and($bundle['entry'])->toHaveCount(15);

    $encounterUrn = $encounters[0]['fullUrl'];
    $enc = $encounters[0]['resource'];
    expect($enc['status'])->toBe('finished')
        ->and($enc['class'])->toBe(['system' => 'http://terminology.hl7.org/CodeSystem/v3-ActCode', 'code' => 'AMB', 'display' => 'ambulatory'])
        ->and($enc['subject']['reference'])->toBe('Patient/P02478375538')
        ->and($enc['participant'][0]['individual']['reference'])->toBe('Practitioner/N10000001')
        ->and($enc['participant'][0]['type'][0]['coding'][0]['code'])->toBe('ATND')
        ->and($enc['location'][0]['location']['reference'])->toBe('Location/b017aa54-f1df-4ec2-9d84-8823815d7228')
        ->and($enc['serviceProvider']['reference'])->toBe('Organization/100000001')
        ->and($enc['identifier'][0])->toBe(['system' => 'http://sys-ids.kemkes.go.id/encounter/100000001', 'value' => 'MRH20261214INT001'])
        ->and(array_column($enc['statusHistory'], 'status'))->toBe(['arrived', 'in-progress', 'finished'])
        ->and($enc['period'])->toBe(['start' => '2026-12-14T01:50:00+07:00', 'end' => '2026-12-14T02:30:00+07:00'])
        ->and(array_column($enc['statusHistory'], 'period'))->toBe([
            ['start' => '2026-12-14T01:50:00+07:00', 'end' => '2026-12-14T02:10:00+07:00'],
            ['start' => '2026-12-14T02:10:00+07:00', 'end' => '2026-12-14T02:30:00+07:00'],
            ['start' => '2026-12-14T02:30:00+07:00', 'end' => '2026-12-14T02:30:00+07:00'],
        ]);

    // Encounter.diagnosis points at exactly the Condition entries, primary diagnosis ranked first.
    expect(array_map(fn ($d) => $d['condition']['reference'], $enc['diagnosis']))->toBe(array_column($conditions, 'fullUrl'))
        ->and($conditions[0]['resource']['code']['coding'][0]['code'])->toBe('I10')
        ->and($enc['diagnosis'][0]['rank'])->toBe(1);

    foreach ($conditions as $c) {
        expect($c['resource']['code']['coding'][0]['system'])->toBe('http://hl7.org/fhir/sid/icd-10')
            ->and($c['resource']['code']['coding'][0]['display'])->not->toBeEmpty()
            ->and($c['resource']['clinicalStatus']['coding'][0]['code'])->toBe('active')
            ->and($c['resource']['category'][0]['coding'][0]['code'])->toBe('encounter-diagnosis')
            ->and($c['resource']['encounter']['reference'])->toBe($encounterUrn);
    }

    $vitals = collect($observations)->mapWithKeys(fn ($o) => [$o['resource']['code']['coding'][0]['code'] => $o['resource']]);
    expect($vitals->keys()->all())->toEqualCanonicalizing(['8480-6', '8462-4', '8867-4', '8310-5', '9279-1', '29463-7', '8302-2']);
    $expected = [
        '8480-6' => [130, 'mm[Hg]'], '8462-4' => [85, 'mm[Hg]'], '8867-4' => [88, '/min'], '8310-5' => [36.8, 'Cel'],
        '9279-1' => [20, '/min'], '29463-7' => [65.5, 'kg'], '8302-2' => [160, 'cm'],
    ];
    foreach ($expected as $loinc => [$value, $ucum]) {
        $o = $vitals[$loinc];
        expect($o['code']['coding'][0]['system'])->toBe('http://loinc.org')
            ->and($o['category'][0]['coding'][0]['code'])->toBe('vital-signs')
            ->and($o['valueQuantity']['value'])->toEqual($value)
            ->and($o['valueQuantity']['code'])->toBe($ucum)
            ->and($o['valueQuantity']['system'])->toBe('http://unitsofmeasure.org')
            ->and($o['encounter']['reference'])->toBe($encounterUrn);
    }

    expect($procedures[0]['resource']['code']['coding'][0])->toMatchArray(['system' => 'http://hl7.org/fhir/sid/icd-9-cm', 'code' => '89.52'])
        ->and($procedures[0]['resource']['encounter']['reference'])->toBe($encounterUrn);

    $medicationUrns = array_column($medications, 'fullUrl');
    expect(array_map(fn ($m) => $m['resource']['code']['coding'][0], $medications))->toBe([
        ['system' => 'http://sys-ids.kemkes.go.id/kfa', 'code' => '93000001', 'display' => 'Amlodipine 5 mg'],
        ['system' => 'http://sys-ids.kemkes.go.id/kfa', 'code' => '93000002', 'display' => 'Metformin 500 mg'],
    ])
        ->and(array_map(fn ($r) => $r['resource']['medicationReference']['reference'], $requests))->toBe($medicationUrns)
        ->and($requests[0]['resource']['dosageInstruction'][0]['text'])->toContain('1 x 1')
        ->and($requests[1]['resource']['dispenseRequest']['quantity']['value'])->toBe(60)
        ->and($requests[0]['resource']['encounter']['reference'])->toBe($encounterUrn);
});

it('bundle omits the encounter location when the poli has no satusehat location', function () {
    $visit = ssVisit(['ihs_number' => 'P02478375538'], ['satusehat_location_id' => null]);
    $visit->practitioner->update(['ihs_number' => 'N10000001']);

    $enc = ssEntries(app(EncounterBundleBuilder::class)->build($visit), 'Encounter')[0]['resource'];

    expect($enc)->not->toHaveKey('location');
});

// --- Sync job ---

it('finishing an exam dispatches the sync job', function () {
    Queue::fake();
    $visit = ssVisit();
    $visit->update(['status' => VisitStatus::Diperiksa, 'exam_finished_at' => null]);

    (new FinishExam)->handle($visit, User::factory()->create());

    Queue::assertPushed(SyncVisitToSatuSehat::class, fn ($job) => $job->visit->is($visit));
});

it('finishing an exam runs the sync after commit and leaves the clinic flow untouched', function () {
    // phpunit uses the sync queue, so the job runs inline right after FinishExam commits.
    $visit = ssVisit([], ['satusehat_location_id' => null]);
    $visit->update(['status' => VisitStatus::Diperiksa, 'exam_finished_at' => null]);

    $finished = (new FinishExam)->handle($visit, User::factory()->create());

    expect($finished->status)->toBe(VisitStatus::Farmasi)
        ->and(SatuSehatSync::where('visit_id', $visit->id)->where('status', SyncStatus::Success)->count())->toBe(15)
        ->and(SatuSehatSync::where('resource_type', 'Encounter')->sole()->request)->not->toHaveKey('location');
});

it('sync job stores remote ids per resource and marks success', function () {
    $visit = ssVisit();

    SyncVisitToSatuSehat::dispatchSync($visit);

    $rows = SatuSehatSync::where('visit_id', $visit->id)->orderBy('id')->get();
    expect($rows)->toHaveCount(15)
        ->and($rows->pluck('status')->unique()->all())->toBe([SyncStatus::Success])
        ->and($rows->pluck('attempts')->unique()->all())->toBe([1])
        ->and($rows->countBy('resource_type')->all())->toBe(['Encounter' => 1, 'Condition' => 2, 'Observation' => 7, 'Procedure' => 1, 'Medication' => 2, 'MedicationRequest' => 2]);
    foreach ($rows as $row) {
        expect($row->local_ref)->toMatch('/^urn:uuid:/')
            ->and($row->remote_id)->toMatch('/^[0-9a-f-]{36}$/')
            ->and($row->request['resourceType'])->toBe($row->resource_type);
    }

    // IHS numbers found by NIK are stored for the next visit.
    expect($visit->patient->fresh()->ihs_number)->toMatch('/^P\d{11}$/')
        ->and($visit->practitioner->fresh()->ihs_number)->toMatch('/^N\d{11}$/');

    // Running again for a synced visit sends nothing.
    $calls = count(ssCalls());
    SyncVisitToSatuSehat::dispatchSync($visit);
    expect(count(ssCalls()))->toBe($calls)->and(SatuSehatSync::count())->toBe(15);
});

it('sync job marks failed with the OperationOutcome when SatuSehat rejects the bundle', function () {
    $visit = ssVisit();
    // A Condition without an ICD-10 code is rejected by the server.
    Diagnosis::where('visit_id', $visit->id)->where('is_primary', false)->update(['icd10_code' => '']);

    SyncVisitToSatuSehat::dispatchSync($visit);

    $rows = SatuSehatSync::where('visit_id', $visit->id)->get();
    expect($rows)->toHaveCount(15)
        ->and($rows->pluck('status')->unique()->all())->toBe([SyncStatus::Failed])
        ->and($rows->pluck('remote_id')->filter()->all())->toBe([])
        ->and($rows->first()->response)->toContain('OperationOutcome')->toContain('ICD-10');

    // A later run replaces the rows and counts the attempt.
    SyncVisitToSatuSehat::dispatchSync($visit);
    $rows = SatuSehatSync::where('visit_id', $visit->id)->get();
    expect($rows)->toHaveCount(15)->and($rows->pluck('attempts')->unique()->all())->toBe([2]);
});

it('sync job fails clearly when the patient has no ihs number and the lookup finds none', function () {
    $visit = ssVisit(['nik' => '9901020304050000']);

    SyncVisitToSatuSehat::dispatchSync($visit);

    $row = SatuSehatSync::where('visit_id', $visit->id)->sole();
    expect($row->status)->toBe(SyncStatus::Failed)
        ->and($row->response)->toContain('Pasien belum terdaftar di SatuSehat')
        ->and($row->attempts)->toBe(1)
        ->and($visit->patient->fresh()->ihs_number)->toBeNull()
        ->and(IntegrationLog::where('method', 'POST')->where('url', 'not like', '%accesstoken%')->count())->toBe(0);
});

it('connection errors are rethrown for a queue retry and leave the rows pending', function () {
    $visit = ssVisit(['ihs_number' => 'P02478375538']);
    $visit->practitioner->update(['ihs_number' => 'N10000001']);
    app()->instance(SatuSehatMockResponder::class, new class extends SatuSehatMockResponder
    {
        public function respond(RequestInterface $request): ResponseInterface
        {
            if ($request->getMethod() === 'POST' && ! str_contains($request->getUri()->getPath(), 'accesstoken')) {
                throw new ConnectException('Connection timed out', $request);
            }

            return parent::respond($request);
        }
    });
    $job = new SyncVisitToSatuSehat($visit);

    expect(fn () => app()->call([$job, 'handle']))->toThrow(ConnectionException::class);
    expect(SatuSehatSync::where('visit_id', $visit->id)->pluck('status')->unique()->all())->toBe([SyncStatus::Pending]);

    // After the last retry the pending rows are marked failed.
    $job->failed(new ConnectionException('Connection timed out'));
    expect(SatuSehatSync::where('visit_id', $visit->id)->pluck('status')->unique()->all())->toBe([SyncStatus::Failed]);
});

// --- Mock HTTP routes (R31) ---

function ssTokenRequest(): Illuminate\Testing\TestResponse
{
    return test()->call('POST', '/mock/satusehat/oauth2/v1/accesstoken?grant_type=client_credentials', [], [], [],
        ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'], 'client_id=test-client&client_secret=test-secret');
}

it('mock token route issues a bearer token', function () {
    ssTokenRequest()->assertOk()->assertJson(['expires_in' => '14399', 'token_type' => 'BearerToken'])
        ->assertJsonStructure(['access_token']);
});

it('mock satusehat routes are not served when the credentials are blank', function () {
    config(['satusehat.client_secret' => '']);

    ssTokenRequest()->assertNotFound();
});

it('mock satusehat routes are not served unless MOCK_HTTP_ROUTES is on', function () {
    config(['integrations.mock_http_routes' => false]);
    ssTokenRequest()->assertNotFound();

    config(['integrations.mock_http_routes' => true]);
    ssTokenRequest()->assertOk();
});

it('mock satusehat routes are not served outside local and testing', function () {
    $this->app['env'] = 'production';

    ssTokenRequest()->assertNotFound();
});

// --- "Cari IHS" buttons ---

it('patient form looks up the ihs number by nik and saves it', function () {
    ssUser('pendaftaran');
    $patient = Patient::factory()->create(['nik' => '9901020304050607']);

    Livewire::test(PatientForm::class, ['patient' => $patient])
        ->call('lookupIhs')
        ->assertSet('ihs_number', app(IhsLookup::class)->patientByNik('9901020304050607'))
        ->assertSee('Nomor IHS ditemukan. Klik Simpan untuk menyimpan perubahan.')
        ->call('save');

    expect($patient->fresh()->ihs_number)->toMatch('/^P\d{11}$/');
});

it('patient form reports a nik unknown to satusehat', function () {
    ssUser('pendaftaran');

    Livewire::test(PatientForm::class)
        ->set('nik', '9901020304050000')
        ->call('lookupIhs')
        ->assertSet('ihs_number', null)
        ->assertSee('NIK belum terdaftar di SatuSehat');
});

it('practitioner master looks up the ihs number by nik', function () {
    ssUser('admin');

    Livewire::test(Practitioners::class)->call('create')
        ->set('form.nik', '9907060504030201')
        ->call('lookupIhs')
        ->assertSet('form.ihs_number', app(IhsLookup::class)->practitionerByNik('9907060504030201'));
});

it('rejects ihs lookups from roles without access', function () {
    ssUser('pendaftaran');
    $patientForm = Livewire::test(PatientForm::class)->set('nik', '9901020304050607');
    $dokter = User::factory()->create();
    $dokter->assignRole('dokter');
    test()->actingAs($dokter);
    $patientForm->call('lookupIhs')->assertForbidden();

    ssUser('admin');
    $master = Livewire::test(Practitioners::class)->call('create')->set('form.nik', '9907060504030201');
    $dokter2 = User::factory()->create();
    $dokter2->assignRole('dokter');
    test()->actingAs($dokter2);
    $master->call('lookupIhs')->assertForbidden();

    expect(IntegrationLog::count())->toBe(0);
});

// --- R37 fixes before the sandbox run ---

/** A mock server that rewrites the bundle answer, to imitate the real server's shapes. */
function ssRewritingResponder(callable $rewrite): SatuSehatMockResponder
{
    return new class($rewrite) extends SatuSehatMockResponder
    {
        public function __construct(private $rewrite) {}

        public function respond(RequestInterface $request): ResponseInterface
        {
            $response = parent::respond($request);
            if ($request->getMethod() !== 'POST' || str_contains($request->getUri()->getPath(), 'accesstoken')) {
                return $response;
            }
            $body = json_decode((string) $response->getBody(), true);
            $body['entry'] = ($this->rewrite)($body['entry']);

            return new GuzzleHttp\Psr7\Response($response->getStatusCode(), ['Content-Type' => 'application/json'], json_encode($body));
        }
    };
}

it('posts the bundle to the fhir base url without a trailing slash', function () {
    SyncVisitToSatuSehat::dispatchSync(ssVisit());

    $post = IntegrationLog::where('method', 'POST')->where('url', 'not like', '%accesstoken%')->sole();
    expect($post->url)->toEndWith('/mock/satusehat/fhir-r4/v1');
});

it('gives each medication the kemkes profile and an official identifier', function () {
    $visit = ssVisit(['ihs_number' => 'P02478375538']);
    $visit->practitioner->update(['ihs_number' => 'N10000001']);
    config(['satusehat.organization_id' => '100000001']);

    $medications = ssEntries(app(EncounterBundleBuilder::class)->build($visit), 'Medication');
    $items = $visit->prescription->items()->orderBy('id')->get();

    expect($medications)->toHaveCount(2);
    foreach ($medications as $i => $entry) {
        expect($entry['resource']['meta']['profile'])->toBe(['https://fhir.kemkes.go.id/r4/StructureDefinition/Medication'])
            ->and($entry['resource']['identifier'])->toBe([[
                'system' => 'http://sys-ids.kemkes.go.id/medication/100000001',
                'use' => 'official',
                'value' => 'MRH20261214INT001-'.$items[$i]->id,
            ]]);
    }
});

it('records a failed bundle row when the queue gives up on a visit that has no rows', function () {
    $visit = ssVisit();

    (new SyncVisitToSatuSehat($visit))->failed(new ConnectionException('Connection timed out'));

    $row = SatuSehatSync::where('visit_id', $visit->id)->sole();
    expect($row->resource_type)->toBe('Bundle')
        ->and($row->local_ref)->toBeNull()
        ->and($row->status)->toBe(SyncStatus::Failed)
        ->and($row->response)->toContain('Connection timed out');
});

it('prefers resourceID and parses absolute or relative locations for the remote id', function () {
    app()->instance(SatuSehatMockResponder::class, ssRewritingResponder(function (array $entries) {
        $entries[0]['response']['resourceID'] = 'res-id-from-server';
        $entries[1]['response']['location'] = 'https://api-satusehat-stg.dto.kemkes.go.id/fhir-r4/v1/Condition/abc-123/_history/1';
        $entries[2]['response']['location'] = 'Observation/rel-456/_history/2';

        return $entries;
    }));
    $visit = ssVisit();

    SyncVisitToSatuSehat::dispatchSync($visit);

    $rows = SatuSehatSync::where('visit_id', $visit->id)->orderBy('id')->get();
    expect($rows[0]->remote_id)->toBe('res-id-from-server')
        ->and($rows[1]->remote_id)->toBe('abc-123')
        ->and($rows[2]->remote_id)->toBe('rel-456')
        ->and($rows->pluck('status')->unique()->all())->toBe([SyncStatus::Success]);
});

it('refuses to post and records a clear failure when the organization id is blank', function () {
    config(['satusehat.organization_id' => '']);
    $visit = ssVisit();

    SyncVisitToSatuSehat::dispatchSync($visit);

    $row = SatuSehatSync::where('visit_id', $visit->id)->sole();
    expect($row->resource_type)->toBe('Bundle')
        ->and($row->local_ref)->toBeNull()
        ->and($row->status)->toBe(SyncStatus::Failed)
        ->and($row->response)->toBe('ID organisasi SatuSehat belum diatur')
        ->and(IntegrationLog::count())->toBe(0);
});
