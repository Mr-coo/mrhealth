@php($rp = fn (int $v) => \App\Support\Money::rp($v))
<x-ui.table caption="Laporan laba rugi">
    <thead class="sr-only"><tr><th scope="col">Uraian</th><th scope="col">Jumlah</th></tr></thead>
    @foreach ([['Pendapatan', 'revenue', 'total_revenue', 'Total pendapatan'], ['Beban', 'expense', 'total_expense', 'Total beban']] as [$heading, $key, $totalKey, $totalLabel])
        <tbody class="divide-y divide-line">
            <tr class="bg-sunken"><th scope="colgroup" colspan="2" class="px-4 py-3 font-semibold">{{ $heading }}</th></tr>
            @forelse ($report[$key] as $row)
                <tr>
                    <td class="px-4 py-3">{{ $row['code'] }} {{ $row['name'] }}</td>
                    <td class="px-4 py-3 text-right">{{ $rp($row['amount']) }}</td>
                </tr>
            @empty
                <tr><td colspan="2" class="px-4 py-3 text-muted">Tidak ada.</td></tr>
            @endforelse
            <tr class="font-semibold">
                <th scope="row" class="px-4 py-3 text-left">{{ $totalLabel }}</th>
                <td class="px-4 py-3 text-right">{{ $rp($report[$totalKey]) }}</td>
            </tr>
        </tbody>
    @endforeach
    <tfoot class="border-t border-line bg-sunken font-semibold">
        <tr>
            <th scope="row" class="px-4 py-3 text-left">{{ $report['net_income'] >= 0 ? 'Laba bersih' : 'Rugi bersih' }}</th>
            <td class="px-4 py-3 text-right">{{ $rp($report['net_income']) }}</td>
        </tr>
    </tfoot>
</x-ui.table>
