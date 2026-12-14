<?php

namespace App\Livewire\Accounting;

use App\Accounting\Reports\LedgerReports;
use App\Livewire\Concerns\ParsesReportDates;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Laba rugi')]
class IncomeStatement extends Component
{
    use ParsesReportDates;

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
        $report = $error = null;

        if ($from->greaterThan($to)) {
            $error = 'Tanggal awal tidak boleh melewati tanggal akhir.';
        } else {
            try {
                $report = $reports->incomeStatement($from, $to);
            } catch (\Throwable $e) {
                report($e);
                $error = 'Data tidak dapat dimuat. Muat ulang halaman atau coba lagi nanti.';
            }
        }

        return view('livewire.accounting.income-statement', [
            'report' => $report,
            'error' => $error,
            'from' => $from,
            'to' => $to,
            'printUrl' => route('accounting.print', ['report' => 'income-statement', 'from' => $from->toDateString(), 'to' => $to->toDateString()]),
        ]);
    }
}
