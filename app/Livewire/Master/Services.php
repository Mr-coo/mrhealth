<?php

namespace App\Livewire\Master;

use App\Models\MedicalService;
use Livewire\Attributes\Title;

#[Title('Layanan')]
class Services extends CrudComponent
{
    protected function model(): string
    {
        return MedicalService::class;
    }

    protected function searchColumns(): array
    {
        return ['name', 'icd9cm_code'];
    }

    protected function defaults(): array
    {
        return ['name' => '', 'price' => 0, 'icd9cm_code' => null];
    }

    protected function fieldRules(?int $ignoreId): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'price' => ['required', 'integer', 'min:0'],
            'icd9cm_code' => ['nullable', 'string', 'max:10', 'exists:icd9cms,code'],
        ];
    }

    protected function fieldMessages(): array
    {
        return [
            'name.required' => 'Nama layanan wajib diisi.',
            'price.required' => 'Tarif wajib diisi.',
            'price.integer' => 'Tarif harus berupa bilangan bulat rupiah.',
            'price.min' => 'Tarif tidak boleh negatif.',
            'icd9cm_code.exists' => 'Kode ICD-9-CM tidak ditemukan.',
        ];
    }

    public function save(): void
    {
        $this->form['icd9cm_code'] = ($this->form['icd9cm_code'] ?? '') === '' ? null : $this->form['icd9cm_code'];
        parent::save();
    }

    protected function viewName(): string
    {
        return 'livewire.master.services';
    }
}
