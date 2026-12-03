<?php

declare(strict_types=1);

/*
| Reverse proxies whose X-Forwarded-* headers Laravel believes (read by TrustProxies).
|
| Production (Caddy in Docker): TRUSTED_PROXIES=172.16.0.0/12 — the Docker network.
| Leave empty locally: no proxy is trusted.
*/

$proxies = array_values(array_filter(array_map('trim', explode(',', (string) env('TRUSTED_PROXIES', '')))));

return [
    'proxies' => $proxies === [] ? null : $proxies,
];
