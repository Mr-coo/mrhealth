<?php

namespace App\Livewire\Accounting;

use App\Accounting\AccountCodes;
use App\Accounting\Reports\LedgerReports;
use App\Livewire\Concerns\ParsesReportDates;
use App\Livewire\Concerns\RunsActions;
use App\Models\Account;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Akun')]
class Accounts extends Component
{
    use ParsesReportDates;
    use RunsActions;

    /** @return array<int, string> codes the automatic journals post to */
    public static function systemCodes(): array
    {
        return array_values((new \ReflectionClass(AccountCodes::class))->getConstants());
    }

    public function mount(): void
    {
        $this->authorizeAccounting();
    }

    /** Accounts are never deleted and their code and type never change; only availability does. */
    public function toggle(int $id): void
    {
        $this->authorizeAccounting();

        $account = Account::findOrFail($id);

        $this->attempt(function () use ($account) {
            // Automatic journals post to these accounts; deactivating one would break billing and pharmacy.
            if ($account->is_active && in_array($account->code, self::systemCodes(), true)) {
                throw ValidationException::withMessages(['account' => 'Akun sistem tidak dapat dinonaktifkan.']);
            }
            $account->update(['is_active' => ! $account->is_active]);
        }, 'account');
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

        return view('livewire.accounting.accounts', ['accounts' => $accounts, 'balances' => $balances, 'error' => $error, 'systemCodes' => self::systemCodes()]);
    }
}
