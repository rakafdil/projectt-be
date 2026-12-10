<?php

$frontendUrl = env('FRONTEND_URL');
$allowedOrigins = env('CORS_ALLOWED_ORIGINS');

if (is_string($allowedOrigins) && $allowedOrigins !== '') {
    $origins = array_values(array_filter(array_map('trim', explode(',', $allowedOrigins))));
} elseif (is_string($frontendUrl) && $frontendUrl !== '') {
    $origins = [$frontendUrl];
} else {
    $origins = ['*'];
}

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Configure allowed cross-origin requests for the API. For deployment,
    | set FRONTEND_URL (single origin) or CORS_ALLOWED_ORIGINS (comma-
    | separated list) in your environment so only your frontend can call
    | the API. Leave both unset for local development (allows all).
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => $origins,

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => (bool) env('CORS_SUPPORTS_CREDENTIALS', false),

];
