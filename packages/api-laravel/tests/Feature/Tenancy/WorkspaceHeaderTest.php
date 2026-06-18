<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Http\Middleware\ResolveWorkspaceFromHeader;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
use Tests\Traits\InteractsWithTenant;

/**
 * The tenant can be resolved from an X-Workspace header (mobile/native clients)
 * instead of the request subdomain. Mirrors a request with no resolving host.
 */
class WorkspaceHeaderTest extends TestCase
{
    use RefreshDatabase;
    use InteractsWithTenant;

    private function makeUserIn(Workspace $workspace): User
    {
        // Bind only to satisfy BelongsToWorkspace on create, then forget so the
        // request must resolve the tenant itself (as it would with no subdomain).
        $this->forWorkspace($workspace);
        $user = User::factory()->create([
            'email'    => 'mobile@test.com',
            'password' => Hash::make('password'),
        ]);
        app()->forgetInstance('current_workspace');

        return $user;
    }

    public function test_login_resolves_workspace_from_header(): void
    {
        $workspace = Workspace::factory()->create();
        $this->makeUserIn($workspace);

        $this->withHeader(ResolveWorkspaceFromHeader::HEADER, $workspace->slug)
             ->postJson('/api/auth/login', ['email' => 'mobile@test.com', 'password' => 'password'])
             ->assertOk()
             ->assertJsonStructure(['token', 'user']);
    }

    public function test_unknown_workspace_header_yields_404(): void
    {
        Workspace::factory()->create();

        $this->withHeader(ResolveWorkspaceFromHeader::HEADER, 'does-not-exist')
             ->getJson('/api/settings')
             ->assertStatus(404);
    }

    public function test_invalid_slug_header_is_ignored(): void
    {
        $this->withHeader(ResolveWorkspaceFromHeader::HEADER, 'bad slug!')
             ->getJson('/api/settings')
             ->assertStatus(404);
    }

    public function test_no_header_and_no_subdomain_yields_404(): void
    {
        $this->getJson('/api/settings')->assertStatus(404);
    }
}
