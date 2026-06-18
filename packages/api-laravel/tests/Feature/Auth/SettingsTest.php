<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\InteractsWithTenant;

class SettingsTest extends TestCase
{
    use RefreshDatabase;
    use InteractsWithTenant;

    public function test_settings_returns_defaults_when_settings_empty(): void
    {
        $clinic = Workspace::factory()->create(['settings' => []]);
        $this->forWorkspace($clinic);

        $this->getJson('/api/settings')
            ->assertOk()
            ->assertJson([
                'primary_color' => '#4f46e5',
                'logo_url'      => null,
                'font_family'   => 'Inter, sans-serif',
            ]);
    }

    public function test_settings_returns_custom_values(): void
    {
        $clinic = Workspace::factory()->create([
            'settings' => [
                'primary_color' => '#ff0000',
                'font_family'   => 'Roboto, sans-serif',
                'logo_url'      => 'https://example.com/logo.png',
            ],
        ]);
        $this->forWorkspace($clinic);

        $this->getJson('/api/settings')
            ->assertOk()
            ->assertJson([
                'primary_color' => '#ff0000',
                'font_family'   => 'Roboto, sans-serif',
                'logo_url'      => 'https://example.com/logo.png',
            ]);
    }

    public function test_settings_requires_active_workspace(): void
    {
        $this->getJson('/api/settings')->assertStatus(404);
    }

    public function test_settings_accessible_without_auth_token(): void
    {
        $clinic = Workspace::factory()->create();
        $this->forWorkspace($clinic);

        // No actingAs — public endpoint
        $this->getJson('/api/settings')->assertOk();
    }
}
