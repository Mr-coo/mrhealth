<div>
    <x-ui.page-header title="Pasien" description="Cari berdasarkan nama, NIK, atau nomor rekam medis.">
        @if (auth()->user()->hasAnyRole(['admin', 'pendaftaran']))
            <x-ui.button :href="route('patients.create')">Tambah pasien</x-ui.button>
        @endif
    </x-ui.page-header>

    <div class="mb-4 max-w-md">
        <x-ui.input label="Cari pasien" name="q" type="search" wire:model.live.debounce.300ms="q" placeholder="Nama, NIK, atau RM-000001" />
    </div>

    <div wire:loading.delay wire:target="q,gotoPage,nextPage,previousPage">
        <x-ui.state-loading label="Memuat pasien" />
    </div>

    <div wire:loading.remove wire:target="q,gotoPage,nextPage,previousPage">
        @if ($error)
            <x-ui.state-error :message="$error" />
        @elseif ($patients->isEmpty())
            <x-ui.state-empty title="Tidak ada pasien" :description="$q !== '' ? 'Tidak ada pasien yang cocok dengan pencarian. Periksa ejaan atau coba kata kunci lain.' : 'Belum ada pasien terdaftar.'" />
        @else
            <x-ui.table caption="Daftar pasien">
                <thead class="border-b border-line bg-sunken">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">No. RM</th>
                        <th scope="col" class="px-4 py-3 font-medium">Nama</th>
                        <th scope="col" class="px-4 py-3 font-medium">NIK</th>
                        <th scope="col" class="px-4 py-3 font-medium">BPJS</th>
                        <th scope="col" class="px-4 py-3 font-medium">Telepon</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($patients as $patient)
                        <tr wire:key="p-{{ $patient->id }}">
                            <td class="px-4 py-3">{{ $patient->no_rm }}</td>
                            <td class="px-4 py-3"><a href="{{ route('patients.show', $patient) }}" class="font-medium text-primary underline">{{ $patient->name }}</a></td>
                            <td class="px-4 py-3">{{ $patient->nik }}</td>
                            <td class="px-4 py-3">{{ $patient->no_bpjs ?? 'Umum' }}</td>
                            <td class="px-4 py-3">{{ $patient->phone }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
            <div class="mt-4">{{ $patients->links() }}</div>
        @endif
    </div>
</div>
