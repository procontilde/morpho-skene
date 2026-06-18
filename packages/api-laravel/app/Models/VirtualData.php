<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class VirtualData extends Model
{
    use HasFactory;
    use HasUuids;
    use SoftDeletes;
    use BelongsToWorkspace;

    protected $fillable = [
        'workspace_id',
        'virtual_entity_id',
        'clave',
        'content',
    ];

    protected $casts = [
        'content' => 'array',
    ];

    public function entity(): BelongsTo
    {
        return $this->belongsTo(VirtualEntity::class, 'virtual_entity_id');
    }
}
