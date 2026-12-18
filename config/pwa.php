<?php

$defaultUrl = rtrim((string) env('PWA_URL', 'http://localhost:5173'), '/');
$rawRedirects = (string) env('PWA_ALLOWED_REDIRECT_URLS', $defaultUrl);
$allowedRedirects = array_values(array_filter(
    array_map(static fn (string $item): string => rtrim(trim($item), '/'), explode(',', $rawRedirects)),
    static fn (string $item): bool => $item !== ''
));

return [

    'enabled' => filter_var(env('PWA_ENABLED', true), FILTER_VALIDATE_BOOLEAN),

    'url' => $defaultUrl,

    'allowed_redirect_urls' => $allowedRedirects,

    'token_ability' => 'pwa',

    'token_ttl_minutes' => (int) env('PWA_TOKEN_TTL_MINUTES', 43200),

    'sso_code_ttl_seconds' => (int) env('PWA_SSO_CODE_TTL_SECONDS', 120),

];
