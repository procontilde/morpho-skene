<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_api_responses_carry_baseline_security_headers(): void
    {
        $res = $this->getJson('/api/health');

        $res->assertOk();
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $res->assertHeader('X-Frame-Options', 'DENY');
        $res->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_api_responses_carry_strict_csp(): void
    {
        $csp = $this->getJson('/api/health')->headers->get('Content-Security-Policy');

        $this->assertNotNull($csp);
        $this->assertStringContainsString("default-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
    }

    public function test_hsts_absent_over_plain_http(): void
    {
        // Honoured only over TLS; must not pin during plain-http dev/tests.
        $this->getJson('/api/health')->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_present_over_https(): void
    {
        $res = $this->getJson('https://localhost/api/health');

        $res->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
    }
}
