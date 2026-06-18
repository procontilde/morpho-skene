<?php

declare(strict_types=1);

namespace Tests\Feature\Chat;

use App\Events\MessageSent;
use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\User;
use App\Models\VirtualData;
use App\Models\VirtualEntity;
use App\Models\Workspace;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Tests\Traits\InteractsWithTenant;

class ChatThreadTest extends TestCase
{
    use InteractsWithTenant;
    use RefreshDatabase;

    private Workspace $workspace;

    private User $admin;

    private User $member;

    private VirtualData $lead;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workspace = Workspace::factory()->create();
        $this->forWorkspace($this->workspace);

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->member = User::factory()->create(['role' => 'user']);

        $entity = VirtualEntity::factory()->create([
            'slug' => 'leads',
            'display_name' => 'Leads',
            'schema_definition' => [
                ['name' => 'full_name', 'type' => 'string', 'required' => true],
            ],
        ]);

        $this->lead = VirtualData::factory()->create([
            'virtual_entity_id' => $entity->id,
            'content' => ['full_name' => 'Juan Pérez'],
        ]);
    }

    // ---- Activation ---------------------------------------------------------

    public function test_admin_activates_chat_and_becomes_participant(): void
    {
        $this->asUser($this->admin, $this->workspace)
            ->postJson("/api/data/leads/{$this->lead->id}/chat/activate")
            ->assertStatus(201)
            ->assertJsonPath('thread.is_active', true);

        $thread = ChatThread::where('virtual_data_id', $this->lead->id)->firstOrFail();
        $this->assertTrue($thread->hasParticipant((int) $this->admin->id));
        $this->assertSame((int) $this->admin->id, (int) $thread->created_by);
    }

    public function test_non_admin_cannot_activate_chat(): void
    {
        $this->asUser($this->member, $this->workspace)
            ->postJson("/api/data/leads/{$this->lead->id}/chat/activate")
            ->assertStatus(403);

        $this->assertDatabaseCount('chat_threads', 0);
    }

    public function test_activation_is_idempotent(): void
    {
        $this->asUser($this->admin, $this->workspace)
            ->postJson("/api/data/leads/{$this->lead->id}/chat/activate")
            ->assertStatus(201);
        $this->asUser($this->admin, $this->workspace)
            ->postJson("/api/data/leads/{$this->lead->id}/chat/activate")
            ->assertStatus(201);

        $this->assertDatabaseCount('chat_threads', 1);
        $this->assertDatabaseCount('chat_participants', 1);
    }

    // ---- Reading / sending --------------------------------------------------

    public function test_participant_sends_and_reads_message(): void
    {
        $thread = $this->activatedThread();

        $this->asUser($this->admin, $this->workspace)
            ->postJson("/api/chat/threads/{$thread->id}/messages", ['body' => 'Hola equipo'])
            ->assertStatus(201)
            ->assertJsonPath('body', 'Hola equipo');

        $this->asUser($this->admin, $this->workspace)
            ->getJson("/api/data/leads/{$this->lead->id}/chat")
            ->assertStatus(200)
            ->assertJsonPath('messages.data.0.body', 'Hola equipo');
    }

    public function test_non_participant_cannot_read_or_send(): void
    {
        $thread = $this->activatedThread(); // only admin is participant

        $this->asUser($this->member, $this->workspace)
            ->getJson("/api/data/leads/{$this->lead->id}/chat")
            ->assertStatus(403);

        $this->asUser($this->member, $this->workspace)
            ->postJson("/api/chat/threads/{$thread->id}/messages", ['body' => 'cuela?'])
            ->assertStatus(403);

        $this->assertDatabaseCount('chat_messages', 0);
    }

    public function test_show_returns_404_when_chat_not_activated(): void
    {
        $this->asUser($this->admin, $this->workspace)
            ->getJson("/api/data/leads/{$this->lead->id}/chat")
            ->assertStatus(404);
    }

    public function test_message_body_is_required(): void
    {
        $thread = $this->activatedThread();

        $this->asUser($this->admin, $this->workspace)
            ->postJson("/api/chat/threads/{$thread->id}/messages", ['body' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['body']);
    }

    public function test_closed_thread_rejects_new_messages(): void
    {
        $thread = $this->activatedThread();

        $this->asUser($this->admin, $this->workspace)
            ->postJson("/api/chat/threads/{$thread->id}/deactivate")
            ->assertStatus(200);

        $this->asUser($this->admin, $this->workspace)
            ->postJson("/api/chat/threads/{$thread->id}/messages", ['body' => 'tarde'])
            ->assertStatus(422);
    }

    // ---- Participant management --------------------------------------------

    public function test_admin_adds_and_removes_participant(): void
    {
        $thread = $this->activatedThread();

        // Add member.
        $this->asUser($this->admin, $this->workspace)
            ->postJson("/api/chat/threads/{$thread->id}/participants", ['user_id' => $this->member->id])
            ->assertStatus(201);

        // Member can now post.
        $this->asUser($this->member, $this->workspace)
            ->postJson("/api/chat/threads/{$thread->id}/messages", ['body' => 'ya entro'])
            ->assertStatus(201);

        // Remove member.
        $this->asUser($this->admin, $this->workspace)
            ->deleteJson("/api/chat/threads/{$thread->id}/participants/{$this->member->id}")
            ->assertStatus(200);

        // Member is locked out again.
        $this->asUser($this->member, $this->workspace)
            ->postJson("/api/chat/threads/{$thread->id}/messages", ['body' => 'otra vez'])
            ->assertStatus(403);
    }

    public function test_member_cannot_manage_participants(): void
    {
        $thread = $this->activatedThread();

        $this->asUser($this->member, $this->workspace)
            ->postJson("/api/chat/threads/{$thread->id}/participants", ['user_id' => $this->member->id])
            ->assertStatus(403);
    }

    public function test_candidates_lists_members_not_yet_in_thread(): void
    {
        $thread = $this->activatedThread(); // admin is the only participant

        $this->asUser($this->admin, $this->workspace)
            ->getJson("/api/chat/threads/{$thread->id}/candidates")
            ->assertStatus(200)
            // member is selectable, admin (already in) is not
            ->assertJsonFragment(['id' => $this->member->id])
            ->assertJsonMissing(['id' => $this->admin->id]);
    }

    public function test_member_cannot_list_candidates(): void
    {
        $thread = $this->activatedThread();

        $this->asUser($this->member, $this->workspace)
            ->getJson("/api/chat/threads/{$thread->id}/candidates")
            ->assertStatus(403);
    }

    // ---- Tenant isolation ---------------------------------------------------

    public function test_user_from_another_workspace_cannot_reach_thread(): void
    {
        $thread = $this->activatedThread();

        $otherWs = Workspace::factory()->create();
        $this->forWorkspace($otherWs);
        $intruder = User::factory()->create(['role' => 'admin']);

        $this->asUser($intruder, $otherWs)
            ->getJson("/api/chat/threads/{$thread->id}/messages")
            ->assertStatus(404); // route-model binding is workspace-scoped
    }

    // ---- Broadcast channel authorisation -----------------------------------

    public function test_channel_authorisation_allows_participant_denies_others(): void
    {
        // userCanAccess() is the exact predicate the private channel callback
        // in routes/channels.php uses to authorise a socket subscription.
        $thread = $this->activatedThread(); // only admin is a participant

        $this->assertTrue($thread->userCanAccess($this->admin));
        $this->assertFalse($thread->userCanAccess($this->member));
    }

    public function test_channel_authorisation_rejects_cross_workspace_user(): void
    {
        $thread = $this->activatedThread();

        $otherWs = Workspace::factory()->create();
        $this->forWorkspace($otherWs);
        $intruder = User::factory()->create(['role' => 'admin']);

        $this->assertFalse($thread->userCanAccess($intruder));
    }

    public function test_message_sent_event_broadcasts_on_private_thread_channel(): void
    {
        $message = new ChatMessage([
            'thread_id' => 'thread-uuid-123',
            'user_id' => 1,
            'body' => 'hi',
        ]);

        $event = new MessageSent($message);
        $channel = $event->broadcastOn();

        $this->assertInstanceOf(PrivateChannel::class, $channel);
        $this->assertSame('private-chat.thread.thread-uuid-123', $channel->name);
        $this->assertSame('message.sent', $event->broadcastAs());
        $this->assertSame('hi', $event->broadcastWith()['body']);
    }

    // ---- helpers ------------------------------------------------------------

    private function activatedThread(): ChatThread
    {
        $this->asUser($this->admin, $this->workspace)
            ->postJson("/api/data/leads/{$this->lead->id}/chat/activate")
            ->assertStatus(201);

        return ChatThread::where('virtual_data_id', $this->lead->id)->firstOrFail();
    }
}
