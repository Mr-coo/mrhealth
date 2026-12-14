<?php

namespace App\Livewire\Exam;

use App\Actions\Clinic\FinishExam;
use App\Actions\Clinic\StartExam;
use App\Enums\VisitStatus;
use App\Models\Icd10;
use App\Models\MedicalService;
use App\Models\Medicine;
use App\Models\Prescription;
use App\Models\Visit;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.app')]
#[Title('Pemeriksaan pasien')]
class Form extends Component
{
    public Visit $visit;

    // Tanda vital
    public ?string $systolic = null;
    public ?string $diastolic = null;
    public ?string $pulse = null;
    public ?string $temperature = null;
    public ?string $respiration = null;
    public ?string $weight = null;
    public ?string $height = null;

    // SOAP
    public string $subjective = '';
    public string $objective = '';
    public string $assessment = '';
    public string $plan = '';

    // Pickers
    public string $icdQuery = '';
    public ?int $service_id = null;
    public ?int $medicine_id = null;
    public ?string $quantity = '1';
    public string $dose = '';
    public string $instructions = '';

    public function mount(Visit $visit): void
    {
        $user = auth()->user();
        abort_unless($user?->hasAnyRole(['admin', 'dokter', 'perawat']), 403);
        $this->authorizeVisit($visit);

        $this->visit = $visit->load(['patient', 'poli', 'practitioner']);
        foreach (['subjective', 'objective', 'assessment', 'plan'] as $f) {
            $this->$f = (string) $visit->$f;
        }
        if ($vital = $visit->vitalSign) {
            foreach (['systolic', 'diastolic', 'pulse', 'temperature', 'respiration', 'weight', 'height'] as $f) {
                $this->$f = $vital->$f !== null ? (string) $vital->$f : null;
            }
        }
    }

    /** A dokter may only open visits of their own practitioner record. */
    private function authorizeVisit(?Visit $visit = null): void
    {
        $user = auth()->user();
        $visit ??= $this->visit;
        if ($user->hasAnyRole(['admin', 'perawat'])) {
            return;
        }
        abort_unless($visit && $visit->practitioner()->where('user_id', $user->id)->exists(), 403);
    }

    private function authorizeVitals(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'dokter', 'perawat']), 403);
        $this->authorizeVisit();
    }

    private function authorizeDoctor(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['admin', 'dokter']), 403);
        $this->authorizeVisit();
    }

    /** Data can be edited only while the visit is waiting or being examined. */
    private function ensureEditable(): void
    {
        $this->visit->refresh();
        abort_unless(in_array($this->visit->status, [VisitStatus::Terdaftar, VisitStatus::Diperiksa], true), 403);
    }

    public function startExam(StartExam $action): void
    {
        $this->authorizeVitals();
        $this->visit = $action->handle($this->visit, auth()->user())->load(['patient', 'poli', 'practitioner']);
    }

    public function finishExam(FinishExam $action): void
    {
        $this->authorizeDoctor();
        $this->ensureEditable();
        // SOAP and the status change commit together, so a failed finish leaves nothing half saved.
        $this->visit = DB::transaction(function () use ($action) {
            $this->persistSoap();

            return $action->handle($this->visit, auth()->user());
        })->load(['patient', 'poli', 'practitioner']);
        session()->flash('status', 'Pemeriksaan selesai.');
        $this->redirectRoute('exam.worklist');
    }

    public function saveVitals(): void
    {
        $this->authorizeVitals();
        $this->ensureEditable();

        $data = $this->validate([
            'systolic' => ['required', 'integer', 'between:40,300'],
            'diastolic' => ['required', 'integer', 'between:20,200'],
            'pulse' => ['required', 'integer', 'between:20,250'],
            'temperature' => ['required', 'numeric', 'between:30,45'],
            'respiration' => ['required', 'integer', 'between:5,80'],
            'weight' => ['nullable', 'numeric', 'between:0.5,500'],
            'height' => ['nullable', 'numeric', 'between:20,260'],
        ], [], [
            'systolic' => 'sistolik', 'diastolic' => 'diastolik', 'pulse' => 'nadi',
            'temperature' => 'suhu', 'respiration' => 'frekuensi napas', 'weight' => 'berat badan', 'height' => 'tinggi badan',
        ]);

        $this->visit->vitalSign()->updateOrCreate([], $data);
        session()->flash('saved', 'Tanda vital tersimpan.');
    }

    public function saveSoap(): void
    {
        $this->authorizeDoctor();
        $this->ensureEditable();
        $this->persistSoap();
        session()->flash('saved', 'Catatan SOAP tersimpan.');
    }

    private function persistSoap(): void
    {
        $this->validate([
            'subjective' => ['nullable', 'string', 'max:5000'],
            'objective' => ['nullable', 'string', 'max:5000'],
            'assessment' => ['nullable', 'string', 'max:5000'],
            'plan' => ['nullable', 'string', 'max:5000'],
        ]);

        $this->visit->update([
            'subjective' => $this->subjective ?: null,
            'objective' => $this->objective ?: null,
            'assessment' => $this->assessment ?: null,
            'plan' => $this->plan ?: null,
        ]);
    }

    public function addDiagnosis(string $code): void
    {
        $this->authorizeDoctor();
        $this->ensureEditable();

        $icd = Icd10::query()->where('code', $code)->first();
        if (! $icd) {
            $this->addError('icdQuery', 'Kode ICD-10 tidak ditemukan.');

            return;
        }

        DB::transaction(function () use ($icd) {
            // Lock the visit so two concurrent first diagnoses cannot both become primary.
            Visit::query()->lockForUpdate()->findOrFail($this->visit->id);
            $first = ! $this->visit->diagnoses()->where('is_primary', true)->exists();
            // The unique (visit, code) index makes a double click harmless.
            $this->visit->diagnoses()->firstOrCreate(['icd10_code' => $icd->code], ['is_primary' => $first]);
        });
        $this->reset('icdQuery');
        $this->resetErrorBag('icdQuery');
    }

    public function setPrimary(int $id): void
    {
        $this->authorizeDoctor();
        $this->ensureEditable();

        DB::transaction(function () use ($id) {
            $diagnosis = $this->visit->diagnoses()->findOrFail($id);
            $this->visit->diagnoses()->where('id', '!=', $diagnosis->id)->update(['is_primary' => false]);
            $diagnosis->update(['is_primary' => true]);
        });
    }

    public function removeDiagnosis(int $id): void
    {
        $this->authorizeDoctor();
        $this->ensureEditable();
        $this->visit->diagnoses()->findOrFail($id)->delete();
    }

    public function addProcedure(): void
    {
        $this->authorizeDoctor();
        $this->ensureEditable();
        $this->validate(['service_id' => ['required', 'exists:medical_services,id']], [], ['service_id' => 'tindakan']);

        $service = MedicalService::findOrFail($this->service_id);
        $this->visit->procedures()->create([
            'medical_service_id' => $service->id,
            'icd9cm_code' => $service->icd9cm_code,
            'price' => $service->price,
        ]);
        $this->reset('service_id');
    }

    public function removeProcedure(int $id): void
    {
        $this->authorizeDoctor();
        $this->ensureEditable();
        $this->visit->procedures()->findOrFail($id)->delete();
    }

    public function addPrescriptionItem(): void
    {
        $this->authorizeDoctor();
        $this->ensureEditable();
        $this->validate([
            'medicine_id' => ['required', 'exists:medicines,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:9999'],
            'dose' => ['required', 'string', 'max:100'],
            'instructions' => ['nullable', 'string', 'max:255'],
        ], [], ['medicine_id' => 'obat', 'quantity' => 'jumlah', 'dose' => 'dosis', 'instructions' => 'aturan pakai']);

        DB::transaction(function () {
            $medicine = Medicine::findOrFail($this->medicine_id);
            // Created on the first item. Prices are frozen now; stock is the pharmacy's concern.
            $prescription = Prescription::firstOrCreate(['visit_id' => $this->visit->id], ['status' => 'pending']);
            $prescription->items()->create([
                'medicine_id' => $medicine->id,
                'quantity' => (int) $this->quantity,
                'dose' => $this->dose,
                'instructions' => $this->instructions !== '' ? $this->instructions : null,
                'unit_price' => $medicine->sell_price,
                'unit_cost' => $medicine->cost_price,
            ]);
        });
        $this->reset('medicine_id', 'dose', 'instructions');
        $this->quantity = '1';
    }

    public function removePrescriptionItem(int $id): void
    {
        $this->authorizeDoctor();
        $this->ensureEditable();
        $prescription = $this->visit->prescription;
        abort_unless($prescription, 404);
        $prescription->items()->findOrFail($id)->delete();
    }

    public function render()
    {
        $this->visit->load(['diagnoses.icd10', 'procedures.service', 'prescription.items.medicine']);

        $results = collect();
        if (mb_strlen(trim($this->icdQuery)) >= 2) {
            $results = Icd10::query()->search($this->icdQuery)->orderBy('code')->limit(8)->get();
        }

        $editable = in_array($this->visit->status, [VisitStatus::Terdaftar, VisitStatus::Diperiksa], true);

        return view('livewire.exam.form', [
            'results' => $results,
            'editable' => $editable,
            'canDoctor' => $editable && auth()->user()->hasAnyRole(['admin', 'dokter']),
            'services' => MedicalService::orderBy('name')->get(),
            'medicines' => Medicine::orderBy('name')->get(),
            'history' => $this->visit->patient->visits()
                ->where('id', '!=', $this->visit->id)->with('diagnoses.icd10')->latest('visit_date')->limit(5)->get(),
        ]);
    }
}
