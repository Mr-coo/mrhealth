<?php

namespace App\Livewire\Registration;

use App\Actions\Clinic\RegisterVisit;
use App\Enums\Payer;
use App\Integrations\Bpjs\Exceptions\BpjsException;
use App\Integrations\Bpjs\VClaimService;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\Visit;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Pendaftaran')]
class Create extends Component
{
    public string $q = '';

    public ?int $patient_id = null;

    public ?int $poli_id = null;

    public ?int $practitioner_id = null;

    public string $payer = 'umum';

    public string $no_rujukan = '';

    public ?string $registeredCode = null;

    /** @var array{nama: string, kelas: string, status: string, kartu: string}|null */
    public ?array $eligibility = null;

    public ?string $eligibilityError = null;

    private function authorizeAccess(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'pendaftaran']), 403);
    }

    public function mount(): void
    {
        $this->authorizeAccess();
    }

    public function updatedPoliId(): void
    {
        $this->practitioner_id = null;
    }

    public function selectPatient(int $id): void
    {
        $this->authorizeAccess();
        $this->patient_id = Patient::findOrFail($id)->id;
        $this->q = '';
        $this->registeredCode = null;
        $this->resetEligibility();
    }

    public function clearPatient(): void
    {
        $this->patient_id = null;
        $this->resetEligibility();
    }

    private function resetEligibility(): void
    {
        $this->eligibility = null;
        $this->eligibilityError = null;
    }

    /** Ask BPJS whether the selected patient is an active participant: by card number, else by NIK. */
    public function checkEligibility(VClaimService $vclaim): void
    {
        $this->authorizeAccess();
        $this->resetEligibility();

        $patient = Patient::findOrFail($this->patient_id);

        try {
            $response = filled($patient->no_bpjs)
                ? $vclaim->pesertaByCard($patient->no_bpjs, today())
                : $vclaim->pesertaByNik($patient->nik, today());
        } catch (BpjsException $e) {
            $this->eligibilityError = $e->getMessage();

            return;
        }

        $peserta = $response->data['peserta'] ?? null;
        if (! $response->ok() || $peserta === null) {
            $this->eligibilityError = $response->message;

            return;
        }

        $this->eligibility = [
            'nama' => $peserta['nama'] ?? '-',
            'kelas' => $peserta['hakKelas']['keterangan'] ?? '-',
            'status' => $peserta['statusPeserta']['keterangan'] ?? '-',
            'kartu' => $peserta['noKartu'] ?? '-',
        ];
    }

    public function register(RegisterVisit $registerVisit): void
    {
        $this->authorizeAccess();

        $this->validate([
            'patient_id' => ['required', 'exists:patients,id'],
            'poli_id' => ['required', 'exists:polis,id'],
            'practitioner_id' => ['required', Rule::exists('practitioners', 'id')->where('poli_id', $this->poli_id)],
            'payer' => ['required', Rule::enum(Payer::class)],
        ], [
            'patient_id.required' => 'Pilih pasien terlebih dahulu.',
            'poli_id.required' => 'Pilih poli.',
            'practitioner_id.required' => 'Pilih dokter.',
            'practitioner_id.exists' => 'Dokter tidak bertugas di poli ini.',
            'payer.required' => 'Pilih jenis pembayaran.',
        ]);

        try {
            $visit = $registerVisit->handle(
                Patient::findOrFail($this->patient_id),
                Poli::findOrFail($this->poli_id),
                Practitioner::findOrFail($this->practitioner_id),
                Payer::from($this->payer),
                auth()->user(),
                $this->no_rujukan,
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }

            return;
        }

        $this->registeredCode = $visit->queue_code;
        $this->reset(['patient_id', 'poli_id', 'practitioner_id', 'no_rujukan', 'q']);
        $this->resetEligibility();
        $this->payer = 'umum';
    }

    public function render()
    {
        $term = trim($this->q);
        $results = collect();
        $error = null;

        try {
            if ($term !== '') {
                $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
                $results = Patient::query()
                    ->where(fn ($w) => $w->where('name', 'like', $like)
                        ->orWhere('nik', 'like', $like)
                        ->orWhere('no_rm', 'like', $like)
                        ->orWhere('no_bpjs', 'like', $like))
                    ->orderBy('name')
                    ->limit(8)
                    ->get();
            }

            $polis = Poli::orderBy('name')->get();
            $doctors = $this->poli_id
                ? Practitioner::where('poli_id', $this->poli_id)->orderBy('name')->get()
                : collect();
        } catch (\Throwable $e) {
            report($e);
            $error = 'Data tidak dapat dimuat. Muat ulang halaman atau coba lagi nanti.';
            $polis = $doctors = collect();
        }

        return view('livewire.registration.create', [
            'results' => $results,
            'polis' => $polis,
            'doctors' => $doctors,
            'selected' => $this->patient_id ? Patient::find($this->patient_id) : null,
            'error' => $error,
        ]);
    }
}
