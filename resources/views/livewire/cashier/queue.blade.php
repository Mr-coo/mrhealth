<x-cashier.shell active="cashier.queue" title="Kasir" description="Kunjungan yang sudah selesai diperiksa dan mengambil obat, siap ditagih.">
    @foreach (['visit', 'action'] as $key)
        @error($key) <p role="alert" class="mb-4 rounded-md border border-danger px-4 py-3 text-sm font-medium text-danger">{{ $message }}</p> @enderror
    @endforeach

    <h2 class="mb-2 text-lg font-semibold">Menunggu pembayaran</h2>
    @if ($error)
        <x-ui.state-error :message="$error" />
    @elseif ($waiting->isEmpty())
        <x-ui.state-empty title="Tidak ada kunjungan menunggu pembayaran" description="Kunjungan muncul di sini setelah pemeriksaan selesai dan obat diserahkan." />
    @else
        <x-ui.table caption="Kunjungan menunggu pembayaran">
            <thead class="border-b border-line bg-sunken">
                <tr>
                    <th scope="col" class="px-4 py-3 font-medium">Tanggal</th>
                    <th scope="col" class="px-4 py-3 font-medium">Antrean</th>
                    <th scope="col" class="px-4 py-3 font-medium">Pasien</th>
                    <th scope="col" class="px-4 py-3 font-medium">Poli</th>
                    <th scope="col" class="px-4 py-3 font-medium">Penjamin</th>
                    <th scope="col" class="px-4 py-3 font-medium"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @foreach ($waiting as $visit)
                    <tr wire:key="w-{{ $visit->id }}">
                        <td class="px-4 py-3">{{ $visit->visit_date->translatedFormat('j M Y') }}</td>
                        <td class="px-4 py-3 font-medium">{{ $visit->queue_code }}</td>
                        <td class="px-4 py-3">{{ $visit->patient->name }}</td>
                        <td class="px-4 py-3">{{ $visit->poli->name }}</td>
                        <td class="px-4 py-3"><x-ui.badge :tone="$visit->payer->value === 'bpjs' ? 'teal' : 'neutral'">{{ $visit->payer->label() }}</x-ui.badge></td>
                        <td class="px-4 py-3 text-right">
                            <x-ui.button wire:click="openInvoice({{ $visit->id }})" wire:loading.attr="disabled" wire:target="openInvoice({{ $visit->id }})"
                                         :aria-label="($visit->invoice ? 'Buka' : 'Buat').' tagihan '.$visit->patient->name">
                                <span wire:loading.remove wire:target="openInvoice({{ $visit->id }})">{{ $visit->invoice ? 'Buka tagihan' : 'Buat tagihan' }}</span>
                                <span wire:loading wire:target="openInvoice({{ $visit->id }})" hidden>Memproses</span>
                            </x-ui.button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-ui.table>
    @endif

    <h2 class="mb-2 mt-8 text-lg font-semibold">Tagihan terakhir</h2>
    <div class="mb-4 max-w-md">
        <x-ui.input label="Cari tagihan" name="search" type="search" wire:model.live.debounce.300ms="search" placeholder="Nomor tagihan atau nama pasien" />
    </div>

    <div wire:loading.delay wire:target="search">
        <x-ui.state-loading label="Memuat tagihan" />
    </div>

    <div wire:loading.remove wire:target="search">
        @if ($error)
            <x-ui.state-error :message="$error" />
        @elseif ($invoices->isEmpty())
            <x-ui.state-empty title="Tidak ada tagihan" :description="trim($search) !== '' ? 'Tidak ada tagihan yang cocok dengan pencarian.' : 'Tagihan yang dibuat muncul di sini.'" />
        @else
            <x-ui.table caption="Tagihan terakhir">
                <thead class="border-b border-line bg-sunken">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Nomor</th>
                        <th scope="col" class="px-4 py-3 font-medium">Pasien</th>
                        <th scope="col" class="px-4 py-3 font-medium">Penjamin</th>
                        <th scope="col" class="px-4 py-3 font-medium">Status</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Total</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($invoices as $invoice)
                        <tr wire:key="i-{{ $invoice->id }}">
                            <td class="px-4 py-3"><a href="{{ route('cashier.invoice', $invoice) }}" class="font-medium text-primary underline">{{ $invoice->number }}</a></td>
                            <td class="px-4 py-3">{{ $invoice->visit->patient->name }}</td>
                            <td class="px-4 py-3">{{ $invoice->payer->label() }}</td>
                            <td class="px-4 py-3"><x-ui.badge>{{ $invoice->statusLabel() }}</x-ui.badge></td>
                            <td class="px-4 py-3 text-right">Rp {{ number_format($invoice->total, 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
        @endif
    </div>
</x-cashier.shell>
