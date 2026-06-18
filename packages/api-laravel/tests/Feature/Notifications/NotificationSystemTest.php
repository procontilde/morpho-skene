<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Models\ReminderRule;
use App\Models\User;
use App\Models\VirtualData;
use App\Models\VirtualEntity;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;
use Tests\Traits\InteractsWithTenant;

class NotificationSystemTest extends TestCase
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
        // Reminder-rule management is admin-only (RBAC / H2).
        $this->user = User::factory()->create(['role' => 'admin']);
    }

    private function appointmentEntity(): VirtualEntity
    {
        return VirtualEntity::factory()->create([
            'slug'              => 'citas',
            'display_name'      => 'Citas',
            'schema_definition' => [
                ['name' => 'titulo', 'type' => 'string', 'required' => true],
                ['name' => 'fecha',  'type' => 'date',   'required' => true],
            ],
        ]);
    }

    // ---- Reminder rules -----------------------------------------------------

    public function test_reminder_rule_rejects_non_date_field(): void
    {
        $this->appointmentEntity();

        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/reminder-rules', [
                 'entity_slug' => 'citas',
                 'date_field'  => 'titulo', // string, not date
             ])
             ->assertStatus(422)
             ->assertJsonValidationErrors(['date_field']);
    }

    public function test_reminder_rule_created_for_date_field(): void
    {
        $this->appointmentEntity();

        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/reminder-rules', [
                 'entity_slug'  => 'citas',
                 'date_field'   => 'fecha',
                 'title_field'  => 'titulo',
                 'lead_minutes' => 120,
             ])
             ->assertStatus(201)
             ->assertJsonPath('date_field', 'fecha');

        $this->assertDatabaseHas('reminder_rules', [
            'date_field'   => 'fecha',
            'lead_minutes' => 120,
        ]);
    }

    // ---- Dispatch engine ----------------------------------------------------

    private function ruleWithAppointment(string $when): ReminderRule
    {
        $entity = $this->appointmentEntity();

        VirtualData::factory()->create([
            'virtual_entity_id' => $entity->id,
            'content'           => ['titulo' => 'Revisión Ana', 'fecha' => $when],
        ]);

        return ReminderRule::create([
            'virtual_entity_id' => $entity->id,
            'date_field'        => 'fecha',
            'title_field'       => 'titulo',
            'lead_minutes'      => 1440,
        ]);
    }

    public function test_dispatch_notifies_user_for_due_appointment(): void
    {
        $this->ruleWithAppointment(now()->addHours(3)->toDateTimeString());

        Artisan::call('notifications:dispatch-reminders');

        $this->assertSame(1, $this->user->notifications()->count());
        $this->assertSame('Revisión Ana', $this->user->notifications()->first()->data['title']);
    }

    public function test_dispatch_is_idempotent(): void
    {
        $this->ruleWithAppointment(now()->addHours(3)->toDateTimeString());

        Artisan::call('notifications:dispatch-reminders');
        Artisan::call('notifications:dispatch-reminders');

        $this->assertSame(1, $this->user->notifications()->count());
    }

    public function test_dispatch_records_a_single_ledger_row_per_user(): void
    {
        // M6: dedup is backed by an indexed reminder_dispatches row, not a JSON LIKE scan.
        $this->ruleWithAppointment(now()->addHours(3)->toDateTimeString());

        Artisan::call('notifications:dispatch-reminders');
        Artisan::call('notifications:dispatch-reminders');

        $this->assertDatabaseCount('reminder_dispatches', 1);
        $this->assertDatabaseHas('reminder_dispatches', ['user_id' => $this->user->id]);
    }

    public function test_past_appointment_not_notified(): void
    {
        $this->ruleWithAppointment(now()->subHour()->toDateTimeString());

        Artisan::call('notifications:dispatch-reminders');

        $this->assertSame(0, $this->user->notifications()->count());
    }

    public function test_appointment_beyond_lead_window_not_notified(): void
    {
        // lead is 1440 min (24h); appointment is 3 days out
        $this->ruleWithAppointment(now()->addDays(3)->toDateTimeString());

        Artisan::call('notifications:dispatch-reminders');

        $this->assertSame(0, $this->user->notifications()->count());
    }

    // ---- Need-to-know scoping (H6) -----------------------------------------

    private function assigneeEntity(): VirtualEntity
    {
        return VirtualEntity::factory()->create([
            'slug'              => 'citas',
            'display_name'      => 'Citas',
            'schema_definition' => [
                ['name' => 'titulo',  'type' => 'string', 'required' => true],
                ['name' => 'fecha',   'type' => 'date',   'required' => true],
                ['name' => 'clinico', 'type' => 'string', 'required' => false],
            ],
        ]);
    }

    private function ruleWithAssignedAppointment(string $assigneeEmail): ReminderRule
    {
        $entity = $this->assigneeEntity();

        VirtualData::factory()->create([
            'virtual_entity_id' => $entity->id,
            'content'           => ['titulo' => 'Revisión Ana', 'fecha' => now()->addHours(3)->toDateTimeString(), 'clinico' => $assigneeEmail],
        ]);

        return ReminderRule::create([
            'virtual_entity_id' => $entity->id,
            'date_field'        => 'fecha',
            'title_field'       => 'titulo',
            'assignee_field'    => 'clinico',
            'lead_minutes'      => 1440,
        ]);
    }

    public function test_reminder_rule_validates_assignee_field_exists(): void
    {
        $this->appointmentEntity();

        $this->asUser($this->user, $this->workspace)
             ->postJson('/api/reminder-rules', [
                 'entity_slug'    => 'citas',
                 'date_field'     => 'fecha',
                 'assignee_field' => 'no_existe',
             ])
             ->assertStatus(422)
             ->assertJsonValidationErrors(['assignee_field']);
    }

    public function test_assigned_reminder_only_notifies_assigned_user(): void
    {
        $assignee = User::factory()->create(['role' => 'user']);
        $other    = User::factory()->create(['role' => 'user']);

        $this->ruleWithAssignedAppointment($assignee->email);

        Artisan::call('notifications:dispatch-reminders');

        $this->assertSame(1, $assignee->notifications()->count());
        $this->assertSame(0, $other->notifications()->count());
        // The workspace admin is not the assignee → no PHI fan-out.
        $this->assertSame(0, $this->user->notifications()->count());
    }

    public function test_unresolvable_assignee_notifies_nobody(): void
    {
        $this->ruleWithAssignedAppointment('ghost@nowhere.test');

        Artisan::call('notifications:dispatch-reminders');

        $this->assertSame(0, $this->user->notifications()->count());
    }

    public function test_calendar_feed_scopes_to_assigned_user(): void
    {
        $assignee = User::factory()->create(['role' => 'user', 'calendar_show_detail' => true]);
        $this->ruleWithAssignedAppointment($assignee->email);

        // Assigned user sees their appointment.
        $assigneeToken = $assignee->ensureCalendarToken();
        $this->get("/api/calendar/{$assigneeToken}.ics")
             ->assertStatus(200)
             ->assertSee('Revisión Ana');

        // A different user's feed does not leak it.
        $otherToken = $this->user->ensureCalendarToken();
        $this->get("/api/calendar/{$otherToken}.ics")
             ->assertStatus(200)
             ->assertDontSee('Revisión Ana');
    }

    // ---- Notification API ---------------------------------------------------

    public function test_index_and_mark_read(): void
    {
        $this->ruleWithAppointment(now()->addHours(3)->toDateTimeString());
        Artisan::call('notifications:dispatch-reminders');
        $this->forWorkspace($this->workspace);

        $id = $this->user->notifications()->first()->id;

        $this->asUser($this->user, $this->workspace)
             ->getJson('/api/notifications')
             ->assertStatus(200)
             ->assertJsonPath('total', 1);

        $this->asUser($this->user, $this->workspace)
             ->getJson('/api/notifications/unread-count')
             ->assertStatus(200)
             ->assertJsonPath('count', 1);

        $this->asUser($this->user, $this->workspace)
             ->patchJson("/api/notifications/{$id}/read")
             ->assertStatus(200);

        $this->assertSame(0, $this->user->unreadNotifications()->count());
    }

    // ---- Calendar feed ------------------------------------------------------

    public function test_calendar_feed_uses_generic_titles_by_default(): void
    {
        $this->ruleWithAppointment(now()->addDays(2)->toDateTimeString());

        $token = $this->user->ensureCalendarToken();

        $response = $this->get("/api/calendar/{$token}.ics");

        $response->assertStatus(200);
        $this->assertStringContainsString('text/calendar', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('BEGIN:VCALENDAR', $response->getContent());
        // Default: no PHI in the unauthenticated feed — entity name, not the patient name.
        $this->assertStringContainsString('SUMMARY:Citas', $response->getContent());
        $this->assertStringNotContainsString('Revisión Ana', $response->getContent());
    }

    public function test_calendar_feed_includes_detail_when_user_opts_in(): void
    {
        $this->ruleWithAppointment(now()->addDays(2)->toDateTimeString());

        $this->user->update(['calendar_show_detail' => true]);
        $token = $this->user->ensureCalendarToken();

        $response = $this->get("/api/calendar/{$token}.ics");

        $response->assertStatus(200);
        $this->assertStringContainsString('SUMMARY:Revisión Ana', $response->getContent());
    }

    public function test_calendar_feed_rejects_bad_token(): void
    {
        $this->get('/api/calendar/nonexistenttoken.ics')->assertStatus(404);
    }

    public function test_calendar_rotate_invalidates_old_token(): void
    {
        $oldToken = $this->user->ensureCalendarToken();

        $res = $this->asUser($this->user, $this->workspace)
                    ->postJson('/api/calendar/rotate')
                    ->assertOk();

        $newToken = str_replace(['/api/calendar/', '.ics'], '', parse_url($res->json('url'), PHP_URL_PATH));

        $this->assertNotSame($oldToken, $newToken);
        // Old URL no longer resolves.
        $this->get("/api/calendar/{$oldToken}.ics")->assertStatus(404);
        $this->get("/api/calendar/{$newToken}.ics")->assertStatus(200);
    }

    public function test_calendar_settings_toggles_detail(): void
    {
        $this->asUser($this->user, $this->workspace)
             ->patchJson('/api/calendar/settings', ['show_detail' => true])
             ->assertOk()
             ->assertJsonPath('show_detail', true);

        $this->assertTrue($this->user->fresh()->calendar_show_detail);
    }
}
