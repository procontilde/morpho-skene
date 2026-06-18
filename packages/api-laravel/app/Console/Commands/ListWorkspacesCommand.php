<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Workspace;
use Illuminate\Console\Command;

class ListWorkspacesCommand extends Command
{
    protected $signature = 'morpho:workspace:list {--with-deleted : Include soft-deleted workspaces}';
    protected $description = 'List all workspace tenants with user and entity counts';

    public function handle(): int
    {
        $query = Workspace::withCount(['users', 'virtualEntities']);

        if ($this->option('with-deleted')) {
            $query->withTrashed();
        }

        $workspaces = $query->orderBy('created_at')->get();

        if ($workspaces->isEmpty()) {
            $this->info('No workspaces found.');
            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Name', 'Slug', 'Users', 'Entities', 'Status', 'Created'],
            $workspaces->map(fn ($w) => [
                substr($w->id, 0, 8) . '…',
                $w->name,
                $w->slug,
                $w->users_count,
                $w->virtual_entities_count,
                $w->deleted_at ? '<fg=red>disabled</>' : '<fg=green>active</>',
                $w->created_at->format('Y-m-d'),
            ]),
        );

        $this->line('Total: ' . $workspaces->count());

        return self::SUCCESS;
    }
}
