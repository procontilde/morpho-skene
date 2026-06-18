<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Workspace;
use App\Services\AppointmentReminderService;
use Illuminate\Console\Command;

class DispatchReminders extends Command
{
    protected $signature = 'notifications:dispatch-reminders';

    protected $description = 'Scan EAV appointment date fields and dispatch due in-app reminders for every workspace';

    public function handle(AppointmentReminderService $service): int
    {
        $total = 0;

        // Iterate every workspace, binding it so BelongsToWorkspace scopes apply.
        foreach (Workspace::all() as $workspace) {
            app()->instance('current_workspace', $workspace);

            $sent = $service->dispatchDueReminders();
            $total += $sent;

            if ($sent > 0) {
                $this->info("[{$workspace->slug}] dispatched {$sent} reminder(s)");
            }

            app()->forgetInstance('current_workspace');
        }

        $this->info("Done. {$total} reminder(s) dispatched.");

        return self::SUCCESS;
    }
}
