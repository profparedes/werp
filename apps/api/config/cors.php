<?php

$allowedOrigins = array_values(array_filter(
    array_map(
        'trim',
        explode(',', (string) env('FRONTEND_URL', 'http://localhost:5173')),
    ),
    fn (string $origin): bool => $origin !== '',
));

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Origins allowed to consume the API are configured through FRONTEND_URL.
    | Multiple origins can be provided as a comma-separated list.
    |
    */

    'paths' => ['api/*'],

    'allowed_methods' => ['*'],

    'allowed_origins' => $allowedOrigins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [
        'Content-Disposition',
        'X-WERP-DataBook-Files-Included',
        'X-WERP-DataBook-Files-Omitted',
        'X-WERP-DataBook-Warnings',
    ],

    'max_age' => 0,

    'supports_credentials' => false,

];
