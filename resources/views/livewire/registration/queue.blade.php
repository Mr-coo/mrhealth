<div>
    <x-ui.page-header title="Antrean hari ini" :description="now()->translatedFormat('l, j F Y')">
        @if (auth()->user()->hasAnyRole(['admin', 'pendaftaran']))
            <x-ui.button :href="route('registration.create')">Pendaftaran</x-ui.button>
        @endif
    </x-ui.page-header>

    @if ($error)
        <x-ui.state-error :message="$error" />
    @elseif ($groups->isEmpty())
        <x-ui.state-empty title="Belum ada kunjungan hari ini" description="Kunjungan yang didaftarkan hari ini muncul di sini, dikelompokkan per poli." />
    @else
        <div class="space-y-6">
            @foreach ($groups as $poliName => $visits)
                <section wire:key="g-{{ $loop->index }}" aria-labelledby="poli-{{ $loop->index }}">
                    <h2 id="poli-{{ $loop->index }}" class="mb-2 text-lg font-semibold">{{ $poliName }}</h2>
                    <x-ui.table :caption="'Antrean '.$poliName">
                        <thead class="border-b border-line bg-sunken">
                            <tr>
                                <th scope="col" class="px-4 py-3 font-medium">Antrean</th>
                                <th scope="col" class="px-4 py-3 font-medium">Pasien</th>
                                <th scope="col" class="px-4 py-3 font-medium">Dokter</th>
                                <th scope="col" class="px-4 py-3 font-medium">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($visits as $visit)
                                <tr wire:key="v-{{ $visit->id }}">
                                    <td class="px-4 py-3 font-medium tabular-nums">{{ $visit->queue_code }}</td>
                                    <td class="px-4 py-3">{{ $visit->patient->name }}</td>
                                    <td class="px-4 py-3">{{ $visit->practitioner->name }}</td>
                                    <td class="px-4 py-3"><x-ui.badge>{{ $visit->status->label() }}</x-ui.badge></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </x-ui.table>
                </section>
            @endforeach
        </div>
    @endif
</div>
