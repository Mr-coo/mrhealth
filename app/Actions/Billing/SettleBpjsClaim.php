<?php

namespace App\Actions\Billing;

use App\Accounting\AutoJournal;
use App\Models\BpjsClaimSettlement;
use App\Models\Invoice;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Records what BPJS paid for one month of claims and clears those receivables. */
class SettleBpjsClaim
{
    public function handle(Carbon $period, int $paidTotal, Carbon $paidAt, User $by): BpjsClaimSettlement
    {
        if ($paidTotal < 0) {
            throw ValidationException::withMessages(['paid_total' => 'Jumlah dibayar BPJS tidak boleh negatif.']);
        }

        $start = $period->copy()->startOfMonth();

        // BPJS pays after the service month ends, and a payment cannot lie in the future.
        if ($paidAt->copy()->startOfDay()->gt(today())) {
            throw ValidationException::withMessages(['paid_at' => 'Tanggal diterima tidak boleh di masa depan.']);
        }
        if ($paidAt->copy()->startOfDay()->lt($start)) {
            throw ValidationException::withMessages(['paid_at' => 'Tanggal diterima tidak boleh sebelum bulan pelayanan.']);
        }

        return DB::transaction(function () use ($start, $paidTotal, $paidAt, $by) {
            $invoices = Invoice::query()
                ->where('status', 'claimed')
                ->whereNull('bpjs_claim_settlement_id')
                ->where('claimed_at', '>=', $start)
                ->where('claimed_at', '<', $start->copy()->addMonth())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($invoices->isEmpty()) {
                throw ValidationException::withMessages(['period' => 'Tidak ada klaim BPJS periode '.$start->format('m/Y').' yang belum diselesaikan.']);
            }

            $claimed = (int) $invoices->sum('total');

            $settlement = BpjsClaimSettlement::create([
                'period' => $start->toDateString(),
                'claimed_total' => $claimed,
                'paid_total' => $paidTotal,
                'paid_at' => $paidAt->toDateString(),
                'difference' => $claimed - $paidTotal,
                'settled_by' => $by->id,
            ]);

            Invoice::whereIn('id', $invoices->modelKeys())->update(['bpjs_claim_settlement_id' => $settlement->id]);

            app(AutoJournal::class)->forClaimSettlement($settlement);

            return $settlement;
        }, attempts: 3);
    }
}
