<x-integration.shell active="integration.logs" title="Log API" description="Setiap panggilan ke BPJS dan SatuSehat. Tanda tangan, user key, token, dan rahasia klien tidak disimpan.">
    <div class="mb-4 flex flex-wrap items-end gap-4">
        <div class="w-full max-w-xs">
            <x-ui.select label="Layanan" name="service" wire:model.live="service">
                <option value="">Semua layanan</option>
                @foreach ($services as $s)
                    <option value="{{ $s->value }}">{{ match ($s) { App\Enums\IntegrationService::BpjsVclaim => 'BPJS VClaim', App\Enums\IntegrationService::BpjsAntrean => 'BPJS Antrean RS', App\Enums\IntegrationService::SatuSehat => 'SatuSehat' } }}</option>
                @endforeach
            </x-ui.select>
        </div>
        <label class="flex min-h-11 items-center gap-2 text-sm font-medium">
            <input type="checkbox" wire:model.live="onlyFailed" class="size-4 accent-brand-600">
            Hanya yang gagal
        </label>
    </div>

    <div wire:loading.delay wire:target="service,onlyFailed,gotoPage,nextPage,previousPage">
        <x-ui.state-loading />
    </div>

    <div wire:loading.remove wire:target="service,onlyFailed,gotoPage,nextPage,previousPage">
        @if ($error)
            <x-ui.state-error :message="$error" />
        @elseif ($logs->isEmpty())
            <x-ui.state-empty title="Belum ada log" :description="$service !== '' || $onlyFailed ? 'Tidak ada log yang cocok dengan filter.' : 'Panggilan ke BPJS dan SatuSehat muncul di sini setelah dijalankan.'" />
        @else
            <x-ui.table caption="Log panggilan integrasi">
                <thead class="border-b border-line bg-sunken">
                    <tr>
                        <th scope="col" class="px-4 py-3 font-medium">Waktu</th>
                        <th scope="col" class="px-4 py-3 font-medium">Layanan</th>
                        <th scope="col" class="px-4 py-3 font-medium">Panggilan</th>
                        <th scope="col" class="px-4 py-3 font-medium">Status</th>
                        <th scope="col" class="px-4 py-3 text-right font-medium">Durasi</th>
                        <th scope="col" class="px-4 py-3 font-medium"><span class="sr-only">Aksi</span></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-line">
                    @foreach ($logs as $log)
                        <tr wire:key="log-{{ $log->id }}">
                            <td class="whitespace-nowrap px-4 py-3">{{ $log->created_at->translatedFormat('j M Y H:i:s') }}</td>
                            <td class="px-4 py-3">{{ $log->service->value }}</td>
                            <td class="max-w-md truncate px-4 py-3" title="{{ $log->url }}"><span class="font-medium">{{ $log->method }}</span> {{ $log->url }}</td>
                            <td class="px-4 py-3">
                                {{ $log->status_code ?? '-' }}
                                <x-ui.badge :tone="$log->ok ? 'neutral' : 'amber'">{{ $log->ok ? 'Berhasil' : 'Gagal' }}</x-ui.badge>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-right">{{ $log->duration_ms }} ms</td>
                            <td class="px-4 py-3 text-right">
                                <x-ui.button variant="secondary" wire:click="show({{ $log->id }})" aria-label="Lihat detail log {{ $log->id }}">Detail</x-ui.button>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>
            <div class="mt-4">{{ $logs->links() }}</div>
        @endif
    </div>

    @if ($selected)
        @php($log = $selected['log'])
        <div wire:keydown.escape.window="close" class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/50 p-4 sm:p-8">
            <div role="dialog" aria-modal="true" aria-labelledby="log-dialog-title" x-data x-init="$nextTick(() => $refs.close.focus())"
                 class="w-full max-w-3xl rounded-md border border-line bg-raised p-4 text-fg shadow-lg sm:p-6">
                <div class="mb-4 flex items-start justify-between gap-4">
                    <div>
                        <h2 id="log-dialog-title" class="text-lg font-semibold">Detail log #{{ $log->id }}</h2>
                        <p class="mt-1 break-all text-sm text-muted">{{ $log->method }} {{ $log->url }}</p>
                        <p class="mt-1 text-sm">Status {{ $log->status_code ?? 'tanpa respons' }}, {{ $log->duration_ms }} ms,
                            {{ $log->created_at->translatedFormat('j M Y H:i:s') }}</p>
                    </div>
                    <x-ui.button variant="secondary" wire:click="close" x-ref="close">Tutup</x-ui.button>
                </div>

                @if ($log->error)
                    <p role="alert" class="mb-4 rounded-md border border-danger px-3 py-2 text-sm font-medium text-danger">{{ $log->error }}</p>
                @endif

                <h3 class="mb-1 text-sm font-semibold">Permintaan</h3>
                <pre class="mb-4 max-h-72 overflow-auto rounded-md border border-line bg-sunken p-3 text-xs" tabindex="0">{{ $selected['request'] }}</pre>

                <h3 class="mb-1 text-sm font-semibold">Respons</h3>
                @if ($selected['response'] === null)
                    <p class="text-sm text-muted">Tidak ada respons.</p>
                @else
                    <pre class="max-h-72 overflow-auto rounded-md border border-line bg-sunken p-3 text-xs" tabindex="0">{{ $selected['response'] }}</pre>
                @endif
            </div>
        </div>
    @endif
</x-integration.shell>
