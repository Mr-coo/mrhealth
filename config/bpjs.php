<?php

return [
    // mock | live
    'mode' => env('BPJS_MODE', 'mock'),
    'cons_id' => env('BPJS_CONS_ID'),
    'secret' => env('BPJS_SECRET'),
    'user_key' => env('BPJS_USER_KEY'),
    'ppk_code' => env('BPJS_PPK_CODE', '0999R001'),
    'vclaim_url' => env('BPJS_VCLAIM_URL', 'https://apijkn-dev.bpjs-kesehatan.go.id/vclaim-rest-dev'),
    'antrean_url' => env('BPJS_ANTREAN_URL', 'https://apijkn-dev.bpjs-kesehatan.go.id/antreanrs_dev'),
    // Seconds. Antrean calls run after commit on the clinic flow, so they fail fast.
    'vclaim_timeout' => (int) env('BPJS_VCLAIM_TIMEOUT', 15),
    'antrean_timeout' => (int) env('BPJS_ANTREAN_TIMEOUT', 5),
];
