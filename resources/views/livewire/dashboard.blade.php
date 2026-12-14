@php
    $money = fn (int $n) => 'Rp '.number_format($n, 0, ',', '.');
    $link = 'inline-flex min-h-11 items-center font-medium text-primary underline underline-offset-2';
@endphp
<div>
    <x-ui.page-header title="Dasbor" :description="'Ringkasan hari ini, '.now()->translatedFormat('l, j F Y').'.'" />

    @if ($error)
        <x-ui.state-error :message="$error" />
    @else
        <section aria-labelledby="queue-title" class="mb-8">
            <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                <h2 id="queue-title" class="text-lg font-semibold">Antrean hari ini per poli</h2>
                @if ($canOpenQueue)
                    <a href="{{ route('registration.queue') }}" class="{{ $link }} text-sm">Buka antrean</a>
                @endif
            </div>
            @if (count($queue) === 0)
                <x-ui.state-empty title="Belum ada kunjungan hari ini" description="Kunjungan yang didaftarkan hari ini muncul di sini, dikelompokkan per poli dan status." />
            @else
                <x-ui.table caption="Kunjungan hari ini per poli dan status">
                    <thead class="border-b border-line bg-sunken">
                        <tr>
                            <th scope="col" class="px-4 py-3 font-medium">Poli</th>
                            <th scope="col" class="px-4 py-3 text-right font-medium">Kunjungan</th>
                            <th scope="col" class="px-4 py-3 font-medium">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($queue as $row)
                            <tr wire:key="queue-{{ $row['poli'] }}">
                                <th scope="row" class="px-4 py-3 font-medium">{{ $row['poli'] }}</th>
                                <td class="px-4 py-3 text-right">{{ $row['total'] }}</td>
                                <td class="px-4 py-3">
                                    <ul class="flex flex-wrap gap-x-4 gap-y-1 text-muted">
                                        @foreach ($row['statuses'] as $label => $count)
                                            <li>{{ $label }} <span class="font-medium text-fg">{{ $count }}</span></li>
                                        @endforeach
                                    </ul>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-ui.table>
            @endif
        </section>

        @if ($failedSyncs !== null || $revenue !== null || $waitingPayment !== null || $pendingPrescriptions !== null || $worklist !== null)
            <section aria-labelledby="todo-title" class="mb-8">
                <h2 id="todo-title" class="mb-3 text-lg font-semibold">Perlu ditindaklanjuti</h2>
                <dl class="divide-y divide-line rounded-md border border-line bg-raised text-sm">
                    @if ($worklist !== null)
                        <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                            <dt>Pasien menunggu pemeriksaan</dt>
                            <dd>
                                @if ($worklist === 0) <span class="text-muted">Tidak ada pasien menunggu</span>
                                @else <a href="{{ route('exam.worklist') }}" class="{{ $link }}">{{ $worklist }} pasien</a> @endif
                            </dd>
                        </div>
                    @endif
                    @if ($waitingPayment !== null)
                        <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                            <dt>Menunggu pembayaran</dt>
                            <dd>
                                @if ($waitingPayment === 0) <span class="text-muted">Tidak ada kunjungan menunggu pembayaran</span>
                                @else <a href="{{ route('cashier.queue') }}" class="{{ $link }}">{{ $waitingPayment }} kunjungan</a> @endif
                            </dd>
                        </div>
                    @endif
                    @if ($pendingPrescriptions !== null)
                        <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                            <dt>Resep menunggu penyerahan</dt>
                            <dd>
                                @if ($pendingPrescriptions === 0) <span class="text-muted">Tidak ada resep menunggu</span>
                                @else <a href="{{ route('pharmacy.queue') }}" class="{{ $link }}">{{ $pendingPrescriptions }} resep</a> @endif
                            </dd>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                            <dt>Obat di bawah stok minimum</dt>
                            <dd>
                                @if ($lowStock === 0) <span class="text-muted">Tidak ada obat di bawah stok minimum</span>
                                @else <a href="{{ route('pharmacy.stock') }}" class="{{ $link }}">{{ $lowStock }} obat</a> @endif
                            </dd>
                        </div>
                    @endif
                    @if ($failedSyncs !== null)
                        <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                            <dt>Kunjungan gagal sinkron ke SatuSehat</dt>
                            <dd>
                                @if ($failedSyncs === 0) <span class="text-muted">Tidak ada sinkronisasi gagal</span>
                                @else <a href="{{ route('integration.satusehat') }}" class="{{ $link }}">{{ $failedSyncs }} kunjungan gagal sinkron</a> @endif
                            </dd>
                        </div>
                    @endif
                    @if ($revenue !== null)
                        <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                            <dt>Pendapatan bulan ini</dt>
                            <dd>
                                @if ($revenue === 0) <span class="text-muted">Belum ada pendapatan bulan ini</span>
                                @else <span class="font-medium tabular-nums">{{ $money($revenue) }}</span> @endif
                            </dd>
                        </div>
                    @endif
                </dl>
            </section>
        @endif

        @if ($diagnoses !== null)
            <section aria-labelledby="dx-title">
                <h2 id="dx-title" class="mb-3 text-lg font-semibold">Diagnosis terbanyak bulan ini</h2>
                @if (count($diagnoses) === 0)
                    <x-ui.state-empty title="Belum ada diagnosis bulan ini" description="Diagnosis yang dicatat dokter bulan ini muncul di sini." />
                @else
                    <x-ui.table caption="Lima diagnosis terbanyak bulan ini">
                        <thead class="border-b border-line bg-sunken">
                            <tr>
                                <th scope="col" class="px-4 py-3 font-medium">Kode</th>
                                <th scope="col" class="px-4 py-3 font-medium">Diagnosis</th>
                                <th scope="col" class="px-4 py-3 text-right font-medium">Jumlah</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($diagnoses as $dx)
                                <tr wire:key="dx-{{ $dx['code'] }}">
                                    <td class="px-4 py-3 font-medium">{{ $dx['code'] }}</td>
                                    <td class="px-4 py-3">{{ $dx['name'] }}</td>
                                    <td class="px-4 py-3 text-right">{{ $dx['total'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </x-ui.table>
                @endif
            </section>
        @endif
    @endif
</div>
