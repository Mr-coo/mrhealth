<x-accounting.shell active="accounting.income-statement" title="Laba rugi" description="Pendapatan dikurangi beban pada rentang tanggal terpilih.">
    <x-slot:actions><x-ui.button variant="secondary" :href="$printUrl" target="_blank" rel="noopener">Cetak</x-ui.button></x-slot:actions>
    <div class="mb-4 grid max-w-lg gap-4 sm:grid-cols-2">
        <x-ui.input label="Dari tanggal" name="from" type="date" wire:model.live="from" id="f-from" />
        <x-ui.input label="Sampai tanggal" name="to" type="date" wire:model.live="to" id="f-to" />
    </div>
    <div wire:loading.delay wire:target="from,to"><x-ui.state-loading /></div>
    <div wire:loading.remove wire:target="from,to">
        @if ($error)
            <x-ui.state-error :message="$error" />
        @elseif ($report['revenue'] === [] && $report['expense'] === [])
            <x-ui.state-empty title="Belum ada data" description="Tidak ada pendapatan atau beban pada rentang ini." />
        @else
            @include('accounting.reports.income-statement', ['report' => $report])
        @endif
    </div>
</x-accounting.shell>
