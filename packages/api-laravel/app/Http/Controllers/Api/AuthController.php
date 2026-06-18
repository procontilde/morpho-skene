<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WorkspaceInvitation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'password' => 'required|string|min:8|confirmed',
            'invite_token' => 'sometimes|string',
        ]);

        // The first account in a workspace bootstraps it as admin/owner.
        // Every subsequent account is invite-only — closes open self-registration
        // that would otherwise grant any visitor full access to clinic data.
        $isFirstUser = User::query()->count() === 0;
        $invitation = null;
        $role = 'user';

        if ($isFirstUser) {
            $role = 'admin';
        } else {
            $invitation = $this->resolveInvitation($data['invite_token'] ?? null, $data['email']);
            $role = $invitation->role;
        }

        // Email uniqueness is scoped per workspace via BelongsToWorkspace global scope
        if (User::where('email', $data['email'])->exists()) {
            throw ValidationException::withMessages([
                'email' => ['This email is already registered in this workspace.'],
            ]);
        }

        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
            'role' => $role,
        ]);

        $invitation?->update(['accepted_at' => now()]);

        return response()->json([
            'token' => $user->createToken('api')->plainTextToken,
            'user' => $user->only('id', 'name', 'email', 'role'),
        ], 201);
    }

    /**
     * Validate the invite token for invite-only registration. The token must
     * exist in this workspace, be pending, unexpired, and match the email.
     */
    private function resolveInvitation(?string $token, string $email): WorkspaceInvitation
    {
        if (blank($token)) {
            throw ValidationException::withMessages([
                'invite_token' => ['Registration is invite-only. Ask a workspace admin for an invitation.'],
            ]);
        }

        $invitation = WorkspaceInvitation::where('token', $token)->first();

        if (! $invitation
            || ! $invitation->isValid()
            || strtolower($invitation->email) !== strtolower($email)
        ) {
            throw ValidationException::withMessages([
                'invite_token' => ['This invitation is invalid, expired, or does not match the email.'],
            ]);
        }

        return $invitation;
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        // BelongsToWorkspace global scope already filters by current_workspace
        $user = User::where('email', $data['email'])->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages([
                'email' => ['Invalid credentials.'],
            ]);
        }

        $user->tokens()->delete();

        return response()->json([
            'token' => $user->createToken('api')->plainTextToken,
            'user' => $user->only('id', 'name', 'email', 'role'),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    /**
     * The currently authenticated user. The SPA calls this on boot to refresh
     * the cached identity (notably the role, which gates admin UI) so a server
     * side role change takes effect without forcing a re-login.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $request->user()->only('id', 'name', 'email', 'role'),
        ]);
    }
}
