<x-accounting.shell active="accounting.periods" title="Periode" description="Bulan yang sudah ditutup tidak menerima jurnal baru. Penutupan harus berurutan dan hanya untuk bulan yang sudah lewat.">
    @error('period') <p role="alert" class="mb-4 rounded-md border border-danger px-4 py-3 text-sm font-medium text-danger">{{ $message }}</p> @enderror

    @if ($error)
        <x-ui.state-error :message="$error" />
    @elseif ($periods->isEmpty())
        <x-ui.state-empty title="Belum ada data" description="Periode muncul setelah ada jurnal." />
    @else
        <x-ui.table caption="Periode akuntansi">
            <thead class="border-b border-line bg-sunken">
                <tr>
                    <th scope="col" class="px-4 py-3 font-medium">Bulan</th>
                    <th scope="col" class="px-4 py-3 text-right font-medium">Jurnal</th>
                    <th scope="col" class="px-4 py-3 font-medium">Status</th>
                    <th scope="col" class="px-4 py-3 font-medium"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @foreach ($periods as $period)
                    <tr wire:key="p-{{ $period['key'] }}">
                        <td class="px-4 py-3 font-medium">{{ $period['month']->translatedFormat('F Y') }}</td>
                        <td class="px-4 py-3 text-right">{{ $period['entries'] }}</td>
                        <td class="px-4 py-3">
                            @if ($period['closed'])
                                <x-ui.badge tone="teal">Ditutup</x-ui.badge>
                                <span class="ml-1 text-muted">{{ $period['closed']->closed_at->translatedFormat('j M Y') }}, {{ $period['closed']->closer?->name }}</span>
                            @else
                                <x-ui.badge>Terbuka</x-ui.badge>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            @unless ($period['closed'])
                                <x-ui.button variant="secondary" wire:click="close({{ $period['month']->year }}, {{ $period['month']->month }})" wire:confirm="Tutup periode {{ $period['month']->translatedFormat('F Y') }}? Jurnal baru pada bulan ini tidak akan diterima." wire:loading.attr="disabled" wire:target="close({{ $period['month']->year }}, {{ $period['month']->month }})">Tutup periode</x-ui.button>
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-ui.table>
    @endif
</x-accounting.shell>
