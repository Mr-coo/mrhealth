<?php

use App\Enums\IntegrationService;
use App\Enums\SyncStatus;
use App\Jobs\SyncVisitToSatuSehat;
use App\Livewire\Integration\Logs;
use App\Livewire\Integration\Overview;
use App\Livewire\Integration\SatuSehatSyncs;
use App\Models\IntegrationLog;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\SatuSehatSync;
use App\Models\User;
use App\Models\Visit;
use App\Support\Navigation;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SandboxSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

function integrationUser(string $role = 'admin'): User
{
    test()->seed(RoleSeeder::class);
    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

function failedBundleRow(?Visit $visit = null, string $message = 'ID organisasi SatuSehat belum diatur'): SatuSehatSync
{
    $visit ??= Visit::factory()->create();

    return SatuSehatSync::create(['visit_id' => $visit->id, 'resource_type' => 'Bundle', 'local_ref' => null, 'status' => SyncStatus::Failed, 'response' => $message]);
}

it('overview shows the active mode for each service', function () {
    integrationUser();
    config(['bpjs.mode' => 'mock', 'satusehat.mode' => 'mock']);

    Livewire::test(Overview::class)->assertSee('Mode: mock');

    config(['bpjs.mode' => 'live', 'satusehat.mode' => 'sandbox']);

    Livewire::test(Overview::class)->assertSee('Mode: live')->assertSee('Mode: sandbox');
});

it('test connection buttons call the service and show the result', function () {
    integrationUser();
    Cache::forget('satusehat.token');

    Livewire::test(Overview::class)
        ->call('testSatuSehat')
        ->assertSee('Token SatuSehat berhasil diambil')
        ->call('testBpjs')
        ->assertSee('Koneksi BPJS berhasil');

    $bpjs = IntegrationLog::where('service', IntegrationService::BpjsVclaim)->sole();
    expect($bpjs->url)->toContain('/Peserta/nokartu/0001234567890/tglSEP/'.today()->toDateString())
        ->and(IntegrationLog::where('service', IntegrationService::SatuSehat)->where('url', 'like', '%accesstoken%')->count())->toBe(1);
});

it('shows a failed test connection with the message', function () {
    integrationUser();
    app()->bind(App\Integrations\Bpjs\VClaimService::class, fn () => new class extends App\Integrations\Bpjs\VClaimService
    {
        public function pesertaByCard(string $noKartu, Illuminate\Support\Carbon $tglSep): App\Integrations\Bpjs\BpjsResponse
        {
            return new App\Integrations\Bpjs\BpjsResponse('201', 'Peserta tidak ditemukan', null);
        }
    });

    Livewire::test(Overview::class)->call('testBpjs')
        ->assertSee('Koneksi BPJS gagal')->assertSee('Peserta tidak ditemukan');
});

it('failed syncs are listed with the amber attention badge and can be retried', function () {
    integrationUser();
    $failed = failedBundleRow();
    $ok = SatuSehatSync::create(['visit_id' => Visit::factory()->create()->id, 'resource_type' => 'Encounter', 'local_ref' => 'urn:uuid:1', 'remote_id' => 'abc', 'status' => SyncStatus::Success]);
    Queue::fake();

    Livewire::test(SatuSehatSyncs::class)
        ->assertSee('ID organisasi SatuSehat belum diatur')
        ->assertSee('bg-warn-fill')
        ->assertSee($ok->visit->booking_code)
        ->call('retry', $failed->visit_id)
        ->assertSee('Sinkronisasi dijadwalkan ulang');

    Queue::assertPushed(SyncVisitToSatuSehat::class, fn ($job) => $job->visit->is($failed->visit));
    Queue::assertPushed(SyncVisitToSatuSehat::class, 1);
});

it('does not retry a visit that already synced', function () {
    integrationUser();
    $visit = Visit::factory()->create();
    SatuSehatSync::create(['visit_id' => $visit->id, 'resource_type' => 'Encounter', 'local_ref' => 'urn:uuid:1', 'remote_id' => 'abc', 'status' => SyncStatus::Success]);
    Queue::fake();

    Livewire::test(SatuSehatSyncs::class)->call('retry', $visit->id);

    Queue::assertNothingPushed();
});

it('log detail shows request and decrypted response and closes with escape', function () {
    integrationUser();
    $log = IntegrationLog::create([
        'service' => IntegrationService::BpjsVclaim, 'method' => 'GET', 'url' => 'https://x.test/Peserta/nokartu/1',
        'status_code' => 200, 'duration_ms' => 12, 'ok' => true,
        'request' => ['headers' => ['X-cons-id' => '1234'], 'body' => null],
        'response' => json_encode(['metaData' => ['code' => '200'], 'response' => ['peserta' => ['nama' => 'Siti Aminah']]]),
    ]);

    Livewire::test(Logs::class)
        ->assertSee('https://x.test/Peserta/nokartu/1')
        ->assertDontSee('Siti Aminah')
        ->call('show', $log->id)
        ->assertSee('Siti Aminah')
        ->assertSee('X-cons-id')
        ->assertSee('"nama": "Siti Aminah"')
        ->assertSeeHtml('wire:keydown.escape.window="close"')
        ->call('close')
        ->assertDontSee('Siti Aminah');
});

it('log detail keeps an unreadable response as plain text', function () {
    integrationUser();
    $log = IntegrationLog::create([
        'service' => IntegrationService::SatuSehat, 'method' => 'POST', 'url' => 'https://x.test', 'status_code' => 502,
        'duration_ms' => 5, 'ok' => false, 'request' => ['body' => []], 'response' => '<html>Bad gateway</html>', 'error' => 'Server error',
    ]);

    Livewire::test(Logs::class)->call('show', $log->id)->assertSee('Bad gateway')->assertSee('Server error');
});

it('filters logs by service and by failures', function () {
    integrationUser();
    foreach ([[IntegrationService::BpjsVclaim, true, 'https://a.test/vclaim-ok'], [IntegrationService::SatuSehat, false, 'https://b.test/satusehat-bad']] as [$service, $ok, $url]) {
        IntegrationLog::create(['service' => $service, 'method' => 'GET', 'url' => $url, 'duration_ms' => 1, 'ok' => $ok, 'request' => []]);
    }

    Livewire::test(Logs::class)->assertSee('vclaim-ok')->assertSee('satusehat-bad')
        ->set('service', 'satusehat')->assertDontSee('vclaim-ok')->assertSee('satusehat-bad')
        ->set('service', '')->set('onlyFailed', true)->assertDontSee('vclaim-ok')->assertSee('satusehat-bad');
});

it('shows empty states when there are no logs or syncs', function () {
    integrationUser();

    Livewire::test(Logs::class)->assertSee('Belum ada log');
    Livewire::test(SatuSehatSyncs::class)->assertSee('Belum ada sinkronisasi');
    Livewire::test(Overview::class)->assertSee('Belum ada panggilan');
});

it('is for admin only: route, mount and actions', function () {
    integrationUser('kasir');

    foreach (['integration.overview', 'integration.logs', 'integration.satusehat'] as $route) {
        $this->get(route($route))->assertForbidden();
    }
    foreach ([Overview::class, Logs::class, SatuSehatSyncs::class] as $component) {
        Livewire::test($component)->assertForbidden();
    }
    expect(array_column(Navigation::itemsFor(auth()->user()), 'label'))->not->toContain('Integrasi');
});

it('lets admin open the pages and sees Integrasi in the navigation', function () {
    integrationUser();

    foreach (['integration.overview', 'integration.logs', 'integration.satusehat'] as $route) {
        $this->get(route($route))->assertOk()->assertSee('Sinkronisasi SatuSehat')->assertSee('Log API');
    }
    expect(array_column(Navigation::itemsFor(auth()->user()), 'label'))->toContain('Integrasi');
});

it('sandbox seeder swaps in the sandbox niks and location ids in order', function () {
    config(['satusehat.sandbox' => [
        'patient_niks' => ['9271060312000001', '9204014804000002'],
        'practitioner_niks' => ['7209061211900001'],
        'location_ids' => ['loc-1', 'loc-2', 'loc-3', 'loc-4'],
    ]]);
    $patients = Patient::factory()->count(3)->create(['ihs_number' => 'P0000']);
    $polis = collect(['INT', 'ANA', 'BDM', 'SAR'])->map(fn ($code) => Poli::factory()->create(['code' => $code]));
    $doctors = $polis->map(fn ($poli) => Practitioner::factory()->create(['poli_id' => $poli->id, 'ihs_number' => 'N0000']));

    $this->seed(SandboxSeeder::class);

    expect($patients->map(fn ($p) => $p->fresh()->nik)->all()[0])->toBe('9271060312000001')
        ->and($patients[1]->fresh()->nik)->toBe('9204014804000002')
        ->and($patients[2]->fresh()->nik)->toBe($patients[2]->nik)
        ->and($patients[0]->fresh()->ihs_number)->toBeNull()
        ->and($doctors[0]->fresh()->nik)->toBe('7209061211900001')
        ->and($doctors[0]->fresh()->ihs_number)->toBeNull()
        ->and($doctors[1]->fresh()->ihs_number)->toBe('N0000')
        ->and($polis->map(fn ($p) => $p->fresh()->satusehat_location_id)->all())->toBe(['loc-1', 'loc-2', 'loc-3', 'loc-4']);
});

it('sandbox seeder does nothing when the env lists are empty', function () {
    config(['satusehat.sandbox' => ['patient_niks' => [], 'practitioner_niks' => [], 'location_ids' => []]]);
    $patient = Patient::factory()->create();

    $this->seed(SandboxSeeder::class);

    expect($patient->fresh()->nik)->toBe($patient->nik);
});

it('sandbox seeder keeps the ihs number when the nik already matches', function () {
    config(['satusehat.sandbox' => ['patient_niks' => ['9271060312000001'], 'practitioner_niks' => ['7209061211900001'], 'location_ids' => []]]);
    $patient = Patient::factory()->create(['nik' => '9271060312000001', 'ihs_number' => 'P0000']);
    $poli = Poli::factory()->create(['code' => 'INT']);
    $doctor = Practitioner::factory()->create(['poli_id' => $poli->id, 'nik' => '7209061211900001', 'ihs_number' => 'N0000']);

    $this->seed(SandboxSeeder::class);

    expect($patient->fresh()->ihs_number)->toBe('P0000')->and($doctor->fresh()->ihs_number)->toBe('N0000');
});

it('sandbox seeder skips a nik that another row already holds', function () {
    config(['satusehat.sandbox' => ['patient_niks' => ['9271060312000001', '9204014804000002'], 'practitioner_niks' => [], 'location_ids' => []]]);
    $first = Patient::factory()->create(['nik' => '9901010101010101', 'ihs_number' => 'P1']);
    $second = Patient::factory()->create(['nik' => '9271060312000001']); // already holds the first sandbox NIK

    $this->seed(SandboxSeeder::class);

    // The first patient is skipped with a warning; the second gets the next NIK on the list.
    expect($first->fresh()->nik)->toBe('9901010101010101')->and($first->fresh()->ihs_number)->toBe('P1')
        ->and($second->fresh()->nik)->toBe('9204014804000002');
});
