<?php

namespace App\Livewire\Cashier;

use App\Actions\Billing\SettleBpjsClaim;
use App\Livewire\Concerns\RunsActions;
use App\Models\BpjsClaimSettlement;
use App\Models\Invoice;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Klaim BPJS')]
class BpjsSettlements extends Component
{
    use RunsActions;

    public string $period = '';

    public string $paid_total = '';

    public string $paid_at = '';

    private function authorizeSettlement(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'kasir', 'akuntansi']), 403);
    }

    public function mount(): void
    {
        $this->authorizeSettlement();
        $this->period = now()->subMonthNoOverflow()->format('Y-m'); // BPJS pays last month's claims
        $this->paid_at = today()->toDateString();
    }

    public function settle(): void
    {
        $this->authorizeSettlement();

        $periodStart = preg_match('/^\d{4}-\d{2}$/', $this->period) ? $this->period.'-01' : null;

        $this->validate([
            'period' => ['required', 'date_format:Y-m'],
            'paid_total' => ['required', 'integer', 'min:0'],
            'paid_at' => array_filter(['required', 'date', 'before_or_equal:today', $periodStart ? 'after_or_equal:'.$periodStart : null]),
        ], [
            'period.required' => 'Periode klaim wajib diisi.',
            'period.date_format' => 'Periode klaim tidak valid.',
            'paid_total.required' => 'Jumlah dibayar BPJS wajib diisi.',
            'paid_total.integer' => 'Jumlah dibayar harus berupa bilangan bulat rupiah.',
            'paid_total.min' => 'Jumlah dibayar tidak boleh negatif.',
            'paid_at.required' => 'Tanggal pembayaran wajib diisi.',
            'paid_at.date' => 'Tanggal pembayaran tidak valid.',
            'paid_at.before_or_equal' => 'Tanggal diterima tidak boleh di masa depan.',
            'paid_at.after_or_equal' => 'Tanggal diterima tidak boleh sebelum bulan pelayanan.',
        ]);

        $ok = $this->attempt(fn () => (new SettleBpjsClaim)->handle(
            Carbon::createFromFormat('Y-m-d', $this->period.'-01')->startOfDay(),
            (int) $this->paid_total,
            Carbon::parse($this->paid_at),
            auth()->user(),
        ), 'period');

        if ($ok) {
            $this->reset('paid_total');
            session()->flash('status', 'Pelunasan klaim dicatat dan piutang BPJS ditutup.');
        }
    }

    public function render()
    {
        $error = null;
        $pending = collect();
        $settlements = collect();

        try {
            // Claimed but unpaid receivables, grouped per claim month.
            $pending = Invoice::query()
                ->where('status', 'claimed')
                ->whereNull('bpjs_claim_settlement_id')
                ->orderBy('claimed_at')
                ->get(['id', 'total', 'claimed_at'])
                ->groupBy(fn ($i) => $i->claimed_at->format('Y-m'))
                ->map(fn ($group, $month) => [
                    'month' => Carbon::createFromFormat('Y-m-d', $month.'-01'),
                    'count' => $group->count(),
                    'total' => (int) $group->sum('total'),
                ])
                ->values();

            $settlements = BpjsClaimSettlement::query()->withCount('invoices')->latest('id')->limit(12)->get();
        } catch (\Throwable $e) {
            report($e);
            $error = 'Data tidak dapat dimuat. Muat ulang halaman atau coba lagi nanti.';
        }

        return view('livewire.cashier.bpjs-settlements', ['pending' => $pending, 'settlements' => $settlements, 'error' => $error]);
    }
}
