<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class LogContext
{
    public function handle(Request $request, Closure $next): Response
    {
        Log::shareContext([
            'workspace_id' => app()->bound('current_workspace') ? app('current_workspace')->id : null,
            'user_id'      => auth()->id(),
            'request_id'   => 'req_' . Str::uuid()->toString(),
        ]);

        return $next($request);
    }
}
