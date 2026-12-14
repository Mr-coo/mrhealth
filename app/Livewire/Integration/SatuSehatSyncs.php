<?php

namespace App\Livewire\Integration;

use App\Enums\SyncStatus;
use App\Jobs\SyncVisitToSatuSehat;
use App\Livewire\Concerns\LoadsPage;
use App\Models\SatuSehatSync;
use App\Models\Visit;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Sinkronisasi SatuSehat')]
class SatuSehatSyncs extends Component
{
    use LoadsPage;
    use WithPagination;

    public bool $onlyFailed = false;

    private function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
    }

    public function mount(): void
    {
        $this->authorizeAdmin();
    }

    public function updatedOnlyFailed(): void
    {
        $this->resetPage();
    }

    /** Queue the visit again. The job removes the visit's earlier unsuccessful rows itself. */
    public function retry(int $visitId): void
    {
        $this->authorizeAdmin();

        $rows = SatuSehatSync::where('visit_id', $visitId);
        // A visit that is already synced would only be skipped; a visit with no rows has nothing to retry.
        if (! $rows->clone()->exists() || $rows->clone()->where('status', SyncStatus::Success)->exists()) {
            return;
        }

        SyncVisitToSatuSehat::dispatch(Visit::findOrFail($visitId));
        session()->flash('status', 'Sinkronisasi dijadwalkan ulang. Muat ulang halaman untuk melihat hasilnya.');
    }

    public function render()
    {
        [$visits, $error] = $this->loadPage(fn () => Visit::query()
            ->whereHas('satusehatSyncs')
            ->when($this->onlyFailed, fn ($q) => $q->whereHas('satusehatSyncs', fn ($s) => $s->where('status', SyncStatus::Failed)))
            ->with(['patient:id,name', 'satusehatSyncs:id,visit_id,resource_type,local_ref,remote_id,status,response,attempts'])
            ->orderByDesc(SatuSehatSync::select('updated_at')->whereColumn('visit_id', 'visits.id')->latest('updated_at')->limit(1))
            ->paginate(15));

        return view('livewire.integration.satusehat-syncs', ['visits' => $visits, 'error' => $error]);
    }
}
