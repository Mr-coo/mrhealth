<?php

namespace App\Accounting\Reports;

use App\Enums\AccountType;
use App\Models\Account;
use App\Models\JournalLine;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Read-only report queries over posted journal lines. Screens only format what comes back.
 * All amounts are whole rupiah (int).
 */
class LedgerReports
{
    /**
     * @return array{opening: int, rows: list<array{date: string, number: string, description: string, debit: int, credit: int, balance: int}>, closing: int}
     */
    public function generalLedger(string $accountCode, Carbon $from, Carbon $to): array
    {
        $account = Account::where('code', $accountCode)->firstOrFail();
        $sign = $account->type->normalBalance() === 'debit' ? 1 : -1;

        $opening = $sign * (int) JournalLine::where('account_id', $account->id)
            ->whereHas('entry', fn ($q) => $q->where('date', '<', $from->toDateString()))
            ->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) as net')->value('net');

        $lines = JournalLine::query()
            ->where('journal_lines.account_id', $account->id)
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->whereBetween('journal_entries.date', [$from->toDateString(), $to->toDateString()])
            ->orderBy('journal_entries.date')->orderBy('journal_entries.id')->orderBy('journal_lines.id')
            ->get(['journal_entries.date', 'journal_entries.number', 'journal_entries.description', 'journal_lines.debit', 'journal_lines.credit']);

        $balance = $opening;
        $rows = [];
        foreach ($lines as $line) {
            $balance += $sign * ((int) $line->debit - (int) $line->credit);
            $rows[] = [
                'date' => Carbon::parse($line->date)->toDateString(),
                'number' => $line->number,
                'description' => $line->description,
                'debit' => (int) $line->debit,
                'credit' => (int) $line->credit,
                'balance' => $balance,
            ];
        }

        return ['opening' => $opening, 'rows' => $rows, 'closing' => $balance];
    }

    /**
     * @return array{rows: list<array{code: string, name: string, debit: int, credit: int}>, total_debit: int, total_credit: int}
     */
    public function trialBalance(Carbon $asOf): array
    {
        $rows = [];
        foreach ($this->netByAccount(null, $asOf) as $account) {
            $rows[] = [
                'code' => $account->code,
                'name' => $account->name,
                'debit' => max($account->net, 0),
                'credit' => max(-$account->net, 0),
            ];
        }

        return [
            'rows' => $rows,
            'total_debit' => array_sum(array_column($rows, 'debit')),
            'total_credit' => array_sum(array_column($rows, 'credit')),
        ];
    }

    /**
     * @return array{revenue: list<array{code: string, name: string, amount: int}>, expense: list<array{code: string, name: string, amount: int}>, total_revenue: int, total_expense: int, net_income: int}
     */
    public function incomeStatement(Carbon $from, Carbon $to): array
    {
        $accounts = $this->netByAccount($from, $to);
        $revenue = $this->amounts($accounts, AccountType::Revenue);
        $expense = $this->amounts($accounts, AccountType::Expense);
        $totalRevenue = array_sum(array_column($revenue, 'amount'));
        $totalExpense = array_sum(array_column($expense, 'amount'));

        return [
            'revenue' => $revenue,
            'expense' => $expense,
            'total_revenue' => $totalRevenue,
            'total_expense' => $totalExpense,
            'net_income' => $totalRevenue - $totalExpense,
        ];
    }

    /**
     * Current earnings (all revenue minus expense up to the date) appear as an equity line,
     * since this ledger has no year-end closing entry.
     *
     * @return array{assets: list<array{code: string, name: string, amount: int}>, liabilities: list<array{code: string, name: string, amount: int}>, equity: list<array{code: string, name: string, amount: int}>, current_earnings: int, total_assets: int, total_liabilities_equity: int, balanced: bool}
     */
    public function balanceSheet(Carbon $asOf): array
    {
        $accounts = $this->netByAccount(null, $asOf);
        $assets = $this->amounts($accounts, AccountType::Asset);
        $liabilities = $this->amounts($accounts, AccountType::Liability);
        $equity = $this->amounts($accounts, AccountType::Equity);
        $earnings = array_sum(array_column($this->amounts($accounts, AccountType::Revenue), 'amount'))
            - array_sum(array_column($this->amounts($accounts, AccountType::Expense), 'amount'));

        $totalAssets = array_sum(array_column($assets, 'amount'));
        $totalRight = array_sum(array_column($liabilities, 'amount')) + array_sum(array_column($equity, 'amount')) + $earnings;

        return [
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'current_earnings' => $earnings,
            'total_assets' => $totalAssets,
            'total_liabilities_equity' => $totalRight,
            'balanced' => $totalAssets === $totalRight,
        ];
    }

    /**
     * Current balance of every account in its normal direction, keyed by account id (accounts screen).
     *
     * @return array<int, int>
     */
    public function currentBalances(): array
    {
        $balances = [];
        foreach ($this->netByAccount(null, Carbon::create(9999, 12, 31)) as $account) {
            $balances[$account->id] = $account->type->normalBalance() === 'debit' ? $account->net : -$account->net;
        }

        return $balances;
    }

    /**
     * Net (debit minus credit) per account that has lines in the date window, ordered by code.
     *
     * @return Collection<int, Account>  each with an int ->net
     */
    private function netByAccount(?Carbon $from, Carbon $to): Collection
    {
        $net = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.date', '<=', $to->toDateString())
            ->when($from, fn ($q) => $q->where('journal_entries.date', '>=', $from->toDateString()))
            ->groupBy('journal_lines.account_id')
            ->selectRaw('journal_lines.account_id as account_id, SUM(journal_lines.debit) - SUM(journal_lines.credit) as net')
            ->pluck('net', 'account_id');

        return Account::whereIn('id', $net->keys())->orderBy('code')->get()
            ->each(fn (Account $a) => $a->net = (int) $net[$a->id]);
    }

    /** Balances of one account type in that type's normal direction. */
    private function amounts(Collection $accounts, AccountType $type): array
    {
        return $accounts->filter(fn (Account $a) => $a->type === $type)
            ->map(fn (Account $a) => [
                'code' => $a->code,
                'name' => $a->name,
                'amount' => $type->normalBalance() === 'debit' ? $a->net : -$a->net,
            ])->values()->all();
    }
}
