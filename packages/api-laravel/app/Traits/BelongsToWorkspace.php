<?php

declare(strict_types=1);

namespace App\Traits;

use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait BelongsToWorkspace
{
    protected static function bootBelongsToWorkspace(): void
    {
        static::addGlobalScope('workspace', function (Builder $builder) {
            if (app()->bound('current_workspace')) {
                $builder->where('workspace_id', app('current_workspace')->id);
            }
        });

        static::creating(function ($model) {
            if (app()->bound('current_workspace')) {
                $model->workspace_id = app('current_workspace')->id;
            }
        });
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }
}
