@php($rp = fn (int $v) => \App\Support\Money::rp($v))
<x-accounting.shell active="accounting.journals" title="Jurnal" description="Jurnal yang sudah diposting tidak diubah atau dihapus. Koreksi dilakukan dengan jurnal pembalik.">
    <x-slot:actions><x-ui.button :href="route('accounting.journals.create')">Jurnal manual</x-ui.button></x-slot:actions>

    @error('action') <p role="alert" class="mb-4 rounded-md border border-danger px-4 py-3 text-sm font-medium text-danger">{{ $message }}</p> @enderror
    @error('entry') <p role="alert" class="mb-4 rounded-md border border-danger px-4 py-3 text-sm font-medium text-danger">{{ $message }}</p> @enderror

    <div class="mb-4 max-w-xs"><x-ui.input label="Bulan" name="month" type="month" wire:model.live="month" id="f-month" /></div>

    <div wire:loading.delay wire:target="month,gotoPage,nextPage,previousPage"><x-ui.state-loading /></div>

    <div wire:loading.remove wire:target="month,gotoPage,nextPage,previousPage">
        @if ($error)
            <x-ui.state-error :message="$error" />
        @elseif ($entries->isEmpty())
            <x-ui.state-empty title="Belum ada data" description="Belum ada jurnal untuk bulan ini." />
        @else
            <ul class="space-y-3">
                @foreach ($entries as $entry)
                    @php($manual = $entry->source_type === null && $entry->source_key === null && $entry->reverses_id === null)
                    <li wire:key="e-{{ $entry->id }}" class="rounded-md border border-line bg-raised p-4">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-medium">{{ $entry->number }} <span class="font-normal text-muted">{{ $entry->date->translatedFormat('j M Y') }}</span></p>
                                <p class="text-sm">{{ $entry->description }}</p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($entry->reverses_id)
                                    <x-ui.badge>Pembalik</x-ui.badge>
                                @elseif ($entry->reversal)
                                    <x-ui.badge tone="amber">Sudah dibalik</x-ui.badge>
                                @endif
                                <x-ui.badge tone="{{ $manual ? 'teal' : 'neutral' }}">{{ $manual ? 'Manual' : 'Otomatis' }}</x-ui.badge>
                                @if ($manual && ! $entry->reversal)
                                    <x-ui.button variant="secondary" wire:click="reverse({{ $entry->id }})" wire:confirm="Balik jurnal {{ $entry->number }}? Jurnal pembalik baru akan diposting hari ini." wire:loading.attr="disabled" wire:target="reverse({{ $entry->id }})">Balik jurnal</x-ui.button>
                                @endif
                            </div>
                        </div>
                        <table class="mt-3 w-full text-left text-sm tabular-nums">
                            <caption class="sr-only">Baris jurnal {{ $entry->number }}</caption>
                            <thead class="text-muted">
                                <tr>
                                    <th scope="col" class="py-1 font-medium">Akun</th>
                                    <th scope="col" class="py-1 text-right font-medium">Debit</th>
                                    <th scope="col" class="py-1 text-right font-medium">Kredit</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-line">
                                @foreach ($entry->lines as $line)
                                    <tr>
                                        <td class="py-1">{{ $line->account->code }} {{ $line->account->name }}@if ($line->memo) <span class="text-muted">({{ $line->memo }})</span>@endif</td>
                                        <td class="py-1 text-right">{{ $line->debit ? $rp($line->debit) : '' }}</td>
                                        <td class="py-1 text-right">{{ $line->credit ? $rp($line->credit) : '' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4">{{ $entries->links() }}</div>
        @endif
    </div>
</x-accounting.shell>
