<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Permissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureWorkspaceAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!Permissions::allows($request->user()?->role, 'workspace.manage')) {
            return response()->json(['error' => 'Forbidden.'], 403);
        }

        return $next($request);
    }
}
