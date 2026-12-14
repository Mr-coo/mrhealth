<?php

use App\Actions\Clinic\FinishExam;
use App\Actions\Clinic\StartExam;
use App\Enums\VisitStatus;
use App\Livewire\Exam\Form;
use App\Livewire\Exam\Worklist;
use App\Models\Diagnosis;
use App\Models\Icd10;
use App\Models\MedicalService;
use App\Models\Medicine;
use App\Models\Patient;
use App\Models\Practitioner;
use App\Models\Prescription;
use App\Models\User;
use App\Models\Visit;
use App\Models\VitalSign;
use Database\Seeders\RoleSeeder;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

function examUser(string $role): User
{
    $user = User::factory()->create();
    $user->assignRole($role);

    return $user;
}

function vitals(Visit $visit): VitalSign
{
    return VitalSign::create(['visit_id' => $visit->id, 'systolic' => 120, 'diastolic' => 80, 'pulse' => 80, 'temperature' => 36.5, 'respiration' => 18]);
}

function primaryDx(Visit $visit): Diagnosis
{
    Icd10::firstOrCreate(['code' => 'J00'], ['name' => 'Nasofaringitis akut']);

    return Diagnosis::create(['visit_id' => $visit->id, 'icd10_code' => 'J00', 'is_primary' => true]);
}

it('starting an exam moves the visit to diperiksa', function () {
    $visit = Visit::factory()->create();
    $by = examUser('dokter');

    $started = (new StartExam)->handle($visit, $by);

    expect($started->status)->toBe(VisitStatus::Diperiksa)->and($started->exam_started_at)->not->toBeNull();
    expect(fn () => (new StartExam)->handle($visit, $by))->toThrow(ValidationException::class);
});

it('finishing requires a primary diagnosis', function () {
    $visit = Visit::factory()->create(['status' => VisitStatus::Diperiksa]);
    vitals($visit);

    expect(fn () => (new FinishExam)->handle($visit, examUser('dokter')))->toThrow(ValidationException::class);
    expect($visit->fresh()->status)->toBe(VisitStatus::Diperiksa);
});

it('finishing requires vitals', function () {
    $visit = Visit::factory()->create(['status' => VisitStatus::Diperiksa]);
    primaryDx($visit);

    expect(fn () => (new FinishExam)->handle($visit, examUser('dokter')))->toThrow(ValidationException::class);
});

it('finishing with a prescription moves to farmasi, without moves to selesai_periksa', function () {
    $with = Visit::factory()->create(['status' => VisitStatus::Diperiksa]);
    vitals($with);
    primaryDx($with);
    $rx = Prescription::create(['visit_id' => $with->id]);
    $rx->items()->create(['medicine_id' => Medicine::factory()->create()->id, 'quantity' => 1, 'dose' => '1x1', 'unit_price' => 1000, 'unit_cost' => 500]);

    $without = Visit::factory()->create(['status' => VisitStatus::Diperiksa]);
    vitals($without);
    primaryDx($without);

    $by = examUser('dokter');
    expect((new FinishExam)->handle($with, $by)->status)->toBe(VisitStatus::Farmasi);
    expect((new FinishExam)->handle($without, $by)->status)->toBe(VisitStatus::SelesaiPeriksa);
});

it('prescription items capture the medicines current sell and cost price', function () {
    $dokter = examUser('dokter');
    $visit = Visit::factory()->create(['status' => VisitStatus::Diperiksa]);
    $visit->practitioner->update(['user_id' => $dokter->id]);
    $medicine = Medicine::factory()->create(['sell_price' => 7500, 'cost_price' => 5000, 'stock' => 10]);

    $this->actingAs($dokter);
    Livewire::test(Form::class, ['visit' => $visit])
        ->set('medicine_id', $medicine->id)->set('quantity', '2')->set('dose', '3 x 1')
        ->call('addPrescriptionItem')->assertHasNoErrors();

    $medicine->update(['sell_price' => 9999, 'cost_price' => 8888]);
    $item = Prescription::where('visit_id', $visit->id)->first()->items()->first();
    expect($item->unit_price)->toBe(7500)->and($item->unit_cost)->toBe(5000)->and($item->quantity)->toBe(2);
    expect($medicine->fresh()->stock)->toBe(10);
});

it('form saves SOAP, vitals, diagnoses, procedures, prescription', function () {
    $dokter = examUser('dokter');
    $visit = Visit::factory()->create(['status' => VisitStatus::Diperiksa]);
    $visit->practitioner->update(['user_id' => $dokter->id]);
    Icd10::create(['code' => 'J00', 'name' => 'Nasofaringitis akut']);
    Icd10::create(['code' => 'J02', 'name' => 'Faringitis akut']);
    $service = MedicalService::factory()->create(['price' => 50000, 'icd9cm_code' => '89.03']);
    $medicine = Medicine::factory()->create();

    $this->actingAs($dokter);
    $c = Livewire::test(Form::class, ['visit' => $visit])
        ->set('systolic', '120')->set('diastolic', '80')->set('pulse', '82')->set('temperature', '36.8')->set('respiration', '18')->set('weight', '60.5')
        ->call('saveVitals')->assertHasNoErrors()
        ->set('subjective', 'Batuk')->set('objective', 'Faring hiperemis')->set('assessment', 'ISPA')->set('plan', 'Obat')
        ->call('saveSoap')
        ->set('icdQuery', 'faring')->assertSee('J02')
        ->call('addDiagnosis', 'J00')->call('addDiagnosis', 'J02')
        ->set('service_id', $service->id)->call('addProcedure')
        ->set('medicine_id', $medicine->id)->set('quantity', '3')->set('dose', '3 x 1')->call('addPrescriptionItem')
        ->assertHasNoErrors();

    $visit->refresh();
    expect($visit->subjective)->toBe('Batuk')->and($visit->plan)->toBe('Obat');
    expect($visit->vitalSign->systolic)->toBe(120)->and((string) $visit->vitalSign->temperature)->toBe('36.8');
    expect($visit->diagnoses()->pluck('is_primary', 'icd10_code')->all())->toBe(['J00' => true, 'J02' => false]);
    expect($visit->procedures()->first()->price)->toBe(50000)->and($visit->procedures()->first()->icd9cm_code)->toBe('89.03');
    expect($visit->prescription->items()->count())->toBe(1);

    // A new primary unsets the previous one.
    $c->call('setPrimary', $visit->diagnoses()->where('icd10_code', 'J02')->first()->id);
    expect($visit->diagnoses()->where('is_primary', true)->pluck('icd10_code')->all())->toBe(['J02']);

    $c->call('finishExam')->assertRedirect(route('exam.worklist'));
    expect($visit->fresh()->status)->toBe(VisitStatus::Farmasi);
});

it('perawat can fill vitals but cannot finish the exam', function () {
    $visit = Visit::factory()->create(['status' => VisitStatus::Diperiksa]);
    primaryDx($visit);

    $this->actingAs(examUser('perawat'));
    Livewire::test(Form::class, ['visit' => $visit])
        ->set('systolic', '110')->set('diastolic', '70')->set('pulse', '70')->set('temperature', '36.6')->set('respiration', '16')
        ->call('saveVitals')->assertHasNoErrors()
        ->call('finishExam')->assertForbidden();

    expect($visit->vitalSign()->exists())->toBeTrue()->and($visit->fresh()->status)->toBe(VisitStatus::Diperiksa);
});

it('worklist limits a dokter to their own visits', function () {
    $dokter = examUser('dokter');
    $mine = Visit::factory()->create();
    $mine->practitioner->update(['user_id' => $dokter->id]);
    $other = Visit::factory()->create();
    $done = Visit::factory()->create(['status' => VisitStatus::Farmasi, 'practitioner_id' => $mine->practitioner_id, 'poli_id' => $mine->poli_id]);

    $this->actingAs($dokter);
    Livewire::test(Worklist::class)->assertSee($mine->patient->name)->assertDontSee($other->patient->name)->assertDontSee($done->patient->name);

    $this->actingAs(examUser('perawat'));
    Livewire::test(Worklist::class)->assertSee($mine->patient->name)->assertSee($other->patient->name);

    $this->actingAs(examUser('kasir'));
    Livewire::test(Worklist::class)->assertForbidden();
});

it('a dokter cannot open another doctors visit', function () {
    $visit = Visit::factory()->create();
    $this->actingAs(examUser('dokter'));
    Livewire::test(Form::class, ['visit' => $visit])->assertForbidden();
});

it('patient history shows previous visits with diagnoses', function () {
    $patient = Patient::factory()->create();
    $visit = Visit::factory()->create(['patient_id' => $patient->id, 'status' => VisitStatus::SelesaiPeriksa]);
    primaryDx($visit);

    $this->actingAs(examUser('perawat'))
        ->get(route('patients.show', $patient))
        ->assertOk()->assertSee('J00')->assertSee('Nasofaringitis akut');
});

it('finishExam on an already finished visit leaves the SOAP untouched', function () {
    $dokter = examUser('dokter');
    $visit = Visit::factory()->create(['status' => VisitStatus::Farmasi, 'subjective' => 'Asli']);
    $visit->practitioner->update(['user_id' => $dokter->id]);

    $this->actingAs($dokter);
    Livewire::test(Form::class, ['visit' => $visit])->set('subjective', 'Ditimpa')->call('finishExam')->assertForbidden();

    expect($visit->fresh()->subjective)->toBe('Asli');
});

it('perawat cannot add a diagnosis', function () {
    Icd10::create(['code' => 'J00', 'name' => 'Nasofaringitis akut']);
    $visit = Visit::factory()->create(['status' => VisitStatus::Diperiksa]);

    $this->actingAs(examUser('perawat'));
    Livewire::test(Form::class, ['visit' => $visit])->call('addDiagnosis', 'J00')->assertForbidden();
    expect($visit->diagnoses()->count())->toBe(0);
});

it('finishing from terdaftar is rejected', function () {
    $visit = Visit::factory()->create();
    vitals($visit);
    primaryDx($visit);

    expect(fn () => (new FinishExam)->handle($visit, examUser('dokter')))->toThrow(ValidationException::class);
});

it('patient history hides diagnoses from pendaftaran but shows them to perawat', function () {
    $patient = Patient::factory()->create();
    $visit = Visit::factory()->create(['patient_id' => $patient->id, 'status' => VisitStatus::SelesaiPeriksa]);
    primaryDx($visit);

    $this->actingAs(examUser('pendaftaran'))->get(route('patients.show', $patient))
        ->assertOk()->assertSee('Selesai periksa')->assertDontSee('Nasofaringitis akut');
    $this->actingAs(examUser('perawat'))->get(route('patients.show', $patient))
        ->assertOk()->assertSee('Nasofaringitis akut');
});
