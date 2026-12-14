<div>
    <x-ui.page-header :title="$visit->patient->name" :description="$visit->queue_code.' · '.$visit->poli->name.' · '.$visit->practitioner->name">
        <x-ui.badge :tone="$visit->status === \App\Enums\VisitStatus::Diperiksa ? 'teal' : 'neutral'">{{ $visit->status->label() }}</x-ui.badge>
    </x-ui.page-header>

    @if (session('saved'))
        <p role="status" class="mb-4 rounded-md border border-line bg-tint px-4 py-3 text-sm text-on-tint">{{ session('saved') }}</p>
    @endif
    @error('visit')
        <p role="alert" class="mb-4 text-sm font-medium text-danger">{{ $message }}</p>
    @enderror

    @if (! $editable)
        <p class="mb-4 rounded-md border border-line bg-sunken px-4 py-3 text-sm">Pemeriksaan ini sudah selesai dan tidak dapat diubah.</p>
    @endif

    <div class="space-y-8">
        @if ($visit->status === \App\Enums\VisitStatus::Terdaftar)
            <div>
                <x-ui.button wire:click="startExam" wire:loading.attr="disabled">Mulai periksa</x-ui.button>
            </div>
        @endif

        <section aria-labelledby="h-vital" class="max-w-3xl">
            <h2 id="h-vital" class="mb-3 text-lg font-semibold">Tanda Vital</h2>
            <form wire:submit="saveVitals" class="grid gap-4 sm:grid-cols-3">
                <x-ui.input label="Sistolik (mmHg)" name="systolic" type="number" inputmode="numeric" wire:model="systolic" :disabled="! $editable" />
                <x-ui.input label="Diastolik (mmHg)" name="diastolic" type="number" inputmode="numeric" wire:model="diastolic" :disabled="! $editable" />
                <x-ui.input label="Nadi (x/menit)" name="pulse" type="number" inputmode="numeric" wire:model="pulse" :disabled="! $editable" />
                <x-ui.input label="Suhu (°C)" name="temperature" type="number" step="0.1" inputmode="decimal" wire:model="temperature" :disabled="! $editable" />
                <x-ui.input label="Napas (x/menit)" name="respiration" type="number" inputmode="numeric" wire:model="respiration" :disabled="! $editable" />
                <x-ui.input label="Berat badan (kg)" name="weight" type="number" step="0.1" inputmode="decimal" wire:model="weight" :disabled="! $editable" />
                <x-ui.input label="Tinggi badan (cm)" name="height" type="number" step="0.1" inputmode="decimal" wire:model="height" :disabled="! $editable" />
                @if ($editable)
                    <div class="flex items-end sm:col-span-2">
                        <x-ui.button type="submit" variant="secondary">Simpan tanda vital</x-ui.button>
                    </div>
                @endif
            </form>
        </section>

        <section aria-labelledby="h-soap" class="max-w-3xl">
            <h2 id="h-soap" class="mb-3 text-lg font-semibold">SOAP</h2>
            <form wire:submit="saveSoap" class="grid gap-4 sm:grid-cols-2">
                <x-ui.textarea label="Subjektif" name="subjective" wire:model="subjective" :disabled="! $canDoctor" />
                <x-ui.textarea label="Objektif" name="objective" wire:model="objective" :disabled="! $canDoctor" />
                <x-ui.textarea label="Asesmen" name="assessment" wire:model="assessment" :disabled="! $canDoctor" />
                <x-ui.textarea label="Rencana" name="plan" wire:model="plan" :disabled="! $canDoctor" />
                @if ($canDoctor)
                    <div class="sm:col-span-2"><x-ui.button type="submit" variant="secondary">Simpan SOAP</x-ui.button></div>
                @endif
            </form>
        </section>

        <section aria-labelledby="h-dx" class="max-w-3xl">
            <h2 id="h-dx" class="mb-3 text-lg font-semibold">Diagnosis</h2>
            @error('diagnosis')
                <p role="alert" class="mb-2 text-sm font-medium text-danger">{{ $message }}</p>
            @enderror

            @if ($canDoctor)
                <div class="relative mb-4"
                     x-data="{ open: false, active: -1,
                        opts() { return Array.from($refs.list ? $refs.list.querySelectorAll('[role=option]') : []) },
                        move(step) { const n = this.opts().length; if (!n) return; this.open = true; this.active = (this.active + step + n) % n; },
                        choose() { const o = this.opts()[this.active]; if (o) { o.click(); this.open = false; this.active = -1; } } }"
                     @keydown.arrow-down.prevent="move(1)"
                     @keydown.arrow-up.prevent="move(-1)"
                     @keydown.enter="if (active >= 0) { $event.preventDefault(); choose() }"
                     @keydown.escape="open = false; active = -1"
                     @focusout="if (!$el.contains($event.relatedTarget)) { open = false; active = -1 }">
                    <label for="icd-search" class="mb-1 block text-sm font-medium">Cari diagnosis (ICD-10)</label>
                    <input id="icd-search" type="text" autocomplete="off" wire:model.live.debounce.300ms="icdQuery"
                           @input="open = true; active = -1"
                           role="combobox" aria-autocomplete="list" aria-controls="icd-listbox"
                           :aria-expanded="(open && $refs.list && opts().length > 0).toString()"
                           :aria-activedescendant="active >= 0 ? 'icd-opt-' + active : ''"
                           placeholder="Ketik kode atau nama penyakit"
                           class="min-h-11 w-full rounded-md border border-line bg-raised px-3 text-fg placeholder:text-muted">
                    @error('icdQuery')
                        <p class="mt-1 text-sm font-medium text-danger">{{ $message }}</p>
                    @enderror
                    <ul id="icd-listbox" role="listbox" aria-label="Hasil pencarian ICD-10" x-ref="list" x-show="open"
                        class="absolute z-10 mt-1 max-h-64 w-full overflow-auto rounded-md border border-line bg-raised shadow-md">
                        @foreach ($results as $icd)
                            <li id="icd-opt-{{ $loop->index }}" role="option" wire:key="icd-{{ $icd->id }}"
                                :aria-selected="(active === {{ $loop->index }}).toString()"
                                :class="active === {{ $loop->index }} ? 'bg-tint text-on-tint' : ''"
                                @click="open = false; active = -1" wire:click="addDiagnosis('{{ $icd->code }}')"
                                class="cursor-pointer px-3 py-2 text-sm hover:bg-sunken">
                                <span class="font-medium tabular-nums">{{ $icd->code }}</span> {{ $icd->name }}
                            </li>
                        @endforeach
                    </ul>
                    @if ($results->isEmpty() && mb_strlen(trim($icdQuery)) >= 2)
                        <p class="mt-1 text-sm text-muted" role="status">Tidak ada diagnosis yang cocok.</p>
                    @endif
                </div>
            @endif

            @if ($visit->diagnoses->isEmpty())
                <x-ui.state-empty title="Belum ada diagnosis" description="Cari kode ICD-10 lalu pilih. Diagnosis pertama menjadi diagnosis utama." />
            @else
                <ul class="divide-y divide-line rounded-md border border-line bg-raised">
                    @foreach ($visit->diagnoses as $d)
                        <li wire:key="dx-{{ $d->id }}" class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                            <span><span class="font-medium tabular-nums">{{ $d->icd10_code }}</span> {{ $d->icd10?->name }}
                                @if ($d->is_primary) <x-ui.badge tone="teal" class="ml-2">Utama</x-ui.badge> @endif</span>
                            @if ($canDoctor)
                                <span class="flex gap-2">
                                    @unless ($d->is_primary)
                                        <x-ui.button variant="secondary" wire:click="setPrimary({{ $d->id }})">Jadikan utama</x-ui.button>
                                    @endunless
                                    <x-ui.button variant="secondary" wire:click="removeDiagnosis({{ $d->id }})" aria-label="Hapus diagnosis {{ $d->icd10_code }}">Hapus</x-ui.button>
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section aria-labelledby="h-proc" class="max-w-3xl">
            <h2 id="h-proc" class="mb-3 text-lg font-semibold">Tindakan</h2>
            @if ($canDoctor)
                <form wire:submit="addProcedure" class="mb-4 flex flex-wrap items-end gap-3">
                    <div class="min-w-64 flex-1">
                        <x-ui.select label="Tindakan" name="service_id" wire:model="service_id">
                            <option value="">Pilih tindakan</option>
                            @foreach ($services as $s)
                                <option value="{{ $s->id }}">{{ $s->name }} (Rp {{ number_format($s->price, 0, ',', '.') }})</option>
                            @endforeach
                        </x-ui.select>
                    </div>
                    <x-ui.button type="submit" variant="secondary">Tambah tindakan</x-ui.button>
                </form>
            @endif
            @if ($visit->procedures->isEmpty())
                <x-ui.state-empty title="Belum ada tindakan" description="Tindakan medis yang dilakukan tampil di sini." />
            @else
                <ul class="divide-y divide-line rounded-md border border-line bg-raised">
                    @foreach ($visit->procedures as $p)
                        <li wire:key="pr-{{ $p->id }}" class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                            <span>{{ $p->service->name }} <span class="text-muted tabular-nums">Rp {{ number_format($p->price, 0, ',', '.') }}</span></span>
                            @if ($canDoctor)
                                <x-ui.button variant="secondary" wire:click="removeProcedure({{ $p->id }})" aria-label="Hapus tindakan {{ $p->service->name }}">Hapus</x-ui.button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section aria-labelledby="h-rx" class="max-w-3xl">
            <h2 id="h-rx" class="mb-3 text-lg font-semibold">Resep</h2>
            @if ($canDoctor)
                <form wire:submit="addPrescriptionItem" class="mb-4 grid gap-4 sm:grid-cols-2">
                    <x-ui.select label="Obat" name="medicine_id" wire:model="medicine_id" class="sm:col-span-2">
                        <option value="">Pilih obat</option>
                        @foreach ($medicines as $m)
                            <option value="{{ $m->id }}">{{ $m->name }} ({{ $m->unit }})</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.input label="Jumlah" name="quantity" type="number" min="1" inputmode="numeric" wire:model="quantity" />
                    <x-ui.input label="Dosis" name="dose" wire:model="dose" hint="Contoh: 3 x 1 tablet" />
                    <div class="sm:col-span-2"><x-ui.input label="Aturan pakai" name="instructions" wire:model="instructions" hint="Contoh: sesudah makan" /></div>
                    <div class="sm:col-span-2"><x-ui.button type="submit" variant="secondary">Tambah obat</x-ui.button></div>
                </form>
            @endif
            @php $items = $visit->prescription?->items ?? collect(); @endphp
            @if ($items->isEmpty())
                <x-ui.state-empty title="Belum ada obat" description="Obat yang diresepkan tampil di sini. Tanpa obat, pasien langsung ke kasir." />
            @else
                <ul class="divide-y divide-line rounded-md border border-line bg-raised">
                    @foreach ($items as $i)
                        <li wire:key="rx-{{ $i->id }}" class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 text-sm">
                            <span><span class="font-medium">{{ $i->medicine->name }}</span> x {{ $i->quantity }}, {{ $i->dose }}@if ($i->instructions), {{ $i->instructions }}@endif</span>
                            @if ($canDoctor)
                                <x-ui.button variant="secondary" wire:click="removePrescriptionItem({{ $i->id }})" aria-label="Hapus obat {{ $i->medicine->name }}">Hapus</x-ui.button>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section aria-labelledby="h-hist" class="max-w-3xl">
            <h2 id="h-hist" class="mb-3 text-lg font-semibold">Riwayat pasien</h2>
            @if ($history->isEmpty())
                <x-ui.state-empty title="Belum ada riwayat" description="Ini kunjungan pertama pasien." />
            @else
                <ul class="divide-y divide-line rounded-md border border-line bg-raised">
                    @foreach ($history as $h)
                        <li wire:key="hs-{{ $h->id }}" class="px-4 py-3 text-sm">
                            <span class="font-medium">{{ $h->visit_date->format('d/m/Y') }}</span>
                            <span class="text-muted">{{ $h->diagnoses->map(fn ($d) => $d->icd10_code.' '.$d->icd10?->name)->join(', ') ?: 'Belum ada diagnosis' }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if ($canDoctor && $visit->status === \App\Enums\VisitStatus::Diperiksa)
            <div class="max-w-3xl border-t border-line pt-6">
                @error('vitals')
                    <p role="alert" class="mb-2 text-sm font-medium text-danger">{{ $message }}</p>
                @enderror
                <x-ui.button wire:click="finishExam" wire:loading.attr="disabled">Selesaikan pemeriksaan</x-ui.button>
            </div>
        @endif
    </div>
</div>
