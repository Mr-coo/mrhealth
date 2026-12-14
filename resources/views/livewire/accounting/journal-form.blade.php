@php($rp = fn (int $v) => \App\Support\Money::rp($v))
<x-accounting.shell active="accounting.journals" title="Jurnal manual" description="Setiap baris berisi satu sisi, debit atau kredit. Total debit harus sama dengan total kredit.">
    @error('journal') <p role="alert" class="mb-4 rounded-md border border-danger px-4 py-3 text-sm font-medium text-danger">{{ $message }}</p> @enderror

    <form wire:submit="save" novalidate class="max-w-4xl space-y-4 rounded-md border border-line bg-raised p-4">
        <div class="grid gap-4 sm:grid-cols-[12rem_1fr]">
            <x-ui.input label="Tanggal" name="date" type="date" wire:model="date" id="f-date" :min="$minDate" hint="{{ $minDate ? 'Periode yang sudah ditutup tidak dapat dipilih.' : '' }}" />
            <x-ui.input label="Keterangan" name="description" wire:model="description" id="f-description" />
        </div>

        <fieldset class="space-y-3">
            <legend class="mb-1 text-sm font-medium">Baris jurnal</legend>
            @foreach ($lines as $i => $line)
                <div wire:key="line-{{ $i }}" class="grid items-start gap-3 sm:grid-cols-[2fr_1fr_1fr_1.5fr_auto]">
                    <x-ui.select :label="'Akun baris '.($i + 1)" :name="'lines.'.$i.'.account'" wire:model="lines.{{ $i }}.account" :id="'f-acc-'.$i">
                        <option value="">Pilih akun</option>
                        @foreach ($accounts as $account)
                            <option value="{{ $account->code }}">{{ $account->code }} {{ $account->name }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.input label="Debit (Rp)" :name="'lines.'.$i.'.debit'" type="number" min="0" step="1" inputmode="numeric" wire:model.live.debounce.400ms="lines.{{ $i }}.debit" :id="'f-debit-'.$i" />
                    <x-ui.input label="Kredit (Rp)" :name="'lines.'.$i.'.credit'" type="number" min="0" step="1" inputmode="numeric" wire:model.live.debounce.400ms="lines.{{ $i }}.credit" :id="'f-credit-'.$i" />
                    <x-ui.input label="Catatan" :name="'lines.'.$i.'.memo'" wire:model="lines.{{ $i }}.memo" :id="'f-memo-'.$i" />
                    <div class="sm:pt-7">
                        @if (count($lines) > 2)
                            <x-ui.button variant="secondary" wire:click="removeLine({{ $i }})" :aria-label="'Hapus baris '.($i + 1)">Hapus</x-ui.button>
                        @endif
                    </div>
                </div>
            @endforeach
            <x-ui.button variant="secondary" wire:click="addLine">Tambah baris</x-ui.button>
        </fieldset>

        <dl class="flex flex-wrap gap-x-8 gap-y-1 text-sm tabular-nums" aria-live="polite">
            <div class="flex gap-2"><dt class="text-muted">Total debit</dt><dd class="font-semibold">{{ $rp($totalDebit) }}</dd></div>
            <div class="flex gap-2"><dt class="text-muted">Total kredit</dt><dd class="font-semibold">{{ $rp($totalCredit) }}</dd></div>
            @if ($totalDebit !== $totalCredit)
                <div class="font-medium text-warn-text">Selisih {{ $rp(abs($totalDebit - $totalCredit)) }}</div>
            @endif
        </dl>

        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="save">
            <span wire:loading.remove wire:target="save">Posting jurnal</span>
            <span wire:loading wire:target="save" hidden>Memposting</span>
        </x-ui.button>
    </form>
</x-accounting.shell>
