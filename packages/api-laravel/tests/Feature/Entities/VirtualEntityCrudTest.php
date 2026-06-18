<?php

declare(strict_types=1);

namespace Tests\Feature\Entities;

use App\Models\Workspace;
use App\Models\User;
use App\Models\VirtualData;
use App\Models\VirtualEntity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\InteractsWithTenant;

class VirtualEntityCrudTest extends TestCase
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

    public function test_can_list_entities(): void
    {
        VirtualEntity::factory()->count(3)->create();

        $this->asUser($this->user, $this->workspace)
             ->getJson('/api/entities')
             ->assertOk()
             ->assertJsonPath('total', 3);
    }

    public function test_can_create_entity(): void
    {
        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/entities', [
                 'display_name'      => 'Patients',
                 'slug'              => 'patients',
                 'schema_definition' => [
                     ['name' => 'full_name', 'type' => 'string',  'required' => true],
                     ['name' => 'age',       'type' => 'integer', 'required' => false],
                 ],
             ])
             ->assertStatus(201)
             ->assertJsonPath('slug', 'patients')
             ->assertJsonPath('workspace_id', $this->workspace->id);
    }

    public function test_create_fails_with_invalid_field_type(): void
    {
        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/entities', [
                 'display_name'      => 'Bad Entity',
                 'slug'              => 'bad',
                 'schema_definition' => [
                     ['name' => 'field', 'type' => 'invalid_type'],
                 ],
             ])
             ->assertStatus(422)
             ->assertJsonValidationErrors(['schema_definition.0.type']);
    }

    public function test_create_fails_with_duplicate_slug_in_same_workspace(): void
    {
        VirtualEntity::factory()->create(['slug' => 'patients']);

        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/entities', [
                 'display_name'      => 'Another',
                 'slug'              => 'patients',
                 'schema_definition' => [['name' => 'name', 'type' => 'string']],
             ])
             ->assertStatus(422)
             ->assertJsonPath('errors.slug.0', 'Slug already taken in this workspace.');
    }

    public function test_can_show_entity(): void
    {
        $entity = VirtualEntity::factory()->create(['slug' => 'sessions']);

        $this->asUser($this->user, $this->workspace)
             ->getJson("/api/entities/sessions")
             ->assertOk()
             ->assertJsonPath('id', $entity->id);
    }

    public function test_can_update_entity_display_name(): void
    {
        VirtualEntity::factory()->create(['slug' => 'notes']);

        $this->asUser($this->user, $this->workspace)
             ->putJson('/api/entities/notes', ['display_name' => 'Clinical Notes'])
             ->assertOk()
             ->assertJsonPath('display_name', 'Clinical Notes');
    }

    public function test_destroy_soft_deletes_entity_and_its_data(): void
    {
        $entity = VirtualEntity::factory()->create(['slug' => 'records']);
        VirtualData::create([
            'virtual_entity_id' => $entity->id,
            'content'           => ['full_name' => 'Test'],
        ]);

        $this->asUser($this->user, $this->workspace)
             ->deleteJson('/api/entities/records')
             ->assertNoContent();

        $this->assertSoftDeleted('virtual_entities', ['id' => $entity->id]);
        $this->assertSoftDeleted('virtual_data', ['virtual_entity_id' => $entity->id]);
    }
}
