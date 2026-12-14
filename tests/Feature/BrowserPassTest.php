<?php

use App\Livewire\Auth\Login;
use App\Livewire\Pharmacy\Stock;
use App\Models\Medicine;
use App\Models\Visit;
use App\Enums\VisitStatus;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

// D1
it('uses one theme toggle on both layouts, named by its visible text only', function () {
    $guest = $this->get('/login')->getContent();
    $app = $this->actingAs(billingUser('admin'))->get('/dashboard')->getContent();

    foreach ([$guest, $app] as $html) {
        expect($html)->toContain('Ganti tema:')
            ->and($html)->not->toContain('aria-pressed')
            ->and($html)->not->toContain('aria-label="Ganti tema"')
            ->and(substr_count($html, 'data-theme-label'))->toBe(1);
    }
});

// D2
it('keeps loading labels out of the accessibility tree while idle', function () {
    $html = Livewire::test(Login::class)->html();

    expect($html)->toMatch('/<span wire:loading wire:target="login" hidden>/');

    foreach (glob(resource_path('views/livewire/**/*.blade.php')) + glob(resource_path('views/livewire/*.blade.php')) as $file) {
        expect(file_get_contents($file))->not->toMatch('/<span wire:loading wire:target="[^"]*">/', basename($file));
    }
});

// D3
it('renders pagination in Bahasa Indonesia with app tokens', function () {
    Medicine::factory()->count(20)->create();

    $html = Livewire::actingAs(billingUser('admin'))->test(Stock::class)->html();

    expect($html)->toContain('Menampilkan')
        ->and($html)->toContain('aria-label="Navigasi halaman"')
        ->and($html)->not->toContain('Showing')
        ->and($html)->not->toContain('text-gray-')
        ->and($html)->not->toContain('Next');
});

// D4
it('positions the table wrapper so screen-reader-only cells cannot widen the page', function () {
    $html = Blade::render('<x-ui.table caption="Uji"><tbody><tr><td>x</td></tr></tbody></x-ui.table>');

    expect($html)->toMatch('/<div class="relative overflow-x-auto/');
});

// D5
it('gives standalone dashboard links a 44px target', function () {
    $visit = Visit::factory()->create(['status' => VisitStatus::SelesaiPeriksa, 'visit_date' => today()]);
    $html = $this->actingAs(billingUser('admin'))->get('/dashboard')->getContent();

    expect($html)->toMatch('/<a [^>]*min-h-11[^>]*>\s*Buka antrean/');
});

// D6
it('shows Bahasa error pages with a way back', function () {
    $this->actingAs(billingUser('kasir'))->get('/accounting')
        ->assertForbidden()
        ->assertSee('Anda tidak memiliki akses ke halaman ini')
        ->assertSee('Kembali ke Dasbor')
        ->assertDontSee('USER DOES NOT HAVE', false)
        ->assertDontSee('right roles');

    $this->actingAs(billingUser('kasir'))->get('/tidak-ada')
        ->assertNotFound()->assertSee('Halaman tidak ditemukan')->assertSee('Kembali ke Dasbor');

    auth()->logout();
    $this->get('/tidak-ada')->assertNotFound()->assertSee('Masuk');
});

// D7
it('counts on the kasir dashboard what the cashier queue lists as waiting', function () {
    Visit::factory()->create(['status' => VisitStatus::SelesaiPeriksa, 'visit_date' => today()]);

    $this->actingAs(billingUser('kasir'))->get('/dashboard')
        ->assertSee('Menunggu pembayaran')
        ->assertSee('1 kunjungan');
});
