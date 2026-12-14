<?php

use App\Accounting\PeriodCloser;
use App\Actions\Billing\BuildInvoice;
use App\Actions\Billing\CloseBpjsInvoice;
use App\Actions\Billing\PayInvoice;
use App\Actions\Billing\SettleBpjsClaim;
use App\Actions\Clinic\CancelVisit;
use App\Enums\Payer;
use App\Enums\StockMovementType;
use App\Enums\VisitStatus;
use App\Livewire\Cashier\InvoiceShow;
use App\Livewire\Registration\Queue as RegistrationQueue;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Medicine;
use App\Models\Prescription;
use App\Models\StockMovement;
use App\Models\Visit;
use Carbon\Carbon;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow('2026-12-14 09:00:00');
    $this->seed([RoleSeeder::class, ChartOfAccountsSeeder::class]);
});

/** Net debit minus credit per account code over every journal line. */
function netByAccount(): array
{
    return JournalLine::with('account')->get()
        ->groupBy(fn ($l) => $l->account->code)
        ->map(fn ($lines) => (int) $lines->sum('debit') - (int) $lines->sum('credit'))
        ->all();
}

it('cancellation before payment posts nothing', function () {
    $registered = Visit::factory()->create(['status' => VisitStatus::Terdaftar]);
    $atPharmacy = Visit::factory()->create(['status' => VisitStatus::Farmasi]);
    $rx = Prescription::create(['visit_id' => $atPharmacy->id]);
    $m = Medicine::factory()->create(['stock' => 10]);
    $rx->items()->create(['medicine_id' => $m->id, 'quantity' => 2, 'dose' => '1 x 1', 'unit_price' => 1000, 'unit_cost' => 500]);
    $by = billingUser('pendaftaran');

    $done = (new CancelVisit)->handle($registered, 'Pasien pulang', $by);
    (new CancelVisit)->handle($atPharmacy, 'Pasien menolak obat', $by);

    expect($done->status)->toBe(VisitStatus::Batal)
        ->and($done->cancelled_reason)->toBe('Pasien pulang')
        ->and($done->cancelled_by)->toBe($by->id);
    expect($rx->fresh()->status)->toBe('cancelled')->and($m->fresh()->stock)->toBe(10);
    expect(JournalEntry::count())->toBe(0)->and(StockMovement::count())->toBe(0);
});

it('cancellation after payment reverses payment and dispense journals and restores stock', function () {
    $visit = readyVisit(Payer::Umum, [75000], [[2, 12000, 7000]]);
    $rx = Prescription::where('visit_id', $visit->id)->sole();
    $medicine = Medicine::find($rx->items()->value('medicine_id'));
    expect($medicine->stock)->toBe(98);

    $invoice = (new BuildInvoice)->handle($visit);
    $payment = (new PayInvoice)->handle($invoice, 'cash', billingUser());

    (new CancelVisit)->handle($visit->fresh(), 'Salah pasien', billingUser());

    expect($visit->fresh()->status)->toBe(VisitStatus::Batal)
        ->and($invoice->fresh()->status)->toBe('cancelled')
        ->and($medicine->fresh()->stock)->toBe(100);

    $restore = StockMovement::where('type', StockMovementType::Reversal)->sole();
    expect($restore->quantity)->toBe(2)->and($restore->unit_cost)->toBe(7000)->and($restore->medicine_id)->toBe($medicine->id);

    foreach (['payment:'.$payment->id, 'dispense:'.$rx->id] as $key) {
        $original = JournalEntry::where('source_key', $key)->sole();
        $reversal = JournalEntry::where('reverses_id', $original->id)->sole();
        expect($reversal->date->toDateString())->toBe('2026-12-14');
    }

    // Every account is back to zero.
    expect(array_filter(netByAccount()))->toBe([]);
});

it('cancellation of a visit from a closed month reverses into the current period', function () {
    Carbon::setTestNow('2026-11-20 10:00:00');
    $visit = readyVisit();
    $invoice = (new BuildInvoice)->handle($visit);
    $payment = (new PayInvoice)->handle($invoice, 'cash', billingUser());

    Carbon::setTestNow('2026-12-02 08:00:00');
    (new PeriodCloser)->close(2026, 11, billingUser('akuntansi'));

    Carbon::setTestNow('2026-12-14 09:00:00');
    (new CancelVisit)->handle($visit->fresh(), 'Dibatalkan setelah tutup buku', billingUser());

    $reversals = JournalEntry::whereNotNull('reverses_id')->get();
    expect($reversals)->toHaveCount(2)
        ->and($reversals->pluck('date')->map->toDateString()->unique()->all())->toBe(['2026-12-14']);

    // The November entries are untouched.
    expect(JournalEntry::where('source_key', 'payment:'.$payment->id)->value('date')->toDateString())->toBe('2026-11-20');
});

it('a claimed but unsettled bpjs visit can be cancelled', function () {
    $visit = readyVisit(Payer::Bpjs);
    $invoice = (new CloseBpjsInvoice)->handle((new BuildInvoice)->handle($visit), billingUser());

    (new CancelVisit)->handle($visit->fresh(), 'Klaim ditolak verifikator', billingUser());

    $original = JournalEntry::where('source_key', 'bpjs-invoice:'.$invoice->id)->sole();
    expect(JournalEntry::where('reverses_id', $original->id)->exists())->toBeTrue()
        ->and($invoice->fresh()->status)->toBe('cancelled')
        ->and(array_filter(netByAccount()))->toBe([]);
});

it('a bpjs invoice already settled cannot be cancelled', function () {
    $visit = readyVisit(Payer::Bpjs);
    $invoice = (new CloseBpjsInvoice)->handle((new BuildInvoice)->handle($visit), billingUser());
    (new SettleBpjsClaim)->handle(Carbon::parse('2026-12-01'), 109000, today(), billingUser('akuntansi'));
    $entries = JournalEntry::count();

    expect(fn () => (new CancelVisit)->handle($visit->fresh(), 'Terlambat', billingUser()))->toThrow(ValidationException::class);

    expect($visit->fresh()->status)->toBe(VisitStatus::KlaimBpjs)
        ->and($invoice->fresh()->status)->toBe('claimed')
        ->and(JournalEntry::count())->toBe($entries);
});

it('requires a reason and refuses cancelling twice', function () {
    $visit = Visit::factory()->create();

    expect(fn () => (new CancelVisit)->handle($visit, '  ', billingUser()))->toThrow(ValidationException::class);
    (new CancelVisit)->handle($visit, 'Pasien pulang', billingUser());
    expect(fn () => (new CancelVisit)->handle($visit->fresh(), 'Lagi', billingUser()))->toThrow(ValidationException::class);
});

it('registration queue cancels a registered visit', function () {
    $visit = Visit::factory()->create(['status' => VisitStatus::Terdaftar]);
    $examined = Visit::factory()->create(['status' => VisitStatus::Diperiksa]);

    Livewire::actingAs(billingUser('pendaftaran'))->test(RegistrationQueue::class)
        ->call('startCancel', $visit->id)
        ->set('reason', 'Pasien tidak hadir')
        ->call('cancel')
        ->assertHasNoErrors();

    expect($visit->fresh()->status)->toBe(VisitStatus::Batal)->and($visit->fresh()->cancelled_reason)->toBe('Pasien tidak hadir');

    // A visit already in the exam room is cancelled at the cashier, not here.
    Livewire::actingAs(billingUser('pendaftaran'))->test(RegistrationQueue::class)
        ->call('startCancel', $examined->id)
        ->set('reason', 'Pasien pulang')
        ->call('cancel')
        ->assertHasErrors('reason');
    expect($examined->fresh()->status)->toBe(VisitStatus::Diperiksa);
});

it('registration queue requires a reason and limits cancelling to admin and pendaftaran', function () {
    $visit = Visit::factory()->create(['status' => VisitStatus::Terdaftar]);

    Livewire::actingAs(billingUser('pendaftaran'))->test(RegistrationQueue::class)
        ->call('startCancel', $visit->id)->set('reason', '')->call('cancel')
        ->assertHasErrors('reason');

    Livewire::actingAs(billingUser('dokter'))->test(RegistrationQueue::class)
        ->assertDontSee('Batalkan')
        ->call('startCancel', $visit->id)->assertForbidden();

    $user = billingUser('pendaftaran');
    $test = Livewire::actingAs($user)->test(RegistrationQueue::class)->call('startCancel', $visit->id)->set('reason', 'x');
    $user->syncRoles(['dokter']);
    $test->call('cancel')->assertForbidden();

    expect($visit->fresh()->status)->toBe(VisitStatus::Terdaftar);
});

it('invoice page cancels a paid visit', function () {
    $visit = readyVisit();
    $invoice = (new BuildInvoice)->handle($visit);
    (new PayInvoice)->handle($invoice, 'cash', billingUser());

    Livewire::actingAs(billingUser())->test(InvoiceShow::class, ['invoice' => $invoice])
        ->set('reason', 'Salah pasien')
        ->call('cancelVisit')
        ->assertHasNoErrors()
        ->assertSee('Dibatalkan');

    expect($visit->fresh()->status)->toBe(VisitStatus::Batal);
});

it('invoice page shows why a settled claim cannot be cancelled', function () {
    $visit = readyVisit(Payer::Bpjs);
    $invoice = (new CloseBpjsInvoice)->handle((new BuildInvoice)->handle($visit), billingUser());
    (new SettleBpjsClaim)->handle(Carbon::parse('2026-12-01'), 109000, today(), billingUser('akuntansi'));

    Livewire::actingAs(billingUser())->test(InvoiceShow::class, ['invoice' => $invoice])
        ->set('reason', 'Terlambat')
        ->call('cancelVisit')
        ->assertHasErrors('visit');

    expect($visit->fresh()->status)->toBe(VisitStatus::KlaimBpjs);
});
