<?php

namespace App\Livewire\Pharmacy;

use App\Actions\Pharmacy\DeclinePrescription;
use App\Actions\Pharmacy\DispensePrescription;
use App\Enums\VisitStatus;
use App\Livewire\Concerns\RunsActions;
use App\Models\Prescription;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Farmasi')]
class Queue extends Component
{
    use RunsActions;

    /** Prescription whose "obat tidak diambil" form is open. */
    public ?int $decliningId = null;

    public string $declineReason = '';

    private function authorizePharmacy(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'farmasi']), 403);
    }

    public function mount(): void
    {
        $this->authorizePharmacy();
    }

    public function dispense(int $id): void
    {
        $this->authorizePharmacy();

        // Rule failures (not enough stock, already dispensed, journal refused) surface on the page.
        if ($this->attempt(fn () => (new DispensePrescription)->handle(Prescription::findOrFail($id), auth()->user()), 'prescription')) {
            session()->flash('status', 'Obat diserahkan dan stok diperbarui.');
        }
    }

    public function startDecline(int $id): void
    {
        $this->authorizePharmacy();
        $this->resetErrorBag();
        $this->declineReason = '';
        $this->decliningId = $id;
    }

    public function stopDecline(): void
    {
        $this->resetErrorBag();
        $this->reset('decliningId', 'declineReason');
    }

    public function decline(): void
    {
        $this->authorizePharmacy();

        $this->resetErrorBag();
        $rx = Prescription::findOrFail($this->decliningId);

        if ($this->attempt(fn () => (new DeclinePrescription)->handle($rx, $this->declineReason, auth()->user()), 'prescription')) {
            session()->flash('status', 'Resep ditandai tidak diambil. Kunjungan dilanjutkan ke kasir tanpa obat.');
            $this->reset('decliningId', 'declineReason');
        }
    }

    public function render()
    {
        $error = null;
        $prescriptions = collect();

        try {
            $prescriptions = Prescription::query()
                ->where('status', 'pending')
                ->whereHas('items')
                ->whereHas('visit', fn ($q) => $q->where('status', VisitStatus::Farmasi->value))
                ->with(['visit.patient', 'visit.poli', 'items.medicine'])
                ->orderBy('id')
                ->get();
        } catch (\Throwable $e) {
            report($e);
            $error = 'Data tidak dapat dimuat. Muat ulang halaman atau coba lagi nanti.';
        }

        return view('livewire.pharmacy.queue', ['prescriptions' => $prescriptions, 'error' => $error]);
    }
}
