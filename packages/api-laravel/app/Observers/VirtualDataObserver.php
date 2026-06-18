<?php

declare(strict_types=1);

namespace App\Observers;

use App\Jobs\SendWebhookJob;
use App\Models\VirtualData;
use App\Models\VirtualEntity;
use App\Models\Workspace;

class VirtualDataObserver
{
    public function created(VirtualData $data): void
    {
        $this->dispatch('virtual_data.created', $data);
    }

    public function updated(VirtualData $data): void
    {
        $this->dispatch('virtual_data.updated', $data);
    }

    public function deleted(VirtualData $data): void
    {
        $this->dispatch('virtual_data.deleted', $data);
    }

    private function dispatch(string $event, VirtualData $data): void
    {
        $workspace = Workspace::withoutGlobalScopes()->find($data->workspace_id);
        $webhookUrl = $workspace?->settings['webhook_url'] ?? null;

        if (!$webhookUrl) {
            return;
        }

        $entitySlug = VirtualEntity::withoutGlobalScopes()
            ->where('id', $data->virtual_entity_id)
            ->value('slug') ?? 'unknown';

        SendWebhookJob::dispatch($webhookUrl, $event, [
            'id'           => $data->id,
            'entity_slug'  => $entitySlug,
            'workspace_id' => $data->workspace_id,
            'content'      => $data->content,
        ]);
    }
}
