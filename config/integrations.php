<?php

return [
    // The in-process mock never needs this. It only opens /mock/bpjs/* and /mock/satusehat/* to outside
    // callers (curl, Postman), and only in local/testing with non-blank credentials as well.
    'mock_http_routes' => (bool) env('MOCK_HTTP_ROUTES', false),
];
