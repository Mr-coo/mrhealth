<?php

namespace App\Livewire\Patients;

use App\Enums\Gender;
use App\Integrations\SatuSehat\IhsLookup;
use App\Livewire\Concerns\LooksUpIhs;
use App\Models\Patient;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Formulir pasien')]
class Form extends Component
{
    use LooksUpIhs;

    public ?Patient $patient = null;

    public string $nik = '';

    public ?string $no_bpjs = null;

    public string $name = '';

    public string $gender = 'L';

    public string $birth_date = '';

    public string $address = '';

    public string $phone = '';

    public ?string $ihs_number = null;

    private function authorizeAccess(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'pendaftaran']), 403);
    }

    public function mount(?Patient $patient = null): void
    {
        $this->authorizeAccess();
        if ($patient?->exists) {
            $this->patient = $patient;
            $this->fill($patient->only(['nik', 'no_bpjs', 'name', 'address', 'phone', 'ihs_number']));
            $this->gender = $patient->gender->value;
            $this->birth_date = $patient->birth_date->format('Y-m-d');
        }
    }

    protected function rules(): array
    {
        return [
            'nik' => ['required', 'digits:16', Rule::unique('patients', 'nik')->ignore($this->patient?->id)],
            'no_bpjs' => ['nullable', 'digits:13', Rule::unique('patients', 'no_bpjs')->ignore($this->patient?->id)],
            'name' => ['required', 'string', 'max:255'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'birth_date' => ['required', 'date', 'before_or_equal:today'],
            'address' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+]+$/'],
            'ihs_number' => ['nullable', 'string', 'max:255'],
        ];
    }

    protected function messages(): array
    {
        return [
            'nik.required' => 'NIK wajib diisi.',
            'nik.digits' => 'NIK harus 16 digit angka.',
            'nik.unique' => 'NIK sudah terdaftar pada pasien lain.',
            'no_bpjs.digits' => 'Nomor BPJS harus 13 digit angka.',
            'no_bpjs.unique' => 'Nomor BPJS sudah terdaftar pada pasien lain.',
            'name.required' => 'Nama wajib diisi.',
            'gender.required' => 'Jenis kelamin wajib dipilih.',
            'gender.enum' => 'Jenis kelamin tidak valid.',
            'birth_date.required' => 'Tanggal lahir wajib diisi.',
            'birth_date.date' => 'Tanggal lahir tidak valid.',
            'birth_date.before_or_equal' => 'Tanggal lahir tidak boleh di masa depan.',
            'address.required' => 'Alamat wajib diisi.',
            'phone.required' => 'Nomor telepon wajib diisi.',
            'phone.regex' => 'Nomor telepon hanya boleh berisi angka dan tanda +.',
        ];
    }

    public function save()
    {
        $this->authorizeAccess();

        $data = $this->validate();
        $data['no_bpjs'] = $data['no_bpjs'] ?: null;
        $data['ihs_number'] = $data['ihs_number'] ?: null;

        try {
            if ($this->patient) {
                $this->patient->update($data);
                $saved = $this->patient;
            } else {
                $saved = $this->createWithRetry($data);
            }
        } catch (UniqueConstraintViolationException $e) {
            // Another save took the value between validation and insert.
            $message = (string) ($e->errorInfo[2] ?? '');
            if (str_contains($message, 'nik')) {
                $this->addError('nik', 'NIK sudah terdaftar pada pasien lain.');
            } elseif (str_contains($message, 'no_bpjs')) {
                $this->addError('no_bpjs', 'Nomor BPJS sudah terdaftar pada pasien lain.');
            } else {
                $this->addError('nik', 'Nomor rekam medis bentrok dengan pasien lain. Simpan ulang.');
            }

            return null;
        }

        session()->flash('status', 'Data pasien disimpan.');

        return $this->redirect(route('patients.show', $saved), navigate: false);
    }

    /** "Cari IHS": fill the SatuSehat IHS number from the NIK typed in the form. */
    public function lookupIhs(IhsLookup $lookup): void
    {
        $this->authorizeAccess();
        $this->validateOnly('nik');

        $ihs = $this->searchIhs(fn () => $lookup->patientByNik($this->nik));
        if ($ihs !== null) {
            $this->ihs_number = $ihs;
        }
    }

    /** no_rm is assigned from max+1, so two concurrent saves can collide; retry once. */
    private function createWithRetry(array $data): Patient
    {
        try {
            return Patient::create($data);
        } catch (UniqueConstraintViolationException $e) {
            if (! str_contains((string) ($e->errorInfo[2] ?? ''), 'no_rm')) {
                throw $e;
            }

            return Patient::create($data);
        }
    }

    public function render()
    {
        return view('livewire.patients.form');
    }
}
