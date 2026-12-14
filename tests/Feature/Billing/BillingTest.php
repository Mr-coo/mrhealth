<?php

use App\Actions\Billing\BuildInvoice;
use App\Actions\Billing\CloseBpjsInvoice;
use App\Actions\Billing\PayInvoice;
use App\Actions\Billing\SettleBpjsClaim;
use App\Enums\Payer;
use App\Enums\VisitStatus;
use App\Livewire\Cashier\BpjsSettlements;
use App\Livewire\Cashier\InvoiceShow;
use App\Livewire\Cashier\Queue;
use App\Models\BpjsClaimSettlement;
use App\Models\Invoice;
use App\Models\Medicine;
use App\Models\Payment;
use App\Models\Prescription;
use App\Models\Setting;
use App\Models\Visit;
use App\Support\Navigation;
use Carbon\Carbon;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow('2026-12-14 09:00:00');
    $this->seed([RoleSeeder::class, ChartOfAccountsSeeder::class]);
});

/** Claimed bpjs invoice built and closed at the given moment. */
function claimedInvoice(string $at, array $services = [490000]): Invoice
{
    Carbon::setTestNow($at);
    $invoice = (new BuildInvoice)->handle(readyVisit(Payer::Bpjs, $services, []));

    return (new CloseBpjsInvoice)->handle($invoice, billingUser());
}

it('invoice contains services, dispensed medicines and admin fee', function () {
    $visit = readyVisit(Payer::Umum, [75000], [[2, 12000, 7000]]);

    $invoice = (new BuildInvoice)->handle($visit);

    expect($invoice->number)->toBe('INV-20261214-0001')
        ->and($invoice->payer)->toBe(Payer::Umum)
        ->and($invoice->status)->toBe('open')
        ->and($invoice->total)->toBe(109000);

    $items = $invoice->items()->orderBy('id')->get()->map(fn ($i) => [$i->kind, $i->quantity, $i->unit_price, $i->amount])->all();
    expect($items)->toBe([
        ['service', 1, 75000, 75000],
        ['medicine', 2, 12000, 24000],
        ['admin', 1, 10000, 10000],
    ]);
});

it('invoice leaves out medicines that were not dispensed', function () {
    $visit = readyVisit(Payer::Umum, [75000], []);
    $rx = Prescription::create(['visit_id' => $visit->id, 'status' => 'cancelled']);
    $rx->items()->create(['medicine_id' => Medicine::factory()->create()->id, 'quantity' => 5, 'dose' => '1 x 1', 'unit_price' => 1000, 'unit_cost' => 500]);

    $invoice = (new BuildInvoice)->handle($visit);

    expect($invoice->items()->where('kind', 'medicine')->count())->toBe(0)->and($invoice->total)->toBe(85000);
});

it('builds one invoice per visit and numbers invoices per day', function () {
    $first = readyVisit();
    $a = (new BuildInvoice)->handle($first);
    $again = (new BuildInvoice)->handle($first->fresh());
    $b = (new BuildInvoice)->handle(readyVisit());

    Carbon::setTestNow('2026-12-15 08:00:00');
    $c = (new BuildInvoice)->handle(readyVisit());

    expect($again->id)->toBe($a->id)
        ->and(Invoice::where('visit_id', $first->id)->count())->toBe(1)
        ->and([$a->number, $b->number, $c->number])->toBe(['INV-20261214-0001', 'INV-20261214-0002', 'INV-20261215-0001']);
});

it('builds an invoice only after the exam and pharmacy are done', function () {
    foreach ([VisitStatus::Terdaftar, VisitStatus::Diperiksa, VisitStatus::Farmasi, VisitStatus::Batal] as $status) {
        $visit = Visit::factory()->create(['status' => $status]);
        expect(fn () => (new BuildInvoice)->handle($visit))->toThrow(ValidationException::class);
    }
    expect(Invoice::count())->toBe(0);
});

it('reads the admin fee from the settings as an integer', function () {
    Setting::put('admin_fee', '15000');

    $invoice = (new BuildInvoice)->handle(readyVisit(Payer::Umum, [50000], []));

    expect($invoice->items()->where('kind', 'admin')->sole()->amount)->toBe(15000)->and($invoice->total)->toBe(65000);
});

it('paying an umum invoice records the payment and closes the visit', function () {
    $invoice = (new BuildInvoice)->handle(readyVisit());
    $kasir = billingUser();

    $payment = (new PayInvoice)->handle($invoice, 'cash', $kasir);

    expect($payment->amount)->toBe(109000)->and($payment->method)->toBe('cash')
        ->and($payment->received_by)->toBe($kasir->id)->and($payment->paid_at->toDateString())->toBe('2026-12-14');
    expect($invoice->fresh()->status)->toBe('paid')
        ->and($invoice->visit->fresh()->status)->toBe(VisitStatus::Dibayar);
});

it('an invoice cannot be paid twice or with an unknown method', function () {
    $invoice = (new BuildInvoice)->handle(readyVisit());

    expect(fn () => (new PayInvoice)->handle($invoice, 'barter', billingUser()))->toThrow(ValidationException::class);
    (new PayInvoice)->handle($invoice, 'cash', billingUser());
    expect(fn () => (new PayInvoice)->handle($invoice, 'cash', billingUser()))->toThrow(ValidationException::class);

    expect(Payment::count())->toBe(1);
});

it('closing a bpjs invoice marks it claimed and the visit klaim_bpjs', function () {
    $invoice = (new BuildInvoice)->handle(readyVisit(Payer::Bpjs));

    $closed = (new CloseBpjsInvoice)->handle($invoice, billingUser());

    expect($closed->status)->toBe('claimed')->and($closed->claimed_at->toDateString())->toBe('2026-12-14')
        ->and($closed->visit->fresh()->status)->toBe(VisitStatus::KlaimBpjs);
    expect(Payment::count())->toBe(0);
});

it('umum invoice cannot be closed as bpjs and vice versa', function () {
    $umum = (new BuildInvoice)->handle(readyVisit(Payer::Umum));
    $bpjs = (new BuildInvoice)->handle(readyVisit(Payer::Bpjs));

    expect(fn () => (new CloseBpjsInvoice)->handle($umum, billingUser()))->toThrow(ValidationException::class);
    expect(fn () => (new PayInvoice)->handle($bpjs, 'cash', billingUser()))->toThrow(ValidationException::class);

    expect($umum->fresh()->status)->toBe('open')->and($bpjs->fresh()->status)->toBe('open')
        ->and(Payment::count())->toBe(0);
});

it('settles the claimed invoices of one month that are not yet settled', function () {
    $nov1 = claimedInvoice('2026-11-05 10:00:00');
    $nov2 = claimedInvoice('2026-11-28 10:00:00', [190000]);
    $dec = claimedInvoice('2026-12-02 10:00:00');
    Carbon::setTestNow('2026-12-14 09:00:00');

    $s = (new SettleBpjsClaim)->handle(Carbon::parse('2026-11-17'), 650000, Carbon::parse('2026-12-10'), billingUser('akuntansi'));

    expect($s->period->toDateString())->toBe('2026-11-01')
        ->and($s->claimed_total)->toBe(700000)
        ->and($s->paid_total)->toBe(650000)
        ->and($s->difference)->toBe(50000)
        ->and($s->paid_at->toDateString())->toBe('2026-12-10');
    expect($nov1->fresh()->bpjs_claim_settlement_id)->toBe($s->id)
        ->and($nov2->fresh()->bpjs_claim_settlement_id)->toBe($s->id)
        ->and($dec->fresh()->bpjs_claim_settlement_id)->toBeNull();

    // Nothing left to settle for November.
    expect(fn () => (new SettleBpjsClaim)->handle(Carbon::parse('2026-11-01'), 1, today(), billingUser('akuntansi')))
        ->toThrow(ValidationException::class);
});

it('refuses a settlement with a negative amount or without claims', function () {
    claimedInvoice('2026-12-02 10:00:00');

    expect(fn () => (new SettleBpjsClaim)->handle(Carbon::parse('2026-12-01'), -1, today(), billingUser('akuntansi')))
        ->toThrow(ValidationException::class);
    expect(fn () => (new SettleBpjsClaim)->handle(Carbon::parse('2026-10-01'), 100, today(), billingUser('akuntansi')))
        ->toThrow(ValidationException::class);
    expect(BpjsClaimSettlement::count())->toBe(0);
});

it('cashier queue lists visits waiting for payment and opens their invoice', function () {
    $waiting = readyVisit();
    $elsewhere = Visit::factory()->create(['status' => VisitStatus::Farmasi]);

    $test = Livewire::actingAs(billingUser())->test(Queue::class)
        ->assertSee($waiting->patient->name)
        ->assertDontSee($elsewhere->patient->name)
        ->call('openInvoice', $waiting->id);

    $invoice = Invoice::where('visit_id', $waiting->id)->sole();
    $test->assertRedirect(route('cashier.invoice', $invoice));
});

it('cashier queue shows an empty state', function () {
    Livewire::actingAs(billingUser())->test(Queue::class)->assertSee('Tidak ada kunjungan menunggu pembayaran');
});

it('invoice page records a transfer payment', function () {
    $invoice = (new BuildInvoice)->handle(readyVisit());

    Livewire::actingAs(billingUser())->test(InvoiceShow::class, ['invoice' => $invoice])
        ->assertSee('INV-20261214-0001')->assertSee('Rp 109.000')
        ->set('method', 'transfer')
        ->call('pay')
        ->assertHasNoErrors()
        ->assertSee('Lunas');

    expect($invoice->fresh()->status)->toBe('paid')->and(Payment::sole()->method)->toBe('transfer');
});

it('invoice page closes a bpjs invoice as a claim', function () {
    $invoice = (new BuildInvoice)->handle(readyVisit(Payer::Bpjs));

    Livewire::actingAs(billingUser())->test(InvoiceShow::class, ['invoice' => $invoice])
        ->call('closeBpjs')
        ->assertHasNoErrors();

    expect($invoice->fresh()->status)->toBe('claimed');
});

it('invoice page shows the rule message instead of failing', function () {
    $invoice = (new BuildInvoice)->handle(readyVisit(Payer::Bpjs));

    Livewire::actingAs(billingUser())->test(InvoiceShow::class, ['invoice' => $invoice])
        ->call('pay')
        ->assertHasErrors('invoice')
        ->assertSee('Tagihan BPJS tidak dibayar pasien');

    expect(Payment::count())->toBe(0);
});

it('print page shows the invoice with a print stylesheet', function () {
    $invoice = (new BuildInvoice)->handle(readyVisit());

    $this->actingAs(billingUser())->get(route('cashier.invoice.print', $invoice))
        ->assertOk()
        ->assertSee('INV-20261214-0001')
        ->assertSee('Rp 109.000')
        ->assertSee('@media print', false);

    $this->actingAs(billingUser())->get(route('cashier.invoice', $invoice))
        ->assertOk()
        ->assertSee(route('cashier.invoice.print', $invoice), false);
});

it('settlement screen settles a month and lists it', function () {
    claimedInvoice('2026-11-05 10:00:00', [490000]);
    Carbon::setTestNow('2026-12-14 09:00:00');

    Livewire::actingAs(billingUser('akuntansi'))->test(BpjsSettlements::class)
        ->assertSee('Rp 500.000')
        ->set('period', '2026-11')->set('paid_total', '450000')->set('paid_at', '2026-12-10')
        ->call('settle')
        ->assertHasNoErrors()
        ->assertSee('Rp 50.000');

    expect(BpjsClaimSettlement::sole()->paid_total)->toBe(450000);
});

it('settlement screen shows a message when there is nothing to settle', function () {
    Livewire::actingAs(billingUser('akuntansi'))->test(BpjsSettlements::class)
        ->set('period', '2026-10')->set('paid_total', '100')->set('paid_at', '2026-12-10')
        ->call('settle')
        ->assertHasErrors('period');

    Livewire::actingAs(billingUser('akuntansi'))->test(BpjsSettlements::class)
        ->set('period', '2026-10')->set('paid_total', '-5')->set('paid_at', '2026-12-10')
        ->call('settle')
        ->assertHasErrors('paid_total');
});

it('limits cashier pages to kasir and admin, settlements also to akuntansi', function () {
    $invoice = (new BuildInvoice)->handle(readyVisit());

    foreach (['kasir', 'admin'] as $role) {
        $this->actingAs(billingUser($role))->get(route('cashier.queue'))->assertOk();
        $this->actingAs(billingUser($role))->get(route('cashier.invoice', $invoice))->assertOk();
        $this->actingAs(billingUser($role))->get(route('cashier.invoice.print', $invoice))->assertOk();
        $this->actingAs(billingUser($role))->get(route('cashier.bpjs-settlements'))->assertOk();
    }

    $this->actingAs(billingUser('akuntansi'))->get(route('cashier.bpjs-settlements'))->assertOk();
    $this->actingAs(billingUser('akuntansi'))->get(route('cashier.queue'))->assertForbidden();
    $this->actingAs(billingUser('pendaftaran'))->get(route('cashier.invoice.print', $invoice))->assertForbidden();
    $this->actingAs(billingUser('farmasi'))->get(route('cashier.bpjs-settlements'))->assertForbidden();
});

it('blocks unauthorized users from every cashier component and action', function () {
    $invoice = (new BuildInvoice)->handle(readyVisit());
    $outsider = billingUser('farmasi');

    Livewire::actingAs($outsider)->test(Queue::class)->assertForbidden();
    Livewire::actingAs($outsider)->test(InvoiceShow::class, ['invoice' => $invoice])->assertForbidden();
    Livewire::actingAs($outsider)->test(BpjsSettlements::class)->assertForbidden();

    // A kasir mounts the page, then loses the role before each action call.
    foreach (['pay' => [], 'closeBpjs' => [], 'cancelVisit' => ['reason' => 'Salah input']] as $action => $state) {
        $kasir = billingUser();
        $test = Livewire::actingAs($kasir)->test(InvoiceShow::class, ['invoice' => $invoice]);
        foreach ($state as $prop => $value) {
            $test->set($prop, $value);
        }
        $kasir->syncRoles(['farmasi']);
        $test->call($action)->assertForbidden();
    }
    expect($invoice->fresh()->status)->toBe('open')->and($invoice->visit->fresh()->status)->toBe(VisitStatus::SelesaiPeriksa);

    $kasir2 = billingUser();
    $queue = Livewire::actingAs($kasir2)->test(Queue::class);
    $kasir2->syncRoles(['farmasi']);
    $queue->call('openInvoice', readyVisit()->id)->assertForbidden();

    $akuntansi = billingUser('akuntansi');
    $screen = Livewire::actingAs($akuntansi)->test(BpjsSettlements::class);
    $akuntansi->syncRoles(['farmasi']);
    $screen->set('period', '2026-12')->set('paid_total', '1')->set('paid_at', '2026-12-10')->call('settle')->assertForbidden();
});

it('shows Kasir to kasir and Klaim BPJS to akuntansi', function () {
    expect(array_column(Navigation::itemsFor(billingUser('kasir')), 'label'))->toBe(['Dasbor', 'Kasir']);
    expect(array_column(Navigation::itemsFor(billingUser('akuntansi')), 'label'))->toBe(['Dasbor', 'Klaim BPJS', 'Akuntansi']);
});
