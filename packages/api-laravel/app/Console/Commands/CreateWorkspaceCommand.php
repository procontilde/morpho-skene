<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Workspace;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CreateWorkspaceCommand extends Command
{
    protected $signature = 'morpho:workspace:create {name} {slug?}';
    protected $description = 'Provisions a new workspace tenant into the system';

    public function handle(): int
    {
        $name = $this->argument('name');
        $slug = Str::slug($this->argument('slug') ?? $name);

        if (Workspace::where('slug', $slug)->exists()) {
            $this->error("The slug '{$slug}' is already taken.");
            return self::FAILURE;
        }

        $workspace = Workspace::create([
            'name' => $name,
            'slug' => $slug,
            'settings' => ['theme' => 'default']
        ]);

        $this->info("Workspace '{$name}' created successfully!");
        $this->table(['Field', 'Value'], [
            ['ID', $workspace->id],
            ['Slug', $workspace->slug],
            ['Domain (Dev)', "{$workspace->slug}.localhost"]
        ]);

        return self::SUCCESS;
    }
}
