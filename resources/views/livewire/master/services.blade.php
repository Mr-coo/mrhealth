<x-master.shell active="master.services" title="Layanan" description="Tindakan dan tarifnya dalam rupiah." noun="layanan"
                :rows="$rows" :error="$error" :show-form="$showForm" :q="$q" search-label="Cari layanan atau kode ICD-9-CM">
    <x-slot:form>
        <x-ui.input label="Nama layanan" name="form.name" wire:model="form.name" id="f-name" />
        <x-ui.input label="Tarif (Rp)" name="form.price" type="number" min="0" step="1" inputmode="numeric" wire:model="form.price" id="f-price" />
        <x-ui.input label="Kode ICD-9-CM (opsional)" name="form.icd9cm_code" wire:model="form.icd9cm_code" id="f-icd9" />
    </x-slot:form>

    <thead class="border-b border-line bg-sunken">
        <tr>
            <th scope="col" class="px-4 py-3 font-medium">Nama</th>
            <th scope="col" class="px-4 py-3 font-medium">ICD-9-CM</th>
            <th scope="col" class="px-4 py-3 text-right font-medium">Tarif</th>
            <th scope="col" class="px-4 py-3 font-medium"><span class="sr-only">Aksi</span></th>
        </tr>
    </thead>
    <tbody class="divide-y divide-line">
        @foreach ($rows as $row)
            <tr wire:key="s-{{ $row->id }}">
                <td class="px-4 py-3 font-medium">{{ $row->name }}</td>
                <td class="px-4 py-3">{{ $row->icd9cm_code ?? '-' }}</td>
                <td class="px-4 py-3 text-right">Rp {{ number_format($row->price, 0, ',', '.') }}</td>
                <td class="px-4 py-3 text-right"><x-ui.button variant="secondary" wire:click="edit({{ $row->id }})" :aria-label="'Ubah '.$row->name">Ubah</x-ui.button></td>
            </tr>
        @endforeach
    </tbody>
</x-master.shell>
