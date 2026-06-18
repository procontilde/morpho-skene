<?php

declare(strict_types=1);

namespace Tests\Feature\Infrastructure;

use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_returns_ok(): void
    {
        $this->getJson('/api/health')
             ->assertOk()
             ->assertJson(['status' => 'ok']);
    }

    public function test_health_requires_no_auth(): void
    {
        $this->getJson('/api/health')->assertOk();
    }

    public function test_health_requires_no_workspace_context(): void
    {
        // No forWorkspace() call — EnsureWorkspaceIsActive not on this route
        $this->getJson('/api/health')->assertOk();
    }
}
