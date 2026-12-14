@php($rp = fn (int $v) => \App\Support\Money::rp($v))
@unless ($report['balanced'])
    <p role="alert" class="mb-4 rounded-md border border-warn-text bg-warn-fill px-4 py-3 text-sm font-medium text-warn-text">
        Neraca tidak seimbang: aset {{ $rp($report['total_assets']) }}, kewajiban dan ekuitas {{ $rp($report['total_liabilities_equity']) }}. Periksa jurnal yang tidak lengkap.
    </p>
@endunless
<x-ui.table caption="Neraca">
    <thead class="sr-only"><tr><th scope="col">Uraian</th><th scope="col">Jumlah</th></tr></thead>
    <tbody class="divide-y divide-line">
        <tr class="bg-sunken"><th scope="colgroup" colspan="2" class="px-4 py-3 font-semibold">Aset</th></tr>
        @foreach ($report['assets'] as $row)
            <tr><td class="px-4 py-3">{{ $row['code'] }} {{ $row['name'] }}</td><td class="px-4 py-3 text-right">{{ $rp($row['amount']) }}</td></tr>
        @endforeach
        <tr class="font-semibold"><th scope="row" class="px-4 py-3 text-left">Total aset</th><td class="px-4 py-3 text-right">{{ $rp($report['total_assets']) }}</td></tr>
    </tbody>
    <tbody class="divide-y divide-line">
        <tr class="bg-sunken"><th scope="colgroup" colspan="2" class="px-4 py-3 font-semibold">Kewajiban</th></tr>
        @forelse ($report['liabilities'] as $row)
            <tr><td class="px-4 py-3">{{ $row['code'] }} {{ $row['name'] }}</td><td class="px-4 py-3 text-right">{{ $rp($row['amount']) }}</td></tr>
        @empty
            <tr><td colspan="2" class="px-4 py-3 text-muted">Tidak ada.</td></tr>
        @endforelse
        <tr class="bg-sunken"><th scope="colgroup" colspan="2" class="px-4 py-3 font-semibold">Ekuitas</th></tr>
        @foreach ($report['equity'] as $row)
            <tr><td class="px-4 py-3">{{ $row['code'] }} {{ $row['name'] }}</td><td class="px-4 py-3 text-right">{{ $rp($row['amount']) }}</td></tr>
        @endforeach
        <tr><td class="px-4 py-3">Laba berjalan</td><td class="px-4 py-3 text-right">{{ $rp($report['current_earnings']) }}</td></tr>
        <tr class="font-semibold"><th scope="row" class="px-4 py-3 text-left">Total kewajiban dan ekuitas</th><td class="px-4 py-3 text-right">{{ $rp($report['total_liabilities_equity']) }}</td></tr>
    </tbody>
</x-ui.table>
