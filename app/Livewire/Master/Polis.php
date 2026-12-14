<?php

namespace App\Livewire\Master;

use App\Models\Poli;
use Livewire\Attributes\Title;

#[Title('Poli')]
class Polis extends CrudComponent
{
    protected function model(): string
    {
        return Poli::class;
    }

    protected function searchColumns(): array
    {
        return ['name', 'code'];
    }

    protected function defaults(): array
    {
        return ['name' => '', 'code' => '', 'bpjs_code' => '', 'satusehat_location_id' => null];
    }

    protected function fieldRules(?int $ignoreId): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:10', 'unique:polis,code,'.($ignoreId ?? 'NULL')],
            'bpjs_code' => ['required', 'string', 'max:10'],
            'satusehat_location_id' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function fieldMessages(): array
    {
        return [
            'name.required' => 'Nama poli wajib diisi.',
            'code.required' => 'Kode poli wajib diisi.',
            'code.unique' => 'Kode poli sudah dipakai.',
            'bpjs_code.required' => 'Kode poli BPJS wajib diisi.',
        ];
    }

    public function save(): void
    {
        $this->form['satusehat_location_id'] = ($this->form['satusehat_location_id'] ?? '') === '' ? null : $this->form['satusehat_location_id'];
        parent::save();
    }

    protected function viewName(): string
    {
        return 'livewire.master.polis';
    }
}
