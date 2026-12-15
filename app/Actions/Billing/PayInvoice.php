<?php

namespace App\Actions\Billing;

use App\Accounting\AutoJournal;
use App\Enums\Payer;
use App\Enums\VisitStatus;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayInvoice
{
    public function handle(Invoice $invoice, string $method, User $by): Payment
    {
        if (! in_array($method, ['cash', 'transfer'], true)) {
            throw ValidationException::withMessages(['method' => 'Pilih metode pembayaran tunai atau transfer.']);
        }

        return DB::transaction(function () use ($invoice, $method, $by) {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($invoice->payer !== Payer::Umum) {
                throw ValidationException::withMessages(['invoice' => 'Tagihan BPJS tidak dibayar pasien. Tutup sebagai klaim BPJS.']);
            }
            if ($invoice->status !== 'open') {
                throw ValidationException::withMessages(['invoice' => 'Tagihan ini sudah dibayar atau dibatalkan.']);
            }

            $payment = Payment::create([
                'invoice_id' => $invoice->id,
                'method' => $method,
                'amount' => $invoice->total,
                'paid_at' => now(),
                'received_by' => $by->id,
            ]);

            $invoice->update(['status' => 'paid']);
            Visit::whereKey($invoice->visit_id)->update(['status' => VisitStatus::Dibayar]);

            app(AutoJournal::class)->forPayment($payment);

            return $payment;
        }, attempts: 3);
    }
}
