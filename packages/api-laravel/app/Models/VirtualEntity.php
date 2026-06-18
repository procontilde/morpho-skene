<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class VirtualEntity extends Model
{
    use HasFactory;
    use HasUuids;
    use SoftDeletes;
    use BelongsToWorkspace;

    protected $fillable = [
        'workspace_id',
        'display_name',
        'slug',
        'schema_definition',
        'relationships',
    ];

    protected $casts = [
        'schema_definition' => 'array',
        'relationships' => 'array',
    ];

    public function virtualData(): HasMany
    {
        return $this->hasMany(VirtualData::class);
    }
}
