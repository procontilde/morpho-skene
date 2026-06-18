<?php

declare(strict_types=1);

namespace Tests\Feature\Data;

use App\Models\User;
use App\Models\VirtualData;
use App\Models\VirtualEntity;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\InteractsWithTenant;

class ExportTest extends TestCase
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

    private function notesEntity(): VirtualEntity
    {
        return VirtualEntity::factory()->create([
            'slug'              => 'notes',
            'display_name'      => 'Notes',
            'schema_definition' => [
                ['name' => 'note', 'type' => 'string', 'required' => true],
            ],
        ]);
    }

    private function csv(): string
    {
        return $this->asUser($this->user, $this->workspace)
                    ->get('/api/data/notes/export?format=csv')
                    ->streamedContent();
    }

    public function test_export_includes_content_columns(): void
    {
        $entity = $this->notesEntity();
        VirtualData::factory()->create([
            'virtual_entity_id' => $entity->id,
            'content'           => ['note' => 'hello world'],
        ]);

        $csv = $this->csv();

        $this->assertStringContainsString('note', $csv);        // header from schema
        $this->assertStringContainsString('hello world', $csv); // content value
    }

    public function test_formula_injection_is_neutralised(): void
    {
        $entity = $this->notesEntity();
        foreach (['=HYPERLINK("http://evil","x")', '+1+1', '-2+3', '@SUM(A1)'] as $payload) {
            VirtualData::factory()->create([
                'virtual_entity_id' => $entity->id,
                'content'           => ['note' => $payload],
            ]);
        }

        $csv = $this->csv();

        // Each dangerous cell is prefixed with a single quote so spreadsheets treat it as text.
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString("'+1+1", $csv);
        $this->assertStringContainsString("'-2+3", $csv);
        $this->assertStringContainsString("'@SUM(A1)", $csv);
        // The raw, unprefixed formula must never appear at a cell boundary.
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
    }

    public function test_benign_values_are_not_prefixed(): void
    {
        $entity = $this->notesEntity();
        VirtualData::factory()->create([
            'virtual_entity_id' => $entity->id,
            'content'           => ['note' => 'normal text'],
        ]);

        $csv = $this->csv();

        $this->assertStringContainsString('normal text', $csv);
        $this->assertStringNotContainsString("'normal text", $csv);
    }
}
