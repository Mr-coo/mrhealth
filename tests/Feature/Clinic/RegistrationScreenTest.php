<?php

use App\Enums\VisitStatus;
use App\Livewire\Registration\Create;
use App\Livewire\Registration\Queue;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function loginAsRole(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

it('registration screen searches a patient and registers', function () {
    loginAsRole('pendaftaran');
    $poli = Poli::factory()->create(['code' => 'INT']);
    $doc = Practitioner::factory()->create(['poli_id' => $poli->id]);
    $other = Practitioner::factory()->create();
    $patient = Patient::factory()->create(['name' => 'Siti Aminah']);
    Patient::factory()->create(['name' => 'Budi Santoso']);

    Livewire::test(Create::class)
        ->set('q', 'Siti')->assertSee('Siti Aminah')->assertDontSee('Budi Santoso')
        ->call('selectPatient', $patient->id)
        ->set('poli_id', $poli->id)
        ->assertSee($doc->name)->assertDontSee($other->name)
        ->set('practitioner_id', $doc->id)
        ->call('register')
        ->assertHasNoErrors()
        ->assertSee('INT-001');

    expect(Visit::count())->toBe(1);
});

it('registration screen shows rujukan error for bpjs without rujukan', function () {
    loginAsRole('admin');
    $poli = Poli::factory()->create();
    $doc = Practitioner::factory()->create(['poli_id' => $poli->id]);
    $patient = Patient::factory()->create();

    Livewire::test(Create::class)
        ->call('selectPatient', $patient->id)
        ->set('poli_id', $poli->id)->set('practitioner_id', $doc->id)
        ->set('payer', 'bpjs')
        ->call('register')
        ->assertHasErrors('no_rujukan');
});

it('registration screen is limited to admin and pendaftaran', function () {
    loginAsRole('dokter');
    $this->get(route('registration.create'))->assertForbidden();
    Livewire::test(Create::class)->assertForbidden();
});

it('register action re-checks the role', function () {
    loginAsRole('pendaftaran');
    $component = Livewire::test(Create::class);
    auth()->user()->syncRoles(['kasir']);
    auth()->user()->unsetRelation('roles');
    $component->call('register')->assertForbidden();
});

it('queue screen lists today visits by poli with status labels', function () {
    loginAsRole('perawat');
    $poli = Poli::factory()->create(['name' => 'Penyakit Dalam', 'code' => 'INT']);
    Visit::factory()->create([
        'poli_id' => $poli->id, 'queue_number' => 1, 'queue_code' => 'INT-001',
        'status' => VisitStatus::Diperiksa,
        'patient_id' => Patient::factory()->create(['name' => 'Andi Wijaya']),
    ]);
    Visit::factory()->create(['visit_date' => today()->subDay(), 'patient_id' => Patient::factory()->create(['name' => 'Kemarin Pasien'])]);

    Livewire::test(Queue::class)
        ->assertSee('Penyakit Dalam')->assertSee('INT-001')->assertSee('Andi Wijaya')
        ->assertSee(VisitStatus::Diperiksa->label())
        ->assertDontSee('Kemarin Pasien');
});

it('queue screen shows the empty state', function () {
    loginAsRole('pendaftaran');
    Livewire::test(Queue::class)->assertSee('Belum ada kunjungan hari ini');
});

it('nav shows Pendaftaran for pendaftaran but not kasir', function () {
    $labels = fn (User $u) => array_column(\App\Support\Navigation::itemsFor($u), 'label');
    $p = User::factory()->create()->assignRole('pendaftaran');
    $k = User::factory()->create()->assignRole('kasir');

    expect($labels($p))->toContain('Pendaftaran')->and($labels($k))->not->toContain('Pendaftaran');
});
