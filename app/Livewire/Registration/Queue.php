<?php

namespace App\Livewire\Registration;

use App\Models\Visit;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Antrean hari ini')]
class Queue extends Component
{
    public function mount(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'pendaftaran', 'dokter', 'perawat']), 403);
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

        return view('livewire.registration.queue', ['groups' => $groups->sortKeys(), 'error' => $error]);
    }
}
