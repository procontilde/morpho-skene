<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Workspace;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class MakeSuperAdminCommand extends Command
{
    protected $signature = 'morpho:user:make-superadmin
                            {email : User email}
                            {workspace : Workspace slug where the user lives}
                            {--password=password123 : Password (only used when creating a new user)}';

    protected $description = 'Grant superadmin role to a user (creates the user if not found)';

    public function handle(): int
    {
        $slug = $this->argument('workspace');
        $workspace = Workspace::withoutGlobalScopes()->where('slug', $slug)->first();

        if (!$workspace) {
            $this->error("Workspace '{$slug}' not found.");
            return self::FAILURE;
        }

        $email = $this->argument('email');
        $user  = User::withoutGlobalScopes()
            ->where('workspace_id', $workspace->id)
            ->where('email', $email)
            ->first();

        if ($user) {
            $user->update(['role' => 'superadmin']);
            $this->info("User '{$email}' in '{$slug}' is now superadmin.");
        } else {
            $password = $this->option('password');
            User::create([
                'workspace_id' => $workspace->id,
                'name'         => 'Super Admin',
                'email'        => $email,
                'password'     => Hash::make($password),
                'role'         => 'superadmin',
            ]);
            $this->info("Created superadmin '{$email}' in '{$slug}' (password: {$password}).");
        }

        return self::SUCCESS;
    }
}
