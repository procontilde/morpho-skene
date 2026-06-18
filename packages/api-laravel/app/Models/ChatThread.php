<?php

declare(strict_types=1);

namespace App\Models;

use App\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Chat thread bound to a single lead (VirtualData record). Created when an
 * admin activates chat on that lead; only listed participants may take part.
 */
class ChatThread extends Model
{
    use BelongsToWorkspace;
    use HasFactory;
    use HasUuids;

    protected $fillable = [
        'workspace_id',
        'virtual_data_id',
        'created_by',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function lead(): BelongsTo
    {
        return $this->belongsTo(VirtualData::class, 'virtual_data_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'thread_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ChatParticipant::class, 'thread_id');
    }

    /** Is the given user an authorised participant of this thread? */
    public function hasParticipant(int $userId): bool
    {
        return $this->participants()->where('user_id', $userId)->exists();
    }

    /**
     * Single source of truth for "may this user take part in the thread?".
     * Used by both the REST controller and the private broadcast channel
     * (routes/channels.php): same workspace AND on the participant allow-list.
     */
    public function userCanAccess(User $user): bool
    {
        return $this->workspace_id === $user->workspace_id
            && $this->hasParticipant((int) $user->id);
    }
}
