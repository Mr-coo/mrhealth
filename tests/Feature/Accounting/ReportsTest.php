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
