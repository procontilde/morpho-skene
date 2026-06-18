<?php

declare(strict_types=1);

namespace Tests\Feature\Data;

use App\Models\User;
use App\Models\VirtualData;
use App\Models\VirtualEntity;
use App\Models\VirtualPivot;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\InteractsWithTenant;

class PivotControllerTest extends TestCase
{
    use RefreshDatabase;
    use InteractsWithTenant;

    private Workspace $workspace;
    private User $user;
    private VirtualEntity $doctors;
    private VirtualEntity $patients;
    private VirtualData $doctor;
    private VirtualData $patient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workspace = Workspace::factory()->create();
        $this->forWorkspace($this->workspace);
        $this->user = User::factory()->create();

        $this->doctors = VirtualEntity::factory()->create([
            'slug'          => 'doctors',
            'relationships' => [['type' => 'belongsToMany', 'target' => 'patients', 'via' => 'pivot']],
        ]);
        $this->patients = VirtualEntity::factory()->create(['slug' => 'patients']);

        $this->doctor = VirtualData::create([
            'virtual_entity_id' => $this->doctors->id,
            'content'           => ['name' => 'Dr. López'],
        ]);
        $this->patient = VirtualData::create([
            'virtual_entity_id' => $this->patients->id,
            'content'           => ['name' => 'Ana García'],
        ]);
    }

    public function test_attach_creates_pivot_record(): void
    {
        $this->asUser($this->user, $this->workspace)
             ->postJson("/api/data/doctors/{$this->doctor->id}/pivot/patients", [
                 'target_id' => $this->patient->id,
             ])
             ->assertCreated()
             ->assertJsonPath('entity_a_slug', 'doctors')
             ->assertJsonPath('record_a_id', (string) $this->doctor->id);

        $this->assertDatabaseHas('virtual_entity_pivots', [
            'workspace_id' => $this->workspace->id,
            'record_a_id'  => (string) $this->doctor->id,
            'record_b_id'  => (string) $this->patient->id,
        ]);
    }

    public function test_attach_is_idempotent(): void
    {
        $payload = ['target_id' => $this->patient->id];

        $this->asUser($this->user, $this->workspace)
             ->postJson("/api/data/doctors/{$this->doctor->id}/pivot/patients", $payload)
             ->assertCreated();

        $this->asUser($this->user, $this->workspace)
             ->postJson("/api/data/doctors/{$this->doctor->id}/pivot/patients", $payload)
             ->assertOk();

        $this->assertDatabaseCount('virtual_entity_pivots', 1);
    }

    public function test_attach_stores_pivot_data(): void
    {
        $this->asUser($this->user, $this->workspace)
             ->postJson("/api/data/doctors/{$this->doctor->id}/pivot/patients", [
                 'target_id'  => $this->patient->id,
                 'pivot_data' => ['assigned_at' => '2026-05-01', 'primary' => true],
             ])
             ->assertCreated()
             ->assertJsonPath('pivot_data.assigned_at', '2026-05-01')
             ->assertJsonPath('pivot_data.primary', true);
    }

    public function test_detach_removes_pivot_record(): void
    {
        VirtualPivot::create([
            'entity_a_slug' => 'doctors',
            'record_a_id'   => (string) $this->doctor->id,
            'entity_b_slug' => 'patients',
            'record_b_id'   => (string) $this->patient->id,
        ]);

        $this->asUser($this->user, $this->workspace)
             ->deleteJson("/api/data/doctors/{$this->doctor->id}/pivot/patients/{$this->patient->id}")
             ->assertNoContent();

        $this->assertDatabaseCount('virtual_entity_pivots', 0);
    }

    public function test_update_pivot_data(): void
    {
        VirtualPivot::create([
            'entity_a_slug' => 'doctors',
            'record_a_id'   => (string) $this->doctor->id,
            'entity_b_slug' => 'patients',
            'record_b_id'   => (string) $this->patient->id,
            'pivot_data'    => ['primary' => false],
        ]);

        $this->asUser($this->user, $this->workspace)
             ->patchJson("/api/data/doctors/{$this->doctor->id}/pivot/patients/{$this->patient->id}", [
                 'pivot_data' => ['primary' => true, 'note' => 'updated'],
             ])
             ->assertOk()
             ->assertJsonPath('pivot_data.primary', true)
             ->assertJsonPath('pivot_data.note', 'updated');
    }

    public function test_attach_fails_when_no_relationship_defined(): void
    {
        VirtualEntity::factory()->create(['slug' => 'invoices']);

        $invoice = VirtualData::create([
            'virtual_entity_id' => VirtualEntity::where('slug', 'invoices')->first()->id,
            'content'           => ['number' => 'INV-001'],
        ]);

        $this->asUser($this->user, $this->workspace)
             ->postJson("/api/data/doctors/{$this->doctor->id}/pivot/invoices", [
                 'target_id' => $invoice->id,
             ])
             ->assertUnprocessable();
    }

    public function test_attach_fails_for_non_pivot_relationship(): void
    {
        $notes   = VirtualEntity::factory()->create(['slug' => 'notes']);
        $writers = VirtualEntity::factory()->create([
            'slug'          => 'writers',
            'relationships' => [['type' => 'belongsToMany', 'target' => 'notes']], // no via:pivot
        ]);

        $writer = VirtualData::create([
            'virtual_entity_id' => $writers->id,
            'content'           => ['name' => 'Writer A'],
        ]);
        $note = VirtualData::create([
            'virtual_entity_id' => $notes->id,
            'content'           => ['title' => 'Note 1'],
        ]);

        $this->asUser($this->user, $this->workspace)
             ->postJson("/api/data/writers/{$writer->id}/pivot/notes", [
                 'target_id' => $note->id,
             ])
             ->assertUnprocessable();
    }

    public function test_attach_accepts_reverse_relationship_declaration(): void
    {
        // Relationship declared on patients side pointing to doctors
        $this->patients->update([
            'relationships' => [['type' => 'belongsToMany', 'target' => 'doctors', 'via' => 'pivot']],
        ]);

        // Attach from patients side — should work via reverse lookup
        $this->asUser($this->user, $this->workspace)
             ->postJson("/api/data/patients/{$this->patient->id}/pivot/doctors", [
                 'target_id' => $this->doctor->id,
             ])
             ->assertCreated();
    }

    public function test_pivot_records_isolated_between_workspaces(): void
    {
        $other     = Workspace::factory()->create();
        $this->forWorkspace($other);
        $otherUser = User::factory()->create();

        $otherDoctors  = VirtualEntity::factory()->create([
            'slug'          => 'doctors',
            'relationships' => [['type' => 'belongsToMany', 'target' => 'patients', 'via' => 'pivot']],
        ]);
        $otherPatients = VirtualEntity::factory()->create(['slug' => 'patients']);
        $otherDoctor   = VirtualData::create([
            'virtual_entity_id' => $otherDoctors->id,
            'content'           => ['name' => 'Dr. Other'],
        ]);
        $otherPatient  = VirtualData::create([
            'virtual_entity_id' => $otherPatients->id,
            'content'           => ['name' => 'Patient Other'],
        ]);

        $this->asUser($otherUser, $other)
             ->postJson("/api/data/doctors/{$otherDoctor->id}/pivot/patients", [
                 'target_id' => $otherPatient->id,
             ])
             ->assertCreated();

        // Switch back — scoped count must be 0
        $this->forWorkspace($this->workspace);
        $this->assertDatabaseCount('virtual_entity_pivots', 1); // 1 in other workspace
        $this->assertEquals(0, VirtualPivot::count());           // 0 in current workspace
    }
}
