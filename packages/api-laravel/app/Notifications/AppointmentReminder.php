<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class AppointmentReminder extends Notification
{
    use Queueable;

    /**
     * @param string $reminderKey Stable dedupe key "{rule_id}:{data_id}"
     */
    public function __construct(
        public string $entitySlug,
        public string $entityName,
        public string $recordId,
        public string $title,
        public string $whenIso,
        public string $reminderKey,
    ) {
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind'         => 'appointment_reminder',
            'entity_slug'  => $this->entitySlug,
            'entity_name'  => $this->entityName,
            'record_id'    => $this->recordId,
            'title'        => $this->title,
            'when'         => $this->whenIso,
            'reminder_key' => $this->reminderKey,
            'message'      => "Recordatorio: {$this->title} ({$this->entityName})",
        ];
    }
}
