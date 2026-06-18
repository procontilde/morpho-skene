<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\Workspace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\InteractsWithTenant;

class AdminTest extends TestCase
{
    use RefreshDatabase;
    use InteractsWithTenant;

    public function test_superadmin_can_list_all_workspaces(): void
    {
        Workspace::factory()->count(3)->create();
        $superadmin = User::factory()->create(['role' => 'superadmin']);

        $this->actingAs($superadmin, 'sanctum')
            ->getJson('/api/admin/workspaces')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [['id', 'name', 'slug']],
            ]);
    }

    public function test_regular_user_cannot_access_admin_workspaces(): void
    {
        $clinic = Workspace::factory()->create();
        $user   = User::factory()->create(['role' => 'user']);
        $this->forWorkspace($clinic);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/admin/workspaces')
            ->assertStatus(403);
    }

    public function test_unauthenticated_cannot_access_admin_workspaces(): void
    {
        $this->getJson('/api/admin/workspaces')->assertStatus(401);
    }

    public function test_superadmin_sees_soft_deleted_workspaces(): void
    {
        $active  = Workspace::factory()->create();
        $deleted = Workspace::factory()->create();
        $deleted->delete();

        $superadmin = User::factory()->create(['role' => 'superadmin']);

        $response = $this->actingAs($superadmin, 'sanctum')
            ->getJson('/api/admin/workspaces')
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($deleted->id));
    }
}
