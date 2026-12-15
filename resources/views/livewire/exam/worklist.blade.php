<div>
    <x-ui.page-header title="Pemeriksaan" :description="'Pasien menunggu dan sedang diperiksa, '.now()->translatedFormat('l, j F Y')" />

    @if ($error)
        <x-ui.state-error :message="$error" />
    @elseif ($visits->isEmpty())
        <x-ui.state-empty title="Tidak ada pasien untuk diperiksa" description="Pasien yang terdaftar hari ini dan belum selesai diperiksa muncul di sini, juga pemeriksaan hari sebelumnya yang belum diselesaikan." />
    @else
        <x-ui.table caption="Daftar pemeriksaan">
            <thead class="border-b border-line bg-sunken">
                <tr>
                    <th scope="col" class="px-4 py-3 font-medium">Tanggal</th>
                    <th scope="col" class="px-4 py-3 font-medium">Antrean</th>
                    <th scope="col" class="px-4 py-3 font-medium">Pasien</th>
                    <th scope="col" class="px-4 py-3 font-medium">Poli</th>
                    <th scope="col" class="px-4 py-3 font-medium">Dokter</th>
                    <th scope="col" class="px-4 py-3 font-medium">Status</th>
                    <th scope="col" class="px-4 py-3 font-medium"><span class="sr-only">Aksi</span></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @foreach ($visits as $visit)
                    <tr wire:key="v-{{ $visit->id }}">
                        <td class="px-4 py-3 tabular-nums">
                            {{ $visit->visit_date->translatedFormat('j M Y') }}
                            @if ($visit->visit_date->lt(today())) <x-ui.badge tone="amber">Hari sebelumnya</x-ui.badge> @endif
                        </td>
                        <td class="px-4 py-3 font-medium tabular-nums">{{ $visit->queue_code }}</td>
                        <td class="px-4 py-3">{{ $visit->patient->name }}</td>
                        <td class="px-4 py-3">{{ $visit->poli->name }}</td>
                        <td class="px-4 py-3">{{ $visit->practitioner->name }}</td>
                        <td class="px-4 py-3"><x-ui.badge :tone="$visit->status->value === 'diperiksa' ? 'teal' : 'neutral'">{{ $visit->status->label() }}</x-ui.badge></td>
                        <td class="px-4 py-3 text-right">
                            <x-ui.button variant="secondary" :href="route('exam.form', $visit)">Buka</x-ui.button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-ui.table>
    @endif
</div>
