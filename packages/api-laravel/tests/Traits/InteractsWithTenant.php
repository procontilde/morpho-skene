<?php

declare(strict_types=1);

namespace Tests\Traits;

use App\Models\Workspace;
use App\Models\User;

trait InteractsWithTenant
{
    protected function forWorkspace(Workspace $workspace): static
    {
        app()->instance('current_workspace', $workspace);
        return $this;
    }

    protected function asUser(User $user, Workspace $workspace): static
    {
        $this->forWorkspace($workspace);
        $this->actingAs($user, 'sanctum');
        return $this;
    }
}
