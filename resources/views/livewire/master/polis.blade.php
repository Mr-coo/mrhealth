<x-master.shell active="master.polis" title="Poli" description="Poliklinik dan kode yang dipakai untuk BPJS dan SatuSehat." noun="poli"
                :rows="$rows" :error="$error" :show-form="$showForm" :q="$q" search-label="Cari nama atau kode poli">
    <x-slot:form>
        <x-ui.input label="Nama poli" name="form.name" wire:model="form.name" id="f-name" />
        <div class="grid gap-4 sm:grid-cols-2">
            <x-ui.input label="Kode poli" name="form.code" wire:model="form.code" id="f-code" />
            <x-ui.input label="Kode poli BPJS" name="form.bpjs_code" wire:model="form.bpjs_code" id="f-bpjs" />
        </div>
        <x-ui.input label="ID lokasi SatuSehat (opsional)" name="form.satusehat_location_id" wire:model="form.satusehat_location_id" id="f-loc" />
    </x-slot:form>

    <thead class="border-b border-line bg-sunken">
        <tr>
            <th scope="col" class="px-4 py-3 font-medium">Nama</th>
            <th scope="col" class="px-4 py-3 font-medium">Kode</th>
            <th scope="col" class="px-4 py-3 font-medium">Kode BPJS</th>
            <th scope="col" class="px-4 py-3 font-medium"><span class="sr-only">Aksi</span></th>
        </tr>
    </thead>
    <tbody class="divide-y divide-line">
        @foreach ($rows as $row)
            <tr wire:key="o-{{ $row->id }}">
                <td class="px-4 py-3 font-medium">{{ $row->name }}</td>
                <td class="px-4 py-3">{{ $row->code }}</td>
                <td class="px-4 py-3">{{ $row->bpjs_code }}</td>
                <td class="px-4 py-3 text-right"><x-ui.button variant="secondary" wire:click="edit({{ $row->id }})" :aria-label="'Ubah '.$row->name">Ubah</x-ui.button></td>
            </tr>
        @endforeach
    </tbody>
</x-master.shell>
