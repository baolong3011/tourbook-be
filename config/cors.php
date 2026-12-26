<?php

$frontend = rtrim(env('FRONTEND_URL', 'http://localhost:3000'), '/');
$defaultOrigins = $frontend === 'http://localhost:3000'
    ? $frontend.',http://127.0.0.1:3000'
    : $frontend;
$origins = explode(',', env('CORS_ALLOWED_ORIGINS', $defaultOrigins));

return [

    /*
    |--------------------------------------------------------------------------
    | Cross-Origin Resource Sharing (CORS) Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may configure your settings for cross-origin resource sharing
    | or "CORS". This determines what cross-origin operations may execute
    | in web browsers. You are free to adjust these settings as needed.
    |
    | To learn more: https://developer.mozilla.org/en-US/docs/Web/HTTP/CORS
    |
    */

    'paths' => ['api/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => array_values(array_unique(array_filter(array_map(
        static fn (string $origin) => rtrim(trim($origin), '/'),
        $origins
    )))),

    'allowed_origins_patterns' => [],

    'allowed_headers' => ['*'],

    'exposed_headers' => [],

    'max_age' => 0,

    'supports_credentials' => true,

];
