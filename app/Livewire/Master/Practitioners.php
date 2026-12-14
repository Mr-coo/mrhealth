<?php

namespace App\Livewire\Master;

use App\Models\Poli;
use App\Models\Practitioner;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Title;

#[Title('Tenaga medis')]
class Practitioners extends CrudComponent
{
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
