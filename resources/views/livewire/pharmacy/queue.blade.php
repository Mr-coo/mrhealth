<x-pharmacy.shell active="pharmacy.queue" title="Farmasi" description="Resep menunggu penyerahan. Stok dikurangi saat obat diserahkan.">
    @error('stock') <p role="alert" class="mb-4 rounded-md border border-danger px-4 py-3 text-sm font-medium text-danger">{{ $message }}</p> @enderror
    @error('prescription') <p role="alert" class="mb-4 rounded-md border border-danger px-4 py-3 text-sm font-medium text-danger">{{ $message }}</p> @enderror

    @if ($error)
        <x-ui.state-error :message="$error" />
    @elseif ($prescriptions->isEmpty())
        <x-ui.state-empty title="Tidak ada resep menunggu" description="Resep dari pemeriksaan yang sudah selesai muncul di sini." />
    @else
        <div class="space-y-4">
            @foreach ($prescriptions as $rx)
                <section wire:key="rx-{{ $rx->id }}" aria-labelledby="rx-{{ $rx->id }}-title" class="rounded-md border border-line bg-raised p-4">
                    <div class="mb-3 flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h2 id="rx-{{ $rx->id }}-title" class="text-base font-semibold">{{ $rx->visit->patient->name }}</h2>
                            <p class="text-sm text-muted">{{ $rx->visit->queue_code }} &middot; {{ $rx->visit->poli->name }}</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            @if ($decliningId !== $rx->id)
                                <x-ui.button variant="secondary" wire:click="startDecline({{ $rx->id }})" :aria-label="'Obat tidak diambil, '.$rx->visit->patient->name">Obat tidak diambil</x-ui.button>
                            @endif
                            <x-ui.button wire:click="dispense({{ $rx->id }})" wire:loading.attr="disabled" wire:target="dispense({{ $rx->id }})">
                                <span wire:loading.remove wire:target="dispense({{ $rx->id }})">Serahkan obat</span>
                                <span wire:loading wire:target="dispense({{ $rx->id }})">Memproses</span>
                            </x-ui.button>
                        </div>
                    </div>
                    @if ($decliningId === $rx->id)
                        <form wire:submit="decline" novalidate class="mb-3 flex flex-wrap items-end gap-3 rounded-md bg-sunken p-3">
                            <div class="min-w-64 flex-1">
                                <x-ui.input label="Alasan obat tidak diambil" name="declineReason" wire:model="declineReason" id="f-decline-reason" autofocus />
                            </div>
                            <x-ui.button type="submit" variant="danger" wire:loading.attr="disabled" wire:target="decline">
                                <span wire:loading.remove wire:target="decline">Tandai tidak diambil</span>
                                <span wire:loading wire:target="decline">Memproses</span>
                            </x-ui.button>
                            <x-ui.button variant="secondary" wire:click="stopDecline">Tutup</x-ui.button>
                        </form>
                    @endif
                    <x-ui.table :caption="'Obat resep '.$rx->visit->patient->name">
                        <thead class="border-b border-line bg-sunken">
                            <tr>
                                <th scope="col" class="px-4 py-3 font-medium">Obat</th>
                                <th scope="col" class="px-4 py-3 text-right font-medium">Jumlah</th>
                                <th scope="col" class="px-4 py-3 font-medium">Aturan pakai</th>
                                <th scope="col" class="px-4 py-3 text-right font-medium">Stok</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($rx->items as $item)
                                <tr wire:key="rxi-{{ $item->id }}">
                                    <td class="px-4 py-3 font-medium">{{ $item->medicine->name }}</td>
                                    <td class="px-4 py-3 text-right">{{ $item->quantity }} {{ $item->medicine->unit }}</td>
                                    <td class="px-4 py-3">{{ $item->dose }}@if ($item->instructions), {{ $item->instructions }}@endif</td>
                                    <td class="px-4 py-3 text-right">
                                        {{ $item->medicine->stock }}
                                        @if ($item->medicine->stock < $item->quantity) <x-ui.badge tone="amber">Tidak cukup</x-ui.badge> @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </x-ui.table>
                </section>
            @endforeach
        </div>
    @endif
</x-pharmacy.shell>
