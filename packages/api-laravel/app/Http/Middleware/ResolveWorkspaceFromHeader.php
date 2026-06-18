<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Workspace;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolve the tenant from an explicit `X-Workspace: {slug}` header when it was
 * not already resolved from the request host (subdomain).
 *
 * The subdomain (`{slug}.morphoskene.com`) only exists for browser clients.
 * Native/mobile clients and any consumer hitting a bare API domain
 * (`api.morphoskene.com`) carry the tenant in this header instead. The
 * authenticated boundary (EnsureUserBelongsToWorkspace, H3) still verifies the
 * token's user belongs to whatever workspace is resolved, so a forged header
 * cannot reach another tenant's data.
 *
 * Runs first in the `api` group, before EnsureWorkspaceIsActive.
 */
class ResolveWorkspaceFromHeader
{
    public const HEADER = 'X-Workspace';

    public function handle(Request $request, Closure $next): Response
    {
        // The host-based TenantServiceProvider wins for browser/subdomain traffic.
        if (app()->bound('current_workspace')) {
            return $next($request);
        }

        $slug = $this->validSlug((string) $request->header(self::HEADER, ''));

        if ($slug !== null) {
            try {
                $workspace = Workspace::where('slug', $slug)->first();

                if ($workspace) {
                    app()->instance('current_workspace', $workspace);
                }
            } catch (QueryException) {
                // workspaces table may not exist yet (first migration run)
            }
        }

        return $next($request);
    }

    private function validSlug(string $slug): ?string
    {
        return preg_match('/^[a-z0-9][a-z0-9-]{0,62}[a-z0-9]$/i', $slug) === 1 ? $slug : null;
    }
}
