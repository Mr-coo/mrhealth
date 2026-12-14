<x-pharmacy.shell active="pharmacy.purchases" title="Pembelian obat" description="Catat obat yang diterima dari pemasok. Harga beli terbaru menjadi harga pokok.">
    @error('purchase') <p role="alert" class="mb-4 rounded-md border border-danger px-4 py-3 text-sm font-medium text-danger">{{ $message }}</p> @enderror

    <form wire:submit="save" novalidate class="mb-6 max-w-3xl space-y-4 rounded-md border border-line bg-raised p-4">
        <div class="grid gap-4 sm:grid-cols-3">
            <x-ui.input label="Pemasok" name="supplier" wire:model="supplier" id="f-supplier" />
            <x-ui.input label="Tanggal pembelian" name="purchased_at" type="date" wire:model="purchased_at" id="f-date" />
            <x-ui.select label="Pembayaran" name="payment" wire:model="payment" id="f-payment">
                <option value="cash">Tunai</option>
                <option value="credit">Kredit</option>
            </x-ui.select>
        </div>

        <fieldset class="space-y-3">
            <legend class="mb-1 text-sm font-medium">Obat diterima</legend>
            @foreach ($items as $i => $item)
                <div wire:key="item-{{ $i }}" class="grid items-start gap-3 sm:grid-cols-[2fr_1fr_1fr_auto]">
                    <x-ui.select :label="'Obat baris '.($i + 1)" :name="'items.'.$i.'.medicine_id'" wire:model="items.{{ $i }}.medicine_id" :id="'f-med-'.$i">
                        <option value="">Pilih obat</option>
                        @foreach ($medicines as $medicine)
                            <option value="{{ $medicine->id }}">{{ $medicine->name }} ({{ $medicine->unit }})</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.input label="Jumlah" :name="'items.'.$i.'.quantity'" type="number" min="1" step="1" inputmode="numeric" wire:model="items.{{ $i }}.quantity" :id="'f-qty-'.$i" />
                    <x-ui.input label="Harga beli per satuan (Rp)" :name="'items.'.$i.'.unit_cost'" type="number" min="1" step="1" inputmode="numeric" wire:model="items.{{ $i }}.unit_cost" :id="'f-cost-'.$i" />
                    <div class="sm:pt-7">
                        @if (count($items) > 1)
                            <x-ui.button variant="secondary" wire:click="removeItem({{ $i }})" :aria-label="'Hapus baris '.($i + 1)">Hapus</x-ui.button>
                        @endif
                    </div>
                </div>
            @endforeach
            <x-ui.button variant="secondary" wire:click="addItem">Tambah baris</x-ui.button>
        </fieldset>

        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">Simpan pembelian</span>
            <span wire:loading wire:target="save" hidden>Menyimpan</span>
        </x-ui.button>
    </form>

    <h2 class="mb-2 text-lg font-semibold">Pembelian terakhir</h2>
    @if ($error)
        <x-ui.state-error :message="$error" />
    @elseif ($purchases->isEmpty())
        <x-ui.state-empty title="Belum ada pembelian" description="Pembelian yang dicatat muncul di sini." />
    @else
        <x-ui.table caption="Pembelian terakhir">
            <thead class="border-b border-line bg-sunken">
                <tr>
                    <th scope="col" class="px-4 py-3 font-medium">Tanggal</th>
                    <th scope="col" class="px-4 py-3 font-medium">Pemasok</th>
                    <th scope="col" class="px-4 py-3 font-medium">Pembayaran</th>
                    <th scope="col" class="px-4 py-3 text-right font-medium">Jenis obat</th>
                    <th scope="col" class="px-4 py-3 text-right font-medium">Total</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @foreach ($purchases as $purchase)
                    <tr wire:key="p-{{ $purchase->id }}">
                        <td class="px-4 py-3">{{ $purchase->purchased_at->translatedFormat('j M Y') }}</td>
                        <td class="px-4 py-3 font-medium">{{ $purchase->supplier }}</td>
                        <td class="px-4 py-3">{{ $purchase->payment === 'credit' ? 'Kredit' : 'Tunai' }}</td>
                        <td class="px-4 py-3 text-right">{{ $purchase->items_count }}</td>
                        <td class="px-4 py-3 text-right">Rp {{ number_format($purchase->total, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </x-ui.table>
    @endif
</x-pharmacy.shell>
