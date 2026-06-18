<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
use Tests\Traits\InteractsWithTenant;

class AuthTest extends TestCase
{
    use InteractsWithTenant;
    use RefreshDatabase;

    public function test_register_creates_user_in_active_workspace(): void
    {
        $clinic = Workspace::factory()->create();
        $this->forWorkspace($clinic);

        $this->postJson('/api/auth/register', [
            'name' => 'Ana García',
            'email' => 'ana@test.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ])
            ->assertStatus(201)
            ->assertJsonStructure(['token', 'user' => ['id', 'name', 'email']]);

        $this->assertDatabaseHas('users', [
            'email' => 'ana@test.com',
            'workspace_id' => $clinic->id,
        ]);
    }

    public function test_same_email_allowed_in_different_workspaces(): void
    {
        $payload = [
            'name' => 'Test User',
            'email' => 'shared@test.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
        ];

        $this->forWorkspace(Workspace::factory()->create())
            ->postJson('/api/auth/register', $payload)
            ->assertStatus(201);

        $this->forWorkspace(Workspace::factory()->create())
            ->postJson('/api/auth/register', $payload)
            ->assertStatus(201);

        $this->assertDatabaseCount('users', 2);
    }

    public function test_duplicate_email_in_same_workspace_fails(): void
    {
        $clinic = Workspace::factory()->create();
        $this->forWorkspace($clinic);
        User::factory()->create(['email' => 'taken@test.com']);

        // Workspace already has a user → registration is invite-only. Issue a valid
        // invite for the duplicate email so the request reaches the uniqueness check.
        $invite = WorkspaceInvitation::factory()->create(['email' => 'taken@test.com']);

        $this->postJson('/api/auth/register', [
            'name' => 'Another User',
            'email' => 'taken@test.com',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'invite_token' => $invite->token,
        ])->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'This email is already registered in this workspace.');
    }

    public function test_login_returns_token_for_correct_workspace(): void
    {
        $clinic = Workspace::factory()->create();
        $this->forWorkspace($clinic);
        User::factory()->create([
            'email' => 'user@test.com',
            'password' => Hash::make('password'),
        ]);

        $this->postJson('/api/auth/login', ['email' => 'user@test.com', 'password' => 'password'])
            ->assertOk()
            ->assertJsonStructure(['token', 'user']);
    }

    public function test_login_fails_for_user_belonging_to_different_workspace(): void
    {
        $workspaceA = Workspace::factory()->create();
        $workspaceB = Workspace::factory()->create();

        $this->forWorkspace($workspaceA);
        User::factory()->create(['email' => 'user@test.com', 'password' => Hash::make('password')]);

        $this->forWorkspace($workspaceB)
            ->postJson('/api/auth/login', ['email' => 'user@test.com', 'password' => 'password'])
            ->assertStatus(422);
    }

    public function test_logout_revokes_current_token(): void
    {
        $clinic = Workspace::factory()->create();
        $this->forWorkspace($clinic);
        $user = User::factory()->create();

        $token = $user->createToken('api')->plainTextToken;

        $this->forWorkspace($clinic)
            ->withToken($token)
            ->postJson('/api/auth/logout')
            ->assertOk();

        $this->assertDatabaseEmpty('personal_access_tokens');
    }

    public function test_me_returns_current_user_with_role(): void
    {
        $workspace = Workspace::factory()->create();
        $this->forWorkspace($workspace);
        $user = User::factory()->create(['role' => 'admin']);

        $this->asUser($user, $workspace)
            ->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.role', 'admin');
    }

    public function test_me_requires_authentication(): void
    {
        $workspace = Workspace::factory()->create();
        $this->forWorkspace($workspace);

        $this->getJson('/api/auth/me')->assertStatus(401);
    }
}
