<?php

use App\Accounting\AccountCodes;
use App\Accounting\JournalPoster;
use App\Accounting\Reports\LedgerReports;
use App\Actions\Billing\BuildInvoice;
use App\Actions\Billing\CloseBpjsInvoice;
use App\Actions\Billing\PayInvoice;
use App\Actions\Pharmacy\ReceivePurchase;
use App\Enums\Payer;
use App\Models\Medicine;
use Carbon\Carbon;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RoleSeeder;

beforeEach(function () {
    $this->seed([RoleSeeder::class, ChartOfAccountsSeeder::class]);
    $this->reports = new LedgerReports;
});

/** Capital, a cash purchase in November, then one umum visit paid and one bpjs visit closed in December. */
function reportFixture(): void
{
    Carbon::setTestNow('2026-11-28 09:00:00');
    app(JournalPoster::class)->post(Carbon::parse('2026-11-28'), 'Setoran modal', [
        ['account' => AccountCodes::BANK, 'debit' => 10000000],
        ['account' => AccountCodes::MODAL, 'credit' => 10000000],
    ]);
    $medicine = Medicine::factory()->create(['stock' => 0]);
    (new ReceivePurchase)->handle('PT Kimia Sehat', today(), 'cash', [
        ['medicine_id' => $medicine->id, 'quantity' => 2000, 'unit_cost' => 1000],
    ], billingUser('farmasi'));

    Carbon::setTestNow('2026-12-14 09:00:00');
    $kasir = billingUser();
    (new PayInvoice)->handle((new BuildInvoice)->handle(readyVisit(Payer::Umum)), 'cash', $kasir);
    (new CloseBpjsInvoice)->handle((new BuildInvoice)->handle(readyVisit(Payer::Bpjs)), $kasir);
}

it('general ledger for Kas shows opening, rows and closing balance', function () {
    reportFixture();

    $ledger = $this->reports->generalLedger(AccountCodes::KAS, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));

    expect($ledger['opening'])->toBe(-2000000)
        ->and($ledger['rows'])->toHaveCount(1)
        ->and($ledger['rows'][0]['debit'])->toBe(109000)
        ->and($ledger['rows'][0]['credit'])->toBe(0)
        ->and($ledger['rows'][0]['balance'])->toBe(-1891000)
        ->and($ledger['rows'][0])->toHaveKeys(['date', 'number', 'description'])
        ->and($ledger['closing'])->toBe(-1891000);
});

it('trial balance debits equal credits', function () {
    reportFixture();

    $tb = $this->reports->trialBalance(Carbon::parse('2026-12-31'));

    expect($tb['total_debit'])->toBe($tb['total_credit'])->and($tb['total_debit'])->toBeGreaterThan(0)
        ->and(collect($tb['rows'])->firstWhere('code', AccountCodes::MODAL)['credit'])->toBe(10000000)
        ->and(collect($tb['rows'])->firstWhere('code', AccountCodes::BANK)['debit'])->toBe(10000000);
});

it('income statement net income', function () {
    reportFixture();

    $is = $this->reports->incomeStatement(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));

    expect($is['total_revenue'])->toBe(218000)->and($is['total_expense'])->toBe(28000)->and($is['net_income'])->toBe(190000);
});

it('balance sheet balances and shows current earnings', function () {
    reportFixture();

    $bs = $this->reports->balanceSheet(Carbon::parse('2026-12-31'));

    expect($bs['balanced'])->toBeTrue()->and($bs['current_earnings'])->toBe(190000)
        ->and($bs['total_assets'])->toBe($bs['total_liabilities_equity']);
});

it('reports are empty without entries', function () {
    $day = Carbon::parse('2026-12-31');

    expect($this->reports->trialBalance($day)['rows'])->toBe([])
        ->and($this->reports->incomeStatement($day->copy()->startOfMonth(), $day)['net_income'])->toBe(0)
        ->and($this->reports->balanceSheet($day)['balanced'])->toBeTrue()
        ->and($this->reports->generalLedger(AccountCodes::KAS, $day->copy()->startOfMonth(), $day)['rows'])->toBe([]);
});

it('an entry and its reversal net to zero in every report', function () {
    $poster = app(JournalPoster::class);
    $entry = $poster->post(Carbon::parse('2026-12-05'), 'Pendapatan tunai', [
        ['account' => AccountCodes::KAS, 'debit' => 80000],
        ['account' => AccountCodes::PENDAPATAN_JASA, 'credit' => 80000],
    ]);
    $poster->reverse($entry, Carbon::parse('2026-12-06'), 'salah catat');
    $from = Carbon::parse('2026-12-01');
    $to = Carbon::parse('2026-12-31');

    $tb = $this->reports->trialBalance($to);
    $is = $this->reports->incomeStatement($from, $to);
    $bs = $this->reports->balanceSheet($to);
    $gl = $this->reports->generalLedger(AccountCodes::KAS, $from, $to);

    expect($tb['total_debit'])->toBe(0)->and($tb['total_credit'])->toBe(0)
        ->and(array_sum(array_column($tb['rows'], 'debit')))->toBe(0)
        ->and($is['net_income'])->toBe(0)->and($is['total_revenue'])->toBe(0)
        ->and($bs['total_assets'])->toBe(0)->and($bs['current_earnings'])->toBe(0)->and($bs['balanced'])->toBeTrue()
        ->and($gl['rows'])->toHaveCount(2)->and($gl['closing'])->toBe(0);
});

it('general ledger of a credit-normal account shows a positive balance after a credit', function () {
    app(JournalPoster::class)->post(Carbon::parse('2026-12-05'), 'Setoran modal', [
        ['account' => AccountCodes::BANK, 'debit' => 500000],
        ['account' => AccountCodes::MODAL, 'credit' => 500000],
    ]);

    $gl = $this->reports->generalLedger(AccountCodes::MODAL, Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));

    expect($gl['opening'])->toBe(0)->and($gl['rows'][0]['balance'])->toBe(500000)->and($gl['closing'])->toBe(500000);
});

it('entries in a closed month still appear in ranges that include it', function () {
    $poster = app(JournalPoster::class);
    $poster->post(Carbon::parse('2026-11-10'), 'Pendapatan November', [
        ['account' => AccountCodes::KAS, 'debit' => 100000],
        ['account' => AccountCodes::PENDAPATAN_JASA, 'credit' => 100000],
    ]);
    Carbon::setTestNow('2026-12-14 09:00:00');
    (new App\Accounting\PeriodCloser)->close(2026, 11, billingUser('akuntansi'));
    $poster->post(Carbon::parse('2026-12-10'), 'Pendapatan Desember', [
        ['account' => AccountCodes::KAS, 'debit' => 50000],
        ['account' => AccountCodes::PENDAPATAN_JASA, 'credit' => 50000],
    ]);

    $is = $this->reports->incomeStatement(Carbon::parse('2026-11-01'), Carbon::parse('2026-12-31'));
    $december = $this->reports->incomeStatement(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));
    $bs = $this->reports->balanceSheet(Carbon::parse('2026-12-31'));

    expect($is['net_income'])->toBe(150000)->and($december['net_income'])->toBe(50000)
        ->and($bs['current_earnings'])->toBe(150000)->and($bs['total_assets'])->toBe(150000)->and($bs['balanced'])->toBeTrue();
});
