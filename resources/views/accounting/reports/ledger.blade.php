@php($rp = fn (int $v) => \App\Support\Money::rp($v))
<x-ui.table caption="Buku besar">
    <thead class="border-b border-line bg-sunken">
        <tr>
            <th scope="col" class="px-4 py-3 font-medium">Tanggal</th>
            <th scope="col" class="px-4 py-3 font-medium">No. jurnal</th>
            <th scope="col" class="px-4 py-3 font-medium">Keterangan</th>
            <th scope="col" class="px-4 py-3 text-right font-medium">Debit</th>
            <th scope="col" class="px-4 py-3 text-right font-medium">Kredit</th>
            <th scope="col" class="px-4 py-3 text-right font-medium">Saldo</th>
        </tr>
    </thead>
    <tbody class="divide-y divide-line">
        <tr class="bg-sunken font-medium">
            <td class="px-4 py-3" colspan="5">Saldo awal</td>
            <td class="px-4 py-3 text-right">{{ $rp($report['opening']) }}</td>
        </tr>
        @foreach ($report['rows'] as $row)
            <tr>
                <td class="whitespace-nowrap px-4 py-3">{{ \Illuminate\Support\Carbon::parse($row['date'])->translatedFormat('j M Y') }}</td>
                <td class="whitespace-nowrap px-4 py-3">{{ $row['number'] }}</td>
                <td class="px-4 py-3">{{ $row['description'] }}</td>
                <td class="px-4 py-3 text-right">{{ $row['debit'] ? $rp($row['debit']) : '' }}</td>
                <td class="px-4 py-3 text-right">{{ $row['credit'] ? $rp($row['credit']) : '' }}</td>
                <td class="px-4 py-3 text-right">{{ $rp($row['balance']) }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot class="border-t border-line bg-sunken font-semibold">
        <tr>
            <th scope="row" colspan="5" class="px-4 py-3">Saldo akhir</th>
            <td class="px-4 py-3 text-right">{{ $rp($report['closing']) }}</td>
        </tr>
    </tfoot>
</x-ui.table>
