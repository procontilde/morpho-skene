<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChatParticipant;
use App\Models\ChatThread;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin-managed allow-list of who may take part in a thread (chat.manage).
 */
class ChatParticipantController extends Controller
{
    public function index(ChatThread $thread): JsonResponse
    {
        return response()->json(
            $thread->participants()->with('user:id,name,email')->get()
        );
    }

    /**
     * Workspace members who are not yet participants — the "add" picker.
     * Workspace scope is enforced by the User global scope.
     */
    public function candidates(ChatThread $thread): JsonResponse
    {
        $alreadyIn = $thread->participants()->pluck('user_id');

        return response()->json(
            User::whereNotIn('id', $alreadyIn)
                ->get(['id', 'name', 'email', 'role'])
        );
    }

    /** Authorise a workspace member to take part in the thread. */
    public function store(ChatThread $thread, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'user_id' => ['required', 'integer'],
        ]);

        // Global workspace scope guarantees the target is in this workspace.
        $member = User::findOrFail($validated['user_id']);

        $participant = ChatParticipant::firstOrCreate(
            ['thread_id' => $thread->id, 'user_id' => $member->id],
            ['added_by' => $request->user()->id],
        );

        return response()->json(
            $participant->load('user:id,name,email'),
            $participant->wasRecentlyCreated ? 201 : 200,
        );
    }

    /** Remove a participant from the thread. */
    public function destroy(ChatThread $thread, int $userId): JsonResponse
    {
        $thread->participants()->where('user_id', $userId)->delete();

        return response()->json(['message' => 'Participant removed.']);
    }
}
