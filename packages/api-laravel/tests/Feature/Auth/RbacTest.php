<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Models\VirtualData;
use App\Models\VirtualEntity;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\InteractsWithTenant;

/**
 * RBAC capability matrix (H2). Roles: viewer < user < admin < superadmin.
 */
class RbacTest extends TestCase
{
    use RefreshDatabase;
    use InteractsWithTenant;

    private Workspace $workspace;
    private VirtualEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workspace = Workspace::factory()->create();
        $this->forWorkspace($this->workspace);
        $this->entity = VirtualEntity::factory()->create([
            'slug'              => 'records',
            'schema_definition' => [['name' => 'note', 'type' => 'string', 'required' => false]],
        ]);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role]);
    }

    private function record(): VirtualData
    {
        return VirtualData::create([
            'virtual_entity_id' => $this->entity->id,
            'content'           => ['note' => 'x'],
        ]);
    }

    // --- Read: every authenticated role (incl. viewer) ----------------------

    public function test_viewer_can_read_data_and_entities(): void
    {
        $viewer = $this->user('viewer');

        $this->asUser($viewer, $this->workspace)->getJson('/api/entities')->assertOk();
        $this->asUser($viewer, $this->workspace)->getJson('/api/data/records')->assertOk();
    }

    // --- Data write: user + admin, NOT viewer -------------------------------

    public function test_viewer_cannot_write_data(): void
    {
        $viewer = $this->user('viewer');
        $record = $this->record();

        $this->asUser($viewer, $this->workspace)
             ->postJson('/api/data/records', ['note' => 'new'])->assertStatus(403);
        $this->asUser($viewer, $this->workspace)
             ->putJson("/api/data/records/{$record->id}", ['note' => 'edit'])->assertStatus(403);
        $this->asUser($viewer, $this->workspace)
             ->deleteJson("/api/data/records/{$record->id}")->assertStatus(403);
    }

    public function test_member_can_write_data(): void
    {
        $member = $this->user('user');
        $record = $this->record();

        $this->asUser($member, $this->workspace)
             ->postJson('/api/data/records', ['note' => 'new'])->assertStatus(201);
        $this->asUser($member, $this->workspace)
             ->putJson("/api/data/records/{$record->id}", ['note' => 'edit'])->assertOk();
        $this->asUser($member, $this->workspace)
             ->deleteJson("/api/data/records/{$record->id}")->assertNoContent();
    }

    // --- Workspace management: admin only -----------------------------------

    public function test_member_cannot_manage_schema_settings_or_reminders(): void
    {
        $member = $this->user('user');

        $this->asUser($member, $this->workspace)
             ->postJson('/api/entities', [
                 'display_name'      => 'X',
                 'slug'              => 'x',
                 'schema_definition' => [['name' => 'a', 'type' => 'string']],
             ])->assertStatus(403);

        $this->asUser($member, $this->workspace)
             ->patchJson('/api/settings', ['primary_color' => '#fff'])->assertStatus(403);

        $this->asUser($member, $this->workspace)
             ->postJson('/api/reminder-rules', [
                 'entity_slug' => 'records',
                 'date_field'  => 'note',
             ])->assertStatus(403);

        $this->asUser($member, $this->workspace)
             ->getJson('/api/invitations')->assertStatus(403);
    }

    public function test_admin_can_manage_schema_and_settings(): void
    {
        $admin = $this->user('admin');

        $this->asUser($admin, $this->workspace)
             ->postJson('/api/entities', [
                 'display_name'      => 'Notes',
                 'slug'              => 'notes',
                 'schema_definition' => [['name' => 'body', 'type' => 'string']],
             ])->assertStatus(201);

        $this->asUser($admin, $this->workspace)
             ->patchJson('/api/settings', ['primary_color' => '#abcdef'])->assertOk();
    }

    public function test_superadmin_bypasses_all_capabilities(): void
    {
        $super = $this->user('superadmin');

        $this->asUser($super, $this->workspace)
             ->postJson('/api/data/records', ['note' => 'n'])->assertStatus(201);
        $this->asUser($super, $this->workspace)
             ->postJson('/api/entities', [
                 'display_name'      => 'S',
                 'slug'              => 's',
                 'schema_definition' => [['name' => 'a', 'type' => 'string']],
             ])->assertStatus(201);
    }
}
