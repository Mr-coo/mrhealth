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
    <x-ui.state-empty title="Belum ada kunjungan" description="Kunjungan akan tampil di sini setelah pasien didaftarkan ke poli." />
</div>
