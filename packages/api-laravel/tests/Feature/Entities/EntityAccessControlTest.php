<?php

declare(strict_types=1);

namespace Tests\Feature\Entities;

use App\Models\Workspace;
use App\Models\User;
use App\Models\VirtualEntity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\InteractsWithTenant;

class EntityAccessControlTest extends TestCase
{
    use RefreshDatabase;
    use InteractsWithTenant;

    private Workspace $workspace;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workspace = Workspace::factory()->create();
        $this->forWorkspace($this->workspace);
        // Schema management is admin-only (RBAC / H2).
        $this->user = User::factory()->create(['role' => 'admin']);
    }

    public function test_unauthenticated_cannot_list_entities(): void
    {
        $this->forWorkspace($this->workspace)
             ->getJson('/api/entities')
             ->assertStatus(401);
    }

    public function test_unauthenticated_cannot_create_entity(): void
    {
        $this->forWorkspace($this->workspace)
             ->postJson('/api/entities', [
                 'display_name'      => 'Test',
                 'slug'              => 'test',
                 'schema_definition' => [['name' => 'name', 'type' => 'string']],
             ])
             ->assertStatus(401);
    }

    public function test_unauthenticated_cannot_delete_entity(): void
    {
        $entity = VirtualEntity::factory()->create(['slug' => 'test']);

        $this->forWorkspace($this->workspace)
             ->deleteJson('/api/entities/test')
             ->assertStatus(401);
    }

    public function test_same_slug_allowed_in_different_workspaces(): void
    {
        $workspaceA = Workspace::factory()->create();
        $workspaceB = Workspace::factory()->create();

        $this->forWorkspace($workspaceA);
        User::factory()->create();
        $userA = User::factory()->create(['role' => 'admin']);

        $this->forWorkspace($workspaceB);
        $userB = User::factory()->create(['role' => 'admin']);

        $this->asUser($userA, $workspaceA)
             ->postJson('/api/entities', [
                 'display_name'      => 'Patients',
                 'slug'              => 'patients',
                 'schema_definition' => [['name' => 'name', 'type' => 'string']],
             ])
             ->assertStatus(201);

        $this->asUser($userB, $workspaceB)
             ->postJson('/api/entities', [
                 'display_name'      => 'Patients',
                 'slug'              => 'patients',
                 'schema_definition' => [['name' => 'name', 'type' => 'string']],
             ])
             ->assertStatus(201);
    }

    public function test_can_update_entity_schema_definition(): void
    {
        VirtualEntity::factory()->create(['slug' => 'notes']);

        $this->asUser($this->user, $this->workspace)
             ->putJson('/api/entities/notes', [
                 'schema_definition' => [
                     ['name' => 'content', 'type' => 'longtext', 'required' => true],
                     ['name' => 'tag',     'type' => 'string',   'required' => false],
                 ],
             ])
             ->assertOk()
             ->assertJsonCount(2, 'schema_definition');
    }

    public function test_create_entity_requires_display_name(): void
    {
        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/entities', [
                 'slug'              => 'test',
                 'schema_definition' => [['name' => 'name', 'type' => 'string']],
             ])
             ->assertStatus(422)
             ->assertJsonValidationErrors(['display_name']);
    }

    public function test_create_entity_requires_slug(): void
    {
        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/entities', [
                 'display_name'      => 'Test',
                 'schema_definition' => [['name' => 'name', 'type' => 'string']],
             ])
             ->assertStatus(422)
             ->assertJsonValidationErrors(['slug']);
    }

    public function test_create_entity_schema_fields_require_type(): void
    {
        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/entities', [
                 'display_name'      => 'Test',
                 'slug'              => 'test',
                 'schema_definition' => [['name' => 'field_one']],
             ])
             ->assertStatus(422);
    }
}
