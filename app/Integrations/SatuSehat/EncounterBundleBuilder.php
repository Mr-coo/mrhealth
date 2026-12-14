<?php

namespace App\Integrations\SatuSehat;

use App\Models\Icd9cm;
use App\Models\Visit;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Turns a finished outpatient visit into one FHIR transaction Bundle.
 *
 * Resources inside the bundle point at each other through their entry fullUrl
 * (urn:uuid:...). SatuSehat creates them all in one transaction and swaps those
 * urns for the real ids, so no resource needs a separate round trip first.
 * Pure: reads the visit, makes no HTTP calls. Patient and practitioner must
 * already have their IHS numbers.
 */
class EncounterBundleBuilder
{
    private const ICD10 = 'http://hl7.org/fhir/sid/icd-10';

    private const ICD9CM = 'http://hl7.org/fhir/sid/icd-9-cm';

    private const LOINC = 'http://loinc.org';

    private const UCUM = 'http://unitsofmeasure.org';

    private const KFA = 'http://sys-ids.kemkes.go.id/kfa';

    /**
     * Vital sign column => [LOINC code, display, UCUM code, unit shown to people].
     * These are the LOINC codes of the FHIR vital-signs profile, which SatuSehat follows.
     */
    private const VITALS = [
        'systolic' => ['8480-6', 'Systolic blood pressure', 'mm[Hg]', 'mm[Hg]'],
        'diastolic' => ['8462-4', 'Diastolic blood pressure', 'mm[Hg]', 'mm[Hg]'],
        'pulse' => ['8867-4', 'Heart rate', '/min', 'beats/minute'],
        'temperature' => ['8310-5', 'Body temperature', 'Cel', 'C'],
        'respiration' => ['9279-1', 'Respiratory rate', '/min', 'breaths/minute'],
        'weight' => ['29463-7', 'Body weight', 'kg', 'kg'],
        'height' => ['8302-2', 'Body height', 'cm', 'cm'],
    ];

    /** @var array<int, array> */
    private array $entries = [];

    public function build(Visit $visit): array
    {
        $visit->loadMissing(['patient', 'practitioner', 'poli', 'vitalSign', 'diagnoses.icd10', 'procedures', 'prescription.items.medicine']);
        $this->entries = [];

        $org = (string) config('satusehat.organization_id');
        $patient = ['reference' => 'Patient/'.$visit->patient->ihs_number, 'display' => $visit->patient->name];
        $practitioner = ['reference' => 'Practitioner/'.$visit->practitioner->ihs_number, 'display' => $visit->practitioner->name];

        $arrived = $visit->created_at;
        $started = $visit->exam_started_at ?? $arrived;
        $finished = $visit->exam_finished_at ?? $visit->updated_at;

        // The Encounter goes first; its urn is known before the resource is filled in,
        // so the Conditions can point at it and it can point back at them.
        $encounterUrn = $this->urn();
        $encounter = ['reference' => $encounterUrn];

        // Primary diagnosis first so it gets rank 1.
        $diagnoses = $visit->diagnoses->sortByDesc('is_primary')->values();
        $conditionRefs = [];
        $conditionEntries = [];
        foreach ($diagnoses as $diagnosis) {
            $urn = $this->urn();
            $conditionRefs[] = ['reference' => $urn, 'display' => $diagnosis->icd10?->name ?? $diagnosis->icd10_code];
            $conditionEntries[] = [$urn, [
                'resourceType' => 'Condition',
                'clinicalStatus' => ['coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/condition-clinical', 'code' => 'active', 'display' => 'Active',
                ]]],
                'category' => [['coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/condition-category', 'code' => 'encounter-diagnosis', 'display' => 'Encounter Diagnosis',
                ]]]],
                'code' => ['coding' => [[
                    'system' => self::ICD10, 'code' => $diagnosis->icd10_code, 'display' => $diagnosis->icd10?->name ?? $diagnosis->icd10_code,
                ]]],
                'subject' => $patient,
                'encounter' => $encounter,
            ]];
        }

        $this->add($encounterUrn, array_filter([
            'resourceType' => 'Encounter',
            'identifier' => [['system' => "http://sys-ids.kemkes.go.id/encounter/{$org}", 'value' => $visit->booking_code]],
            'status' => 'finished',
            // AMB (ambulatory): an outpatient poli visit, the patient goes home the same day.
            'class' => ['system' => 'http://terminology.hl7.org/CodeSystem/v3-ActCode', 'code' => 'AMB', 'display' => 'ambulatory'],
            'subject' => $patient,
            'participant' => [[
                // ATND (attender): the doctor responsible for the patient during this encounter.
                'type' => [['coding' => [[
                    'system' => 'http://terminology.hl7.org/CodeSystem/v3-ParticipationType', 'code' => 'ATND', 'display' => 'attender',
                ]]]],
                'individual' => $practitioner,
            ]],
            'period' => ['start' => $this->time($arrived), 'end' => $this->time($finished)],
            // Omitted when the poli has no SatuSehat Location yet, rather than sending "Location/null".
            'location' => $visit->poli->satusehat_location_id
                ? [['location' => ['reference' => 'Location/'.$visit->poli->satusehat_location_id, 'display' => $visit->poli->name]]]
                : null,
            'diagnosis' => array_map(fn (array $ref, int $i) => [
                'condition' => $ref,
                'use' => ['coding' => [['system' => 'http://terminology.hl7.org/CodeSystem/diagnosis-role', 'code' => 'DD', 'display' => 'Discharge diagnosis']]],
                'rank' => $i + 1,
            ], $conditionRefs, array_keys($conditionRefs)),
            // SatuSehat asks for the timeline, not only the final status: waiting from
            // registration until the exam starts, in progress during the exam, then finished.
            'statusHistory' => [
                ['status' => 'arrived', 'period' => ['start' => $this->time($arrived), 'end' => $this->time($started)]],
                ['status' => 'in-progress', 'period' => ['start' => $this->time($started), 'end' => $this->time($finished)]],
                ['status' => 'finished', 'period' => ['start' => $this->time($finished), 'end' => $this->time($finished)]],
            ],
            'serviceProvider' => ['reference' => "Organization/{$org}"],
        ], fn ($value) => $value !== null));

        foreach ($conditionEntries as [$urn, $condition]) {
            $this->add($urn, $condition);
        }

        if ($vitals = $visit->vitalSign) {
            foreach (self::VITALS as $column => [$loinc, $display, $ucum, $unit]) {
                if ($vitals->{$column} === null) {
                    continue; // weight and height are optional
                }
                $this->add($this->urn(), [
                    'resourceType' => 'Observation',
                    'status' => 'final',
                    'category' => [['coding' => [[
                        'system' => 'http://terminology.hl7.org/CodeSystem/observation-category', 'code' => 'vital-signs', 'display' => 'Vital Signs',
                    ]]]],
                    'code' => ['coding' => [['system' => self::LOINC, 'code' => $loinc, 'display' => $display]]],
                    'subject' => $patient,
                    'performer' => [$practitioner],
                    'encounter' => $encounter,
                    'effectiveDateTime' => $this->time($vitals->created_at ?? $started),
                    'valueQuantity' => ['value' => $vitals->{$column} + 0, 'unit' => $unit, 'system' => self::UCUM, 'code' => $ucum],
                ]);
            }
        }

        $coded = $visit->procedures->filter(fn ($p) => filled($p->icd9cm_code));
        $icd9Names = Icd9cm::whereIn('code', $coded->pluck('icd9cm_code'))->pluck('name', 'code');
        foreach ($coded as $procedure) {
            $this->add($this->urn(), [
                'resourceType' => 'Procedure',
                'status' => 'completed',
                'code' => ['coding' => [[
                    'system' => self::ICD9CM, 'code' => $procedure->icd9cm_code, 'display' => $icd9Names[$procedure->icd9cm_code] ?? $procedure->icd9cm_code,
                ]]],
                'subject' => $patient,
                'encounter' => $encounter,
                'performedPeriod' => ['start' => $this->time($started), 'end' => $this->time($finished)],
                'performer' => [['actor' => $practitioner]],
            ]);
        }

        // One Medication (what the drug is, by KFA code) and one MedicationRequest
        // (the order: dose, quantity) per prescription line.
        foreach ($visit->prescription?->items ?? [] as $item) {
            $medicine = $item->medicine;
            $medicationUrn = $this->urn();
            $this->add($medicationUrn, [
                'resourceType' => 'Medication',
                'meta' => ['profile' => ['https://fhir.kemkes.go.id/r4/StructureDefinition/Medication']],
                // Local identity of this prescription line, scoped to the organization.
                'identifier' => [[
                    'system' => 'http://sys-ids.kemkes.go.id/medication/'.$org,
                    'use' => 'official',
                    'value' => $visit->booking_code.'-'.$item->id,
                ]],
                'code' => ['coding' => [['system' => self::KFA, 'code' => $medicine->kfa_code, 'display' => $medicine->name]]],
                'status' => 'active',
                // SatuSehat's Medication profile requires the type; NC = non-compound (a ready-made product).
                'extension' => [[
                    'url' => 'https://fhir.kemkes.go.id/r4/StructureDefinition/MedicationType',
                    'valueCodeableConcept' => ['coding' => [[
                        'system' => 'http://terminology.kemkes.go.id/CodeSystem/medication-type', 'code' => 'NC', 'display' => 'Non-compound',
                    ]]],
                ]],
            ]);
            $this->add($this->urn(), [
                'resourceType' => 'MedicationRequest',
                'status' => 'active',
                'intent' => 'order',
                'medicationReference' => ['reference' => $medicationUrn, 'display' => $medicine->name],
                'subject' => $patient,
                'encounter' => $encounter,
                'authoredOn' => $this->time($finished),
                'requester' => $practitioner,
                'dosageInstruction' => [['text' => trim($item->dose.' '.$item->instructions)]],
                'dispenseRequest' => ['quantity' => ['value' => $item->quantity, 'unit' => $medicine->unit]],
            ]);
        }

        return ['resourceType' => 'Bundle', 'type' => 'transaction', 'entry' => $this->entries];
    }

    private function add(string $urn, array $resource): void
    {
        $this->entries[] = [
            'fullUrl' => $urn,
            'resource' => $resource,
            'request' => ['method' => 'POST', 'url' => $resource['resourceType']],
        ];
    }

    private function urn(): string
    {
        return 'urn:uuid:'.Str::uuid();
    }

    private function time(?Carbon $at): ?string
    {
        return $at?->toIso8601String();
    }
}
