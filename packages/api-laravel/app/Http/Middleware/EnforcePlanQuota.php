<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\VirtualData;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnforcePlanQuota
{
    private const LIMITS = [
        'free'       => 500,
        'pro'        => 50_000,
        'enterprise' => PHP_INT_MAX,
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethod('POST') && app()->bound('current_workspace')) {
            $workspace = app('current_workspace');
            $plan  = $workspace->plan ?? 'free';
            $limit = self::LIMITS[$plan] ?? self::LIMITS['free'];

            if (VirtualData::count() >= $limit) {
                return response()->json([
                    'error' => "Record limit reached for the \"{$plan}\" plan ({$limit} records). Upgrade to create more.",
                    'plan'  => $plan,
                    'limit' => $limit,
                ], 403);
            }
        }

        return $next($request);
    }
}
