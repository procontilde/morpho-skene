<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Models\Workspace;
use App\Models\User;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Traits\InteractsWithTenant;

class SectorSuggestionTest extends TestCase
{
    use RefreshDatabase, InteractsWithTenant;

    private Workspace $workspace;
    private User   $user;

    protected function setUp(): void
    {
        parent::setUp();
        // No Groq key → service returns local mock presets (no network).
        Config::set('services.groq.key', null);
        $this->workspace = Workspace::factory()->create();
        $this->forWorkspace($this->workspace);
        $this->user   = User::factory()->create();
    }

    private function auth(): static
    {
        return $this->asUser($this->user, $this->workspace);
    }

    public function test_returns_entities_for_known_sector(): void
    {
        $res = $this->auth()->postJson('/api/ai/suggest-entities', ['sector' => 'psicología clínica']);

        $res->assertOk()
            ->assertJsonStructure([
                'sector',
                'entities' => [
                    '*' => [
                        'display_name',
                        'slug',
                        'description',
                        'suggested_fields' => [
                            '*' => ['name', 'label', 'type', 'required', 'default_checked'],
                        ],
                        'relationship_questions',
                    ],
                ],
            ]);

        $this->assertSame('psicología clínica', $res->json('sector'));
        $this->assertNotEmpty($res->json('entities'));
    }

    public function test_returns_fallback_for_unknown_sector(): void
    {
        $res = $this->auth()->postJson('/api/ai/suggest-entities', ['sector' => 'taxidermia artesanal']);

        $res->assertOk();
        $this->assertNotEmpty($res->json('entities'));
    }

    public function test_field_types_are_valid(): void
    {
        $valid = ['string', 'integer', 'decimal', 'boolean', 'date', 'select', 'longtext', 'email'];

        $res = $this->auth()->postJson('/api/ai/suggest-entities', ['sector' => 'psicología']);
        $res->assertOk();

        foreach ($res->json('entities') as $entity) {
            foreach ($entity['suggested_fields'] as $field) {
                $this->assertContains($field['type'], $valid, "Invalid type: {$field['type']} in field {$field['name']}");
            }
        }
    }

    public function test_default_checked_is_boolean(): void
    {
        $res = $this->auth()->postJson('/api/ai/suggest-entities', ['sector' => 'fisioterapia']);
        $res->assertOk();

        foreach ($res->json('entities') as $entity) {
            foreach ($entity['suggested_fields'] as $field) {
                $this->assertIsBool($field['default_checked']);
            }
        }
    }

    public function test_relationship_questions_have_required_keys(): void
    {
        $res = $this->auth()->postJson('/api/ai/suggest-entities', ['sector' => 'psicología']);
        $res->assertOk();

        foreach ($res->json('entities') as $entity) {
            foreach ($entity['relationship_questions'] as $q) {
                $this->assertArrayHasKey('id', $q);
                $this->assertArrayHasKey('question', $q);
            }
        }
    }

    public function test_requires_sector(): void
    {
        $this->auth()->postJson('/api/ai/suggest-entities', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sector']);
    }

    public function test_sector_min_length(): void
    {
        $this->auth()->postJson('/api/ai/suggest-entities', ['sector' => 'ab'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sector']);
    }

    public function test_requires_auth(): void
    {
        $this->forWorkspace($this->workspace)
            ->postJson('/api/ai/suggest-entities', ['sector' => 'psicología'])
            ->assertStatus(401);
    }

    public function test_psicologia_preset_has_pacientes(): void
    {
        $res = $this->auth()->postJson('/api/ai/suggest-entities', ['sector' => 'psicología']);
        $res->assertOk();

        $slugs = array_column($res->json('entities'), 'slug');
        $this->assertContains('pacientes', $slugs);
    }

    public function test_veterinaria_preset_has_mascotas(): void
    {
        $res = $this->auth()->postJson('/api/ai/suggest-entities', ['sector' => 'clínica veterinaria']);
        $res->assertOk();

        $slugs = array_column($res->json('entities'), 'slug');
        $this->assertContains('mascotas', $slugs);
    }
}
