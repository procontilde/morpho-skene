<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use Tests\TestCase;

class CorsTest extends TestCase
{
    public function test_tenant_localhost_origin_is_allowed_in_non_production(): void
    {
        // APP_ENV=testing → the *.localhost dev pattern is active.
        $res = $this->getJson('/api/health', ['Origin' => 'http://demo.localhost']);

        $res->assertOk();
        $res->assertHeader('Access-Control-Allow-Origin', 'http://demo.localhost');
    }

    public function test_unlisted_origin_is_not_reflected(): void
    {
        $res = $this->getJson('/api/health', ['Origin' => 'https://evil.example.com']);

        $this->assertNull($res->headers->get('Access-Control-Allow-Origin'));
    }

    public function test_credentials_are_not_allowed(): void
    {
        // Bearer-token auth, never cookies → credentialed CORS must stay off.
        $this->assertFalse(config('cors.supports_credentials'));
    }
}
