<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Workspace;
use Illuminate\Database\QueryException;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Request;

class TenantServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {

        $host = Request::getHost();
        $parts = explode('.', $host);

        $slug = $parts[0];

        if ($slug !== 'localhost' && $slug !== 'api' && preg_match('/^[a-z0-9][a-z0-9-]{0,62}[a-z0-9]$/i', $slug)) {
            try {
                $workspace = Workspace::where('slug', $slug)->first();

                if ($workspace) {
                    $this->app->instance('current_workspace', $workspace);
                }
            } catch (QueryException $e) {
                // The workspaces table may not exist yet (first migration run).
                // Narrow to DB errors so genuine bugs are not silently swallowed (L2).
            }
        }
    }
}
