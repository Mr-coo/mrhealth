<x-accounting.shell active="accounting.balance-sheet" title="Neraca" description="Aset, kewajiban, dan ekuitas pada tanggal terpilih. Laba berjalan ditampilkan sebagai baris ekuitas.">
    <x-slot:actions><x-ui.button variant="secondary" :href="$printUrl" target="_blank" rel="noopener">Cetak</x-ui.button></x-slot:actions>
    <div class="mb-4 max-w-xs"><x-ui.input label="Per tanggal" name="as_of" type="date" wire:model.live="as_of" id="f-as-of" /></div>
    <div wire:loading.delay wire:target="as_of"><x-ui.state-loading /></div>
    <div wire:loading.remove wire:target="as_of">
        @if ($error)
            <x-ui.state-error :message="$error" />
        @elseif ($report['assets'] === [] && $report['liabilities'] === [] && $report['equity'] === [] && $report['current_earnings'] === 0)
            <x-ui.state-empty title="Belum ada data" description="Belum ada jurnal sampai tanggal ini." />
        @else
            @include('accounting.reports.balance-sheet', ['report' => $report])
        @endif
    </div>
</x-accounting.shell>
