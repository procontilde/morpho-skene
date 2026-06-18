<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * One row per (user, reminder_key) that has been notified. Used to dedup
 * appointment-reminder dispatch via an indexed unique key instead of a
 * LIKE scan over the notifications JSON column (M6).
 */
class ReminderDispatch extends Model
{
    use HasUuids;
    use BelongsToWorkspace;

    protected $fillable = [
        'workspace_id',
        'user_id',
        'reminder_key',
    ];
}
