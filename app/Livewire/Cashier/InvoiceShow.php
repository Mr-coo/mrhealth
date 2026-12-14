<?php

namespace App\Livewire\Cashier;

use App\Actions\Billing\CloseBpjsInvoice;
use App\Actions\Billing\PayInvoice;
use App\Actions\Clinic\CancelVisit;
use App\Livewire\Concerns\RunsActions;
use App\Models\Invoice;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Tagihan')]
class InvoiceShow extends Component
{
    use RunsActions;

    public Invoice $invoice;

    public string $method = 'cash';

    public string $reason = '';

    private function authorizeCashier(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'kasir']), 403);
    }

    public function mount(Invoice $invoice): void
    {
        $this->authorizeCashier();
        $this->invoice = $invoice;
    }

    public function pay(): void
    {
        $this->authorizeCashier();

        if ($this->attempt(fn () => (new PayInvoice)->handle($this->invoice, $this->method, auth()->user()), 'invoice')) {
            session()->flash('status', 'Pembayaran dicatat. Kunjungan selesai.');
        }
    }

    public function closeBpjs(): void
    {
        $this->authorizeCashier();

        if ($this->attempt(fn () => (new CloseBpjsInvoice)->handle($this->invoice, auth()->user()), 'invoice')) {
            session()->flash('status', 'Tagihan ditutup sebagai klaim BPJS.');
        }
    }

    public function cancelVisit(): void
    {
        $this->authorizeCashier();

        if ($this->attempt(fn () => (new CancelVisit)->handle($this->invoice->visit, $this->reason, auth()->user()), 'visit')) {
            $this->reset('reason');
            session()->flash('status', 'Kunjungan dibatalkan. Jurnal dibalik dan stok obat dikembalikan.');
        }
    }

    public function render()
    {
        $error = null;

        try {
            $this->invoice->refresh()->load(['items', 'payment.receiver', 'visit.patient', 'visit.poli', 'visit.practitioner', 'settlement']);

            // The page header reads these; a missing row is a load failure, not a 500.
            $visit = $this->invoice->visit;
            if (! $visit?->patient || ! $visit->poli || ! $visit->practitioner) {
                throw new \RuntimeException("Invoice {$this->invoice->id} has an incomplete visit.");
            }
        } catch (\Throwable $e) {
            report($e);
            $error = 'Tagihan tidak dapat dimuat. Muat ulang halaman atau coba lagi nanti.';
        }

        return view('livewire.cashier.invoice-show', ['error' => $error]);
    }
}
