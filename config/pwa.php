<?php

$defaultUrl = rtrim((string) env('PWA_URL', ''), '/');
$rawRedirects = (string) env('PWA_ALLOWED_REDIRECT_URLS', $defaultUrl);
$allowedRedirects = array_values(array_filter(
    array_map(static fn (string $item): string => rtrim(trim($item), '/'), explode(',', $rawRedirects)),
    static fn (string $item): bool => $item !== ''
));

return [

    'enabled' => filter_var(env('PWA_ENABLED', false), FILTER_VALIDATE_BOOLEAN),

    'url' => $defaultUrl,

    'allowed_redirect_urls' => $allowedRedirects,

    'token_ability' => 'pwa',

    'token_ttl_minutes' => (int) env('PWA_TOKEN_TTL_MINUTES', 43200),

    'sso_code_ttl_seconds' => (int) env('PWA_SSO_CODE_TTL_SECONDS', 120),

    'field_photos_disk' => env('PWA_FIELD_PHOTOS_DISK', env('FIELD_PHOTOS_DISK', 'public')),

    'field_photos_preview_ttl_minutes' => (int) env('PWA_FIELD_PHOTOS_PREVIEW_TTL_MINUTES', 120),

    'fiscal_cutoff_grace_days' => max(0, (int) env('PWA_FISCAL_CUTOFF_GRACE_DAYS', 0)),

];
