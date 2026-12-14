<?php

namespace App\Livewire\Accounting;

use App\Accounting\AccountCodes;
use App\Accounting\Reports\LedgerReports;
use App\Livewire\Concerns\ParsesReportDates;
use App\Models\Account;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Buku besar')]
class GeneralLedger extends Component
{
    use ParsesReportDates;

    #[Url]
    public string $account = AccountCodes::KAS;

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(): void
    {
        $this->authorizeAccounting();
        $this->from = $this->from ?: today()->startOfMonth()->toDateString();
        $this->to = $this->to ?: today()->toDateString();
    }

    public function render(LedgerReports $reports)
    {
        $from = $this->dateOr($this->from, today()->startOfMonth());
        $to = $this->dateOr($this->to, today());
        $accounts = Account::orderBy('code')->get(['code', 'name']);
        $selected = $accounts->firstWhere('code', $this->account);
        $report = $error = null;

        if (! $selected) {
            $error = 'Akun tidak ditemukan.';
        } elseif ($from->greaterThan($to)) {
            $error = 'Tanggal awal tidak boleh melewati tanggal akhir.';
        } else {
            try {
                $report = $reports->generalLedger($selected->code, $from, $to);
            } catch (\Throwable $e) {
                report($e);
                $error = 'Data tidak dapat dimuat. Muat ulang halaman atau coba lagi nanti.';
            }
        }

        return view('livewire.accounting.general-ledger', [
            'report' => $report,
            'error' => $error,
            'accounts' => $accounts,
            'selected' => $selected,
            'printUrl' => route('accounting.print', ['report' => 'ledger', 'account' => $this->account, 'from' => $from->toDateString(), 'to' => $to->toDateString()]),
        ]);
    }
}
