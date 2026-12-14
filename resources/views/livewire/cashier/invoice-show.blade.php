@php
    // On a load failure the relations may be missing; the header and body then stay out of the way.
    $visit = $error ? null : $invoice->visit;
    $rp = fn (int $value) => 'Rp '.number_format($value, 0, ',', '.');
    $kinds = ['service' => 'Tindakan', 'medicine' => 'Obat', 'admin' => 'Administrasi'];
    $isOpen = $invoice->status === 'open';
    $canCancel = $visit && $visit->status !== \App\Enums\VisitStatus::Batal && ! $invoice->bpjs_claim_settlement_id;
@endphp
<x-cashier.shell active="cashier.queue" :title="$visit ? 'Tagihan '.$invoice->number : 'Tagihan'" :description="$visit ? $visit->patient->name.' · '.$visit->poli->name.' · '.$visit->visit_date->translatedFormat('j F Y') : 'Rincian tagihan pasien.'">
    @unless ($error)
        <x-slot:actions>
            <x-ui.button variant="secondary" :href="route('cashier.invoice.print', $invoice)">Cetak tagihan</x-ui.button>
        </x-slot:actions>
    @endunless

    @foreach (['invoice', 'visit', 'action'] as $key)
        @error($key) <p role="alert" class="mb-4 rounded-md border border-danger px-4 py-3 text-sm font-medium text-danger">{{ $message }}</p> @enderror
    @endforeach

    @if ($error)
        <x-ui.state-error :message="$error" />
    @else
        <dl class="mb-6 grid max-w-3xl gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
            <div><dt class="text-muted">No. RM</dt><dd class="font-medium tabular-nums">{{ $visit->patient->no_rm }}</dd></div>
            <div><dt class="text-muted">Dokter</dt><dd class="font-medium">{{ $visit->practitioner->name }}</dd></div>
            <div><dt class="text-muted">Penjamin</dt><dd class="font-medium">{{ $invoice->payer->label() }}</dd></div>
            <div><dt class="text-muted">Status tagihan</dt><dd><x-ui.badge :tone="$invoice->status === 'cancelled' ? 'danger' : ($isOpen ? 'neutral' : 'teal')">{{ $invoice->statusLabel() }}</x-ui.badge></dd></div>
            <div><dt class="text-muted">Status kunjungan</dt><dd class="font-medium">{{ $visit->status->label() }}</dd></div>
            @if ($visit->no_sep)
                <div><dt class="text-muted">SEP BPJS</dt><dd class="font-medium tabular-nums">{{ $visit->sep_deleted_at ? 'SEP dihapus '.$visit->sep_deleted_at->translatedFormat('j F Y H:i') : $visit->no_sep }}</dd></div>
            @endif
        </dl>

        <div class="mb-6 max-w-3xl">
            <x-ui.table :caption="'Rincian tagihan '.$invoice->number">
                <thead class="border-b border-line bg-sunken">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Uraian</th>
                        <th scope="col" class="px-4 py-3 font-medium">Jenis</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Jumlah</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Harga</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Subtotal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($invoice->items as $item)
                        <tr wire:key="it-{{ $item->id }}">
                            <td class="px-4 py-3">{{ $item->description }}</td>
                            <td class="px-4 py-3 text-muted">{{ $kinds[$item->kind] ?? $item->kind }}</td>
                            <td class="px-4 py-3 text-right">{{ $item->quantity }}</td>
                            <td class="px-4 py-3 text-right">{{ $rp($item->unit_price) }}</td>
                            <td class="px-4 py-3 text-right">{{ $rp($item->amount) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot class="border-t border-line">
                    <tr>
                        <th scope="row" colspan="4" class="px-4 py-3 text-right font-semibold">Total</th>
                        <td class="px-4 py-3 text-right text-base font-semibold">{{ $rp($invoice->total) }}</td>
                    </tr>
                </tfoot>
            </x-ui.table>
        </div>

        <section aria-labelledby="settle-title" class="mb-6 max-w-3xl rounded-md border border-line bg-raised p-4">
            <h2 id="settle-title" class="mb-3 text-base font-semibold">Penyelesaian</h2>

            @if ($isOpen && $invoice->payer->value === 'umum')
                <form wire:submit="pay" novalidate class="flex flex-wrap items-end gap-3">
                    <div class="w-56">
                        <x-ui.select label="Metode pembayaran" name="method" wire:model="method" id="f-method">
                            <option value="cash">Tunai</option>
                            <option value="transfer">Transfer bank</option>
                        </x-ui.select>
                    </div>
                    <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="pay">
                        <span wire:loading.remove wire:target="pay">Catat pembayaran {{ $rp($invoice->total) }}</span>
                        <span wire:loading wire:target="pay" hidden>Menyimpan</span>
                    </x-ui.button>
                </form>
            @elseif ($isOpen)
                <p class="mb-3 text-sm text-muted">Pasien BPJS tidak membayar. Total tagihan dicatat sebagai piutang klaim BPJS.</p>
                <x-ui.button wire:click="closeBpjs" wire:loading.attr="disabled" wire:target="closeBpjs">
                    <span wire:loading.remove wire:target="closeBpjs">Tutup sebagai klaim BPJS</span>
                    <span wire:loading wire:target="closeBpjs" hidden>Menyimpan</span>
                </x-ui.button>
            @elseif ($invoice->status === 'paid' && $invoice->payment)
                <p class="text-sm">Dibayar {{ $invoice->payment->method === 'transfer' ? 'melalui transfer bank' : 'tunai' }} pada {{ $invoice->payment->paid_at->translatedFormat('j F Y H:i') }}, diterima oleh {{ $invoice->payment->receiver->name }}.</p>
            @elseif ($invoice->status === 'claimed')
                <p class="text-sm">Diklaim ke BPJS pada {{ $invoice->claimed_at->translatedFormat('j F Y H:i') }}.
                    @if ($invoice->settlement)
                        Dilunasi dalam penyelesaian klaim periode {{ $invoice->settlement->period->translatedFormat('F Y') }}.
                    @else
                        Menunggu pelunasan dari BPJS.
                    @endif
                </p>
            @else
                <p class="text-sm">Tagihan dibatalkan. Alasan: {{ $visit->cancelled_reason }}</p>
            @endif
        </section>

        @if ($canCancel)
            <details class="max-w-3xl rounded-md border border-line bg-raised p-4" @if ($errors->has('reason')) open @endif>
                <summary class="min-h-11 text-base font-semibold">Batalkan kunjungan</summary>
                <form wire:submit="cancelVisit" novalidate class="mt-3 space-y-3">
                    <p class="text-sm text-muted">Jurnal yang sudah diposting dibalik dengan tanggal hari ini, obat yang sudah diserahkan dikembalikan ke stok, dan tagihan ditandai batal.</p>
                    <x-ui.textarea label="Alasan pembatalan" name="reason" wire:model="reason" id="f-reason" rows="2" />
                    <x-ui.button type="submit" variant="danger" wire:confirm="Batalkan kunjungan ini? Tindakan ini tidak dapat diurungkan." wire:loading.attr="disabled" wire:target="cancelVisit">
                        <span wire:loading.remove wire:target="cancelVisit">Batalkan kunjungan</span>
                        <span wire:loading wire:target="cancelVisit" hidden>Memproses</span>
                    </x-ui.button>
                </form>
            </details>
        @elseif ($invoice->bpjs_claim_settlement_id && $visit->status !== \App\Enums\VisitStatus::Batal)
            <p class="max-w-3xl text-sm text-muted">Klaim kunjungan ini sudah dilunasi BPJS, sehingga kunjungan tidak dapat dibatalkan.</p>
        @endif
    @endif
</x-cashier.shell>
