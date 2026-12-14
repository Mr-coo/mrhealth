<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.head', ['title' => 'Cetak '.$title])
    <style>
        .report-sheet { max-width: 56rem; }
        @media print {
            @page { margin: 15mm; }
            html, body { background: #fff !important; color: #000 !important; }
            .no-print { display: none !important; }
            .report-sheet { max-width: none; border: 0 !important; padding: 0 !important; }
            .report-sheet * { color: #000 !important; border-color: #999 !important; background: transparent !important; }
        }
    </style>
</head>
<body class="bg-surface text-fg antialiased">
<main class="px-4 py-6">
    <div class="no-print report-sheet mx-auto mb-4 flex flex-wrap gap-2">
        <x-ui.button onclick="window.print()">Cetak</x-ui.button>
        <x-ui.button variant="secondary" :href="$back">Kembali ke laporan</x-ui.button>
    </div>

    <article class="report-sheet mx-auto rounded-md border border-line bg-raised p-6 text-sm">
        <header class="mb-6 border-b border-line pb-4">
            <p class="text-lg font-semibold">{{ $clinic }}</p>
            <h1 class="text-lg font-semibold">{{ $title }}</h1>
            <p class="text-muted">{{ $period }}</p>
        </header>

        @include('accounting.reports.'.$kind, ['report' => $report])
    </article>
</main>
</body>
</html>
