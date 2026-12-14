<x-integration.shell active="integration.overview" title="Integrasi" description="Mode, uji koneksi, dan panggilan terakhir ke BPJS dan SatuSehat.">
    @if ($error)
        <x-ui.state-error :message="$error" />
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        @foreach ($services as $s)
            @php($log = $last[$s['key']] ?? null)
            @php($result = $results[$s['key']] ?? null)
            <section wire:key="svc-{{ $s['key'] }}" class="rounded-md border border-line bg-raised p-4" aria-labelledby="svc-{{ $s['key'] }}-title">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 id="svc-{{ $s['key'] }}-title" class="text-lg font-semibold">{{ $s['name'] }}</h2>
                    <x-ui.badge tone="teal">Mode: {{ $s['mode'] }}</x-ui.badge>
                </div>
                <p class="mt-1 text-sm text-muted">{{ $s['detail'] }}</p>

                <p class="mt-4 text-sm">
                    @if ($log)
                        Panggilan terakhir: {{ $log->created_at->translatedFormat('j M Y H:i') }},
                        {{ $log->method }} {{ $log->status_code ?? 'tanpa respons' }}
                        <x-ui.badge :tone="$log->ok ? 'neutral' : 'amber'">{{ $log->ok ? 'Berhasil' : 'Gagal' }}</x-ui.badge>
                    @else
                        Belum ada panggilan tercatat.
                    @endif
                </p>

                <div class="mt-4">
                    <x-ui.button variant="secondary" wire:click="{{ $s['test'] }}" wire:loading.attr="disabled" wire:target="{{ $s['test'] }}">
                        <span wire:loading.remove wire:target="{{ $s['test'] }}">Uji koneksi</span>
                        <span wire:loading wire:target="{{ $s['test'] }}" hidden>Menguji</span>
                    </x-ui.button>
                </div>

                @if ($result)
                    <p role="status" class="mt-3 rounded-md border px-3 py-2 text-sm {{ $result['ok'] ? 'border-line bg-tint text-on-tint' : 'border-danger font-medium text-danger' }}">{{ $result['message'] }}</p>
                @endif
            </section>
        @endforeach
    </div>
</x-integration.shell>
