<?php

namespace App\Livewire\Accounting;

use App\Accounting\Reports\LedgerReports;
use App\Livewire\Concerns\ParsesReportDates;
use App\Models\Account;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Akun')]
class Accounts extends Component
{
    use ParsesReportDates;

    public function mount(): void
    {
        $this->authorizeAccounting();
    }

    /** Accounts are never deleted and their code and type never change; only availability does. */
    public function toggle(int $id): void
    {
        $this->authorizeAccounting();

        $account = Account::findOrFail($id);
        $account->update(['is_active' => ! $account->is_active]);
    }

    public function render(LedgerReports $reports)
    {
        $accounts = collect();
        $balances = [];
        $error = null;

        try {
            $accounts = Account::orderBy('code')->get();
            $balances = $reports->currentBalances();
        } catch (\Throwable $e) {
            report($e);
            $error = 'Data tidak dapat dimuat. Muat ulang halaman atau coba lagi nanti.';
        }

        return view('livewire.accounting.accounts', compact('accounts', 'balances', 'error'));
    }
}
