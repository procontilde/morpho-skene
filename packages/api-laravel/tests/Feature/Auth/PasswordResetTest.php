<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Models\Workspace;
use App\Notifications\PasswordResetLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;
use Tests\Traits\InteractsWithTenant;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;
    use InteractsWithTenant;

    private Workspace $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        $this->workspace = Workspace::factory()->create();
        $this->forWorkspace($this->workspace);
    }

    private function user(string $email = 'user@test.com', string $password = 'oldpassword'): User
    {
        return User::factory()->create([
            'email'    => $email,
            'password' => Hash::make($password),
        ]);
    }

    /** Trigger forgot-password and return the plaintext token from the emailed link. */
    private function requestResetToken(string $email): string
    {
        $captured = null;
        Notification::fake();

        $this->forWorkspace($this->workspace)
             ->postJson('/api/auth/forgot-password', ['email' => $email])
             ->assertOk();

        Notification::assertSentTo(
            User::where('email', $email)->first(),
            PasswordResetLink::class,
            function (PasswordResetLink $n) use (&$captured): bool {
                parse_str(parse_url($n->resetUrl, PHP_URL_QUERY) ?? '', $q);
                $captured = $q['token'] ?? null;
                return true;
            },
        );

        return $captured;
    }

    public function test_forgot_unknown_email_is_generic_and_creates_no_token(): void
    {
        Notification::fake();

        $this->postJson('/api/auth/forgot-password', ['email' => 'ghost@test.com'])
             ->assertOk()
             ->assertJsonStructure(['message']);

        $this->assertDatabaseCount('password_resets', 0);
        Notification::assertNothingSent();
    }

    public function test_forgot_known_email_creates_token_and_sends_link(): void
    {
        $user = $this->user();
        Notification::fake();

        $this->forWorkspace($this->workspace)
             ->postJson('/api/auth/forgot-password', ['email' => $user->email])
             ->assertOk();

        $this->assertDatabaseCount('password_resets', 1);
        Notification::assertSentTo($user, PasswordResetLink::class);
    }

    public function test_reset_with_valid_token_changes_password_and_revokes_tokens(): void
    {
        $user  = $this->user();
        $user->createToken('api'); // an existing session that must be revoked
        $token = $this->requestResetToken($user->email);

        $this->forWorkspace($this->workspace)
             ->postJson('/api/auth/reset-password', [
                 'email'                 => $user->email,
                 'token'                 => $token,
                 'password'              => 'newpassword',
                 'password_confirmation' => 'newpassword',
             ])
             ->assertOk();

        // Token consumed, sessions revoked.
        $this->assertDatabaseCount('password_resets', 0);
        $this->assertDatabaseEmpty('personal_access_tokens');

        // New password works; old one does not.
        $this->forWorkspace($this->workspace)
             ->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'newpassword'])
             ->assertOk();

        $this->forWorkspace($this->workspace)
             ->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'oldpassword'])
             ->assertStatus(422);
    }

    public function test_reset_with_invalid_token_fails(): void
    {
        $user = $this->user();
        $this->requestResetToken($user->email);

        $this->forWorkspace($this->workspace)
             ->postJson('/api/auth/reset-password', [
                 'email'                 => $user->email,
                 'token'                 => 'wrong-token',
                 'password'              => 'newpassword',
                 'password_confirmation' => 'newpassword',
             ])
             ->assertStatus(422)
             ->assertJsonValidationErrors(['token']);
    }

    public function test_reset_with_expired_token_fails(): void
    {
        $user  = $this->user();
        $token = $this->requestResetToken($user->email);

        $this->travel(61)->minutes();

        $this->forWorkspace($this->workspace)
             ->postJson('/api/auth/reset-password', [
                 'email'                 => $user->email,
                 'token'                 => $token,
                 'password'              => 'newpassword',
                 'password_confirmation' => 'newpassword',
             ])
             ->assertStatus(422);
    }

    public function test_reset_for_unknown_email_fails(): void
    {
        $this->forWorkspace($this->workspace)
             ->postJson('/api/auth/reset-password', [
                 'email'                 => 'ghost@test.com',
                 'token'                 => 'anything',
                 'password'              => 'newpassword',
                 'password_confirmation' => 'newpassword',
             ])
             ->assertStatus(422);
    }
}
