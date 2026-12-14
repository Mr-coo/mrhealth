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
            ->and($html)->toContain('<span class="dark:hidden">Terang</span>')
            ->and($html)->toContain('<span class="hidden dark:inline">Gelap</span>')
            ->and($html)->not->toContain('aria-pressed')
            ->and($html)->not->toContain('aria-label="Ganti tema"')
            ->and($html)->not->toContain('data-theme-label');
    }
});

// D2 reverted (R41): Tailwind's [hidden] rule would stop Livewire from ever showing a loading label.
it('never puts the hidden attribute on a wire:loading element', function () {
    $files = array_merge(
        glob(resource_path('views/livewire/*.blade.php')),
        glob(resource_path('views/livewire/*/*.blade.php')),
        glob(resource_path('views/components/*/*.blade.php')),
    );
    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        expect(file_get_contents($file))->not->toMatch('/<[^>]*wire:loading(?![.\w-]*attr)[^>]*\shidden[\s>]/', basename($file));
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
it('shows a Bahasa 403 page with a way back and no permission-library text', function () {
    $this->actingAs(billingUser('kasir'))->get('/accounting')
        ->assertForbidden()
        ->assertSee('Anda tidak memiliki akses ke halaman ini')
        ->assertSee('Kembali ke beranda')
        ->assertDontSee('right roles');
});

it('shows a Bahasa 404 page', function () {
    $this->get('/tidak-ada-halaman')->assertNotFound()
        ->assertSee('Halaman tidak ditemukan')->assertSee('Kembali ke beranda');
});

it('renders every error view without a session or authenticated user', function () {
    foreach ([403, 404, 419, 500, 503] as $code) {
        $html = view('errors.'.$code)->render();

        expect($html)->toContain('Kembali ke beranda')->and($html)->toContain('Kode '.$code);
    }
});

// D7
it('counts on the kasir dashboard what the cashier queue lists as waiting', function () {
    Visit::factory()->create(['status' => VisitStatus::SelesaiPeriksa, 'visit_date' => today()]);

    $this->actingAs(billingUser('kasir'))->get('/dashboard')
        ->assertSee('Menunggu pembayaran')
        ->assertSee('1 kunjungan');
});

// Delivery gate: footer landmark
it('has a footer landmark on the app layout, the guest layout and error pages', function () {
    config(['bpjs.mode' => 'mock', 'satusehat.mode' => 'sandbox']);

    $this->actingAs(billingUser('admin'))->get('/dashboard')
        ->assertSee('<footer', false)->assertSee('BPJS mode mock')->assertSee('SatuSehat mode sandbox');

    auth()->logout();
    $this->get('/login')->assertSee('<footer', false);
    $this->get('/tidak-ada-halaman')->assertNotFound()->assertSee('<footer', false);
});

it('shows a pointer cursor on labels that wrap a checkbox or radio', function () {
    expect(file_get_contents(resource_path('css/app.css')))->toContain("label:has(> input[type='checkbox'])")
        ->toContain("label:has(> input[type='radio'])");
});
