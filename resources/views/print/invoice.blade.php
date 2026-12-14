@php
    $visit = $invoice->visit;
    $rp = fn (int $value) => 'Rp '.number_format($value, 0, ',', '.');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.head', ['title' => 'Cetak '.$invoice->number])
    <style>
        .invoice-sheet { max-width: 48rem; }
        @media print {
            @page { margin: 15mm; }
            html, body { background: #fff !important; color: #000 !important; }
            .no-print { display: none !important; }
            .invoice-sheet { max-width: none; border: 0 !important; padding: 0 !important; }
            .invoice-sheet * { color: #000 !important; border-color: #999 !important; background: transparent !important; }
        }
    </style>
</head>
<body class="bg-surface text-fg antialiased">
<main class="px-4 py-6">
    <div class="no-print invoice-sheet mx-auto mb-4 flex flex-wrap gap-2">
        <x-ui.button onclick="window.print()">Cetak</x-ui.button>
        <x-ui.button variant="secondary" :href="route('cashier.invoice', $invoice)">Kembali ke tagihan</x-ui.button>
    </div>

    <article class="invoice-sheet mx-auto rounded-md border border-line bg-raised p-6 text-sm">
        <header class="mb-6 flex flex-wrap items-start justify-between gap-4 border-b border-line pb-4">
            <div>
                <p class="text-lg font-semibold">{{ $clinic }}</p>
                <p class="text-muted">Tagihan pelayanan rawat jalan</p>
            </div>
            <div class="text-right">
                <h1 class="text-lg font-semibold tabular-nums">{{ $invoice->number }}</h1>
                <p class="text-muted">{{ $invoice->created_at->translatedFormat('j F Y') }}</p>
                <p class="font-medium">{{ $invoice->statusLabel() }}</p>
            </div>
        </header>

        <dl class="mb-6 grid grid-cols-2 gap-x-6 gap-y-2">
            <div><dt class="text-muted">Pasien</dt><dd class="font-medium">{{ $visit->patient->name }}</dd></div>
            <div><dt class="text-muted">No. RM</dt><dd class="font-medium tabular-nums">{{ $visit->patient->no_rm }}</dd></div>
            <div><dt class="text-muted">Poli</dt><dd class="font-medium">{{ $visit->poli->name }}</dd></div>
            <div><dt class="text-muted">Dokter</dt><dd class="font-medium">{{ $visit->practitioner->name }}</dd></div>
            <div><dt class="text-muted">Tanggal kunjungan</dt><dd class="font-medium">{{ $visit->visit_date->translatedFormat('j F Y') }}</dd></div>
            <div><dt class="text-muted">Penjamin</dt><dd class="font-medium">{{ $invoice->payer->label() }}</dd></div>
        </dl>

        <table class="mb-6 w-full text-left tabular-nums">
            <caption class="sr-only">Rincian tagihan</caption>
            <thead class="border-b border-line">
                <tr>
                    <th scope="col" class="py-2 font-medium">Uraian</th>
                    <th scope="col" class="py-2 text-right font-medium">Jumlah</th>
                    <th scope="col" class="py-2 text-right font-medium">Harga</th>
                    <th scope="col" class="py-2 text-right font-medium">Subtotal</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @foreach ($invoice->items as $item)
                    <tr>
                        <td class="py-2">{{ $item->description }}</td>
                        <td class="py-2 text-right">{{ $item->quantity }}</td>
                        <td class="py-2 text-right">{{ $rp($item->unit_price) }}</td>
                        <td class="py-2 text-right">{{ $rp($item->amount) }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot class="border-t border-line">
                <tr>
                    <th scope="row" colspan="3" class="py-2 text-right font-semibold">Total</th>
                    <td class="py-2 text-right text-base font-semibold">{{ $rp($invoice->total) }}</td>
                </tr>
            </tfoot>
        </table>

        @if ($invoice->payment)
            <p>Dibayar {{ $invoice->payment->method === 'transfer' ? 'melalui transfer bank' : 'tunai' }} pada {{ $invoice->payment->paid_at->translatedFormat('j F Y H:i') }}.</p>
        @elseif ($invoice->payer->value === 'bpjs')
            <p>Ditanggung BPJS Kesehatan. Pasien tidak membayar.</p>
        @endif
    </article>
</main>
</body>
</html>
