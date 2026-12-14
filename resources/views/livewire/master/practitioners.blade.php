<x-master.shell active="master.practitioners" title="Tenaga medis" description="Dokter dan tenaga medis beserta poli dan nomor SIP." noun="tenaga medis"
                :rows="$rows" :error="$error" :show-form="$showForm" :q="$q" search-label="Cari nama, NIK, atau SIP">
    <x-slot:form>
        <x-ui.input label="Nama" name="form.name" wire:model="form.name" id="f-name" />
        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.input label="NIK" name="form.nik" wire:model="form.nik" id="f-nik" inputmode="numeric" maxlength="16" />
            <x-ui.input label="Nomor SIP" name="form.sip" wire:model="form.sip" id="f-sip" />
            <x-ui.select label="Poli" name="form.poli_id" wire:model="form.poli_id" id="f-poli">
                <option value="">Pilih poli</option>
                @foreach ($polis as $poli)
                    <option value="{{ $poli->id }}">{{ $poli->name }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.input label="Kode DPJP BPJS (opsional)" name="form.bpjs_dpjp_code" wire:model="form.bpjs_dpjp_code" id="f-dpjp" />
        </div>
        <div>
            <x-ui.input label="Nomor IHS SatuSehat (opsional)" name="form.ihs_number" wire:model="form.ihs_number" id="f-ihs" autocomplete="off" hint="Cari IHS mengisi nomor ini dari SatuSehat berdasarkan NIK." />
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
    </x-slot:form>

    <thead class="border-b border-line bg-sunken">
        <tr>
            <th scope="col" class="px-4 py-3 font-medium">Nama</th>
            <th scope="col" class="px-4 py-3 font-medium">Poli</th>
            <th scope="col" class="px-4 py-3 font-medium">SIP</th>
            <th scope="col" class="px-4 py-3 font-medium">Kode DPJP</th>
            <th scope="col" class="px-4 py-3 font-medium"><span class="sr-only">Aksi</span></th>
        </tr>
    </thead>
    <tbody class="divide-y divide-line">
        @foreach ($rows as $row)
            <tr wire:key="d-{{ $row->id }}">
                <td class="px-4 py-3 font-medium">{{ $row->name }}</td>
                <td class="px-4 py-3">{{ $row->poli?->name }}</td>
                <td class="px-4 py-3">{{ $row->sip }}</td>
                <td class="px-4 py-3">{{ $row->bpjs_dpjp_code ?? '-' }}</td>
                <td class="px-4 py-3 text-right"><x-ui.button variant="secondary" wire:click="edit({{ $row->id }})" :aria-label="'Ubah '.$row->name">Ubah</x-ui.button></td>
            </tr>
        @endforeach
    </tbody>
</x-master.shell>
