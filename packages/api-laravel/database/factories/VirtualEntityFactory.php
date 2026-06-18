<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\VirtualEntity;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VirtualEntity>
 *
 * Requires current_workspace to be bound — BelongsToWorkspace::creating sets workspace_id automatically.
 */
class VirtualEntityFactory extends Factory
{
    public function definition(): array
    {
        return [
            'display_name'      => 'Patients',
            'slug'              => 'entity-' . fake()->unique()->numerify('######'),
            'schema_definition' => [
                ['name' => 'full_name', 'type' => 'string',  'required' => true],
                ['name' => 'age',       'type' => 'integer', 'required' => false],
                ['name' => 'status',    'type' => 'select',  'required' => false, 'options' => ['active', 'inactive']],
            ],
            'relationships' => [],
        ];
    }
}
