<?php

use App\Livewire\Master\Medicines;
use App\Livewire\Master\Polis;
use App\Livewire\Master\Practitioners;
use App\Livewire\Master\Services;
use App\Models\MedicalService;
use App\Models\Medicine;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function loginAs(string $role): void
{
    $user = User::factory()->create();
    $user->assignRole($role);
    test()->actingAs($user);
}

it('admin can edit medicine price', function () {
    loginAs('admin');
    $medicine = Medicine::factory()->create(['sell_price' => 5000]);

    Livewire::test(Medicines::class)
        ->assertSee($medicine->name)
        ->call('edit', $medicine->id)
        ->set('form.sell_price', 7500)
        ->call('save')
        ->assertHasNoErrors();

    expect($medicine->fresh()->sell_price)->toBe(7500);
});

it('farmasi cannot open master pages', function () {
    loginAs('farmasi');

    foreach (['medicines', 'services', 'practitioners', 'polis'] as $page) {
        $this->get(route("master.$page"))->assertForbidden();
    }
});

it('rejects a duplicate kfa code and a negative price', function () {
    loginAs('admin');
    Medicine::factory()->create(['kfa_code' => '93000001']);

    Livewire::test(Medicines::class)
        ->call('create')
        ->set('form', ['name' => 'Obat X', 'kfa_code' => '93000001', 'unit' => 'tablet', 'sell_price' => -1, 'cost_price' => 100, 'stock' => 0, 'min_stock' => 0])
        ->call('save')
        ->assertHasErrors(['form.kfa_code' => 'unique', 'form.sell_price' => 'min']);
});

it('admin can create a service, a poli and a practitioner', function () {
    loginAs('admin');

    Livewire::test(Services::class)->call('create')
        ->set('form.name', 'Scaling gigi')->set('form.price', 250000)->call('save')->assertHasNoErrors();
    expect(MedicalService::where('name', 'Scaling gigi')->value('price'))->toBe(250000);

    Livewire::test(Polis::class)->call('create')
        ->set('form.name', 'Mata')->set('form.code', 'MAT')->set('form.bpjs_code', 'MAT')->call('save')->assertHasNoErrors();
    expect(Poli::where('code', 'MAT')->exists())->toBeTrue();

    $poli = Poli::where('code', 'MAT')->first();
    Livewire::test(Practitioners::class)->call('create')
        ->set('form', ['name' => 'dr. Rani', 'nik' => '9912345678901234', 'sip' => 'SIP/1/DEMO', 'poli_id' => $poli->id, 'bpjs_dpjp_code' => '', 'ihs_number' => ''])
        ->call('save')->assertHasNoErrors();
    expect(Practitioner::where('nik', '9912345678901234')->exists())->toBeTrue();
});

it('master lists show the empty state when nothing matches', function () {
    loginAs('admin');
    Medicine::factory()->create();

    Livewire::test(Medicines::class)->set('q', 'zzzz')->assertSee('Tidak ada obat');
});

it('marks low stock medicines', function () {
    loginAs('admin');
    Medicine::factory()->create(['stock' => 3, 'min_stock' => 10]);

    Livewire::test(Medicines::class)->assertSee('Menipis');
});
