<?php

namespace App\Integrations\SatuSehat;

/** Finds a patient's or practitioner's SatuSehat (IHS) id by NIK. */
class IhsLookup
{
    private const NIK_SYSTEM = 'https://fhir.kemkes.go.id/id/nik';

    public function __construct(private readonly FhirClient $fhir) {}

    public function patientByNik(string $nik): ?string
    {
        return $this->search('Patient', $nik);
    }

    public function practitionerByNik(string $nik): ?string
    {
        return $this->search('Practitioner', $nik);
    }

    /** Null when the search bundle has no entry (NIK not registered in SatuSehat). */
    private function search(string $type, string $nik): ?string
    {
        $bundle = $this->fhir->get($type, ['identifier' => self::NIK_SYSTEM.'|'.$nik]);
        $id = $bundle['entry'][0]['resource']['id'] ?? null;

        return is_string($id) && $id !== '' ? $id : null;
    }
}
