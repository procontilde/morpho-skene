<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PasswordReset;
use App\Models\User;
use App\Notifications\PasswordResetLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    private const EXPIRES_MINUTES = 60;

    /**
     * Issue a reset token. Always returns the same generic response so the
     * endpoint cannot be used to enumerate which emails exist in the workspace.
     * Routes run under EnsureWorkspaceIsActive, so all lookups are workspace-scoped.
     */
    public function forgot(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        $user = User::where('email', $data['email'])->first();

        if ($user) {
            // Supersede any outstanding token for this email in this workspace.
            PasswordReset::where('email', $data['email'])->delete();

            $plain = Str::random(64);

            PasswordReset::create([
                'email' => $data['email'],
                'token' => Hash::make($plain),
            ]);

            $resetUrl = $request->getSchemeAndHttpHost()
                . '/reset-password?email=' . urlencode($data['email'])
                . '&token=' . $plain;

            $user->notify(new PasswordResetLink($resetUrl, self::EXPIRES_MINUTES));
        }

        return response()->json([
            'message' => 'If an account exists for that email, a reset link has been sent.',
        ]);
    }

    /**
     * Consume a reset token and set a new password. Invalid/expired tokens yield
     * the same generic error. On success all of the user's API tokens are revoked.
     */
    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email'    => ['required', 'email', 'max:255'],
            'token'    => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $cutoff = now()->subMinutes(self::EXPIRES_MINUTES);

        $record = PasswordReset::where('email', $data['email'])
            ->where('created_at', '>', $cutoff)
            ->latest('created_at')
            ->first();

        $user = User::where('email', $data['email'])->first();

        if (!$record || !$user || !Hash::check($data['token'], $record->token)) {
            throw ValidationException::withMessages([
                'token' => ['This reset link is invalid or has expired.'],
            ]);
        }

        $user->update(['password' => Hash::make($data['password'])]);

        // Invalidate the token and revoke every existing session.
        PasswordReset::where('email', $data['email'])->delete();
        $user->tokens()->delete();

        return response()->json(['message' => 'Password has been reset. Please sign in again.']);
    }
}
