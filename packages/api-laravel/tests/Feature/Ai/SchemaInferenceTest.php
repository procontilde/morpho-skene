<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Models\Workspace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Tests\Traits\InteractsWithTenant;

class SchemaInferenceTest extends TestCase
{
    use RefreshDatabase;
    use InteractsWithTenant;

    private Workspace $workspace;
    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        // Force the live HTTP path (not the local mock) so Http::fake() drives responses.
        Config::set('services.groq.key', 'test-key');
        Config::set('services.groq.model', 'test-model');
        $this->workspace = Workspace::factory()->create();
        $this->forWorkspace($this->workspace);
        $this->user = User::factory()->create();
    }

    private function fakeGroqResponse(array $schema): void
    {
        Http::fake([
            'https://api.groq.com/*' => Http::response([
                'choices' => [[
                    'message' => [
                        'tool_calls' => [[
                            'function' => [
                                'name'      => 'define_entity_schema',
                                'arguments' => json_encode($schema),
                            ],
                        ]],
                    ],
                ]],
            ], 200),
        ]);
    }

    public function test_infer_schema_returns_preview_without_persisting(): void
    {
        $this->fakeGroqResponse([
            'display_name'      => 'Pacientes',
            'slug'              => 'patients',
            'schema_definition' => [
                ['name' => 'full_name', 'type' => 'string', 'required' => true],
            ],
            'relationships' => [],
        ]);

        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/ai/infer-schema', ['description' => 'Gestionar pacientes de psicología'])
             ->assertOk()
             ->assertJsonPath('schema.slug', 'patients');

        $this->assertDatabaseEmpty('virtual_entities');
    }

    public function test_infer_schema_with_apply_persists_entity(): void
    {
        $this->fakeGroqResponse([
            'display_name'      => 'Pacientes',
            'slug'              => 'patients',
            'schema_definition' => [
                ['name' => 'full_name', 'type' => 'string', 'required' => true],
            ],
            'relationships' => [],
        ]);

        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/ai/infer-schema', [
                 'description' => 'Gestionar pacientes de psicología',
                 'apply'       => true,
             ])
             ->assertStatus(201)
             ->assertJsonPath('entity.slug', 'patients');

        $this->assertDatabaseHas('virtual_entities', ['slug' => 'patients']);
    }

    public function test_apply_with_duplicate_slug_returns_422_with_schema(): void
    {
        $this->fakeGroqResponse([
            'display_name'      => 'Pacientes',
            'slug'              => 'patients',
            'schema_definition' => [['name' => 'full_name', 'type' => 'string']],
            'relationships'     => [],
        ]);

        // Create conflicting entity first
        \App\Models\VirtualEntity::factory()->create(['slug' => 'patients']);

        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/ai/infer-schema', [
                 'description' => 'Gestionar pacientes',
                 'apply'       => true,
             ])
             ->assertStatus(422)
             ->assertJsonStructure(['errors' => ['slug'], 'schema']);
    }

    public function test_api_failure_returns_503(): void
    {
        Http::fake([
            'https://api.groq.com/*' => Http::response([], 500),
        ]);

        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/ai/infer-schema', ['description' => 'Gestionar pacientes de psicología'])
             ->assertStatus(503);
    }

    public function test_sanitizer_coerces_invalid_type_to_string(): void
    {
        $this->fakeGroqResponse([
            'display_name'      => 'Test',
            'slug'              => 'test-entity',
            'schema_definition' => [
                ['name' => 'field_one', 'type' => 'hallucinated_type'],
                ['name' => 'field_two', 'type' => 'select'],
            ],
            'relationships' => [],
        ]);

        $response = $this->asUser($this->user, $this->workspace)
             ->postJson('/api/ai/infer-schema', ['description' => 'Test entity description here'])
             ->assertOk()
             ->json('schema.schema_definition');

        $this->assertEquals('string', collect($response)->firstWhere('name', 'field_one')['type']);
        // select without options → coerced to string
        $this->assertEquals('string', collect($response)->firstWhere('name', 'field_two')['type']);
    }
}
