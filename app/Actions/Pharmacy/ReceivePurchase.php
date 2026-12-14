<?php

namespace App\Actions\Pharmacy;

use App\Accounting\AutoJournal;
use App\Enums\StockMovementType;
use App\Models\Medicine;
use App\Models\Purchase;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ReceivePurchase
{
    /**
     * @param  array<int, array{medicine_id: int|string, quantity: int|string, unit_cost: int|string}>  $items
     */
    public function handle(string $supplier, Carbon $date, string $payment, array $items, User $by): Purchase
    {
        Validator::make(
            ['supplier' => $supplier, 'payment' => $payment, 'items' => $items],
            [
                'supplier' => ['required', 'string', 'max:255'],
                'payment' => ['required', Rule::in(['cash', 'credit'])],
                'items' => ['required', 'array', 'min:1'],
                'items.*.medicine_id' => ['required', 'integer', 'exists:medicines,id'],
                'items.*.quantity' => ['required', 'integer', 'min:1'],
                'items.*.unit_cost' => ['required', 'integer', 'min:1'],
            ],
        )->validate();

        return DB::transaction(function () use ($supplier, $date, $payment, $items, $by) {
            $purchase = Purchase::create([
                'supplier' => $supplier,
                'purchased_at' => $date->toDateString(),
                'payment' => $payment,
                'total' => collect($items)->sum(fn ($i) => (int) $i['quantity'] * (int) $i['unit_cost']),
                'received_by' => $by->id,
            ]);

            // Lock in id order, same as dispensing, so concurrent stock changes serialize.
            $ordered = collect($items)->sortBy('medicine_id');
            $medicines = Medicine::query()
                ->whereIn('id', $ordered->pluck('medicine_id')->unique())
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($ordered as $item) {
                $quantity = (int) $item['quantity'];
                $unitCost = (int) $item['unit_cost'];

                $purchase->items()->create(['medicine_id' => $item['medicine_id'], 'quantity' => $quantity, 'unit_cost' => $unitCost]);

                $medicine = $medicines[$item['medicine_id']];
                $medicine->increment('stock', $quantity);
                $medicine->update(['cost_price' => $unitCost]); // latest purchase price becomes the cost price

                StockMovement::create([
                    'medicine_id' => $medicine->id,
                    'type' => StockMovementType::Purchase,
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'source_type' => Purchase::class,
                    'source_id' => $purchase->id,
                ]);
            }

            app(AutoJournal::class)->forPurchase($purchase);

            return $purchase;
        });
    }
}
