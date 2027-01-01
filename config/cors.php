<?php

$parseCsv = static function (string $value): array {
    return array_values(array_filter(
        array_map('trim', explode(',', $value)),
        static fn (string $item): bool => $item !== ''
    ));
};

return [

    'paths' => ['api/*', 'media/*', 'sanctum/csrf-cookie'],

    'allowed_methods' => ['*'],

    'allowed_origins' => $parseCsv((string) env(
        'CORS_ALLOWED_ORIGINS',
        'http://localhost:3000,http://localhost:5173,http://127.0.0.1:3000,http://127.0.0.1:5173'
    )),

    'allowed_origins_patterns' => $parseCsv((string) env(
        'CORS_ALLOWED_ORIGINS_PATTERNS',
        '#^chrome-extension://[a-p]{32}$#'
    )),

    'allowed_headers' => ['*'],

    'exposed_headers' => ['Content-Disposition', 'X-Request-Id', 'X-Server-Time', 'ETag', 'Last-Modified'],

    'max_age' => 3600,

    'supports_credentials' => filter_var(env('CORS_SUPPORTS_CREDENTIALS', true), FILTER_VALIDATE_BOOLEAN),

];
