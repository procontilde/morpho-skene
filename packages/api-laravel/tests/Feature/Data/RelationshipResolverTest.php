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

class RelationshipResolverTest extends TestCase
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
        $this->user = User::factory()->create();
    }

    public function test_include_has_many_returns_related_records(): void
    {
        $patients = VirtualEntity::factory()->create([
            'slug'          => 'patients',
            'relationships' => [['type' => 'hasMany', 'target' => 'sessions']],
        ]);
        $sessions = VirtualEntity::factory()->create(['slug' => 'sessions']);

        $patient = VirtualData::create([
            'virtual_entity_id' => $patients->id,
            'content'           => ['full_name' => 'Ana García'],
        ]);

        VirtualData::create([
            'virtual_entity_id' => $sessions->id,
            'content'           => ['date' => '2026-04-25', 'patients_id' => $patient->id],
        ]);
        VirtualData::create([
            'virtual_entity_id' => $sessions->id,
            'content'           => ['date' => '2026-04-26', 'patients_id' => $patient->id],
        ]);

        $this->asUser($this->user, $this->workspace)
             ->getJson("/api/data/patients/{$patient->id}?include=sessions")
             ->assertOk()
             ->assertJsonPath('_relations.sessions.0.content.date', '2026-04-25')
             ->assertJsonCount(2, '_relations.sessions');
    }

    public function test_include_belongs_to_returns_parent_record(): void
    {
        $therapists = VirtualEntity::factory()->create(['slug' => 'therapists']);
        $sessions   = VirtualEntity::factory()->create([
            'slug'          => 'sessions',
            'relationships' => [['type' => 'belongsTo', 'target' => 'therapists']],
        ]);

        $therapist = VirtualData::create([
            'virtual_entity_id' => $therapists->id,
            'content'           => ['full_name' => 'Dr. Ruiz'],
        ]);
        $session = VirtualData::create([
            'virtual_entity_id' => $sessions->id,
            'content'           => ['date' => '2026-04-25', 'therapists_id' => $therapist->id],
        ]);

        $this->asUser($this->user, $this->workspace)
             ->getJson("/api/data/sessions/{$session->id}?include=therapists")
             ->assertOk()
             ->assertJsonPath('_relations.therapists.content.full_name', 'Dr. Ruiz');
    }

    public function test_unknown_include_slug_ignored(): void
    {
        $entity = VirtualEntity::factory()->create(['slug' => 'notes', 'relationships' => []]);
        $record = VirtualData::create([
            'virtual_entity_id' => $entity->id,
            'content'           => ['full_name' => 'Test'],
        ]);

        $this->asUser($this->user, $this->workspace)
             ->getJson("/api/data/notes/{$record->id}?include=nonexistent")
             ->assertOk()
             ->assertJsonMissing(['_relations' => ['nonexistent' => []]]);
    }

    public function test_include_belongs_to_many_returns_multiple_related_records(): void
    {
        $tags    = VirtualEntity::factory()->create(['slug' => 'tags']);
        $articles = VirtualEntity::factory()->create([
            'slug'          => 'articles',
            'relationships' => [['type' => 'belongsToMany', 'target' => 'tags']],
        ]);

        $tag1 = VirtualData::create([
            'virtual_entity_id' => $tags->id,
            'content'           => ['name' => 'Laravel'],
        ]);
        $tag2 = VirtualData::create([
            'virtual_entity_id' => $tags->id,
            'content'           => ['name' => 'Security'],
        ]);
        $article = VirtualData::create([
            'virtual_entity_id' => $articles->id,
            'content'           => ['title' => 'Auth tips', 'tags_ids' => [$tag1->id, $tag2->id]],
        ]);

        $this->asUser($this->user, $this->workspace)
             ->getJson("/api/data/articles/{$article->id}?include=tags")
             ->assertOk()
             ->assertJsonCount(2, '_relations.tags')
             ->assertJsonPath('_relations.tags.0.content.name', 'Laravel')
             ->assertJsonPath('_relations.tags.1.content.name', 'Security');
    }

    public function test_belongs_to_many_with_empty_ids_returns_empty_array(): void
    {
        $tags    = VirtualEntity::factory()->create(['slug' => 'labels']);
        $articles = VirtualEntity::factory()->create([
            'slug'          => 'posts',
            'relationships' => [['type' => 'belongsToMany', 'target' => 'labels']],
        ]);

        $article = VirtualData::create([
            'virtual_entity_id' => $articles->id,
            'content'           => ['title' => 'No labels'],
        ]);

        $this->asUser($this->user, $this->workspace)
             ->getJson("/api/data/posts/{$article->id}?include=labels")
             ->assertOk()
             ->assertJsonMissingPath('_relations.labels');
    }

    public function test_include_belongs_to_many_via_pivot_returns_related_records(): void
    {
        $doctors = VirtualEntity::factory()->create([
            'slug'          => 'doctors',
            'relationships' => [['type' => 'belongsToMany', 'target' => 'patients', 'via' => 'pivot']],
        ]);
        $patients = VirtualEntity::factory()->create(['slug' => 'patients']);

        $doctor  = VirtualData::create(['virtual_entity_id' => $doctors->id,  'content' => ['name' => 'Dr. Ruiz']]);
        $patient = VirtualData::create(['virtual_entity_id' => $patients->id, 'content' => ['name' => 'Ana García']]);

        \App\Models\VirtualPivot::create([
            'entity_a_slug' => 'doctors',
            'record_a_id'   => (string) $doctor->id,
            'entity_b_slug' => 'patients',
            'record_b_id'   => (string) $patient->id,
        ]);

        $this->asUser($this->user, $this->workspace)
             ->getJson("/api/data/doctors/{$doctor->id}?include=patients")
             ->assertOk()
             ->assertJsonCount(1, '_relations.patients')
             ->assertJsonPath('_relations.patients.0.content.name', 'Ana García');
    }

    public function test_pivot_resolution_is_bidirectional(): void
    {
        $doctors = VirtualEntity::factory()->create([
            'slug'          => 'doctors',
            'relationships' => [['type' => 'belongsToMany', 'target' => 'patients', 'via' => 'pivot']],
        ]);
        $patients = VirtualEntity::factory()->create([
            'slug'          => 'patients',
            'relationships' => [['type' => 'belongsToMany', 'target' => 'doctors', 'via' => 'pivot']],
        ]);

        $doctor  = VirtualData::create(['virtual_entity_id' => $doctors->id,  'content' => ['name' => 'Dr. Ruiz']]);
        $patient = VirtualData::create(['virtual_entity_id' => $patients->id, 'content' => ['name' => 'Ana García']]);

        // Stored canonical (doctors < patients)
        \App\Models\VirtualPivot::create([
            'entity_a_slug' => 'doctors',
            'record_a_id'   => (string) $doctor->id,
            'entity_b_slug' => 'patients',
            'record_b_id'   => (string) $patient->id,
        ]);

        // Query from patient side — should resolve the doctor
        $this->asUser($this->user, $this->workspace)
             ->getJson("/api/data/patients/{$patient->id}?include=doctors")
             ->assertOk()
             ->assertJsonCount(1, '_relations.doctors')
             ->assertJsonPath('_relations.doctors.0.content.name', 'Dr. Ruiz');
    }

    public function test_no_include_param_returns_plain_record(): void
    {
        $entity = VirtualEntity::factory()->create(['slug' => 'items']);
        $record = VirtualData::create([
            'virtual_entity_id' => $entity->id,
            'content'           => ['full_name' => 'Test'],
        ]);

        $this->asUser($this->user, $this->workspace)
             ->getJson("/api/data/items/{$record->id}")
             ->assertOk()
             ->assertJsonMissingPath('_relations');
    }
}
