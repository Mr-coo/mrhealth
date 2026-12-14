<?php

use App\Models\User;
use App\Support\Navigation;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function userWithRole(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

it('shows kasir only the items for their role', function () {
    $labels = array_column(Navigation::itemsFor(userWithRole('kasir')), 'label');

    expect($labels)->toBe(['Dasbor', 'Kasir']);
});

it('shows admin every defined item', function () {
    $all = array_column(Navigation::all(), 'label');
    $labels = array_column(Navigation::itemsFor(userWithRole('admin')), 'label');

    expect($labels)->toBe($all);
});

it('only lists items whose route exists', function () {
    foreach (Navigation::all() as $item) {
        expect(Route::has($item['route']))->toBeTrue();
    }
});

it('renders the sidebar from the navigation list', function () {
    $this->actingAs(userWithRole('kasir'))->get('/dashboard')
        ->assertSee('Dasbor')
        ->assertSee('aria-label="Navigasi utama"', false);
});

it('shows Antrean to admin, pendaftaran, dokter and perawat but not kasir', function () {
    foreach (['admin', 'pendaftaran', 'dokter', 'perawat'] as $role) {
        expect(array_column(Navigation::itemsFor(userWithRole($role)), 'label'))->toContain('Antrean');
    }
    expect(array_column(Navigation::itemsFor(userWithRole('kasir')), 'label'))->toBe(['Dasbor', 'Kasir']);
});
