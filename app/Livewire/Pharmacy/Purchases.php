<?php

namespace App\Livewire\Pharmacy;

use App\Actions\Pharmacy\ReceivePurchase;
use App\Livewire\Concerns\RunsActions;
use App\Models\Medicine;
use App\Models\Purchase;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Pembelian obat')]
class Purchases extends Component
{
    use RunsActions;

    public string $supplier = '';

    public string $purchased_at = '';

    public string $payment = 'cash';

    /** @var array<int, array{medicine_id: string, quantity: string, unit_cost: string}> */
    public array $items = [];

    private function authorizePharmacy(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'farmasi']), 403);
    }

    public function mount(): void
    {
        $this->authorizePharmacy();
        $this->purchased_at = today()->toDateString();
        $this->items = [$this->blankItem()];
    }

    private function blankItem(): array
    {
        return ['medicine_id' => '', 'quantity' => '', 'unit_cost' => ''];
    }

    public function addItem(): void
    {
        $this->authorizePharmacy();
        $this->items[] = $this->blankItem();
    }

    public function removeItem(int $index): void
    {
        $this->authorizePharmacy();
        unset($this->items[$index]);
        $this->items = array_values($this->items) ?: [$this->blankItem()];
    }

    public function save(): void
    {
        $this->authorizePharmacy();

        $this->validate([
            'supplier' => ['required', 'string', 'max:255'],
            'purchased_at' => ['required', 'date', 'before_or_equal:today'],
            'payment' => ['required', 'in:cash,credit'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.medicine_id' => ['required', 'exists:medicines,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.unit_cost' => ['required', 'integer', 'min:1'],
        ], [
            'supplier.required' => 'Nama pemasok wajib diisi.',
            'purchased_at.required' => 'Tanggal pembelian wajib diisi.',
            'purchased_at.date' => 'Tanggal pembelian tidak valid.',
            'purchased_at.before_or_equal' => 'Tanggal pembelian tidak boleh di masa depan.',
            'payment.in' => 'Pilih pembayaran tunai atau kredit.',
            'items.*.medicine_id.required' => 'Pilih obat.',
            'items.*.medicine_id.exists' => 'Obat tidak ditemukan.',
            'items.*.quantity.required' => 'Jumlah wajib diisi.',
            'items.*.quantity.integer' => 'Jumlah harus berupa bilangan bulat.',
            'items.*.quantity.min' => 'Jumlah minimal 1.',
            'items.*.unit_cost.required' => 'Harga beli wajib diisi.',
            'items.*.unit_cost.integer' => 'Harga beli harus berupa bilangan bulat rupiah.',
            'items.*.unit_cost.min' => 'Harga beli harus lebih dari 0.',
        ]);

        $saved = $this->attempt(
            fn () => (new ReceivePurchase)->handle($this->supplier, Carbon::parse($this->purchased_at), $this->payment, $this->items, auth()->user()),
            'purchase',
        );
        if (! $saved) {
            return;
        }

        $this->reset('supplier');
        $this->payment = 'cash';
        $this->items = [$this->blankItem()];
        session()->flash('status', 'Pembelian dicatat dan stok bertambah.');
    }

    public function render()
    {
        $error = null;
        $purchases = collect();
        $medicines = collect();

        try {
            $medicines = Medicine::query()->orderBy('name')->get(['id', 'name', 'unit']);
            $purchases = Purchase::query()->with('receiver')->withCount('items')->latest('purchased_at')->latest('id')->limit(10)->get();
        } catch (\Throwable $e) {
            report($e);
            $error = 'Data tidak dapat dimuat. Muat ulang halaman atau coba lagi nanti.';
        }

        return view('livewire.pharmacy.purchases', ['purchases' => $purchases, 'medicines' => $medicines, 'error' => $error]);
    }
}
