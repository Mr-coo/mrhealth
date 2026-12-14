@php($rp = fn (int $v) => \App\Support\Money::rp($v))
<x-ui.table caption="Neraca saldo">
    <thead class="border-b border-line bg-sunken">
        <tr>
            <th scope="col" class="px-4 py-3 font-medium">Kode</th>
            <th scope="col" class="px-4 py-3 font-medium">Akun</th>
            <th scope="col" class="px-4 py-3 text-right font-medium">Debit</th>
            <th scope="col" class="px-4 py-3 text-right font-medium">Kredit</th>
        </tr>
    </thead>
    <tbody class="divide-y divide-line">
        @foreach ($report['rows'] as $row)
            <tr>
                <td class="px-4 py-3">{{ $row['code'] }}</td>
                <td class="px-4 py-3 font-medium">{{ $row['name'] }}</td>
                <td class="px-4 py-3 text-right">{{ $row['debit'] ? $rp($row['debit']) : '' }}</td>
                <td class="px-4 py-3 text-right">{{ $row['credit'] ? $rp($row['credit']) : '' }}</td>
            </tr>
        @endforeach
    </tbody>
    <tfoot class="border-t border-line bg-sunken font-semibold">
        <tr>
            <th scope="row" colspan="2" class="px-4 py-3">Total</th>
            <td class="px-4 py-3 text-right">{{ $rp($report['total_debit']) }}</td>
            <td class="px-4 py-3 text-right">{{ $rp($report['total_credit']) }}</td>
        </tr>
    </tfoot>
</x-ui.table>
