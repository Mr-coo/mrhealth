<?php

namespace App\Livewire;

use App\Accounting\Reports\LedgerReports;
use App\Enums\SyncStatus;
use App\Enums\VisitStatus;
use App\Models\Diagnosis;
use App\Models\Medicine;
use App\Models\Practitioner;
use App\Models\Prescription;
use App\Models\SatuSehatSync;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Dasbor')]
class Dashboard extends Component
{
    public function render()
    {
        $user = auth()->user();
        $data = [
            'error' => null,
            'queue' => [],
            // Role sections stay null for roles that do not see them, so an empty result (0) is distinguishable.
            'failedSyncs' => null, 'revenue' => null, 'diagnoses' => null,
            'waitingPayment' => null, 'pendingPrescriptions' => null, 'lowStock' => null, 'worklist' => null,
            'canOpenQueue' => $user->hasAnyRole(['admin', 'pendaftaran', 'dokter', 'perawat']),
        ];

        try {
            $data['queue'] = $this->queueByPoli();

            if ($user->hasRole('admin')) {
                $data['failedSyncs'] = SatuSehatSync::where('status', SyncStatus::Failed->value)->distinct()->count('visit_id');
                $data['diagnoses'] = $this->topDiagnoses();
            }

            if ($user->hasAnyRole(['admin', 'akuntansi'])) {
                $data['revenue'] = app(LedgerReports::class)
                    ->incomeStatement(now()->startOfMonth(), now()->endOfMonth())['total_revenue'];
            }

            if ($user->hasRole('kasir')) {
                // Same list as the cashier queue's "Menunggu pembayaran".
                $data['waitingPayment'] = Visit::where('status', VisitStatus::SelesaiPeriksa->value)->count();
            }

            if ($user->hasRole('farmasi')) {
                // Same rules as the pharmacy queue.
                $data['pendingPrescriptions'] = Prescription::query()
                    ->where('status', 'pending')
                    ->whereHas('items')
                    ->whereHas('visit', fn ($q) => $q->where('status', VisitStatus::Farmasi->value))
                    ->count();
                // Same test as Medicine::isLow(), done in SQL to avoid loading every medicine.
                $data['lowStock'] = Medicine::whereColumn('stock', '<=', 'min_stock')->count();
            }

            if ($user->hasAnyRole(['dokter', 'perawat'])) {
                $data['worklist'] = $this->worklistCount();
            }
        } catch (\Throwable $e) {
            report($e);
            $data['error'] = 'Data tidak dapat dimuat. Muat ulang halaman atau coba lagi nanti.';
        }

        return view('livewire.dashboard', $data);
    }

    /** One grouped query for today's visits, shaped as poli rows with a count per status. */
    private function queueByPoli(): array
    {
        $rows = Visit::query()
            ->join('polis', 'polis.id', '=', 'visits.poli_id')
            ->whereDate('visits.visit_date', today())
            ->groupBy('polis.name', 'visits.status')
            ->orderBy('polis.name')
            ->get(['polis.name as poli', 'visits.status', DB::raw('count(*) as total')]);

        return $rows->groupBy('poli')->map(function ($group, $poli) {
            $statuses = [];
            foreach ($group as $row) {
                $status = $row->status instanceof VisitStatus ? $row->status : VisitStatus::from($row->status);
                $statuses[$status->label()] = (int) $row->total;
            }

            return ['poli' => $poli, 'total' => array_sum($statuses), 'statuses' => $statuses];
        })->values()->all();
    }

    private function topDiagnoses(): array
    {
        return Diagnosis::query()
            ->join('visits', 'visits.id', '=', 'diagnoses.visit_id')
            ->leftJoin('icd10s', 'icd10s.code', '=', 'diagnoses.icd10_code')
            ->whereBetween('visits.visit_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
            ->where('visits.status', '!=', VisitStatus::Batal->value)
            ->groupBy('diagnoses.icd10_code', 'icd10s.name')
            ->orderByRaw('count(*) desc')
            ->orderBy('diagnoses.icd10_code')
            ->limit(5)
            ->get(['diagnoses.icd10_code as code', 'icd10s.name as name', DB::raw('count(*) as total')])
            ->map(fn ($r) => ['code' => $r->code, 'name' => $r->name ?? $r->code, 'total' => (int) $r->total])
            ->all();
    }

    /** Same rules as the exam worklist: a dokter counts only their own patients. */
    private function worklistCount(): int
    {
        $user = auth()->user();
        $query = Visit::query()
            ->whereDate('visit_date', today())
            ->whereIn('status', [VisitStatus::Terdaftar->value, VisitStatus::Diperiksa->value]);

        if (! $user->hasRole('perawat')) {
            $query->whereIn('practitioner_id', Practitioner::query()->where('user_id', $user->id)->select('id'));
        }

        return $query->count();
    }
}
