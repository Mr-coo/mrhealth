<div>
    <x-ui.page-header title="Pendaftaran" description="Cari pasien, pilih poli dan dokter, lalu daftarkan kunjungan hari ini." />

    @if ($registeredCode)
        <div role="status" class="mb-4 max-w-2xl rounded-md border border-line bg-tint p-4 text-on-tint">
            <p class="text-sm">Pasien terdaftar. Nomor antrean:</p>
            <p class="text-2xl font-semibold tabular-nums">{{ $registeredCode }}</p>
            <a href="{{ route('registration.queue') }}" class="mt-2 inline-block text-sm font-medium underline">Lihat antrean hari ini</a>
        </div>
    @endif

    @if ($error)
        <x-ui.state-error :message="$error" />
    @else
        <form wire:submit="register" novalidate class="max-w-2xl space-y-4">
            <div>
                @if ($selected)
                    <p class="mb-1 text-sm font-medium">Pasien</p>
                    <div class="flex items-center justify-between gap-3 rounded-md border border-line bg-raised p-3">
                        <div>
                            <p class="font-medium">{{ $selected->name }}</p>
                            <p class="text-sm text-muted">{{ $selected->no_rm }} &middot; NIK {{ $selected->nik }} &middot; BPJS {{ $selected->no_bpjs ?? '-' }}</p>
                        </div>
                        <x-ui.button variant="secondary" wire:click="clearPatient">Ganti</x-ui.button>
                    </div>
                    <div class="mt-2">
                        <x-ui.button variant="secondary" wire:click="checkEligibility" wire:loading.attr="disabled" wire:target="checkEligibility">
                            <span wire:loading.remove wire:target="checkEligibility">Cek Kepesertaan</span>
                            <span wire:loading wire:target="checkEligibility" hidden>Memeriksa</span>
                        </x-ui.button>
                        @if ($eligibility)
                            <dl role="status" class="mt-2 grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 rounded-md border border-line bg-tint p-3 text-sm text-on-tint">
                                <dt>Nama peserta</dt><dd class="font-medium">{{ $eligibility['nama'] }}</dd>
                                <dt>No. kartu</dt><dd class="tabular-nums">{{ $eligibility['kartu'] }}</dd>
                                <dt>Hak kelas</dt><dd class="font-medium">{{ $eligibility['kelas'] }}</dd>
                                <dt>Status</dt><dd class="font-medium">{{ $eligibility['status'] }}</dd>
                            </dl>
                        @elseif ($eligibilityError)
                            <p role="alert" class="mt-2 text-sm font-medium text-danger">{{ $eligibilityError }}</p>
                        @endif
                    </div>
                @else
                    <x-ui.input label="Cari pasien" name="q" type="search" wire:model.live.debounce.300ms="q" placeholder="Nama, NIK, No. RM, atau No. BPJS" autocomplete="off" />
                    <div wire:loading.delay wire:target="q" class="mt-2"><x-ui.state-loading label="Mencari pasien" /></div>
                    @if (trim($q) !== '')
                        <div wire:loading.remove wire:target="q" class="mt-2">
                            @if ($results->isEmpty())
                                <p class="text-sm text-muted">Tidak ada pasien yang cocok. Periksa ejaan atau tambahkan pasien baru di menu Pasien.</p>
                            @else
                                <ul class="divide-y divide-line rounded-md border border-line bg-raised">
                                    @foreach ($results as $p)
                                        <li wire:key="r-{{ $p->id }}">
                                            <button type="button" wire:click="selectPatient({{ $p->id }})" class="min-h-11 w-full px-3 py-2 text-left hover:bg-sunken">
                                                <span class="font-medium">{{ $p->name }}</span>
                                                <span class="block text-sm text-muted">{{ $p->no_rm }} &middot; NIK {{ $p->nik }}</span>
                                            </button>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </div>
                    @endif
                @endif
                @error('patient_id') <p class="mt-1 text-sm font-medium text-danger">{{ $message }}</p> @enderror
                @error('patient') <p class="mt-1 text-sm font-medium text-danger">{{ $message }}</p> @enderror
            </div>

            <x-ui.select label="Poli" name="poli_id" wire:model.live="poli_id">
                <option value="">Pilih poli</option>
                @foreach ($polis as $poli)
                    <option value="{{ $poli->id }}">{{ $poli->name }} ({{ $poli->code }})</option>
                @endforeach
            </x-ui.select>

            <x-ui.select label="Dokter" name="practitioner_id" wire:model="practitioner_id" :disabled="! $poli_id" :hint="$poli_id && $doctors->isEmpty() ? 'Belum ada dokter di poli ini.' : null">
                <option value="">Pilih dokter</option>
                @foreach ($doctors as $doctor)
                    <option value="{{ $doctor->id }}">{{ $doctor->name }}</option>
                @endforeach
            </x-ui.select>

            <x-ui.select label="Pembayaran" name="payer" wire:model.live="payer">
                @foreach (\App\Enums\Payer::cases() as $p)
                    <option value="{{ $p->value }}">{{ $p->label() }}</option>
                @endforeach
            </x-ui.select>

            @if ($payer === 'bpjs')
                <x-ui.input label="Nomor rujukan" name="no_rujukan" wire:model="no_rujukan" autocomplete="off" hint="Wajib untuk pasien BPJS." />
            @endif

            <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="register">
                <span wire:loading.remove wire:target="register">Daftarkan</span>
                <span wire:loading wire:target="register" hidden>Mendaftarkan</span>
            </x-ui.button>
        </form>
    @endif
</div>
