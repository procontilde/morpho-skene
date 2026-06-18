<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Workspace;
use App\Models\VirtualEntity;
use Illuminate\Console\Command;

class ListEntitiesCommand extends Command
{
    protected $signature = 'morpho:entity:list {workspace : Workspace slug}';
    protected $description = 'List all entity schemas for a given workspace';

    public function handle(): int
    {
        $slug = $this->argument('workspace');
        $workspace = Workspace::withTrashed()->where('slug', $slug)->first();

        if (!$workspace) {
            $this->error("Workspace '{$slug}' not found.");
            return self::FAILURE;
        }

        $entities = VirtualEntity::withoutGlobalScopes()
            ->where('workspace_id', $workspace->id)
            ->withTrashed()
            ->orderBy('display_name')
            ->get();

        if ($entities->isEmpty()) {
            $this->info("No entities for workspace '{$slug}'.");
            return self::SUCCESS;
        }

        $this->line("<fg=cyan>Workspace: {$workspace->name} ({$slug})</>");
        $this->newLine();

        foreach ($entities as $entity) {
            $status = $entity->deleted_at ? ' <fg=red>[deleted]</>' : '';
            $this->line("<fg=yellow>{$entity->display_name}</> (<fg=white>{$entity->slug}</>) — {$status}");

            $this->table(
                ['Field', 'Type', 'Required'],
                collect($entity->schema_definition)->map(fn ($f) => [
                    $f['name'],
                    $f['type'],
                    !empty($f['required']) ? 'yes' : 'no',
                ]),
            );
        }

        return self::SUCCESS;
    }
}
