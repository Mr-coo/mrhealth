<?php

use App\Actions\Clinic\RegisterVisit;
use App\Enums\Payer;
use App\Enums\VisitStatus;
use App\Models\Patient;
use App\Models\Poli;
use App\Models\Practitioner;
use App\Models\User;
use App\Models\Visit;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(RoleSeeder::class);
    $this->by = User::factory()->create();
    $this->int = Poli::factory()->create(['code' => 'INT']);
    $this->ana = Poli::factory()->create(['code' => 'ANA']);
    $this->intDoc = Practitioner::factory()->create(['poli_id' => $this->int->id]);
    $this->anaDoc = Practitioner::factory()->create(['poli_id' => $this->ana->id]);
});

function registerVisitFor(Patient $p, Poli $poli, Practitioner $doc, Payer $payer = Payer::Umum, ?string $rujukan = null)
{
    return app(RegisterVisit::class)->handle($p, $poli, $doc, $payer, test()->by, $rujukan);
}

it('registers an umum visit with the next queue number for that poli today', function () {
    $a = registerVisitFor(Patient::factory()->create(), $this->int, $this->intDoc);
    $b = registerVisitFor(Patient::factory()->create(), $this->int, $this->intDoc);
    $c = registerVisitFor(Patient::factory()->create(), $this->ana, $this->anaDoc);

    expect($a->queue_code)->toBe('INT-001')
        ->and($b->queue_code)->toBe('INT-002')
        ->and($c->queue_code)->toBe('ANA-001')
        ->and($a->status)->toBe(VisitStatus::Terdaftar)
        ->and($a->payer)->toBe(Payer::Umum)
        ->and($a->booking_code)->toBe('MRH'.today()->format('Ymd').'INT001')
        ->and($a->registered_by)->toBe($this->by->id);
});

it('queue numbering restarts each day', function () {
    registerVisitFor(Patient::factory()->create(), $this->int, $this->intDoc);

    $this->travelTo(now()->addDay());
    $next = registerVisitFor(Patient::factory()->create(), $this->int, $this->intDoc);

    expect($next->queue_code)->toBe('INT-001');
});

it('queue numbers are unique under a unique index', function () {
    $v = registerVisitFor(Patient::factory()->create(), $this->int, $this->intDoc);

    expect(fn () => Visit::factory()->create([
        'poli_id' => $this->int->id,
        'practitioner_id' => $this->intDoc->id,
        'visit_date' => $v->visit_date,
        'queue_number' => $v->queue_number,
    ]))->toThrow(UniqueConstraintViolationException::class);
});

it('retries once when the insert hits a unique violation', function () {
    $calls = 0;
    // The first insert fails as if another desk took the number; the second must succeed.
    Visit::creating(function () use (&$calls) {
        if ($calls++ === 0) {
            throw new UniqueConstraintViolationException('sqlite', 'insert into visits', [], new Exception('UNIQUE constraint failed'));
        }
    });

    $visit = registerVisitFor(Patient::factory()->create(), $this->int, $this->intDoc);

    expect($visit->queue_code)->toBe('INT-001')->and($calls)->toBe(2)->and(Visit::count())->toBe(1);
});

it('turns a unique violation that survives the retry into a validation error', function () {
    Visit::creating(function () {
        throw new UniqueConstraintViolationException('sqlite', 'insert into visits', [], new Exception('UNIQUE constraint failed'));
    });

    expect(fn () => registerVisitFor(Patient::factory()->create(), $this->int, $this->intDoc))
        ->toThrow(ValidationException::class, 'Nomor antrean sedang dipakai');
});

it('a patient cannot be registered twice to the same poli on the same day while a visit is active', function () {
    $patient = Patient::factory()->create();
    registerVisitFor($patient, $this->int, $this->intDoc);

    expect(fn () => registerVisitFor($patient, $this->int, $this->intDoc))->toThrow(ValidationException::class);
    // A different poli is fine.
    expect(registerVisitFor($patient, $this->ana, $this->anaDoc)->queue_code)->toBe('ANA-001');
});

it('allows a new registration once the earlier visit is closed', function () {
    $patient = Patient::factory()->create();
    registerVisitFor($patient, $this->int, $this->intDoc)->update(['status' => VisitStatus::Batal]);

    expect(registerVisitFor($patient, $this->int, $this->intDoc)->queue_code)->toBe('INT-002');
});

it('bpjs payer requires rujukan number', function () {
    $patient = Patient::factory()->create(['no_bpjs' => '0001234567891']);

    expect(fn () => registerVisitFor($patient, $this->int, $this->intDoc, Payer::Bpjs))
        ->toThrow(ValidationException::class);

    try {
        registerVisitFor($patient, $this->int, $this->intDoc, Payer::Bpjs, '  ');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('no_rujukan');
    }

    expect(registerVisitFor($patient, $this->int, $this->intDoc, Payer::Bpjs, 'RJK-1')->no_rujukan)->toBe('RJK-1');
});

it('bpjs payer requires the patient to have a bpjs number', function () {
    $patient = Patient::factory()->create(['no_bpjs' => null]);

    expect(fn () => registerVisitFor($patient, $this->int, $this->intDoc, Payer::Bpjs, 'RJK-1'))
        ->toThrow(ValidationException::class);
});

it('rejects a doctor from another poli', function () {
    expect(fn () => registerVisitFor(Patient::factory()->create(), $this->int, $this->anaDoc))
        ->toThrow(ValidationException::class);
});
