<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureWorkspaceIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!app()->bound('current_workspace')) {
            return response()->json(['error' => 'Workspace not found or inactive.'], 404);
        }

        return $next($request);
    }
}
