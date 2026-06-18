<?php

declare(strict_types=1);

/*
 * CORS (M4). This API is multitenant by subdomain, so production origins are
 * inherently wildcard-subdomain (https://{slug}.morphoskene.com). Rather than a
 * blanket wildcard, origins are env-driven:
 *
 *   CORS_ALLOWED_ORIGINS          comma-separated exact origins
 *                                 e.g. "https://morphoskene.com,https://www.morphoskene.com"
 *   CORS_ALLOWED_ORIGIN_PATTERNS  comma-separated PCRE patterns for tenant subdomains
 *                                 e.g. "/^https:\/\/[a-z0-9-]+\.morphoskene\.com$/"
 *
 * Local dev (ng serve / *.localhost) is allowed automatically unless APP_ENV is
 * production, so localhost can never leak into a prod allow-list. Auth is Bearer,
 * not cookies → supports_credentials stays false.
 */

$split = static fn (string $env): array => array_values(array_filter(array_map(
    'trim',
    explode(',', (string) env($env, '')),
)));

$origins  = $split('CORS_ALLOWED_ORIGINS');
$patterns = $split('CORS_ALLOWED_ORIGIN_PATTERNS');

if (env('APP_ENV') !== 'production') {
    $origins    = array_merge($origins, ['http://localhost:4200', 'http://localhost']);
    $patterns[] = '/^http:\/\/[a-z0-9-]+\.localhost(:\d+)?$/';
}

return [
    'paths' => ['api/*'],

    'allowed_methods' => ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],

    'allowed_origins' => $origins,

    'allowed_origins_patterns' => $patterns,

    'allowed_headers' => ['Accept', 'Authorization', 'Content-Type', 'X-Requested-With'],

    'exposed_headers' => [],

    'max_age' => 86400,

    'supports_credentials' => false,
];
