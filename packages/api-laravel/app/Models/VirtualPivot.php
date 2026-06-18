<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

class VirtualPivot extends Model
{
    use HasUuids;
    use BelongsToWorkspace;

    protected $table = 'virtual_entity_pivots';

    protected $fillable = [
        'workspace_id',
        'entity_a_slug',
        'record_a_id',
        'entity_b_slug',
        'record_b_id',
        'pivot_data',
    ];

    protected $casts = [
        'pivot_data' => 'array',
    ];
}
