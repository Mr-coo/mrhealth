<?php

use App\Livewire\Auth\Login;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

it('redirects guests to login', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

it('logs in with correct credentials', function () {
    $user = User::factory()->create(['email' => 'kasir@mrhealth.test']);
    $user->assignRole('kasir');

    Livewire::test(Login::class)
        ->set('email', 'kasir@mrhealth.test')
        ->set('password', 'password')
        ->call('login')
        ->assertRedirect('/dashboard');

    expect(auth()->check())->toBeTrue();
});

it('shows an error for a wrong password', function () {
    User::factory()->create(['email' => 'kasir@mrhealth.test']);

    Livewire::test(Login::class)
        ->set('email', 'kasir@mrhealth.test')
        ->set('password', 'salah')
        ->call('login')
        ->assertHasErrors('email');

    expect(auth()->check())->toBeFalse();
});

it('rate limits repeated failed logins', function () {
    $component = Livewire::test(Login::class)
        ->set('email', 'nobody@mrhealth.test')
        ->set('password', 'salah');

    foreach (range(1, 5) as $i) {
        $component->call('login');
    }

    $component->call('login')->assertHasErrors('email');
    expect(collect($component->errors()->get('email'))->join(' '))->toContain('detik');
});

it('shows the dashboard to an authenticated user and logs out', function () {
    $user = User::factory()->create();
    $user->assignRole('admin');

    $this->actingAs($user)->get('/dashboard')
        ->assertOk()
        ->assertSee('Dasbor')
        ->assertSee('Ganti tema');

    $this->actingAs($user)->post('/logout')->assertRedirect('/login');
    expect(auth()->check())->toBeFalse();
});

it('seeds one demo user per role', function () {
    $this->seed(\Database\Seeders\DatabaseSeeder::class);

    foreach (['admin', 'pendaftaran', 'dokter', 'perawat', 'farmasi', 'kasir', 'akuntansi'] as $role) {
        $user = User::where('email', "{$role}@mrhealth.test")->first();
        expect($user)->not->toBeNull();
        expect($user->hasRole($role))->toBeTrue();
    }
});
