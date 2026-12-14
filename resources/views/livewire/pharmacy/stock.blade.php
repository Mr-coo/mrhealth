<x-pharmacy.shell active="pharmacy.stock" title="Stok obat" description="Stok berubah hanya lewat pembelian dan penyerahan obat.">
    <div class="mb-4 max-w-md">
        <x-ui.input label="Cari obat atau kode KFA" name="q" type="search" wire:model.live.debounce.300ms="q" />
    </div>

    <div wire:loading.delay wire:target="q,gotoPage,nextPage,previousPage">
        <x-ui.state-loading />
    </div>

    <div wire:loading.remove wire:target="q,gotoPage,nextPage,previousPage">
        @if ($error)
            <x-ui.state-error :message="$error" />
        @elseif ($rows->isEmpty())
            <x-ui.state-empty title="Tidak ada obat" :description="$q !== '' ? 'Tidak ada data yang cocok dengan pencarian.' : 'Belum ada obat. Tambahkan di Data Master.'" />
        @else
            <x-ui.table caption="Stok obat">
                <thead class="border-b border-line bg-sunken">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Nama</th>
                        <th scope="col" class="px-4 py-3 font-medium">Satuan</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Stok</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Minimum</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Harga pokok</th>
                        <th scope="col" class="px-4 py-3 font-medium">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($rows as $row)
                        <tr wire:key="s-{{ $row->id }}">
                            <td class="px-4 py-3 font-medium">{{ $row->name }}</td>
                            <td class="px-4 py-3">{{ $row->unit }}</td>
                            <td class="px-4 py-3 text-right">{{ $row->stock }}</td>
                            <td class="px-4 py-3 text-right">{{ $row->min_stock }}</td>
                            <td class="px-4 py-3 text-right">Rp {{ number_format($row->cost_price, 0, ',', '.') }}</td>
                            <td class="px-4 py-3">
                                @if ($row->isLow()) <x-ui.badge tone="amber">Stok menipis</x-ui.badge> @else <x-ui.badge>Cukup</x-ui.badge> @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
            <div class="mt-4">{{ $rows->links() }}</div>
        @endif
    </div>
</x-pharmacy.shell>
