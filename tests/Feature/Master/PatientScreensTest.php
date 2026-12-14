<?php

use App\Livewire\Patients\Form;
use App\Livewire\Patients\Index;
use App\Models\Patient;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function actingAsRole(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);

    return $user;
}

function validPatientInput(array $override = []): array
{
    return array_merge([
        'nik' => '9901020304050607',
        'no_bpjs' => '',
        'name' => 'Siti Aminah',
        'gender' => 'P',
        'birth_date' => '1990-05-17',
        'address' => 'Jl. Melati 5, Bandung',
        'phone' => '081234567890',
    ], $override);
}

function fillForm($component, array $input)
{
    foreach ($input as $key => $value) {
        $component->set($key, $value);
    }

    return $component;
}

it('patient list searches by name, nik and no_rm', function () {
    actingAsRole('pendaftaran');
    Patient::factory()->create(['name' => 'Andi Wijaya', 'nik' => '9911111111111111']);
    Patient::factory()->create(['name' => 'Budi Santoso', 'nik' => '9922222222222222']);

    Livewire::test(Index::class)
        ->set('q', 'Andi')->assertSee('Andi Wijaya')->assertDontSee('Budi Santoso')
        ->set('q', '9922222')->assertSee('Budi Santoso')->assertDontSee('Andi Wijaya')
        ->set('q', 'RM-000001')->assertSee('Andi Wijaya')->assertDontSee('Budi Santoso');
});

it('empty search shows the empty state', function () {
    actingAsRole('pendaftaran');
    Patient::factory()->count(2)->create();

    Livewire::test(Index::class)->set('q', 'zzzz')->assertSee('Tidak ada pasien');
});

it('creating a patient assigns a medical record number', function () {
    actingAsRole('pendaftaran');
    Patient::factory()->count(40)->create();

    fillForm(Livewire::test(Form::class), validPatientInput())->call('save')->assertHasNoErrors();

    expect(Patient::where('nik', '9901020304050607')->value('no_rm'))->toBe('RM-000041');
});

it('patient form rejects duplicate nik with a message', function () {
    actingAsRole('pendaftaran');
    Patient::factory()->create(['nik' => '9901020304050607']);

    fillForm(Livewire::test(Form::class), validPatientInput())
        ->call('save')
        ->assertHasErrors(['nik' => 'unique'])
        ->assertSee('NIK sudah terdaftar');
});

it('patient form rejects duplicate bpjs number with a message', function () {
    actingAsRole('pendaftaran');
    Patient::factory()->withBpjs()->create(['no_bpjs' => '0001234567890']);

    fillForm(Livewire::test(Form::class), validPatientInput(['no_bpjs' => '0001234567890']))
        ->call('save')
        ->assertHasErrors(['no_bpjs' => 'unique']);
});

it('nik must be 16 digits', function () {
    actingAsRole('pendaftaran');

    fillForm(Livewire::test(Form::class), validPatientInput(['nik' => '99123']))
        ->call('save')->assertHasErrors(['nik' => 'digits']);
    fillForm(Livewire::test(Form::class), validPatientInput(['nik' => '99abcdefghijklmn']))
        ->call('save')->assertHasErrors(['nik' => 'digits']);
});

it('no_bpjs must be 13 digits when filled', function () {
    actingAsRole('pendaftaran');

    fillForm(Livewire::test(Form::class), validPatientInput(['no_bpjs' => '123']))
        ->call('save')->assertHasErrors(['no_bpjs' => 'digits']);
    fillForm(Livewire::test(Form::class), validPatientInput(['no_bpjs' => '']))
        ->call('save')->assertHasNoErrors();
});

it('editing a patient keeps their own nik valid', function () {
    actingAsRole('pendaftaran');
    $patient = Patient::factory()->create();

    Livewire::test(Form::class, ['patient' => $patient])
        ->set('name', 'Nama Baru')->call('save')->assertHasNoErrors();

    expect($patient->fresh()->name)->toBe('Nama Baru');
});

it('retries once when the medical record number collides', function () {
    actingAsRole('pendaftaran');
    $calls = 0;
    // Simulate a concurrent insert: the first attempt sees a stale number that already exists.
    Patient::creating(function (Patient $p) use (&$calls) {
        if ($calls++ === 0) {
            Patient::withoutEvents(fn () => Patient::factory()->create(['no_rm' => 'RM-000001']));
            $p->no_rm = 'RM-000001';
        } else {
            $p->no_rm = Patient::nextNoRm();
        }
    });

    fillForm(Livewire::test(Form::class), validPatientInput())->call('save')->assertHasNoErrors();

    expect(Patient::where('nik', '9901020304050607')->value('no_rm'))->toBe('RM-000002');
});

it('blocks roles without access to patient pages', function () {
    actingAsRole('farmasi');
    $this->get('/patients')->assertForbidden();

    actingAsRole('dokter');
    $this->get('/patients/create')->assertForbidden();
});

it('shows the patient detail with an empty visit history', function () {
    actingAsRole('dokter');
    $patient = Patient::factory()->create();

    $this->get(route('patients.show', $patient))->assertOk()->assertSee($patient->no_rm)->assertSee('Belum ada kunjungan');
});

it('turns an insert-time nik collision into a validation message', function () {
    actingAsRole('pendaftaran');
    Patient::creating(function () {
        Patient::withoutEvents(fn () => Patient::factory()->create(['nik' => '9901020304050607', 'no_rm' => 'RM-000900']));
    });

    fillForm(Livewire::test(Form::class), validPatientInput())
        ->call('save')
        ->assertHasErrors(['nik'])
        ->assertSee('NIK sudah terdaftar');
});

it('rejects patient form saves from a role without access', function () {
    actingAsRole('pendaftaran');
    $component = fillForm(Livewire::test(Form::class), validPatientInput());

    actingAsRole('dokter');
    $component->call('save')->assertForbidden();

    expect(Patient::count())->toBe(0);
});
