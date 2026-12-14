<x-master.shell active="master.medicines" title="Obat" description="Harga dalam rupiah. Stok di bawah batas minimum ditandai." noun="obat"
                :rows="$rows" :error="$error" :show-form="$showForm" :q="$q" search-label="Cari obat atau kode KFA">
    <x-slot:form>
        <x-ui.input label="Nama obat" name="form.name" wire:model="form.name" id="f-name" />
        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.input label="Kode KFA" name="form.kfa_code" wire:model="form.kfa_code" id="f-kfa" />
            <x-ui.input label="Satuan" name="form.unit" wire:model="form.unit" id="f-unit" />
            <x-ui.input label="Harga jual (Rp)" name="form.sell_price" type="number" min="0" step="1" inputmode="numeric" wire:model="form.sell_price" id="f-sell" />
            <x-ui.input label="Harga pokok per satuan (Rp)" name="form.cost_price" type="number" min="0" step="1" inputmode="numeric" wire:model="form.cost_price" id="f-cost" />
            @if ($currentStock !== null)
                <x-ui.input label="Stok saat ini" name="stock_display" value="{{ $currentStock }}" readonly id="f-stock" hint="Stok berubah lewat pembelian dan penyerahan obat." />
            @endif
            <x-ui.input label="Stok minimum" name="form.min_stock" type="number" min="0" step="1" inputmode="numeric" wire:model="form.min_stock" id="f-min" />
        </div>
    </x-slot:form>

    <thead class="border-b border-line bg-sunken">
        <tr>
            <th scope="col" class="px-4 py-3 font-medium">Nama</th>
            <th scope="col" class="px-4 py-3 font-medium">Kode KFA</th>
            <th scope="col" class="px-4 py-3 font-medium">Satuan</th>
            <th scope="col" class="px-4 py-3 text-right font-medium">Harga jual</th>
            <th scope="col" class="px-4 py-3 text-right font-medium">Stok</th>
            <th scope="col" class="px-4 py-3 font-medium"><span class="sr-only">Aksi</span></th>
        </tr>
    </thead>
    <tbody class="divide-y divide-line">
        @foreach ($rows as $row)
            <tr wire:key="m-{{ $row->id }}">
                <td class="px-4 py-3 font-medium">{{ $row->name }}</td>
                <td class="px-4 py-3">{{ $row->kfa_code }}</td>
                <td class="px-4 py-3">{{ $row->unit }}</td>
                <td class="px-4 py-3 text-right">Rp {{ number_format($row->sell_price, 0, ',', '.') }}</td>
                <td class="px-4 py-3 text-right">
                    {{ $row->stock }}
                    @if ($row->isLow()) <x-ui.badge tone="amber">Menipis</x-ui.badge> @endif
                </td>
                <td class="px-4 py-3 text-right"><x-ui.button variant="secondary" wire:click="edit({{ $row->id }})" :aria-label="'Ubah '.$row->name">Ubah</x-ui.button></td>
            </tr>
        @endforeach
    </tbody>
</x-master.shell>
