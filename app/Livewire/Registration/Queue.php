<?php

namespace App\Livewire\Registration;

use App\Actions\Clinic\CancelVisit;
use App\Enums\VisitStatus;
use App\Livewire\Concerns\RunsActions;
use App\Models\Visit;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Antrean hari ini')]
class Queue extends Component
{
    use RunsActions;

    /** Visit whose cancel form is open. */
    public ?int $cancellingId = null;

    public string $reason = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'pendaftaran', 'dokter', 'perawat']), 403);
    }

    /** The registration desk cancels only visits that have not reached the exam room; admin can also clear stuck ones. */
    private function authorizeCancel(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'pendaftaran']), 403);
    }

    /** @return array<int, VisitStatus> */
    private function cancellableStatuses(): array
    {
        return auth()->user()->hasRole('admin')
            ? [VisitStatus::Terdaftar, VisitStatus::Diperiksa, VisitStatus::Farmasi, VisitStatus::SelesaiPeriksa]
            : [VisitStatus::Terdaftar];
    }

    public function startCancel(int $visitId): void
    {
        $this->authorizeCancel();
        $this->resetErrorBag();
        $this->reason = '';
        $this->cancellingId = $visitId;
    }

    public function stopCancel(): void
    {
        $this->resetErrorBag();
        $this->reset('cancellingId', 'reason');
    }

    public function cancel(): void
    {
        $this->authorizeCancel();

        $visit = Visit::findOrFail($this->cancellingId);

        // A visit with an invoice is cancelled at the cashier, where the invoice and payment are handled.
        if ($visit->invoice()->exists()) {
            $this->addError('visit', 'Kunjungan ini sudah memiliki tagihan. Batalkan dari halaman kasir.');

            return;
        }

        // The action re-checks the status under lock, so a visit that moved on meanwhile is refused.
        $ok = $this->attempt(
            fn () => (new CancelVisit)->handle($visit, $this->reason, auth()->user(), allowedStatuses: $this->cancellableStatuses()),
            'reason',
        );

        if ($ok) {
            session()->flash('status', "Kunjungan {$visit->queue_code} dibatalkan.");
            $this->reset('cancellingId', 'reason');
        }
    }

    public function render()
    {
        $error = null;
        $groups = collect();
        $earlier = collect();
        $isAdmin = auth()->user()->hasRole('admin');

        try {
            $groups = Visit::query()
                ->with(['patient', 'poli', 'practitioner'])
                ->whereDate('visit_date', today())
                ->orderBy('queue_number')
                ->get()
                ->groupBy(fn (Visit $v) => $v->poli->name);

            // Visits left unfinished on earlier days (R17 active visits), so admin can close them out.
            if ($isAdmin) {
                $earlier = Visit::query()
                    ->with(['patient', 'poli', 'invoice'])
                    ->whereDate('visit_date', '<', today())
                    ->whereNotIn('status', array_map(fn (VisitStatus $s) => $s->value, VisitStatus::closed()))
                    ->orderBy('visit_date')->orderBy('queue_number')
                    ->get();
            }
        } catch (\Throwable $e) {
            report($e);
            $error = 'Data tidak dapat dimuat. Muat ulang halaman atau coba lagi nanti.';
        }

        return view('livewire.registration.queue', [
            'groups' => $groups->sortKeys(),
            'error' => $error,
            'earlier' => $earlier,
            'canCancel' => auth()->user()->hasAnyRole(['admin', 'pendaftaran']),
            'cancellable' => $this->cancellableStatuses(),
        ]);
    }
}
