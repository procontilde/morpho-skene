<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Workspace-scoped password reset token (M3). One row per outstanding reset
 * request; `token` is a bcrypt hash of the plaintext sent to the user.
 */
class PasswordReset extends Model
{
    use HasUuids;
    use BelongsToWorkspace;

    protected $fillable = [
        'workspace_id',
        'email',
        'token',
    ];
}
