<?php

namespace App\Accounting;

use App\Accounting\AccountCodes as C;
use App\Models\BpjsClaimSettlement;
use App\Models\Invoice;
use App\Models\JournalEntry;
use App\Models\Payment;
use App\Models\Prescription;
use App\Models\Purchase;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Journals posted automatically by business documents. Each one carries a source key,
 * so calling a method twice for the same document posts once. The entry is dated on the
 * document date, or today when that month is already closed.
 */
class AutoJournal
{
    private const REVENUE = ['service' => C::PENDAPATAN_JASA, 'medicine' => C::PENDAPATAN_OBAT, 'admin' => C::PENDAPATAN_ADMIN];

    public function __construct(private JournalPoster $poster) {}

    public function forPayment(Payment $payment): ?JournalEntry
    {
        $invoice = $payment->invoice;
        $debit = $payment->method === 'transfer' ? C::BANK : C::KAS;

        return $this->post($payment->paid_at, "Pembayaran {$invoice->number}", [
            ['account' => $debit, 'debit' => $payment->amount],
            ...$this->revenueLines($invoice),
        ], $payment, 'payment:'.$payment->id);
    }

    public function forBpjsInvoice(Invoice $invoice): ?JournalEntry
    {
        return $this->post($invoice->claimed_at, "Piutang klaim BPJS {$invoice->number}", [
            ['account' => C::PIUTANG_BPJS, 'debit' => $invoice->total],
            ...$this->revenueLines($invoice),
        ], $invoice, 'bpjs-invoice:'.$invoice->id);
    }

    public function forDispense(Prescription $rx): ?JournalEntry
    {
        $cost = (int) $rx->items()->get()->sum(fn ($i) => $i->quantity * $i->unit_cost);

        return $this->post($rx->dispensed_at, "Harga pokok obat resep #{$rx->id}", [
            ['account' => C::HPP_OBAT, 'debit' => $cost],
            ['account' => C::PERSEDIAAN_OBAT, 'credit' => $cost],
        ], $rx, 'dispense:'.$rx->id);
    }

    public function forPurchase(Purchase $purchase): ?JournalEntry
    {
        $credit = $purchase->payment === 'credit' ? C::HUTANG_USAHA : C::KAS;

        return $this->post($purchase->purchased_at, "Pembelian obat dari {$purchase->supplier}", [
            ['account' => C::PERSEDIAAN_OBAT, 'debit' => $purchase->total],
            ['account' => $credit, 'credit' => $purchase->total],
        ], $purchase, 'purchase:'.$purchase->id);
    }

    public function forClaimSettlement(BpjsClaimSettlement $s): ?JournalEntry
    {
        // difference = claimed - paid: an underpayment is a loss (debit), an overpayment a gain (credit).
        return $this->post($s->paid_at, 'Pelunasan klaim BPJS periode '.$s->period->format('m/Y'), [
            ['account' => C::BANK, 'debit' => $s->paid_total],
            ['account' => C::SELISIH_KLAIM_BPJS, 'debit' => max($s->difference, 0), 'credit' => max(-$s->difference, 0)],
            ['account' => C::PIUTANG_BPJS, 'credit' => $s->claimed_total],
        ], $s, 'bpjs-settlement:'.$s->id);
    }

    /** One credit line per revenue kind on the invoice. */
    private function revenueLines(Invoice $invoice): array
    {
        $totals = $invoice->items()->get()->groupBy('kind')->map(fn ($items) => (int) $items->sum('amount'));

        return collect(self::REVENUE)
            ->map(fn ($account, $kind) => ['account' => $account, 'credit' => $totals[$kind] ?? 0])
            ->values()->all();
    }

    /** Drops zero lines (e.g. a free admin fee or a full claim payment); nothing is posted for a zero document. */
    private function post(Carbon $documentDate, string $description, array $lines, Model $source, string $key): ?JournalEntry
    {
        $lines = array_values(array_filter($lines, fn ($l) => ($l['debit'] ?? 0) > 0 || ($l['credit'] ?? 0) > 0));
        $lines = array_map(fn ($l) => ['account' => $l['account'], 'debit' => $l['debit'] ?? 0, 'credit' => $l['credit'] ?? 0], $lines);

        if ($lines === []) {
            return null;
        }

        return $this->poster->post($this->poster->postingDate($documentDate->copy()->startOfDay()), $description, $lines, $source, $key);
    }
}
