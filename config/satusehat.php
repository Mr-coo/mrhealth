<?php

return [
    // mock | sandbox
    'mode' => env('SATUSEHAT_MODE', 'mock'),
    'client_id' => env('SATUSEHAT_CLIENT_ID'),
    'client_secret' => env('SATUSEHAT_CLIENT_SECRET'),
    'organization_id' => env('SATUSEHAT_ORGANIZATION_ID'),
    'auth_url' => env('SATUSEHAT_AUTH_URL', 'https://api-satusehat-stg.dto.kemkes.go.id/oauth2/v1'),
    'fhir_url' => env('SATUSEHAT_FHIR_URL', 'https://api-satusehat-stg.dto.kemkes.go.id/fhir-r4/v1'),
    // Lists read by SandboxSeeder, comma separated in .env.
    'sandbox' => [
        'patient_niks' => array_values(array_filter(array_map('trim', explode(',', (string) env('SATUSEHAT_SANDBOX_PATIENT_NIKS'))))),
        'practitioner_niks' => array_values(array_filter(array_map('trim', explode(',', (string) env('SATUSEHAT_SANDBOX_PRACTITIONER_NIKS'))))),
        'location_ids' => array_values(array_filter(array_map('trim', explode(',', (string) env('SATUSEHAT_SANDBOX_LOCATION_IDS'))))),
    ],
];
