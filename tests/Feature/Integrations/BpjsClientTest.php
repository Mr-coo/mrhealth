<?php

use App\Enums\IntegrationService;
use App\Enums\Payer;
use App\Integrations\Bpjs\AntreanService;
use App\Integrations\Bpjs\BpjsClient;
use App\Integrations\Bpjs\BpjsCrypto;
use App\Integrations\Bpjs\Exceptions\BpjsException;
use App\Integrations\Bpjs\Mock\BpjsMockResponder;
use App\Integrations\Bpjs\VClaimService;
use App\Models\IntegrationLog;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

beforeEach(function () {
    Carbon::setTestNow('2026-12-14 03:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

/** A BPJS visit with the columns insertSep reads (Task 12 fills them in the real flow). */
function bpjsVisit(): Visit
{
    $poli = Poli::factory()->create(['code' => 'INT', 'bpjs_code' => 'INT', 'name' => 'Penyakit Dalam']);

    return Visit::factory()->create([
        'patient_id' => Patient::factory()->withBpjs()->create(['no_bpjs' => '0001234567890'])->id,
        'poli_id' => $poli->id,
        'practitioner_id' => Practitioner::factory()->create(['poli_id' => $poli->id, 'bpjs_dpjp_code' => '12345'])->id,
        'payer' => Payer::Bpjs,
        'queue_number' => 3,
        'queue_code' => 'INT-003',
        'booking_code' => 'MRH20261214INT003',
        'no_rujukan' => '0999P0011226P000123',
        'bpjs_class' => '3',
        'initial_icd10' => 'I10',
    ]);
}

/** Replace the mock responder with one that records every request it receives. */
function spyResponder(): BpjsMockResponder
{
    $spy = new class extends BpjsMockResponder
    {
        /** @var array<int, RequestInterface> */
        public array $requests = [];

        public function respond(RequestInterface $request): ResponseInterface
        {
            $this->requests[] = $request;

            return parent::respond($request);
        }
    };
    app()->instance(BpjsMockResponder::class, $spy);

    return $spy;
}

it('client sends signed headers and decrypts the mock response', function () {
    $spy = spyResponder();

    $res = app(VClaimService::class)->pesertaByCard('0001234567890', today());

    $timestamp = (string) now()->utc()->timestamp;
    $sent = $spy->requests[0];
    expect($res->ok())->toBeTrue()
        ->and($res->code)->toBe('200')
        ->and($res->data['peserta']['statusPeserta']['keterangan'])->toBe('AKTIF')
        ->and($res->data['peserta']['noKartu'])->toBe('0001234567890')
        ->and($res->data['peserta']['hakKelas']['kode'])->not->toBeEmpty()
        ->and($sent->getMethod())->toBe('GET')
        ->and($sent->getUri()->getPath())->toEndWith('/Peserta/nokartu/0001234567890/tglSEP/2026-12-14')
        ->and($sent->getHeaderLine('X-cons-id'))->toBe('1234')
        ->and($sent->getHeaderLine('X-timestamp'))->toBe($timestamp)
        ->and($sent->getHeaderLine('X-signature'))->toBe(BpjsCrypto::signature('1234', 's3cr3t', $timestamp))
        ->and($sent->getHeaderLine('user_key'))->toBe('testkey')
        ->and($sent->getHeaderLine('Content-Type'))->toBe('application/json');
});

it('looks up a participant by NIK', function () {
    $res = app(VClaimService::class)->pesertaByNik('9912345678901234', today());

    expect($res->ok())->toBeTrue()
        ->and($res->data['peserta']['nik'])->toBe('9912345678901234')
        ->and($res->data['peserta']['nama'])->not->toBeEmpty();
});

it('inactive participant returns code 201 with the BPJS message', function () {
    $res = app(VClaimService::class)->pesertaByCard('0001234567899', today());

    expect($res->ok())->toBeFalse()
        ->and($res->code)->toBe('201')
        ->and($res->message)->toBe('Status Kepesertaan Tidak Aktif');
});

it('returns the referral and rejects an unknown referral number', function () {
    $found = app(VClaimService::class)->rujukan('0999P0011226P000123');
    $missing = app(VClaimService::class)->rujukan('X0011226P000123');

    expect($found->ok())->toBeTrue()
        ->and($found->data['rujukan']['noKunjungan'])->toBe('0999P0011226P000123')
        ->and($found->data['rujukan']['diagnosa']['kode'])->not->toBeEmpty()
        ->and($missing->ok())->toBeFalse()
        ->and($missing->code)->toBe('201')
        ->and($missing->message)->toBe('Data rujukan tidak ditemukan');
});

it('invalid signature is rejected by the mock', function () {
    $client = new BpjsClient(IntegrationService::BpjsVclaim, '1234', 'wrong-secret', 'testkey', 'http://localhost/mock/bpjs/vclaim', 'mock');

    $res = $client->get('Peserta/nokartu/0001234567890/tglSEP/2026-12-14');

    expect($res->ok())->toBeFalse()
        ->and($res->code)->toBe('401')
        ->and($res->message)->toBe('Signature tidak valid')
        ->and($res->data)->toBeNull();
});

it('every call writes an integration log without secrets', function () {
    app(VClaimService::class)->pesertaByCard('0001234567890', today());
    app(VClaimService::class)->pesertaByCard('0001234567899', today());

    $logs = IntegrationLog::orderBy('id')->get();
    $stored = $logs->map(fn ($l) => json_encode($l->request).$l->response)->implode('');

    expect($logs)->toHaveCount(2)
        ->and($logs[0]->service)->toBe(IntegrationService::BpjsVclaim)
        ->and($logs[0]->method)->toBe('GET')
        ->and($logs[0]->url)->toEndWith('Peserta/nokartu/0001234567890/tglSEP/2026-12-14')
        ->and($logs[0]->status_code)->toBe(200)
        ->and($logs[0]->ok)->toBeTrue()
        ->and($logs[0]->duration_ms)->toBeGreaterThanOrEqual(0)
        ->and($logs[0]->request['headers']['X-cons-id'])->toBe('1234')
        ->and(json_decode($logs[0]->response, true)['metaData'])->toBe(['code' => '200', 'message' => 'OK'])
        ->and(json_decode($logs[0]->response, true)['response']['peserta']['statusPeserta']['keterangan'])->toBe('AKTIF')
        ->and($logs[1]->ok)->toBeFalse()
        ->and($logs[1]->error)->toContain('Status Kepesertaan Tidak Aktif')
        ->and($stored)->not->toContain('s3cr3t')
        ->and($stored)->not->toContain('testkey')
        ->and($stored)->not->toContain(BpjsCrypto::signature('1234', 's3cr3t', (string) now()->utc()->timestamp));
});

it('an undecryptable response throws BpjsException and is logged as failed', function () {
    app(BpjsMockResponder::class)->undecryptable = true;

    expect(fn () => app(VClaimService::class)->pesertaByCard('0001234567890', today()))
        ->toThrow(BpjsException::class, 'Respons BPJS tidak dapat dibaca');

    $log = IntegrationLog::sole();
    expect($log->ok)->toBeFalse()
        ->and($log->error)->toContain('Respons BPJS tidak dapat dibaca');
});

it('insertSep returns a SEP number', function () {
    $visit = bpjsVisit();

    $res = app(VClaimService::class)->insertSep($visit);

    $log = IntegrationLog::where('url', 'like', '%SEP/2.0/insert')->sole();
    $sep = $log->request['body']['request']['t_sep'];
    expect($res->ok())->toBeTrue()
        ->and($res->data['sep']['noSep'])->toMatch('/^0999R001V12142026\d{6}$/')
        ->and($log->method)->toBe('POST')
        ->and($sep['noKartu'])->toBe('0001234567890')
        ->and($sep['tglSep'])->toBe('2026-12-14')
        ->and($sep['ppkPelayanan'])->toBe('0999R001')
        ->and($sep['jnsPelayanan'])->toBe('2')
        ->and($sep['klsRawat'])->toBe(['klsRawatHak' => '3'])
        ->and($sep['noMR'])->toBe($visit->patient->no_rm)
        ->and($sep['rujukan']['asalRujukan'])->toBe('1')
        ->and($sep['rujukan']['noRujukan'])->toBe('0999P0011226P000123')
        ->and($sep['rujukan']['tglRujukan'])->toMatch('/^\d{4}-\d{2}-\d{2}$/')
        ->and($sep['rujukan']['ppkRujukan'])->not->toBeEmpty()
        ->and($sep['diagAwal'])->toBe('I10')
        ->and($sep['poli'])->toBe(['tujuan' => 'INT', 'eksekutif' => '0'])
        ->and($sep['skdp'])->toBe(['noSurat' => '', 'kodeDPJP' => '12345'])
        ->and($sep['dpjpLayan'])->toBe('12345')
        ->and($sep['noTelp'])->toBe($visit->patient->phone);
});

it('deleteSep sends the SEP number and user', function () {
    $visit = bpjsVisit();
    $visit->update(['no_sep' => '0999R001V12142026123456']);

    $res = app(VClaimService::class)->deleteSep($visit, 'admin');

    $log = IntegrationLog::sole();
    expect($res->ok())->toBeTrue()
        ->and($res->data)->toBe(['value' => '0999R001V12142026123456'])
        ->and($log->method)->toBe('DELETE')
        ->and($log->request['body'])->toBe(['request' => ['t_sep' => ['noSep' => '0999R001V12142026123456', 'user' => 'admin']]]);
});

it('antrean add and updatewaktu succeed', function () {
    $visit = bpjsVisit();

    $add = app(AntreanService::class)->add($visit);
    $task = app(AntreanService::class)->updateTask($visit, 3);

    $logs = IntegrationLog::orderBy('id')->get();
    $body = $logs[0]->request['body'];
    expect($add->ok())->toBeTrue()
        ->and($add->code)->toBe('200')
        ->and($task->ok())->toBeTrue()
        ->and($logs->pluck('service')->unique()->all())->toBe([IntegrationService::BpjsAntrean])
        ->and($logs[0]->url)->toEndWith('antrean/add')
        ->and($body['kodebooking'])->toBe('MRH20261214INT003')
        ->and($body['jenispasien'])->toBe('JKN')
        ->and($body['nomorkartu'])->toBe('0001234567890')
        ->and($body['kodepoli'])->toBe('INT')
        ->and($body['nomorantrean'])->toBe('INT-003')
        ->and($body['angkaantrean'])->toBe(3)
        ->and($body['jampraktek'])->toBe('08:00-14:00')
        ->and($body['jeniskunjungan'])->toBe(1)
        ->and($body['nomorreferensi'])->toBe('0999P0011226P000123')
        ->and($logs[1]->url)->toEndWith('antrean/updatewaktu')
        ->and($logs[1]->request['body'])->toBe([
            'kodebooking' => 'MRH20261214INT003',
            'taskid' => 3,
            'waktu' => now()->getTimestampMs(),
        ]);
});

it('live mode calls the configured BPJS URL over HTTP', function () {
    config(['bpjs.mode' => 'live', 'bpjs.antrean_url' => 'https://bpjs.test/antreanrs']);
    Http::fake(['bpjs.test/*' => Http::response(['metadata' => ['code' => 200, 'message' => 'Ok.']])]);

    $res = app(AntreanService::class)->updateTask(bpjsVisit(), 4);

    expect($res->ok())->toBeTrue();
    Http::assertSent(fn ($request) => $request->url() === 'https://bpjs.test/antreanrs/antrean/updatewaktu'
        && $request->hasHeader('X-signature'));
});

it('mock controller route returns an encrypted payload', function () {
    $timestamp = (string) now()->utc()->timestamp;
    $body = ['request' => ['t_sep' => ['noKartu' => '0001234567890', 'tglSep' => '2026-12-14']]];

    $response = $this->postJson('/mock/bpjs/vclaim/SEP/2.0/insert', $body, [
        'X-cons-id' => '1234',
        'X-timestamp' => $timestamp,
        'X-signature' => BpjsCrypto::signature('1234', 's3cr3t', $timestamp),
        'user_key' => 'testkey',
    ]);

    $response->assertOk()->assertJsonPath('metaData.code', '200');
    $payload = $response->json('response');
    expect($payload)->toBeString()
        ->and(json_decode(BpjsCrypto::decrypt($payload, '1234', 's3cr3t', $timestamp), true)['sep']['noSep'])
        ->toStartWith('0999R001V');
});

it('mock controller route rejects a bad signature', function () {
    $this->getJson('/mock/bpjs/antrean/antrean/add', [
        'X-cons-id' => '1234',
        'X-timestamp' => '1700000000',
        'X-signature' => 'bogus',
    ])->assertOk()->assertJsonPath('metadata.code', 401);
});

it('logs an unexpected failure before rethrowing it', function () {
    app()->instance(BpjsMockResponder::class, new class extends BpjsMockResponder
    {
        public function respond(RequestInterface $request): ResponseInterface
        {
            throw new RuntimeException('responder exploded');
        }
    });

    expect(fn () => app(VClaimService::class)->rujukan('0999P0011226P000123'))
        ->toThrow(RuntimeException::class, 'responder exploded');

    $log = IntegrationLog::sole();
    expect($log->ok)->toBeFalse()
        ->and($log->error)->toBe('responder exploded')
        ->and($log->url)->toEndWith('Rujukan/0999P0011226P000123');
});

it('logs the Antrean envelope with its int metadata code', function () {
    app(AntreanService::class)->updateTask(bpjsVisit(), 4);

    expect(json_decode(IntegrationLog::sole()->response, true))
        ->toBe(['metadata' => ['code' => 200, 'message' => 'Ok.']]);
});

it('antrean business error comes back as a failed response', function () {
    $res = app(AntreanService::class)->updateTask(bpjsVisit(), 42);

    expect($res->ok())->toBeFalse()
        ->and($res->code)->toBe('201')
        ->and($res->message)->toBe('TaskId tidak valid')
        ->and(IntegrationLog::sole()->ok)->toBeFalse();
});

it('put sends a signed JSON body', function () {
    $spy = spyResponder();

    $res = BpjsClient::for(IntegrationService::BpjsVclaim)->put('SEP/2.0/update', ['request' => ['t_sep' => ['noSep' => 'X']]]);

    $sent = $spy->requests[0];
    expect($sent->getMethod())->toBe('PUT')
        ->and(json_decode((string) $sent->getBody(), true))->toBe(['request' => ['t_sep' => ['noSep' => 'X']]])
        ->and($sent->getHeaderLine('X-signature'))->not->toBeEmpty()
        ->and($res->code)->toBe('404')
        ->and(IntegrationLog::sole()->method)->toBe('PUT');
});

it('shares one VClaimService per request so insertSep reuses the referral lookup', function () {
    $visit = bpjsVisit();

    app(VClaimService::class)->rujukan($visit->no_rujukan);
    app(VClaimService::class)->insertSep($visit);

    expect(IntegrationLog::where('url', 'like', '%Rujukan/%')->count())->toBe(1);
});

it('rujukan fixture carries the participant and the poli of a known referral', function () {
    $visit = bpjsVisit();

    $known = app(VClaimService::class)->rujukan('0999P0011226P000123')->data['rujukan'];
    $unknown = app(VClaimService::class)->rujukan('0999P0011226P000999')->data['rujukan'];

    expect($known['peserta'])->toMatchArray([
        'noKartu' => '0001234567890',
        'nama' => strtoupper($visit->patient->name),
        'nik' => $visit->patient->nik,
    ])
        ->and($known['poliRujukan'])->toBe(['kode' => 'INT', 'nama' => 'Penyakit Dalam'])
        ->and($unknown['peserta']['nama'])->toBe('PESERTA DEMO')
        ->and($unknown['poliRujukan']['kode'])->toBe('INT');
});

function signedMockHeaders(): array
{
    $timestamp = (string) now()->utc()->timestamp;

    return [
        'X-cons-id' => (string) config('bpjs.cons_id'),
        'X-timestamp' => $timestamp,
        'X-signature' => BpjsCrypto::signature((string) config('bpjs.cons_id'), (string) config('bpjs.secret'), $timestamp),
        'user_key' => 'testkey',
    ];
}

it('mock routes are not served when the BPJS credentials are blank', function () {
    config(['bpjs.cons_id' => '', 'bpjs.secret' => '']);

    $this->getJson('/mock/bpjs/vclaim/Peserta/nokartu/0001234567890/tglSEP/2026-12-14', signedMockHeaders())
        ->assertNotFound();
});

it('mock routes are not served outside local and testing', function () {
    $this->app['env'] = 'production';

    $this->getJson('/mock/bpjs/vclaim/Peserta/nokartu/0001234567890/tglSEP/2026-12-14', signedMockHeaders())
        ->assertNotFound();
});

it('mock routes are not served unless MOCK_HTTP_ROUTES is on', function () {
    $url = '/mock/bpjs/vclaim/Peserta/nokartu/0001234567890/tglSEP/2026-12-14';

    config(['integrations.mock_http_routes' => false]);
    $this->getJson($url, signedMockHeaders())->assertNotFound();

    config(['integrations.mock_http_routes' => true]);
    $this->getJson($url, signedMockHeaders())->assertOk();
});
