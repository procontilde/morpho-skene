<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ChatThread;
use App\Models\VirtualData;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChatThread>
 *
 * Requires current_workspace to be bound (BelongsToWorkspace sets workspace_id).
 */
class ChatThreadFactory extends Factory
{
    protected $model = ChatThread::class;

    public function definition(): array
    {
        return [
            'virtual_data_id' => VirtualData::factory(),
            'is_active' => true,
        ];
    }
}
