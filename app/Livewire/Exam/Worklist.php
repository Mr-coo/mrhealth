<?php

namespace App\Livewire\Exam;

use App\Enums\VisitStatus;
use App\Models\Practitioner;
use App\Models\Visit;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Pemeriksaan')]
class Worklist extends Component
{
    public function mount(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'dokter', 'perawat']), 403);
    }

    public function render()
    {
        $error = null;
        $visits = collect();

        try {
            $user = auth()->user();
            $query = Visit::query()
                ->with(['patient', 'poli', 'practitioner'])
                ->whereDate('visit_date', today())
                ->whereIn('status', [VisitStatus::Terdaftar->value, VisitStatus::Diperiksa->value])
                ->orderBy('queue_number');

            // A dokter only sees their own patients; perawat and admin see everyone.
            if (! $user->hasAnyRole(['admin', 'perawat'])) {
                $query->whereIn('practitioner_id', Practitioner::query()->where('user_id', $user->id)->select('id'));
            }

            $visits = $query->get();
        } catch (\Throwable $e) {
            report($e);
            $error = 'Data tidak dapat dimuat. Muat ulang halaman atau coba lagi nanti.';
        }

        return view('livewire.exam.worklist', ['visits' => $visits, 'error' => $error]);
    }
}
