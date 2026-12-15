<?php

use App\Accounting\AccountCodes;
use App\Accounting\JournalPoster;
use App\Accounting\PeriodCloser;
use App\Livewire\Accounting\Accounts;
use App\Livewire\Accounting\BalanceSheet;
use App\Livewire\Accounting\GeneralLedger;
use App\Livewire\Accounting\IncomeStatement;
use App\Livewire\Accounting\JournalForm;
use App\Livewire\Accounting\Journals;
use App\Livewire\Accounting\Periods;
use App\Livewire\Accounting\TrialBalance;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Support\Navigation;
use Carbon\Carbon;
use Database\Seeders\ChartOfAccountsSeeder;
use Database\Seeders\RoleSeeder;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow('2026-12-14 09:00:00');
    $this->seed([RoleSeeder::class, ChartOfAccountsSeeder::class]);
    $this->akun = billingUser('akuntansi');
});

function manualLines(int $debit = 50000, int $credit = 50000): array
{
    return [
        ['account' => AccountCodes::BEBAN_OPERASIONAL, 'debit' => (string) $debit, 'credit' => '', 'memo' => 'Listrik'],
        ['account' => AccountCodes::KAS, 'debit' => '', 'credit' => (string) $credit, 'memo' => ''],
    ];
}

it('manual journal form refuses unbalanced input with a message', function () {
    Livewire::actingAs($this->akun)->test(JournalForm::class)
        ->set('description', 'Bayar listrik')
        ->set('lines', manualLines(50000, 40000))
        ->call('save')
        ->assertOk()
        ->assertSee('Jurnal tidak seimbang');

    expect(JournalEntry::count())->toBe(0);
});

it('manual journal form posts a balanced entry with no source', function () {
    Livewire::actingAs($this->akun)->test(JournalForm::class)
        ->set('description', 'Bayar listrik')
        ->set('lines', manualLines())
        ->call('save')
        ->assertRedirect(route('accounting.journals'));

    $entry = JournalEntry::sole();
    expect($entry->source_type)->toBeNull()->and($entry->date->toDateString())->toBe('2026-12-14')
        ->and($entry->lines)->toHaveCount(2);
});

it('closing a period hides it from the manual journal date picker', function () {
    Livewire::actingAs($this->akun)->test(JournalForm::class)->assertDontSee('min="2026-12-01"', false);

    (new PeriodCloser)->close(2026, 11, $this->akun);

    Livewire::actingAs($this->akun)->test(JournalForm::class)->assertSee('min="2026-12-01"', false);
});

it('a manual entry can be reversed from the journal list', function () {
    $entry = app(JournalPoster::class)->post(Carbon::parse('2026-12-10'), 'Bayar listrik', [
        ['account' => AccountCodes::BEBAN_OPERASIONAL, 'debit' => 50000],
        ['account' => AccountCodes::KAS, 'credit' => 50000],
    ]);

    Livewire::actingAs($this->akun)->test(Journals::class)->call('reverse', $entry->id)->assertHasNoErrors();

    $reversal = JournalEntry::where('reverses_id', $entry->id)->sole();
    expect($reversal->date->toDateString())->toBe('2026-12-14');
});

it('balance sheet shows the amber warning when unbalanced', function () {
    $entry = JournalEntry::create(['number' => 'JU-202612-0001', 'date' => '2026-12-10', 'description' => 'Rusak']);
    JournalLine::create(['journal_entry_id' => $entry->id, 'account_id' => Account::where('code', AccountCodes::KAS)->value('id'), 'debit' => 5000, 'credit' => 0]);

    Livewire::actingAs($this->akun)->test(BalanceSheet::class)->assertSee('Neraca tidak seimbang');
});

it('reports show the empty state when there are no entries', function () {
    foreach ([TrialBalance::class, IncomeStatement::class, BalanceSheet::class, GeneralLedger::class, Journals::class] as $component) {
        Livewire::actingAs($this->akun)->test($component)->assertSee('Belum ada data');
    }
});

it('formats report numbers as rupiah with dot thousands and links to print', function () {
    app(JournalPoster::class)->post(Carbon::parse('2026-12-10'), 'Modal', [
        ['account' => AccountCodes::BANK, 'debit' => 1234567],
        ['account' => AccountCodes::MODAL, 'credit' => 1234567],
    ]);

    Livewire::actingAs($this->akun)->test(TrialBalance::class)
        ->assertSee('Rp 1.234.567')
        ->assertSee(route('accounting.print', ['report' => 'trial-balance', 'as_of' => '2026-12-14']), false);
});

it('periods screen closes a month and shows the refusal for the running month', function () {
    app(JournalPoster::class)->post(Carbon::parse('2026-11-10'), 'Modal', [
        ['account' => AccountCodes::BANK, 'debit' => 100], ['account' => AccountCodes::MODAL, 'credit' => 100],
    ]);
    app(JournalPoster::class)->post(Carbon::parse('2026-12-10'), 'Modal', [
        ['account' => AccountCodes::BANK, 'debit' => 100], ['account' => AccountCodes::MODAL, 'credit' => 100],
    ]);

    Livewire::actingAs($this->akun)->test(Periods::class)
        ->call('close', 2026, 12)->assertSee('belum dapat ditutup')
        ->call('close', 2026, 11)->assertHasNoErrors();

    expect(app(PeriodCloser::class)->isClosed(Carbon::parse('2026-11-15')))->toBeTrue();
});

it('accounts screen refuses to deactivate a system account', function () {
    $kas = Account::where('code', AccountCodes::KAS)->first();

    Livewire::actingAs($this->akun)->test(Accounts::class)->call('toggle', $kas->id)->assertSee('Akun sistem tidak dapat dinonaktifkan.');

    expect($kas->fresh()->is_active)->toBeTrue();
});

it('accounts screen toggles a non-system account', function () {
    $account = Account::create(['code' => '5301', 'name' => 'Beban Lain', 'type' => 'expense', 'is_active' => true]);

    Livewire::actingAs($this->akun)->test(Accounts::class)->call('toggle', $account->id);
    expect($account->fresh()->is_active)->toBeFalse();

    Livewire::actingAs($this->akun)->test(Accounts::class)->call('toggle', $account->id);
    expect($account->fresh()->is_active)->toBeTrue();
});

it('revoked role gets 403 on every mutating accounting action', function () {
    $entry = app(JournalPoster::class)->post(Carbon::parse('2026-12-10'), 'Bayar listrik', [
        ['account' => AccountCodes::BEBAN_OPERASIONAL, 'debit' => 50000],
        ['account' => AccountCodes::KAS, 'credit' => 50000],
    ]);
    $account = Account::create(['code' => '5301', 'name' => 'Beban Lain', 'type' => 'expense', 'is_active' => true]);

    $user = billingUser('akuntansi');
    $accounts = Livewire::actingAs($user)->test(Accounts::class);
    $journals = Livewire::actingAs($user)->test(Journals::class);
    $periods = Livewire::actingAs($user)->test(Periods::class);
    $form = Livewire::actingAs($user)->test(JournalForm::class)->set('description', 'x')->set('lines', manualLines());
    $user->syncRoles(['farmasi']);

    $accounts->call('toggle', $account->id)->assertForbidden();
    $journals->call('reverse', $entry->id)->assertForbidden();
    $periods->call('close', 2026, 11)->assertForbidden();
    $form->call('save')->assertForbidden();

    expect($account->fresh()->is_active)->toBeTrue()
        ->and(JournalEntry::count())->toBe(1)
        ->and(app(PeriodCloser::class)->isClosed(Carbon::parse('2026-11-15')))->toBeFalse();
});

it('only admin and akuntansi reach the accounting screens', function () {
    $this->actingAs(billingUser('kasir'))->get(route('accounting.accounts'))->assertForbidden();
    $this->actingAs(billingUser('kasir'))->get(route('accounting.print', ['report' => 'trial-balance']))->assertForbidden();
    $this->actingAs($this->akun)->get(route('accounting.accounts'))->assertOk();
    $this->actingAs(billingUser('admin'))->get(route('accounting.print', ['report' => 'trial-balance']))->assertOk();

    Livewire::actingAs(billingUser('kasir'))->test(Periods::class)->assertForbidden();
    Livewire::actingAs($this->akun)->test(Periods::class)->assertOk();
});

it('navigation shows Akuntansi to akuntansi and admin', function () {
    expect(array_column(Navigation::itemsFor($this->akun), 'label'))->toContain('Akuntansi', 'Klaim BPJS')
        ->and(array_column(Navigation::itemsFor(billingUser('kasir')), 'label'))->not->toContain('Akuntansi');
});

it('manual journal form refuses a date before the latest closed month', function () {
    app(JournalPoster::class)->post(Carbon::parse('2026-11-10'), 'Modal', [
        ['account' => AccountCodes::BANK, 'debit' => 100], ['account' => AccountCodes::MODAL, 'credit' => 100],
    ]);
    app(PeriodCloser::class)->close(2026, 11, $this->akun);

    Livewire::actingAs($this->akun)->test(JournalForm::class)
        ->set('date', '2020-01-01')->set('description', 'Mundur')->set('lines', manualLines())
        ->call('save')->assertHasErrors(['date']);

    expect(JournalEntry::count())->toBe(1);
});

it('periods screen refuses an impossible month or year', function () {
    Livewire::actingAs($this->akun)->test(Periods::class)
        ->call('close', 2026, 13)->assertHasErrors(['period'])
        ->call('close', 2026, 0)->assertHasErrors(['period'])
        ->call('close', 1800, 5)->assertHasErrors(['period']);
});
