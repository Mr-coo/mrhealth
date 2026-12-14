<x-accounting.shell active="accounting.trial-balance" title="Neraca saldo" description="Saldo setiap akun pada tanggal terpilih. Total debit harus sama dengan total kredit.">
    <x-slot:actions><x-ui.button variant="secondary" :href="$printUrl" target="_blank" rel="noopener">Cetak</x-ui.button></x-slot:actions>
    <div class="mb-4 max-w-xs"><x-ui.input label="Per tanggal" name="as_of" type="date" wire:model.live="as_of" id="f-as-of" /></div>
    <div wire:loading.delay wire:target="as_of"><x-ui.state-loading /></div>
    <div wire:loading.remove wire:target="as_of">
        @if ($error)
            <x-ui.state-error :message="$error" />
        @elseif ($report['rows'] === [])
            <x-ui.state-empty title="Belum ada data" description="Belum ada jurnal sampai tanggal ini." />
        @else
            @include('accounting.reports.trial-balance', ['report' => $report])
        @endif
    </div>
</x-accounting.shell>
