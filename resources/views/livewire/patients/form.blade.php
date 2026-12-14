<div>
    <x-ui.page-header :title="$patient ? 'Ubah pasien' : 'Pasien baru'" :description="$patient ? $patient->no_rm : 'Nomor rekam medis dibuat otomatis saat disimpan.'" />

    <form wire:submit="save" novalidate class="max-w-2xl space-y-4">
        <x-ui.input label="NIK" name="nik" wire:model="nik" inputmode="numeric" maxlength="16" hint="16 digit." />
        <div>
            <x-ui.input label="Nomor IHS SatuSehat (opsional)" name="ihs_number" wire:model="ihs_number" id="f-ihs_number" autocomplete="off" hint="Cari IHS mengisi nomor ini dari SatuSehat berdasarkan NIK." />
            <div class="mt-2">
                <x-ui.button variant="secondary" wire:click="lookupIhs" wire:loading.attr="disabled" wire:target="lookupIhs">
                    <span wire:loading.remove wire:target="lookupIhs">Cari IHS</span>
                    <span wire:loading wire:target="lookupIhs" hidden>Mencari</span>
                </x-ui.button>
                @if ($ihsStatus)
                    <p role="status" class="mt-2 text-sm text-fg">{{ $ihsStatus }}</p>
                @elseif ($ihsError)
                    <p role="alert" class="mt-2 text-sm font-medium text-danger">{{ $ihsError }}</p>
                @endif
            </div>
        </div>
        <x-ui.input label="Nomor BPJS (opsional)" name="no_bpjs" wire:model="no_bpjs" inputmode="numeric" maxlength="13" hint="13 digit, kosongkan untuk pasien umum." />
        <x-ui.input label="Nama lengkap" name="name" wire:model="name" autocomplete="off" />
        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.select label="Jenis kelamin" name="gender" wire:model="gender">
                @foreach (\App\Enums\Gender::cases() as $g)
                    <option value="{{ $g->value }}">{{ $g->label() }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.input label="Tanggal lahir" name="birth_date" type="date" wire:model="birth_date" />
        </div>
        <x-ui.input label="Alamat" name="address" wire:model="address" autocomplete="off" />
        <x-ui.input label="Telepon" name="phone" type="tel" wire:model="phone" inputmode="tel" />

        <div class="flex flex-wrap gap-2">
            <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">
                <span wire:loading.remove wire:target="save">Simpan</span>
                <span wire:loading wire:target="save" hidden>Menyimpan</span>
            </x-ui.button>
            <x-ui.button variant="secondary" :href="$patient ? route('patients.show', $patient) : route('patients.index')">Batal</x-ui.button>
        </div>
    </form>
</div>
