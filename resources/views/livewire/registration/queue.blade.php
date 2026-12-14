<div>
    <x-ui.page-header title="Antrean hari ini" :description="now()->translatedFormat('l, j F Y')">
        @if (auth()->user()->hasAnyRole(['admin', 'pendaftaran']))
            <x-ui.button :href="route('registration.create')">Pendaftaran</x-ui.button>
        @endif
    </x-ui.page-header>

    @if (session('status'))
        <p role="status" class="mb-4 rounded-md border border-line bg-tint px-4 py-3 text-sm text-on-tint">{{ session('status') }}</p>
    @endif

    @error('visit') <p role="alert" class="mb-4 rounded-md border border-danger px-4 py-3 text-sm font-medium text-danger">{{ $message }}</p> @enderror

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
                                @if ($canCancel)
                                    <th scope="col" class="px-4 py-3 font-medium"><span class="sr-only">Aksi</span></th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($visits as $visit)
                                <tr wire:key="v-{{ $visit->id }}">
                                    <td class="px-4 py-3 font-medium tabular-nums">{{ $visit->queue_code }}</td>
                                    <td class="px-4 py-3">{{ $visit->patient->name }}</td>
                                    <td class="px-4 py-3">{{ $visit->practitioner->name }}</td>
                                    <td class="px-4 py-3">
                                        <x-ui.badge>{{ $visit->status->label() }}</x-ui.badge>
                                        @if ($visit->no_sep)
                                            <p class="mt-1 text-xs text-muted tabular-nums">{{ $visit->sep_deleted_at ? 'SEP dihapus '.$visit->sep_deleted_at->translatedFormat('j M Y H:i') : 'SEP '.$visit->no_sep }}</p>
                                        @endif
                                    </td>
                                    @if ($canCancel)
                                        <td class="px-4 py-3 text-right">
                                            @if ($visit->status === \App\Enums\VisitStatus::Terdaftar && $cancellingId !== $visit->id)
                                                <x-ui.button variant="secondary" wire:click="startCancel({{ $visit->id }})" :aria-label="'Batalkan kunjungan '.$visit->queue_code">Batalkan</x-ui.button>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                                @if ($canCancel && $cancellingId === $visit->id)
                                    <tr wire:key="c-{{ $visit->id }}">
                                        <td colspan="5" class="bg-sunken px-4 py-3">
                                            <form wire:submit="cancel" novalidate class="flex flex-wrap items-end gap-3">
                                                <div class="min-w-64 flex-1">
                                                    <x-ui.input :label="'Alasan pembatalan '.$visit->queue_code" name="reason" wire:model="reason" id="f-cancel-reason" autofocus />
                                                </div>
                                                <x-ui.button type="submit" variant="danger" wire:loading.attr="disabled" wire:target="cancel">
                                                    <span wire:loading.remove wire:target="cancel">Batalkan kunjungan</span>
                                                    <span wire:loading wire:target="cancel" hidden>Memproses</span>
                                                </x-ui.button>
                                                <x-ui.button variant="secondary" wire:click="stopCancel">Tutup</x-ui.button>
                                            </form>
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </x-ui.table>
                </section>
            @endforeach
        </div>
    @endif
</div>
