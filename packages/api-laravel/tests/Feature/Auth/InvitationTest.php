<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\InteractsWithTenant;

class InvitationTest extends TestCase
{
    use RefreshDatabase;
    use InteractsWithTenant;

    private Workspace $clinic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clinic = Workspace::factory()->create();
        $this->forWorkspace($this->clinic);
    }

    // --- Bootstrap + invite-only registration -------------------------------

    public function test_first_user_in_workspace_becomes_admin_without_invite(): void
    {
        $this->postJson('/api/auth/register', [
            'name'                  => 'Owner',
            'email'                 => 'owner@test.com',
            'password'              => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertStatus(201)
          ->assertJsonPath('user.role', 'admin');

        $this->assertDatabaseHas('users', ['email' => 'owner@test.com', 'role' => 'admin']);
    }

    public function test_second_user_cannot_register_without_invite(): void
    {
        User::factory()->create();

        $this->postJson('/api/auth/register', [
            'name'                  => 'Intruder',
            'email'                 => 'intruder@test.com',
            'password'              => 'secret123',
            'password_confirmation' => 'secret123',
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['invite_token']);

        $this->assertDatabaseMissing('users', ['email' => 'intruder@test.com']);
    }

    public function test_user_can_register_with_valid_invite_and_gets_invited_role(): void
    {
        User::factory()->create();
        $invite = WorkspaceInvitation::factory()->create([
            'email' => 'nurse@test.com',
            'role'  => 'user',
        ]);

        $this->postJson('/api/auth/register', [
            'name'                  => 'Nurse',
            'email'                 => 'nurse@test.com',
            'password'              => 'secret123',
            'password_confirmation' => 'secret123',
            'invite_token'          => $invite->token,
        ])->assertStatus(201)
          ->assertJsonPath('user.role', 'user');

        $this->assertNotNull($invite->fresh()->accepted_at);
    }

    public function test_expired_invite_is_rejected(): void
    {
        User::factory()->create();
        $invite = WorkspaceInvitation::factory()->expired()->create(['email' => 'late@test.com']);

        $this->postJson('/api/auth/register', [
            'name'                  => 'Late',
            'email'                 => 'late@test.com',
            'password'              => 'secret123',
            'password_confirmation' => 'secret123',
            'invite_token'          => $invite->token,
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['invite_token']);
    }

    public function test_accepted_invite_cannot_be_reused(): void
    {
        User::factory()->create();
        $invite = WorkspaceInvitation::factory()->accepted()->create(['email' => 'used@test.com']);

        $this->postJson('/api/auth/register', [
            'name'                  => 'Reuse',
            'email'                 => 'used@test.com',
            'password'              => 'secret123',
            'password_confirmation' => 'secret123',
            'invite_token'          => $invite->token,
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['invite_token']);
    }

    public function test_invite_email_must_match_registration_email(): void
    {
        User::factory()->create();
        $invite = WorkspaceInvitation::factory()->create(['email' => 'invited@test.com']);

        $this->postJson('/api/auth/register', [
            'name'                  => 'Mismatch',
            'email'                 => 'someone-else@test.com',
            'password'              => 'secret123',
            'password_confirmation' => 'secret123',
            'invite_token'          => $invite->token,
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['invite_token']);
    }

    public function test_invite_from_another_workspace_is_not_accepted(): void
    {
        User::factory()->create();

        // Invite issued in a different workspace.
        $other = Workspace::factory()->create();
        $this->forWorkspace($other);
        $foreignInvite = WorkspaceInvitation::factory()->create(['email' => 'cross@test.com']);

        // Back in our clinic, the foreign token must not resolve.
        $this->forWorkspace($this->clinic);
        $this->postJson('/api/auth/register', [
            'name'                  => 'Cross',
            'email'                 => 'cross@test.com',
            'password'              => 'secret123',
            'password_confirmation' => 'secret123',
            'invite_token'          => $foreignInvite->token,
        ])->assertStatus(422)
          ->assertJsonValidationErrors(['invite_token']);
    }

    // --- Invitation management endpoints (admin only) -----------------------

    public function test_admin_can_create_invitation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/invitations', ['email' => 'new@test.com', 'role' => 'user'])
            ->assertStatus(201)
            ->assertJsonPath('email', 'new@test.com');

        $this->assertDatabaseHas('workspace_invitations', [
            'email'        => 'new@test.com',
            'workspace_id' => $this->clinic->id,
        ]);
    }

    public function test_regular_user_cannot_create_invitation(): void
    {
        $user = User::factory()->create(['role' => 'user']);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/invitations', ['email' => 'new@test.com', 'role' => 'user'])
            ->assertStatus(403);
    }

    public function test_unauthenticated_cannot_create_invitation(): void
    {
        $this->postJson('/api/invitations', ['email' => 'new@test.com', 'role' => 'user'])
            ->assertStatus(401);
    }

    public function test_cannot_invite_existing_user_email(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'email' => 'staff@test.com']);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/invitations', ['email' => 'staff@test.com', 'role' => 'user'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    public function test_admin_can_revoke_invitation(): void
    {
        $admin  = User::factory()->create(['role' => 'admin']);
        $invite = WorkspaceInvitation::factory()->create();

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/invitations/{$invite->id}")
            ->assertOk();

        $this->assertDatabaseMissing('workspace_invitations', ['id' => $invite->id]);
    }

    // --- Public token lookup ------------------------------------------------

    public function test_public_lookup_returns_email_and_role_for_valid_token(): void
    {
        $invite = WorkspaceInvitation::factory()->create(['email' => 'look@test.com', 'role' => 'admin']);

        $this->getJson("/api/invitations/{$invite->token}")
            ->assertOk()
            ->assertJson(['email' => 'look@test.com', 'role' => 'admin']);
    }

    public function test_public_lookup_404_for_expired_token(): void
    {
        $invite = WorkspaceInvitation::factory()->expired()->create();

        $this->getJson("/api/invitations/{$invite->token}")->assertStatus(404);
    }
}
