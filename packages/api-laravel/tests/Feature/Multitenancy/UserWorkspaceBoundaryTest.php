<?php

declare(strict_types=1);

namespace Tests\Feature\Multitenancy;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\InteractsWithTenant;

/**
 * H3 — explicit user↔workspace boundary (EnsureUserBelongsToWorkspace).
 *
 * These use actingAs() (no Sanctum token scope) to simulate the case where the
 * implicit BelongsToWorkspace global scope does NOT filter out a foreign user —
 * proving the explicit middleware is the defense-in-depth backstop.
 */
class UserWorkspaceBoundaryTest extends TestCase
{
    use RefreshDatabase;
    use InteractsWithTenant;

    public function test_user_from_another_workspace_is_forbidden(): void
    {
        $workspaceA = Workspace::factory()->create();
        $this->forWorkspace($workspaceA);
        $userA = User::factory()->create();

        $workspaceB = Workspace::factory()->create();

        // userA (workspace A) acting under workspace B → blocked by boundary middleware.
        $this->asUser($userA, $workspaceB)
             ->getJson('/api/entities')
             ->assertStatus(403);
    }

    public function test_user_in_own_workspace_is_allowed(): void
    {
        $workspace = Workspace::factory()->create();
        $this->forWorkspace($workspace);
        $user = User::factory()->create();

        $this->asUser($user, $workspace)
             ->getJson('/api/entities')
             ->assertOk();
    }

    public function test_superadmin_bypasses_the_boundary(): void
    {
        $workspaceA = Workspace::factory()->create();
        $this->forWorkspace($workspaceA);
        $super = User::factory()->create(['role' => 'superadmin']);

        $workspaceB = Workspace::factory()->create();

        $this->asUser($super, $workspaceB)
             ->getJson('/api/entities')
             ->assertOk();
    }
}
