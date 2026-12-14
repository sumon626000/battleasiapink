<?php

return [
    'paths' => ['api/*', 'uploads/*', 'sanctum/csrf-cookie'],
    'allowed_methods' => ['*'],
    // In dev the frontend is proxied same-origin; these cover direct cross-origin calls.
    'allowed_origins' => array_filter(explode(',', env('CORS_ORIGINS', 'http://localhost:8082,http://127.0.0.1:8082'))),
    'allowed_origins_patterns' => [],
    'allowed_headers' => ['*'],
    'exposed_headers' => ['Retry-After'],
    'max_age' => 0,
    'supports_credentials' => true,
];
