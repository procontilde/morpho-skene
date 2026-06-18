<?php

declare(strict_types=1);

namespace Tests\Feature\Multitenancy;

use App\Models\Workspace;
use App\Models\User;
use App\Models\VirtualData;
use App\Models\VirtualEntity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\InteractsWithTenant;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;
    use InteractsWithTenant;

    private Workspace $workspaceA;
    private Workspace $workspaceB;
    private User $userA;
    private User $userB;
    private VirtualEntity $entityA;
    private VirtualEntity $entityB;
    private VirtualEntity $entityBPatients;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workspaceA = Workspace::factory()->create();
        $this->forWorkspace($this->workspaceA);
        $this->userA   = User::factory()->create();
        $this->entityA = VirtualEntity::factory()->create(['slug' => 'patients']);

        $this->workspaceB = Workspace::factory()->create();
        $this->forWorkspace($this->workspaceB);
        $this->userB   = User::factory()->create();
        $this->entityB        = VirtualEntity::factory()->create(['slug' => 'appointments']);
        $this->entityBPatients = VirtualEntity::factory()->create(['slug' => 'patients']);
    }

    public function test_user_only_sees_own_workspaces_entities(): void
    {
        $this->asUser($this->userA, $this->workspaceA)
             ->getJson('/api/entities')
             ->assertOk()
             ->assertJsonPath('total', 1)
             ->assertJsonPath('data.0.id', $this->entityA->id);
    }

    public function test_user_cannot_read_another_workspaces_entity(): void
    {
        $this->asUser($this->userA, $this->workspaceA)
             ->getJson("/api/entities/{$this->entityB->slug}")
             ->assertNotFound();
    }

    public function test_user_cannot_store_data_in_another_workspaces_entity(): void
    {
        // entityB belongs to clinicB but we're authenticated as clinicA
        $this->forWorkspace($this->workspaceA);
        $this->actingAs($this->userA, 'sanctum');

        // Override current_workspace AFTER actingAs to simulate cross-tenant attack:
        // userA is authenticated but we try to force context to clinicB's entity
        // The Global Scope on VirtualEntity should prevent finding entityB
        app()->instance('current_workspace', $this->workspaceA);

        // entityB slug 'appointments' exists in clinicB but not in clinicA — should 404
        $this->postJson("/api/data/{$this->entityB->slug}", ['full_name' => 'Hacker'])
             ->assertNotFound();
    }

    public function test_data_from_workspace_a_invisible_to_clinic_b(): void
    {
        $this->forWorkspace($this->workspaceA);
        $record = VirtualData::create([
            'virtual_entity_id' => $this->entityA->id,
            'content'           => ['full_name' => 'Private Patient'],
        ]);

        // clinicB user lists data for 'patients' slug — sees 0 records
        $this->asUser($this->userB, $this->workspaceB)
             ->getJson('/api/data/patients')
             ->assertOk()
             ->assertJsonPath('total', 0);
    }

    public function test_workspace_b_user_cannot_read_workspace_a_record_directly(): void
    {
        $this->forWorkspace($this->workspaceA);
        $record = VirtualData::create([
            'virtual_entity_id' => $this->entityA->id,
            'content'           => ['full_name' => 'Private Patient'],
        ]);

        $this->asUser($this->userB, $this->workspaceB)
             ->getJson("/api/data/patients/{$record->id}")
             ->assertNotFound();
    }

    public function test_entity_count_isolated_between_workspaces(): void
    {
        $this->forWorkspace($this->workspaceA);
        VirtualEntity::factory()->count(2)->create();
        $this->forWorkspace($this->workspaceB);
        VirtualEntity::factory()->count(4)->create();

        // clinicA should see 1 (setUp) + 2 = 3
        $this->asUser($this->userA, $this->workspaceA)
             ->getJson('/api/entities')
             ->assertJsonPath('total', 3);

        // clinicB should see 2 (setUp: appointments + patients) + 4 = 6
        $this->asUser($this->userB, $this->workspaceB)
             ->getJson('/api/entities')
             ->assertJsonPath('total', 6);
    }
}
