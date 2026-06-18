<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Defense-in-depth tenant boundary (H3): explicitly verify the authenticated user
 * belongs to the resolved workspace, instead of relying solely on the implicit
 * BelongsToWorkspace global scope on the Sanctum tokenable lookup.
 *
 * Runs after auth:sanctum; current_workspace is guaranteed bound by EnsureWorkspaceIsActive.
 */
class EnsureUserBelongsToWorkspace
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Platform operators are not bound to a single tenant.
        if ($user?->role === 'superadmin') {
            return $next($request);
        }

        $workspaceId = app('current_workspace')->id;

        if (!$user || $user->workspace_id !== $workspaceId) {
            return response()->json(['error' => 'Forbidden.'], 403);
        }

        return $next($request);
    }
}
