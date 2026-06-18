<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\InteractsWithTenant;

class RegisterValidationTest extends TestCase
{
    use RefreshDatabase;
    use InteractsWithTenant;

    private Workspace $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workspace = Workspace::factory()->create();
        $this->forWorkspace($this->workspace);
    }

    public function test_register_fails_without_name(): void
    {
        $this->postJson('/api/auth/register', [
            'email'                 => 'test@test.com',
            'password'              => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['name']);
    }

    public function test_register_fails_without_email(): void
    {
        $this->postJson('/api/auth/register', [
            'name'                  => 'Test User',
            'password'              => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['email']);
    }

    public function test_register_fails_with_invalid_email(): void
    {
        $this->postJson('/api/auth/register', [
            'name'                  => 'Test User',
            'email'                 => 'not-an-email',
            'password'              => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['email']);
    }

    public function test_register_fails_without_password(): void
    {
        $this->postJson('/api/auth/register', [
            'name'  => 'Test User',
            'email' => 'test@test.com',
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['password']);
    }

    public function test_register_fails_with_password_too_short(): void
    {
        $this->postJson('/api/auth/register', [
            'name'                  => 'Test User',
            'email'                 => 'test@test.com',
            'password'              => 'short',
            'password_confirmation' => 'short',
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['password']);
    }

    public function test_register_fails_with_password_confirmation_mismatch(): void
    {
        $this->postJson('/api/auth/register', [
            'name'                  => 'Test User',
            'email'                 => 'test@test.com',
            'password'              => 'secret123',
            'password_confirmation' => 'different456',
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['password']);
    }

    public function test_register_fails_without_workspace_context(): void
    {
        // No forWorkspace() → EnsureWorkspaceIsActive returns 404
        app()->forgetInstance('current_workspace');

        $this->postJson('/api/auth/register', [
            'name'                  => 'Test',
            'email'                 => 'test@test.com',
            'password'              => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertStatus(404);
    }
}
