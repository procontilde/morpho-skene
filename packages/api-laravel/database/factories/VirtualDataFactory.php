<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\VirtualData;
use App\Models\VirtualEntity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VirtualData>
 *
 * Requires current_workspace to be bound — BelongsToWorkspace::creating sets workspace_id automatically.
 * Always provide virtual_entity_id explicitly in tests for predictable results.
 */
class VirtualDataFactory extends Factory
{
    public function definition(): array
    {
        return [
            'virtual_entity_id' => VirtualEntity::factory(),
            'content'           => ['full_name' => fake()->name()],
        ];
    }
}
