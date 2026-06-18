<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InvitationController extends Controller
{
    /**
     * Pending invitations for the current workspace (admin only).
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => WorkspaceInvitation::with('inviter:id,name')
                ->whereNull('accepted_at')
                ->latest()
                ->get(),
        ]);
    }

    /**
     * Issue (or re-issue) an invitation for an email (admin only).
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role'  => ['required', 'in:user,admin'],
        ]);

        // Workspace-scoped via BelongsToWorkspace global scope on User.
        if (User::where('email', $data['email'])->exists()) {
            throw ValidationException::withMessages([
                'email' => ['This email already belongs to a user in this workspace.'],
            ]);
        }

        $invitation = WorkspaceInvitation::updateOrCreate(
            ['email' => $data['email']],
            [
                'role'        => $data['role'],
                'token'       => Str::random(48),
                'invited_by'  => $request->user()->id,
                'expires_at'  => now()->addDays(7),
                'accepted_at' => null,
            ],
        );

        return response()->json($invitation->load('inviter:id,name'), 201);
    }

    /**
     * Revoke a pending invitation (admin only).
     */
    public function destroy(string $id): JsonResponse
    {
        WorkspaceInvitation::findOrFail($id)->delete();

        return response()->json(['message' => 'invitation revoked']);
    }

    /**
     * Public: lets the register screen resolve an invite token to its email/role.
     * Returns 404 for missing, accepted, or expired invitations.
     */
    public function show(string $token): JsonResponse
    {
        $invitation = WorkspaceInvitation::where('token', $token)->first();

        abort_unless($invitation && $invitation->isValid(), 404);

        return response()->json([
            'email' => $invitation->email,
            'role'  => $invitation->role,
        ]);
    }
}
