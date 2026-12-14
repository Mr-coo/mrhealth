<?php

use App\Accounting\AccountCodes as C;
use App\Accounting\AutoJournal;
use App\Actions\Billing\BuildInvoice;
use App\Actions\Billing\CloseBpjsInvoice;
use App\Actions\Billing\PayInvoice;
use App\Actions\Billing\SettleBpjsClaim;
use App\Actions\Pharmacy\ReceivePurchase;
use App\Enums\Payer;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Medicine;
use App\Models\Payment;
use App\Models\Prescription;
use Illuminate\Support\Carbon;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    Carbon::setTestNow('2026-12-14 09:00:00');
    $this->seed([RoleSeeder::class, ChartOfAccountsSeeder::class]);
});

it('paying an umum invoice posts Dr Kas / Cr revenue split by kind', function () {
    $invoice = (new BuildInvoice)->handle(readyVisit());
    $payment = (new PayInvoice)->handle($invoice, 'cash', billingUser());

    expect(journalLinesFor('payment:'.$payment->id))->toBe([
        [C::KAS, 109000, 0],
        [C::PENDAPATAN_JASA, 0, 75000],
        [C::PENDAPATAN_OBAT, 0, 24000],
        [C::PENDAPATAN_ADMIN, 0, 10000],
    ]);

    $entry = JournalEntry::where('source_key', 'payment:'.$payment->id)->sole();
    expect($entry->date->toDateString())->toBe('2026-12-14')
        ->and($entry->source_type)->toBe((new Payment)->getMorphClass())
        ->and($entry->source_id)->toBe($payment->id);
});

it('transfer debits Bank', function () {
    $invoice = (new BuildInvoice)->handle(readyVisit());
    $payment = (new PayInvoice)->handle($invoice, 'transfer', billingUser());

    expect(journalLinesFor('payment:'.$payment->id)[0])->toBe([C::BANK, 109000, 0]);
});

it('closing a bpjs invoice posts Dr Piutang BPJS', function () {
    $invoice = (new BuildInvoice)->handle(readyVisit(Payer::Bpjs));
    (new CloseBpjsInvoice)->handle($invoice, billingUser());

    expect(journalLinesFor('bpjs-invoice:'.$invoice->id))->toBe([
        [C::PIUTANG_BPJS, 109000, 0],
        [C::PENDAPATAN_JASA, 0, 75000],
        [C::PENDAPATAN_OBAT, 0, 24000],
        [C::PENDAPATAN_ADMIN, 0, 10000],
    ]);
});

it('dispensing posts Dr HPP / Cr Persediaan at cost', function () {
    $visit = readyVisit(Payer::Umum, [], [[2, 12000, 7000], [3, 5000, 2500]]);
    $rx = Prescription::where('visit_id', $visit->id)->sole();

    // 2 x 7000 + 3 x 2500
    expect(journalLinesFor('dispense:'.$rx->id))->toBe([
        [C::PERSEDIAAN_OBAT, 0, 21500],
        [C::HPP_OBAT, 21500, 0],
    ]);
});

it('cash purchase credits Kas, credit purchase credits Hutang Usaha', function () {
    $m = Medicine::factory()->create(['stock' => 0]);
    $cash = (new ReceivePurchase)->handle('PT Kimia Sehat', Carbon::parse('2026-12-10'), 'cash', [
        ['medicine_id' => $m->id, 'quantity' => 100, 'unit_cost' => 2000],
    ], billingUser('farmasi'));
    $credit = (new ReceivePurchase)->handle('PT Kimia Sehat', Carbon::parse('2026-12-11'), 'credit', [
        ['medicine_id' => $m->id, 'quantity' => 10, 'unit_cost' => 2500],
    ], billingUser('farmasi'));

    expect(journalLinesFor('purchase:'.$cash->id))->toBe([[C::KAS, 0, 200000], [C::PERSEDIAAN_OBAT, 200000, 0]])
        ->and(journalLinesFor('purchase:'.$credit->id))->toBe([[C::PERSEDIAAN_OBAT, 25000, 0], [C::HUTANG_USAHA, 0, 25000]])
        ->and(JournalEntry::where('source_key', 'purchase:'.$cash->id)->value('date')->toDateString())->toBe('2026-12-10');
});

it('settlement with underpayment debits Selisih Klaim BPJS', function () {
    Carbon::setTestNow('2026-11-20 10:00:00');
    $invoice = (new BuildInvoice)->handle(readyVisit(Payer::Bpjs, [490000], []));
    (new CloseBpjsInvoice)->handle($invoice, billingUser());
    expect($invoice->fresh()->total)->toBe(500000);

    Carbon::setTestNow('2026-12-14 09:00:00');
    $s = (new SettleBpjsClaim)->handle(Carbon::parse('2026-11-01'), 450000, Carbon::parse('2026-12-12'), billingUser('akuntansi'));

    expect(journalLinesFor('bpjs-settlement:'.$s->id))->toBe([
        [C::BANK, 450000, 0],
        [C::PIUTANG_BPJS, 0, 500000],
        [C::SELISIH_KLAIM_BPJS, 50000, 0],
    ]);
});

it('settlement with overpayment credits Selisih Klaim BPJS', function () {
    $invoice = (new BuildInvoice)->handle(readyVisit(Payer::Bpjs, [490000], []));
    (new CloseBpjsInvoice)->handle($invoice, billingUser());

    $s = (new SettleBpjsClaim)->handle(Carbon::parse('2026-12-01'), 520000, Carbon::parse('2026-12-14'), billingUser('akuntansi'));

    expect(journalLinesFor('bpjs-settlement:'.$s->id))->toBe([
        [C::BANK, 520000, 0],
        [C::PIUTANG_BPJS, 0, 500000],
        [C::SELISIH_KLAIM_BPJS, 0, 20000],
    ]);
});

it('posts each document journal only once', function () {
    $invoice = (new BuildInvoice)->handle(readyVisit());
    $payment = (new PayInvoice)->handle($invoice, 'cash', billingUser());

    app(AutoJournal::class)->forPayment($payment);

    expect(JournalEntry::where('source_key', 'payment:'.$payment->id)->count())->toBe(1);
});

it('trial balance totals are equal after a full umum and bpjs flow', function () {
    $m = Medicine::factory()->create(['stock' => 0]);
    (new ReceivePurchase)->handle('PT Kimia Sehat', today(), 'cash', [['medicine_id' => $m->id, 'quantity' => 50, 'unit_cost' => 3000]], billingUser('farmasi'));
    (new ReceivePurchase)->handle('PT Farma Jaya', today(), 'credit', [['medicine_id' => $m->id, 'quantity' => 20, 'unit_cost' => 3200]], billingUser('farmasi'));

    $umum = (new BuildInvoice)->handle(readyVisit());
    (new PayInvoice)->handle($umum, 'cash', billingUser());

    $bpjs = (new BuildInvoice)->handle(readyVisit(Payer::Bpjs, [75000, 50000], [[1, 9000, 6000]]));
    (new CloseBpjsInvoice)->handle($bpjs, billingUser());
    (new SettleBpjsClaim)->handle(Carbon::parse('2026-12-01'), 130000, today(), billingUser('akuntansi'));

    $debit = (int) JournalLine::sum('debit');
    $credit = (int) JournalLine::sum('credit');

    expect(JournalEntry::count())->toBe(7)
        ->and($debit)->toBe($credit)
        ->and($debit)->toBeGreaterThan(0);

    // The receivable is fully cleared by the settlement.
    $piutang = JournalLine::whereHas('account', fn ($q) => $q->where('code', C::PIUTANG_BPJS));
    expect((int) (clone $piutang)->sum('debit'))->toBe((int) (clone $piutang)->sum('credit'));
});

it('demo seeder posts the opening stock once against capital', function () {
    $this->seed(Database\Seeders\DemoSeeder::class);
    $this->seed(Database\Seeders\DemoSeeder::class);

    $value = (int) Medicine::all()->sum(fn ($m) => $m->stock * $m->cost_price);

    expect($value)->toBeGreaterThan(0)
        ->and(journalLinesFor('opening-stock'))->toBe([[C::PERSEDIAAN_OBAT, $value, 0], [C::MODAL, 0, $value]])
        ->and(JournalEntry::where('source_key', 'opening-stock')->value('date')->toDateString())->toBe('2026-12-01');
});
