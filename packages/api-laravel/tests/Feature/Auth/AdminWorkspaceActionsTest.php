<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\Workspace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminWorkspaceActionsTest extends TestCase
{
    use RefreshDatabase;

    private User $superadmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->superadmin = User::factory()->create(['role' => 'superadmin']);
    }

    public function test_superadmin_can_disable_active_workspace(): void
    {
        $workspace = Workspace::factory()->create();

        $this->actingAs($this->superadmin, 'sanctum')
             ->putJson("/api/admin/workspaces/{$workspace->id}/disable")
             ->assertOk()
             ->assertJsonPath('message', 'Workspace disabled.');

        $this->assertSoftDeleted('workspaces', ['id' => $workspace->id]);
    }

    public function test_superadmin_can_enable_disabled_workspace(): void
    {
        $workspace = Workspace::factory()->create();
        $workspace->delete();

        $this->actingAs($this->superadmin, 'sanctum')
             ->putJson("/api/admin/workspaces/{$workspace->id}/enable")
             ->assertOk()
             ->assertJsonPath('message', 'Workspace enabled.');

        $this->assertDatabaseHas('workspaces', ['id' => $workspace->id, 'deleted_at' => null]);
    }

    public function test_disable_already_disabled_workspace_returns_404(): void
    {
        $workspace = Workspace::factory()->create();
        $workspace->delete();

        $this->actingAs($this->superadmin, 'sanctum')
             ->putJson("/api/admin/workspaces/{$workspace->id}/disable")
             ->assertNotFound();
    }

    public function test_enable_already_active_workspace_returns_404(): void
    {
        $workspace = Workspace::factory()->create();

        $this->actingAs($this->superadmin, 'sanctum')
             ->putJson("/api/admin/workspaces/{$workspace->id}/enable")
             ->assertNotFound();
    }

    public function test_regular_user_cannot_disable_workspace(): void
    {
        $workspace = Workspace::factory()->create();
        $user      = User::factory()->create(['role' => 'user']);

        $this->actingAs($user, 'sanctum')
             ->putJson("/api/admin/workspaces/{$workspace->id}/disable")
             ->assertStatus(403);
    }

    public function test_unauthenticated_cannot_disable_workspace(): void
    {
        $workspace = Workspace::factory()->create();

        $this->putJson("/api/admin/workspaces/{$workspace->id}/disable")
             ->assertStatus(401);
    }

    public function test_disable_nonexistent_workspace_returns_404(): void
    {
        $this->actingAs($this->superadmin, 'sanctum')
             ->putJson('/api/admin/workspaces/nonexistent-uuid/disable')
             ->assertNotFound();
    }
}
