@php
    // OperationOutcome answers carry the readable text in issue[].details.text or diagnostics.
    $reason = function (?string $response): string {
        $data = json_decode((string) $response, true);
        if (is_array($data) && isset($data['issue'])) {
            $first = $data['issue'][0] ?? [];

            return (string) ($first['details']['text'] ?? $first['diagnostics'] ?? 'Ditolak oleh SatuSehat');
        }

        return \Illuminate\Support\Str::limit((string) $response, 200);
    };
@endphp
<x-integration.shell active="integration.satusehat" title="Sinkronisasi SatuSehat" description="Status pengiriman tiap kunjungan ke SatuSehat. Kunjungan yang gagal dapat dikirim ulang.">
    <div class="mb-4">
        <label class="flex min-h-11 items-center gap-2 text-sm font-medium">
            <input type="checkbox" wire:model.live="onlyFailed" class="size-4 accent-brand-600">
            Hanya yang gagal
        </label>
    </div>

    <div wire:loading.delay wire:target="onlyFailed,gotoPage,nextPage,previousPage">
        <x-ui.state-loading />
    </div>

    <div wire:loading.remove wire:target="onlyFailed,gotoPage,nextPage,previousPage">
        @if ($error)
            <x-ui.state-error :message="$error" />
        @elseif ($visits->isEmpty())
            <x-ui.state-empty title="Belum ada sinkronisasi" :description="$onlyFailed ? 'Tidak ada kunjungan yang gagal dikirim.' : 'Kunjungan yang selesai diperiksa dikirim ke SatuSehat dan muncul di sini.'" />
        @else
            <x-ui.table caption="Status sinkronisasi SatuSehat per kunjungan">
                <thead class="border-b border-line bg-sunken">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Kunjungan</th>
                        <th scope="col" class="px-4 py-3 font-medium">Pasien</th>
                        <th scope="col" class="px-4 py-3 font-medium">Status</th>
                        <th scope="col" class="px-4 py-3 font-medium">Keterangan</th>
                        <th scope="col" class="px-4 py-3 font-medium"><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($visits as $visit)
                        @php
                            $rows = $visit->satusehatSyncs;
                            $success = $rows->where('status', App\Enums\SyncStatus::Success)->count();
                            $failed = $rows->where('status', App\Enums\SyncStatus::Failed);
                            $pending = $rows->where('status', App\Enums\SyncStatus::Pending)->count();
                            // A failed 'Bundle' row without local_ref means nothing was sent at all.
                            $bundleFailure = $failed->first(fn ($r) => $r->resource_type === 'Bundle' && $r->local_ref === null);
                        @endphp
                        <tr wire:key="visit-{{ $visit->id }}">
                            <td class="whitespace-nowrap px-4 py-3 font-medium">{{ $visit->booking_code }}</td>
                            <td class="px-4 py-3">{{ $visit->patient?->name }}</td>
                            <td class="px-4 py-3">
                                @if ($failed->isNotEmpty())
                                    <x-ui.badge tone="amber">Gagal</x-ui.badge>
                                @elseif ($pending > 0)
                                    <x-ui.badge>Menunggu</x-ui.badge>
                                @else
                                    <x-ui.badge tone="teal">Berhasil</x-ui.badge>
                                @endif
                                <span class="ml-1 text-muted">{{ $success }} dari {{ $rows->count() }} resource</span>
                            </td>
                            <td class="max-w-md px-4 py-3">
                                @if ($bundleFailure)
                                    <p class="font-medium">Tidak ada yang terkirim.</p>
                                    <p>{{ $bundleFailure->response }}</p>
                                @elseif ($failed->isNotEmpty())
                                    <p>{{ $failed->count() }} resource gagal: {{ $reason($failed->first()->response) }}</p>
                                @elseif ($success === $rows->count())
                                    <span class="text-muted">Semua resource diterima SatuSehat.</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if ($failed->isNotEmpty() && $success === 0)
                                    <x-ui.button variant="secondary" wire:click="retry({{ $visit->id }})" wire:loading.attr="disabled" wire:target="retry({{ $visit->id }})" aria-label="Kirim ulang kunjungan {{ $visit->booking_code }}">Kirim ulang</x-ui.button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
            <div class="mt-4">{{ $visits->links() }}</div>
        @endif
    </div>
</x-integration.shell>
