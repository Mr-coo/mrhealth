@php
    $rp = fn (int $v) => \App\Support\Money::rp($v);
    $types = ['asset' => 'Aset', 'liability' => 'Kewajiban', 'equity' => 'Ekuitas', 'revenue' => 'Pendapatan', 'expense' => 'Beban'];
@endphp
<x-accounting.shell active="accounting.accounts" title="Akun" description="Bagan akun klinik. Kode dan jenis akun tetap; akun tidak dihapus, hanya dapat dinonaktifkan agar tidak muncul di jurnal baru.">
    @if ($error)
        <x-ui.state-error :message="$error" />
    @elseif ($accounts->isEmpty())
        <x-ui.state-empty title="Belum ada data" description="Bagan akun belum dimuat." />
    @else
        <x-ui.table caption="Daftar akun">
            <thead class="border-b border-line bg-sunken">
                <tr>
                    <th scope="col" class="px-4 py-3 font-medium">Kode</th>
                    <th scope="col" class="px-4 py-3 font-medium">Nama</th>
                    <th scope="col" class="px-4 py-3 font-medium">Jenis</th>
                    <th scope="col" class="px-4 py-3 text-right font-medium">Saldo</th>
                    <th scope="col" class="px-4 py-3 font-medium">Status</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @foreach ($accounts as $account)
                    <tr wire:key="a-{{ $account->id }}">
                        <td class="px-4 py-3">{{ $account->code }}</td>
                        <td class="px-4 py-3 font-medium">{{ $account->name }}</td>
                        <td class="px-4 py-3">{{ $types[$account->type->value] }}</td>
                        <td class="px-4 py-3 text-right">{{ $rp($balances[$account->id] ?? 0) }}</td>
                        <td class="px-4 py-3">
                            <x-ui.button variant="secondary" wire:click="toggle({{ $account->id }})" wire:loading.attr="disabled" wire:target="toggle({{ $account->id }})"
                                         :aria-label="($account->is_active ? 'Nonaktifkan' : 'Aktifkan').' akun '.$account->name">
                                {{ $account->is_active ? 'Aktif' : 'Nonaktif' }}
                            </x-ui.button>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-ui.table>
    @endif
</x-accounting.shell>
