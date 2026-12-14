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

    /** The registration desk cancels only visits that have not reached the exam room; later stages cancel at the cashier. */
    private function authorizeCancel(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'pendaftaran']), 403);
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

        // The action re-checks the status under lock, so a visit that moved on meanwhile is refused.
        $ok = $this->attempt(
            fn () => (new CancelVisit)->handle($visit, $this->reason, auth()->user(), allowedStatuses: [VisitStatus::Terdaftar]),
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

        try {
            $groups = Visit::query()
                ->with(['patient', 'poli', 'practitioner'])
                ->whereDate('visit_date', today())
                ->orderBy('queue_number')
                ->get()
                ->groupBy(fn (Visit $v) => $v->poli->name);
        } catch (\Throwable $e) {
            report($e);
            $error = 'Data tidak dapat dimuat. Muat ulang halaman atau coba lagi nanti.';
        }

        return view('livewire.registration.queue', [
            'groups' => $groups->sortKeys(),
            'error' => $error,
            'canCancel' => auth()->user()->hasAnyRole(['admin', 'pendaftaran']),
        ]);
    }
}
