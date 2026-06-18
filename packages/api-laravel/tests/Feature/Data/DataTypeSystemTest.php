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

class DataTypeSystemTest extends TestCase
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
        $this->user   = User::factory()->create();
    }

    private function entityWithFields(array $fields): VirtualEntity
    {
        return VirtualEntity::factory()->create([
            'slug'              => 'typed-records',
            'schema_definition' => $fields,
        ]);
    }

    public function test_decimal_valid_value_accepted(): void
    {
        $this->entityWithFields([['name' => 'price', 'type' => 'decimal', 'required' => true]]);

        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/data/typed-records', ['price' => 19.99])
             ->assertStatus(201);
    }

    public function test_decimal_string_value_rejected(): void
    {
        $this->entityWithFields([['name' => 'price', 'type' => 'decimal', 'required' => true]]);

        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/data/typed-records', ['price' => 'not-a-number'])
             ->assertStatus(422)
             ->assertJsonValidationErrors(['price']);
    }

    public function test_boolean_true_accepted(): void
    {
        $this->entityWithFields([['name' => 'active', 'type' => 'boolean', 'required' => true]]);

        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/data/typed-records', ['active' => true])
             ->assertStatus(201);
    }

    public function test_boolean_false_accepted(): void
    {
        $this->entityWithFields([['name' => 'active', 'type' => 'boolean', 'required' => true]]);

        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/data/typed-records', ['active' => false])
             ->assertStatus(201);
    }

    public function test_boolean_string_value_rejected(): void
    {
        $this->entityWithFields([['name' => 'active', 'type' => 'boolean', 'required' => true]]);

        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/data/typed-records', ['active' => 'yes'])
             ->assertStatus(422)
             ->assertJsonValidationErrors(['active']);
    }

    public function test_date_valid_value_accepted(): void
    {
        $this->entityWithFields([['name' => 'birth_date', 'type' => 'date', 'required' => true]]);

        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/data/typed-records', ['birth_date' => '1990-05-15'])
             ->assertStatus(201);
    }

    public function test_date_invalid_value_rejected(): void
    {
        $this->entityWithFields([['name' => 'birth_date', 'type' => 'date', 'required' => true]]);

        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/data/typed-records', ['birth_date' => 'not-a-date'])
             ->assertStatus(422)
             ->assertJsonValidationErrors(['birth_date']);
    }

    public function test_email_valid_value_accepted(): void
    {
        $this->entityWithFields([['name' => 'contact_email', 'type' => 'email', 'required' => true]]);

        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/data/typed-records', ['contact_email' => 'contact@clinic.com'])
             ->assertStatus(201);
    }

    public function test_email_invalid_value_rejected(): void
    {
        $this->entityWithFields([['name' => 'contact_email', 'type' => 'email', 'required' => true]]);

        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/data/typed-records', ['contact_email' => 'not-an-email'])
             ->assertStatus(422)
             ->assertJsonValidationErrors(['contact_email']);
    }

    public function test_longtext_valid_value_accepted(): void
    {
        $this->entityWithFields([['name' => 'notes', 'type' => 'longtext', 'required' => false]]);

        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/data/typed-records', ['notes' => str_repeat('a', 5000)])
             ->assertStatus(201);
    }

    public function test_unauthenticated_cannot_list_data(): void
    {
        VirtualEntity::factory()->create(['slug' => 'items']);

        $this->forWorkspace($this->workspace)
             ->getJson('/api/data/items')
             ->assertStatus(401);
    }

    public function test_unauthenticated_cannot_create_data(): void
    {
        VirtualEntity::factory()->create(['slug' => 'items']);

        $this->forWorkspace($this->workspace)
             ->postJson('/api/data/items', ['full_name' => 'Test'])
             ->assertStatus(401);
    }

    public function test_unknown_entity_slug_returns_404(): void
    {
        $this->asUser($this->user, $this->workspace)
             ->getJson('/api/data/nonexistent-entity')
             ->assertNotFound();
    }

    public function test_show_unknown_record_id_returns_404(): void
    {
        VirtualEntity::factory()->create(['slug' => 'items']);

        $this->asUser($this->user, $this->workspace)
             ->getJson('/api/data/items/nonexistent-id')
             ->assertNotFound();
    }

    public function test_data_paginated_page_two(): void
    {
        $entity = VirtualEntity::factory()->create(['slug' => 'big-list']);
        VirtualData::factory(20)->create([
            'virtual_entity_id' => $entity->id,
            'content'           => ['full_name' => 'User', 'age' => 25],
        ]);

        $response = $this->asUser($this->user, $this->workspace)
             ->getJson('/api/data/big-list?page=2')
             ->assertOk();

        // 20 records with 15 per page → page 2 has 5
        $this->assertEquals(5, count($response->json('data')));
        $this->assertEquals(20, $response->json('total'));
    }
}
