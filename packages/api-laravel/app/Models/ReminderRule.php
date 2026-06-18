<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReminderRule extends Model
{
    use HasFactory;
    use HasUuids;
    use BelongsToWorkspace;

    protected $fillable = [
        'workspace_id',
        'virtual_entity_id',
        'date_field',
        'title_field',
        'assignee_field',
        'lead_minutes',
        'enabled',
    ];

    protected $casts = [
        'lead_minutes' => 'integer',
        'enabled'      => 'boolean',
    ];

    public function entity(): BelongsTo
    {
        return $this->belongsTo(VirtualEntity::class, 'virtual_entity_id');
    }
}
