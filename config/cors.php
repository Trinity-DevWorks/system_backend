<?php

/*
| Which websites may call the API from a browser.
|
| Local development (CORS_ROOT_DOMAIN empty) allows any origin, as before. In production set CORS_ROOT_DOMAIN
| (e.g. 13-48-10-20.sslip.io or mysite.com): only https://<root> and https://<tenant>.<root>
| are then allowed, plus any extra origins listed in CORS_ALLOWED_ORIGINS (comma separated).
*/

$rootDomain = trim((string) env('CORS_ROOT_DOMAIN', ''));
$extraOrigins = array_values(array_filter(array_map('trim', explode(',', (string) env('CORS_ALLOWED_ORIGINS', '')))));

// '*' keeps local testing from other devices (phone via LAN IP) working as before.
$localOrigins = [
    '*',
    'http://localhost:3000',
    'http://127.0.0.1:3000',
    'http://app.localhost:3000',
];
$localPatterns = [
    '#^http://[a-z0-9-]+\.localhost:3000$#',
    '#^http://[a-z0-9-]+\.app\.localhost:\d+$#',
];

$productionPatterns = $rootDomain === '' ? [] : [
    '#^https://([a-z0-9-]+\.)?'.preg_quote($rootDomain, '#').'$#',
];

return [
    'paths' => ['api/*', 'sanctum/csrf-cookie', '*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => $rootDomain === '' ? array_merge($localOrigins, $extraOrigins) : $extraOrigins,
    'allowed_origins_patterns' => $rootDomain === '' ? $localPatterns : $productionPatterns,
    'allowed_headers' => ['*'],
    'exposed_headers' => ['Content-Disposition'],
    'max_age' => 0,
    'supports_credentials' => true,
];
