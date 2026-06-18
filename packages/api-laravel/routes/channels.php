<?php

declare(strict_types=1);

use App\Models\ChatThread;
use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/**
 * Private channel for a single lead's chat thread.
 *
 * Authorisation is the same allow-list the REST layer enforces: the user must
 * belong to the thread's workspace AND be a listed participant. The
 * BelongsToWorkspace global scope already constrains the lookup to the
 * current workspace; the explicit comparison is defence in depth.
 */
Broadcast::channel('chat.thread.{threadId}', function (User $user, string $threadId) {
    $thread = ChatThread::find($threadId);

    return $thread !== null && $thread->userCanAccess($user);
});
