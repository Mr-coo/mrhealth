@php($rp = fn (int $value) => 'Rp '.number_format($value, 0, ',', '.'))
<x-cashier.shell active="cashier.bpjs-settlements" title="Klaim BPJS" description="Catat pembayaran klaim dari BPJS per bulan pelayanan. Selisih antara klaim dan pembayaran dicatat sebagai selisih klaim.">
    @error('action') <p role="alert" class="mb-4 rounded-md border border-danger px-4 py-3 text-sm font-medium text-danger">{{ $message }}</p> @enderror

    <h2 class="mb-2 text-lg font-semibold">Klaim belum dilunasi</h2>
    @if ($error)
        <x-ui.state-error :message="$error" />
    @elseif ($pending->isEmpty())
        <x-ui.state-empty class="mb-6" title="Tidak ada klaim terbuka" description="Tagihan BPJS yang ditutup di kasir muncul di sini sampai pembayarannya dicatat." />
    @else
        <div class="mb-6 max-w-2xl">
            <x-ui.table caption="Klaim BPJS belum dilunasi per bulan">
                <thead class="border-b border-line bg-sunken">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Bulan pelayanan</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Tagihan</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Total klaim</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($pending as $row)
                        <tr wire:key="pending-{{ $row['month']->format('Y-m') }}">
                            <td class="px-4 py-3 font-medium">{{ $row['month']->translatedFormat('F Y') }}</td>
                            <td class="px-4 py-3 text-right">{{ $row['count'] }}</td>
                            <td class="px-4 py-3 text-right">{{ $rp($row['total']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
        </div>
    @endif

    <form wire:submit="settle" novalidate class="mb-8 max-w-2xl space-y-4 rounded-md border border-line bg-raised p-4">
        <h2 class="text-base font-semibold">Catat pembayaran BPJS</h2>
        <div class="grid gap-4 sm:grid-cols-3">
            <x-ui.input label="Bulan pelayanan" name="period" type="month" wire:model="period" id="f-period" />
            <x-ui.input label="Jumlah dibayar (Rp)" name="paid_total" type="number" min="0" step="1" inputmode="numeric" wire:model="paid_total" id="f-paid-total" />
            <x-ui.input label="Tanggal diterima" name="paid_at" type="date" wire:model="paid_at" id="f-paid-at" />
        </div>
        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="settle">
            <span wire:loading.remove wire:target="settle">Simpan pelunasan</span>
            <span wire:loading wire:target="settle" hidden>Menyimpan</span>
        </x-ui.button>
    </form>

    <h2 class="mb-2 text-lg font-semibold">Riwayat pelunasan</h2>
    @if ($error)
        <x-ui.state-error :message="$error" />
    @elseif ($settlements->isEmpty())
        <x-ui.state-empty title="Belum ada pelunasan" description="Pembayaran klaim yang dicatat muncul di sini." />
    @else
        <x-ui.table caption="Riwayat pelunasan klaim BPJS">
            <thead class="border-b border-line bg-sunken">
                <tr>
                    <th scope="col" class="px-4 py-3 font-medium">Bulan pelayanan</th>
                    <th scope="col" class="px-4 py-3 font-medium">Diterima</th>
                    <th scope="col" class="px-4 py-3 text-right font-medium">Tagihan</th>
                    <th scope="col" class="px-4 py-3 text-right font-medium">Klaim</th>
                    <th scope="col" class="px-4 py-3 text-right font-medium">Dibayar</th>
                    <th scope="col" class="px-4 py-3 text-right font-medium">Selisih</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @foreach ($settlements as $s)
                    <tr wire:key="s-{{ $s->id }}">
                        <td class="px-4 py-3 font-medium">{{ $s->period->translatedFormat('F Y') }}</td>
                        <td class="px-4 py-3">{{ $s->paid_at->translatedFormat('j M Y') }}</td>
                        <td class="px-4 py-3 text-right">{{ $s->invoices_count }}</td>
                        <td class="px-4 py-3 text-right">{{ $rp($s->claimed_total) }}</td>
                        <td class="px-4 py-3 text-right">{{ $rp($s->paid_total) }}</td>
                        <td class="px-4 py-3 text-right">
                            @if ($s->difference === 0)
                                Sesuai
                            @else
                                {{ $s->difference > 0 ? 'Kurang' : 'Lebih' }} {{ $rp(abs($s->difference)) }}
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-ui.table>
    @endif
</x-cashier.shell>
