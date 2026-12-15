<?php

namespace App\Actions\Billing;

use App\Accounting\AutoJournal;
use App\Enums\Payer;
use App\Enums\VisitStatus;
use App\Models\Invoice;
use App\Models\User;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** A BPJS patient pays nothing: the invoice total becomes a receivable from BPJS. */
class CloseBpjsInvoice
{
    public function handle(Invoice $invoice, User $by): Invoice
    {
        return DB::transaction(function () use ($invoice, $by) {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($invoice->payer !== Payer::Bpjs) {
                throw ValidationException::withMessages(['invoice' => 'Tagihan pasien umum harus dibayar, bukan diklaim ke BPJS.']);
            }
            if ($invoice->status !== 'open') {
                throw ValidationException::withMessages(['invoice' => 'Tagihan ini sudah diklaim atau dibatalkan.']);
            }

            $invoice->update(['status' => 'claimed', 'claimed_at' => now(), 'claimed_by' => $by->id]);
            Visit::whereKey($invoice->visit_id)->update(['status' => VisitStatus::KlaimBpjs]);

            app(AutoJournal::class)->forBpjsInvoice($invoice);

            return $invoice;
        }, attempts: 3);
    }
}
