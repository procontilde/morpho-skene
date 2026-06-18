<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Workspace>
 */
class WorkspaceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name'     => fake()->company(),
            'slug'     => fake()->unique()->regexify('[a-z]{4,8}-[a-z]{3,6}'),
            'settings' => ['sector' => 'general'],
        ];
    }
}
