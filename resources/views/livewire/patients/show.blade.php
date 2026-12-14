<div>
    <x-ui.page-header :title="$patient->name" :description="$patient->no_rm">
        @if (auth()->user()->hasAnyRole(['admin', 'pendaftaran']))
            <x-ui.button variant="secondary" :href="route('patients.edit', $patient)">Ubah data</x-ui.button>
        @endif
    </x-ui.page-header>

    @if (session('status'))
        <p role="status" class="mb-4 rounded-md border border-line bg-tint px-4 py-3 text-sm text-on-tint">{{ session('status') }}</p>
    @endif

    <dl class="mb-8 grid max-w-3xl gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
        <div><dt class="text-muted">NIK</dt><dd class="font-medium tabular-nums">{{ $patient->nik }}</dd></div>
        <div><dt class="text-muted">Nomor BPJS</dt><dd class="font-medium tabular-nums">{{ $patient->no_bpjs ?? 'Pasien umum' }}</dd></div>
        <div><dt class="text-muted">Jenis kelamin</dt><dd class="font-medium">{{ $patient->gender->label() }}</dd></div>
        <div><dt class="text-muted">Tanggal lahir</dt><dd class="font-medium">{{ $patient->birth_date->format('d/m/Y') }}</dd></div>
        <div><dt class="text-muted">Telepon</dt><dd class="font-medium tabular-nums">{{ $patient->phone }}</dd></div>
        <div><dt class="text-muted">Alamat</dt><dd class="font-medium">{{ $patient->address }}</dd></div>
    </dl>

    <h2 class="mb-3 text-lg font-semibold">Riwayat kunjungan</h2>
    @if ($visits->isEmpty())
        <x-ui.state-empty title="Belum ada kunjungan" description="Kunjungan akan tampil di sini setelah pasien didaftarkan ke poli." />
    @else
        <ul class="max-w-3xl divide-y divide-line rounded-md border border-line bg-raised">
            @foreach ($visits as $visit)
                <li wire:key="h-{{ $visit->id }}" class="px-4 py-3 text-sm">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="font-medium">{{ $visit->visit_date->format('d/m/Y') }} &middot; {{ $visit->poli->name }}</span>
                        <x-ui.badge>{{ $visit->status->label() }}</x-ui.badge>
                    </div>
                    @if (auth()->user()->hasAnyRole(['admin', 'dokter', 'perawat']))
                    <p class="mt-1 text-muted">
                        @forelse ($visit->diagnoses as $d)
                            <span class="mr-3">{{ $d->icd10_code }} {{ $d->icd10?->name }}@if ($d->is_primary) (utama)@endif</span>
                        @empty
                            Belum ada diagnosis
                        @endforelse
                    </p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</div>
