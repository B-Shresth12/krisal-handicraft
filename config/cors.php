<?php

$origins = array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env('FRONTEND_URLS', 'http://localhost:5173,http://localhost:3000')),
)));

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | The storefront is a separate single-page application, so only the API
    | paths are shared cross-origin. Credentials are not used: the API is
    | public and carries no cookies or bearer tokens.
    |
    */

    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => $origins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['Content-Type', 'Accept', 'Idempotency-Key', 'X-Requested-With', 'Authorization', 'X-Guest-Token'],

    'exposed_headers' => [],

    'max_age' => 86400, // cache preflights for a day

    'supports_credentials' => false,

];
