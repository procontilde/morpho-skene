<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Permissions;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate a route behind a capability, e.g. ->middleware(EnsureCapability::class.':data.write').
 */
class EnsureCapability
{
    public function handle(Request $request, Closure $next, string $capability): Response
    {
        if (!Permissions::allows($request->user()?->role, $capability)) {
            return response()->json(['error' => 'Forbidden.'], 403);
        }

        return $next($request);
    }
}
