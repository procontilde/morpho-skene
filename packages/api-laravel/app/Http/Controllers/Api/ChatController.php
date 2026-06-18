<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Events\MessageSent;
use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\ChatParticipant;
use App\Models\ChatThread;
use App\Models\VirtualData;
use App\Models\VirtualEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Chat bound to a single lead (a VirtualData record). A thread is the
 * "activate or not" toggle: an admin opens it, and only listed participants
 * (chat_participants) may read or post. Messages broadcast over Reverb.
 */
class ChatController extends Controller
{
    /**
     * Show the lead's thread with its messages. 404 if chat was never
     * activated; 403 if the caller is not an authorised participant.
     */
    public function show(string $entitySlug, string $id, Request $request): JsonResponse
    {
        $lead = $this->resolveLead($entitySlug, $id);
        $thread = ChatThread::where('virtual_data_id', $lead->id)->first();

        if ($thread === null) {
            return response()->json(['error' => 'Chat not activated for this lead.'], 404);
        }

        $this->authorizeParticipant($thread, (int) $request->user()->id);

        return response()->json([
            'thread' => $thread,
            'participants' => $thread->participants()->with('user:id,name,email')->get(),
            'messages' => $thread->messages()
                ->with('author:id,name')
                ->orderBy('created_at')
                ->paginate(30),
        ]);
    }

    /**
     * Activate chat on a lead (admin only). Idempotent: re-opens an existing
     * thread and always (re)adds the acting admin as a participant.
     */
    public function activate(string $entitySlug, string $id, Request $request): JsonResponse
    {
        $lead = $this->resolveLead($entitySlug, $id);
        $user = $request->user();

        $thread = ChatThread::firstOrNew(['virtual_data_id' => $lead->id]);
        $thread->created_by ??= $user->id;
        $thread->is_active = true;
        $thread->save();

        ChatParticipant::firstOrCreate(
            ['thread_id' => $thread->id, 'user_id' => $user->id],
            ['added_by' => $user->id],
        );

        return response()->json(['thread' => $thread->fresh('participants')], 201);
    }

    /** Close a thread (admin only). Keeps history; blocks new messages. */
    public function deactivate(ChatThread $thread): JsonResponse
    {
        $thread->update(['is_active' => false]);

        return response()->json(['thread' => $thread]);
    }

    /** Paginated messages for a thread (participants only). */
    public function messages(ChatThread $thread, Request $request): JsonResponse
    {
        $this->authorizeParticipant($thread, (int) $request->user()->id);

        return response()->json(
            $thread->messages()
                ->with('author:id,name')
                ->orderBy('created_at')
                ->paginate(30)
        );
    }

    /** Post a message to a thread (participants only) and broadcast it. */
    public function sendMessage(ChatThread $thread, Request $request): JsonResponse
    {
        $this->authorizeParticipant($thread, (int) $request->user()->id);

        if (! $thread->is_active) {
            return response()->json(['error' => 'This chat is closed.'], 422);
        }

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $message = ChatMessage::create([
            'thread_id' => $thread->id,
            'user_id' => $request->user()->id,
            'body' => $validated['body'],
        ]);

        broadcast(new MessageSent($message->load('author:id,name')))->toOthers();

        return response()->json($message, 201);
    }

    /** Resolve a lead (VirtualData) by its entity slug + id, workspace-scoped. */
    private function resolveLead(string $entitySlug, string $id): VirtualData
    {
        $entity = VirtualEntity::where('slug', $entitySlug)->firstOrFail();

        return VirtualData::where('virtual_entity_id', $entity->id)->findOrFail($id);
    }

    /** Abort 403 unless the user is an authorised participant of the thread. */
    private function authorizeParticipant(ChatThread $thread, int $userId): void
    {
        abort_unless($thread->hasParticipant($userId), 403, 'Not a participant of this chat.');
    }
}
