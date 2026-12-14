<x-accounting.shell active="accounting.ledger" title="Buku besar" description="Mutasi satu akun dengan saldo berjalan.">
    <x-slot:actions><x-ui.button variant="secondary" :href="$printUrl" target="_blank" rel="noopener">Cetak</x-ui.button></x-slot:actions>
    <div class="mb-4 grid max-w-3xl gap-4 sm:grid-cols-3">
        <x-ui.select label="Akun" name="account" wire:model.live="account" id="f-account">
            @foreach ($accounts as $option)
                <option value="{{ $option->code }}">{{ $option->code }} {{ $option->name }}</option>
            @endforeach
        </x-ui.select>
        <x-ui.input label="Dari tanggal" name="from" type="date" wire:model.live="from" id="f-from" />
        <x-ui.input label="Sampai tanggal" name="to" type="date" wire:model.live="to" id="f-to" />
    </div>
    <div wire:loading.delay wire:target="account,from,to"><x-ui.state-loading /></div>
    <div wire:loading.remove wire:target="account,from,to">
        @if ($error)
            <x-ui.state-error :message="$error" />
        @elseif ($report['opening'] === 0 && $report['rows'] === [])
            <x-ui.state-empty title="Belum ada data" description="Akun ini belum memiliki mutasi sampai akhir rentang." />
        @else
            @include('accounting.reports.ledger', ['report' => $report])
        @endif
    </div>
</x-accounting.shell>
