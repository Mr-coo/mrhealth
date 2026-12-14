<?php

namespace App\Livewire\Master;

use App\Integrations\SatuSehat\IhsLookup;
use App\Livewire\Concerns\LooksUpIhs;
use App\Models\Poli;
use App\Models\Practitioner;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;

#[Title('Tenaga medis')]
class Practitioners extends CrudComponent
{
    use LooksUpIhs;

    protected function model(): string
    {
        return Practitioner::class;
    }

    protected function searchColumns(): array
    {
        return ['name', 'nik', 'sip'];
    }

    protected function defaults(): array
    {
        return ['name' => '', 'nik' => '', 'sip' => '', 'poli_id' => '', 'bpjs_dpjp_code' => null, 'ihs_number' => null];
    }

    protected function extend(Builder $query): Builder
    {
        return $query->with('poli')->orderBy('name');
    }

    protected function extraViewData(): array
    {
        return ['polis' => Poli::orderBy('name')->get(['id', 'name'])];
    }

    protected function fieldRules(?int $ignoreId): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'nik' => ['required', 'digits:16', 'unique:practitioners,nik,'.($ignoreId ?? 'NULL')],
            'sip' => ['required', 'string', 'max:255'],
            'poli_id' => ['required', 'exists:polis,id'],
            'bpjs_dpjp_code' => ['nullable', 'string', 'max:10'],
            'ihs_number' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function fieldMessages(): array
    {
        return [
            'name.required' => 'Nama wajib diisi.',
            'nik.required' => 'NIK wajib diisi.',
            'nik.digits' => 'NIK harus 16 digit angka.',
            'nik.unique' => 'NIK sudah terdaftar pada tenaga medis lain.',
            'sip.required' => 'Nomor SIP wajib diisi.',
            'poli_id.required' => 'Poli wajib dipilih.',
            'poli_id.exists' => 'Poli tidak ditemukan.',
        ];
    }

    public function create(): void
    {
        $this->resetIhsMessages();
        parent::create();
    }

    public function edit(int $id): void
    {
        $this->resetIhsMessages();
        parent::edit($id);
    }

    /** "Cari IHS": fill the SatuSehat IHS number from the NIK typed in the form. */
    public function lookupIhs(IhsLookup $lookup): void
    {
        $this->authorizeAdmin();
        $this->validate(
            ['form.nik' => ['required', 'digits:16']],
            ['form.nik.required' => 'NIK wajib diisi.', 'form.nik.digits' => 'NIK harus 16 digit angka.'],
        );

        $ihs = $this->searchIhs(fn () => $lookup->practitionerByNik($this->form['nik']));
        if ($ihs !== null) {
            $this->form['ihs_number'] = $ihs;
        }
    }

    public function save(): void
    {
        foreach (['bpjs_dpjp_code', 'ihs_number'] as $f) {
            $this->form[$f] = ($this->form[$f] ?? '') === '' ? null : $this->form[$f];
        }
        parent::save();
    }

    protected function viewName(): string
    {
        return 'livewire.master.practitioners';
    }
}
