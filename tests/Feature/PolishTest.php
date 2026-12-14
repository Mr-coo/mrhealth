<?php

use App\Actions\Billing\BuildInvoice;
use App\Actions\Billing\CloseBpjsInvoice;
use App\Actions\Billing\SettleBpjsClaim;
use App\Actions\Clinic\CancelVisit;
use App\Enums\Payer;
use App\Enums\VisitStatus;
use App\Livewire\Cashier\BpjsSettlements;
use App\Livewire\Cashier\InvoiceShow;
use App\Livewire\Registration\Queue;
use App\Models\Invoice;
use App\Models\Practitioner;
use App\Models\User;
use App\Models\Visit;
use Carbon\Carbon;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow('2026-12-14 09:00:00');
    $this->seed([RoleSeeder::class, ChartOfAccountsSeeder::class]);
});

// Item 1
it('theme toggle shows its own name and state as text, without aria-pressed', function () {
    $html = $this->actingAs(billingUser('admin'))->get('/dashboard')->getContent();

    expect($html)->toContain('Ganti tema:')
        ->and($html)->not->toContain('aria-pressed')
        ->and($html)->not->toContain('aria-label="Ganti tema"');
});

// Item 2
it('hides the mobile nav until Alpine runs', function () {
    $html = $this->actingAs(billingUser('admin'))->get('/dashboard')->getContent();

    expect($html)->toMatch('/<nav id="navigasi-utama"[^>]*x-cloak/')
        ->and(file_get_contents(resource_path('css/app.css')))->toContain('[x-cloak]');
});

// Item 3
it('closes the user menu on Escape and outside click', function () {
    $html = $this->actingAs(billingUser('admin'))->get('/dashboard')->getContent();

    expect($html)->toMatch('/<details[^>]*@keydown\.escape/')
        ->and($html)->toMatch('/<details[^>]*@click\.outside/');
});

// Item 4
it('defines the amber pair once', function () {
    $css = file_get_contents(resource_path('css/app.css'));

    expect(substr_count($css, '#fef3c7'))->toBe(1)
        ->and(substr_count($css, '#92400e'))->toBe(1)
        ->and($css)->toContain('--color-attention: var(--warn-text)')
        ->and($css)->toContain('--color-attention-fill: var(--warn-fill)');
});

// Item 5
it('marks a nav item active on its sub-routes', function () {
    $admin = billingUser('admin');

    $current = function (string $uri) use ($admin): string {
        preg_match_all('/<a [^>]*aria-current="page"[^>]*>\s*([^<]+?)\s*<\/a>/', $this->actingAs($admin)->get($uri)->getContent(), $m);

        return $m[1][0] ?? '';
    };

    expect($current('/master/services'))->toBe('Data Master')
        ->and($current('/pharmacy/stock'))->toBe('Farmasi')
        ->and($current('/accounting/trial-balance'))->toBe('Akuntansi')
        ->and($current('/integration/logs'))->toBe('Integrasi')
        ->and($current('/cashier/bpjs-settlements'))->toBe('Klaim BPJS')
        ->and($current('/queue'))->toBe('Antrean');

    $invoice = (new BuildInvoice)->handle(readyVisit());
    expect($current('/cashier/invoices/'.$invoice->id))->toBe('Kasir');
});

// Item 6
it('creates demo users only in local and testing environments', function () {
    app()->detectEnvironment(fn () => 'production');
    app(DatabaseSeeder::class)->run(); // not $this->seed(): db:seed asks to confirm in production

    expect(User::where('email', 'like', '%@mrhealth.test')->count())->toBe(0);
});

// Item 7
it('redirects an authenticated user away from the login page', function () {
    $this->actingAs(billingUser('kasir'))->get('/login')->assertRedirect('/dashboard');
});

// Item 8
it('refuses a BPJS payment date in the future or before the claim month', function () {
    novemberClaim('2026-11-10 10:00:00');
    $by = billingUser('akuntansi');

    expect(fn () => (new SettleBpjsClaim)->handle(Carbon::parse('2026-11-01'), 1000, Carbon::parse('2026-12-15'), $by))
        ->toThrow(ValidationException::class);
    expect(fn () => (new SettleBpjsClaim)->handle(Carbon::parse('2026-11-01'), 1000, Carbon::parse('2026-10-31'), $by))
        ->toThrow(ValidationException::class);

    $ok = (new SettleBpjsClaim)->handle(Carbon::parse('2026-11-01'), 1000, Carbon::parse('2026-12-14'), $by);
    expect($ok->paid_at->toDateString())->toBe('2026-12-14');
});

it('settlement form shows the date bounds as field errors', function () {
    novemberClaim('2026-11-10 10:00:00');

    Livewire::actingAs(billingUser('akuntansi'))->test(BpjsSettlements::class)
        ->set('period', '2026-11')->set('paid_total', '1000')->set('paid_at', '2026-12-20')
        ->call('settle')->assertHasErrors('paid_at')
        ->set('paid_at', '2026-10-01')
        ->call('settle')->assertHasErrors('paid_at');
});

function novemberClaim(string $at): Invoice
{
    Carbon::setTestNow($at);
    $invoice = (new BuildInvoice)->handle(readyVisit(Payer::Bpjs, [490000], []));
    $invoice = (new CloseBpjsInvoice)->handle($invoice, billingUser());
    Carbon::setTestNow('2026-12-14 09:00:00');

    return $invoice;
}

// Item 9
it('refuses to cancel a visit that left the allowed statuses, and keeps its SEP', function () {
    $visit = Visit::factory()->create(['status' => VisitStatus::Diperiksa, 'no_sep' => '0999R0011226V000001']);

    expect(fn () => (new CancelVisit)->handle($visit, 'Salah daftar', billingUser('pendaftaran'), [VisitStatus::Terdaftar]))
        ->toThrow(ValidationException::class);

    expect($visit->fresh()->status)->toBe(VisitStatus::Diperiksa)
        ->and($visit->fresh()->sep_deleted_at)->toBeNull();
});

it('registration queue shows the refusal when the visit moved on meanwhile', function () {
    $visit = Visit::factory()->create(['status' => VisitStatus::Terdaftar, 'visit_date' => today()]);

    $component = Livewire::actingAs(billingUser('pendaftaran'))->test(Queue::class)
        ->call('startCancel', $visit->id)
        ->set('reason', 'Salah daftar');

    $visit->update(['status' => VisitStatus::Diperiksa]);

    $component->call('cancel')
        ->assertHasErrors('visit')
        ->assertSee('Kunjungan sudah diproses');
    expect($visit->fresh()->status)->toBe(VisitStatus::Diperiksa);
});

// Item 10
it('invoice page shows the error state instead of a 500 when the invoice cannot load', function () {
    $invoice = (new BuildInvoice)->handle(readyVisit());

    $component = Livewire::actingAs(billingUser('kasir'))->test(InvoiceShow::class, ['invoice' => $invoice]);

    // The visit's doctor row disappears (constraint check deferred): the header would dereference null.
    DB::statement('PRAGMA defer_foreign_keys = ON');
    Practitioner::whereKey($invoice->visit->practitioner_id)->delete();

    $component->call('$refresh')->assertSee('Tagihan tidak dapat dimuat');
});

it('cancelled invoice badge uses the danger tone', function () {
    $invoice = (new BuildInvoice)->handle(readyVisit());
    (new CancelVisit)->handle($invoice->visit, 'Pasien pulang', billingUser('kasir'));

    Livewire::actingAs(billingUser('kasir'))->test(InvoiceShow::class, ['invoice' => $invoice])
        ->assertSeeHtml('text-danger border-danger');
});

// Item 11
it('shows the SEP number on the invoice page and queue, and the deletion time when deleted', function () {
    $visit = readyVisit(Payer::Bpjs, [490000], []);
    $visit->update(['no_sep' => '0999R0011226V000777', 'visit_date' => today()]);
    $invoice = (new BuildInvoice)->handle($visit);
    $kasir = billingUser('kasir');

    Livewire::actingAs($kasir)->test(InvoiceShow::class, ['invoice' => $invoice])->assertSee('0999R0011226V000777');
    Livewire::actingAs(billingUser('pendaftaran'))->test(Queue::class)->assertSee('0999R0011226V000777');

    $visit->update(['sep_deleted_at' => '2026-12-14 08:30:00']);

    Livewire::actingAs($kasir)->test(InvoiceShow::class, ['invoice' => $invoice])->assertSee('SEP dihapus 14 Desember 2026 08:30');
    Livewire::actingAs(billingUser('pendaftaran'))->test(Queue::class)->assertSee('SEP dihapus 14 Des 2026 08:30');
});

it('renders the invoice header with a proper middle dot separator', function () {
    $visit = readyVisit();
    $invoice = (new BuildInvoice)->handle($visit);
    $visit->load(['patient', 'poli']);

    Livewire::actingAs(billingUser('kasir'))->test(InvoiceShow::class, ['invoice' => $invoice])
        ->assertSee($visit->patient->name.' · '.$visit->poli->name.' · 14 Desember 2026');
});
