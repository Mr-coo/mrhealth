<?php

namespace App\Livewire\Master;

use App\Models\Medicine;
use Livewire\Attributes\Title;

#[Title('Obat')]
class Medicines extends CrudComponent
{
    protected function model(): string
    {
        return Medicine::class;
    }

    protected function searchColumns(): array
    {
        return ['name', 'kfa_code'];
    }

    protected function defaults(): array
    {
        return ['name' => '', 'kfa_code' => '', 'unit' => '', 'sell_price' => 0, 'cost_price' => 0, 'min_stock' => 0];
    }

    protected function fieldRules(?int $ignoreId): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'kfa_code' => ['required', 'string', 'max:20', 'unique:medicines,kfa_code,'.($ignoreId ?? 'NULL')],
            'unit' => ['required', 'string', 'max:30'],
            'sell_price' => ['required', 'integer', 'min:0'],
            'cost_price' => ['required', 'integer', 'min:0'],
            'min_stock' => ['required', 'integer', 'min:0'],
        ];
    }

    protected function fieldMessages(): array
    {
        return [
            'name.required' => 'Nama obat wajib diisi.',
            'kfa_code.required' => 'Kode KFA wajib diisi.',
            'kfa_code.unique' => 'Kode KFA sudah dipakai obat lain.',
            'unit.required' => 'Satuan wajib diisi.',
            'sell_price.required' => 'Harga jual wajib diisi.',
            'sell_price.integer' => 'Harga jual harus berupa bilangan bulat rupiah.',
            'sell_price.min' => 'Harga jual tidak boleh negatif.',
            'cost_price.required' => 'Harga pokok wajib diisi.',
            'cost_price.integer' => 'Harga pokok harus berupa bilangan bulat rupiah.',
            'cost_price.min' => 'Harga pokok tidak boleh negatif.',
            'min_stock.required' => 'Stok minimum wajib diisi.',
            'min_stock.integer' => 'Stok minimum harus berupa bilangan bulat.',
            'min_stock.min' => 'Stok minimum tidak boleh negatif.',
        ];
    }

    protected function extraViewData(): array
    {
        // Stock is a ledger fed by purchases and dispensing, so the form only displays it.
        return ['currentStock' => $this->editingId ? Medicine::whereKey($this->editingId)->value('stock') : null];
    }

    protected function viewName(): string
    {
        return 'livewire.master.medicines';
    }
}
