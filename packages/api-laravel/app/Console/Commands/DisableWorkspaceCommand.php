<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Workspace;
use Illuminate\Console\Command;

class DisableWorkspaceCommand extends Command
{
    protected $signature = 'morpho:workspace:disable {slug : The workspace slug to disable}';
    protected $description = 'Disable a workspace tenant (soft delete — data preserved)';

    public function handle(): int
    {
        $slug = $this->argument('slug');
        $workspace = Workspace::where('slug', $slug)->first();

        if (!$workspace) {
            $this->error("Workspace '{$slug}' not found.");
            return self::FAILURE;
        }

        if ($workspace->deleted_at) {
            $this->warn("Workspace '{$slug}' is already disabled.");
            return self::SUCCESS;
        }

        if (!$this->confirm("Disable workspace '{$workspace->name}' ({$slug})? Active users will lose access.")) {
            $this->info('Aborted.');
            return self::SUCCESS;
        }

        $workspace->delete();

        $this->info("Workspace '{$workspace->name}' disabled. Data preserved. Re-enable with morpho:workspace:enable {$slug}.");

        return self::SUCCESS;
    }
}
