<?php

declare(strict_types=1);

namespace Tests\Feature\Data;

use App\Models\Workspace;
use App\Models\User;
use App\Models\VirtualData;
use App\Models\VirtualEntity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\InteractsWithTenant;

class VirtualDataCrudTest extends TestCase
{
    use RefreshDatabase;
    use InteractsWithTenant;

    private Workspace $workspace;
    private User $user;
    private VirtualEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workspace = Workspace::factory()->create();
        $this->forWorkspace($this->workspace);
        $this->user   = User::factory()->create();
        $this->entity = VirtualEntity::factory()->create(['slug' => 'patients']);
    }

    public function test_store_valid_data_against_schema(): void
    {
        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/data/patients', [
                 'full_name' => 'María López',
                 'age'       => 34,
                 'status'    => 'active',
             ])
             ->assertStatus(201)
             ->assertJsonPath('content.full_name', 'María López');
    }

    public function test_store_fails_when_required_field_missing(): void
    {
        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/data/patients', ['age' => 25])
             ->assertStatus(422)
             ->assertJsonStructure(['errors' => ['full_name']]);
    }

    public function test_store_validates_integer_type(): void
    {
        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/data/patients', [
                 'full_name' => 'Test',
                 'age'       => 'not-a-number',
             ])
             ->assertStatus(422)
             ->assertJsonStructure(['errors' => ['age']]);
    }

    public function test_store_validates_select_options(): void
    {
        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/data/patients', [
                 'full_name' => 'Test',
                 'status'    => 'invalid-option',
             ])
             ->assertStatus(422)
             ->assertJsonStructure(['errors' => ['status']]);
    }

    public function test_can_list_data_paginated(): void
    {
        VirtualData::factory(5)->create([
            'virtual_entity_id' => $this->entity->id,
            'content'           => ['full_name' => 'User', 'age' => 30],
        ]);

        $this->asUser($this->user, $this->workspace)
             ->getJson('/api/data/patients')
             ->assertOk()
             ->assertJsonPath('total', 5);
    }

    public function test_can_show_single_record(): void
    {
        $record = VirtualData::create([
            'virtual_entity_id' => $this->entity->id,
            'content'           => ['full_name' => 'Pedro Ruiz', 'age' => 40],
        ]);

        $this->asUser($this->user, $this->workspace)
             ->getJson("/api/data/patients/{$record->id}")
             ->assertOk()
             ->assertJsonPath('content.full_name', 'Pedro Ruiz');
    }

    public function test_update_merges_partial_content(): void
    {
        $record = VirtualData::create([
            'virtual_entity_id' => $this->entity->id,
            'content'           => ['full_name' => 'Original Name', 'age' => 20],
        ]);

        $this->asUser($this->user, $this->workspace)
             ->putJson("/api/data/patients/{$record->id}", ['age' => 99])
             ->assertOk()
             ->assertJsonPath('content.full_name', 'Original Name')
             ->assertJsonPath('content.age', 99);
    }

    public function test_can_soft_delete_record(): void
    {
        $record = VirtualData::create([
            'virtual_entity_id' => $this->entity->id,
            'content'           => ['full_name' => 'To Delete'],
        ]);

        $this->asUser($this->user, $this->workspace)
             ->deleteJson("/api/data/patients/{$record->id}")
             ->assertNoContent();

        $this->assertSoftDeleted('virtual_data', ['id' => $record->id]);
    }
}
