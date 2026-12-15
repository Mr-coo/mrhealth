<?php

namespace App\Actions\Billing;

use App\Enums\VisitStatus;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\Visit;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BuildInvoice
{
    public function handle(Visit $visit): Invoice
    {
        // A number or visit_id race hits a unique index; the retry then numbers again or finds the winner's invoice.
        for ($attempt = 1; ; $attempt++) {
            try {
                return DB::transaction(fn () => $this->build($visit), attempts: 3);
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 2) {
                    throw $e;
                }
            }
        }
    }

    private function build(Visit $visit): Invoice
    {
        $visit = Visit::query()->lockForUpdate()->findOrFail($visit->id);

        // One invoice per visit: asking again returns the same one.
        if ($existing = Invoice::where('visit_id', $visit->id)->first()) {
            return $existing;
        }

        if ($visit->status !== VisitStatus::SelesaiPeriksa) {
            throw ValidationException::withMessages(['visit' => 'Tagihan hanya dibuat untuk kunjungan yang sudah selesai diperiksa dan mengambil obat.']);
        }

        $items = [];
        foreach ($visit->procedures()->with('service')->orderBy('id')->get() as $procedure) {
            $items[] = ['kind' => 'service', 'description' => $procedure->service->name, 'quantity' => 1, 'unit_price' => $procedure->price];
        }

        $rx = $visit->prescription;
        if ($rx && $rx->status === 'dispensed') {
            foreach ($rx->items()->with('medicine')->orderBy('id')->get() as $item) {
                $items[] = ['kind' => 'medicine', 'description' => $item->medicine->name, 'quantity' => $item->quantity, 'unit_price' => $item->unit_price];
            }
        }

        // Settings are stored as strings.
        $fee = (int) Setting::get('admin_fee', 10000);
        if ($fee > 0) {
            $items[] = ['kind' => 'admin', 'description' => 'Biaya administrasi', 'quantity' => 1, 'unit_price' => $fee];
        }

        $items = array_map(fn ($i) => $i + ['amount' => $i['quantity'] * $i['unit_price']], $items);

        $day = now()->format('Ymd');
        $last = Invoice::where('number', 'like', "INV-{$day}-%")->orderByDesc('number')->lockForUpdate()->value('number');
        $next = $last ? ((int) substr($last, -4)) + 1 : 1;

        $invoice = Invoice::create([
            'visit_id' => $visit->id,
            'number' => sprintf('INV-%s-%04d', $day, $next),
            'payer' => $visit->payer,
            'status' => 'open',
            'total' => array_sum(array_column($items, 'amount')),
        ]);
        $invoice->items()->createMany($items);

        return $invoice;
    }
}
