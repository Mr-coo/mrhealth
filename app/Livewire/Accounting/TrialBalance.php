<?php

namespace App\Livewire\Accounting;

use App\Accounting\Reports\LedgerReports;
use App\Livewire\Concerns\ParsesReportDates;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Neraca saldo')]
class TrialBalance extends Component
{
    use ParsesReportDates;

    #[Url]
    public string $as_of = '';

    public function mount(): void
    {
        $this->authorizeAccounting();
        $this->as_of = $this->as_of ?: today()->toDateString();
    }

    public function render(LedgerReports $reports)
    {
        $asOf = $this->dateOr($this->as_of, today());
        $report = $error = null;

        try {
            $report = $reports->trialBalance($asOf);
        } catch (\Throwable $e) {
            report($e);
            $error = 'Data tidak dapat dimuat. Muat ulang halaman atau coba lagi nanti.';
        }

        return view('livewire.accounting.trial-balance', [
            'report' => $report,
            'error' => $error,
            'asOf' => $asOf,
            'printUrl' => route('accounting.print', ['report' => 'trial-balance', 'as_of' => $asOf->toDateString()]),
        ]);
    }
}
