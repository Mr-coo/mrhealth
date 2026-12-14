<?php

namespace App\Livewire\Cashier;

use App\Actions\Billing\BuildInvoice;
use App\Enums\VisitStatus;
use App\Livewire\Concerns\RunsActions;
use App\Models\Invoice;
use App\Models\Visit;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Kasir')]
class Queue extends Component
{
    use RunsActions;

    public string $search = '';

    private function authorizeCashier(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'kasir']), 403);
    }

    public function mount(): void
    {
        $this->authorizeCashier();
    }

    public function openInvoice(int $visitId): void
    {
        $this->authorizeCashier();

        $invoice = null;
        $ok = $this->attempt(function () use ($visitId, &$invoice) {
            $invoice = (new BuildInvoice)->handle(Visit::findOrFail($visitId));
        }, 'visit');

        if ($ok) {
            $this->redirectRoute('cashier.invoice', $invoice);
        }
    }

    public function render()
    {
        $error = null;
        $waiting = collect();
        $invoices = collect();

        try {
            $waiting = Visit::query()
                ->where('status', VisitStatus::SelesaiPeriksa->value)
                ->with(['patient', 'poli', 'invoice'])
                ->orderBy('visit_date')->orderBy('id')
                ->get();

            $term = trim($this->search);
            $invoices = Invoice::query()
                ->with('visit.patient')
                ->when($term !== '', fn ($q) => $q->where(fn ($q) => $q
                    ->where('number', 'like', "%{$term}%")
                    ->orWhereHas('visit.patient', fn ($p) => $p->where('name', 'like', "%{$term}%"))))
                ->latest('id')
                ->limit(15)
                ->get();
        } catch (\Throwable $e) {
            report($e);
            $error = 'Data tidak dapat dimuat. Muat ulang halaman atau coba lagi nanti.';
        }

        return view('livewire.cashier.queue', ['waiting' => $waiting, 'invoices' => $invoices, 'error' => $error]);
    }
}
