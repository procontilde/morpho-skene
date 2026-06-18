<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ReminderDispatch;
use App\Models\ReminderRule;
use App\Models\User;
use App\Models\VirtualData;
use App\Notifications\AppointmentReminder;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Scans EAV virtual_data for appointment-style date fields and turns them into
 * reminders / calendar events. Operates on the currently-bound workspace
 * (BelongsToWorkspace global scope), so callers must bind `current_workspace`.
 */
class AppointmentReminderService
{
    /**
     * Find due appointments and notify every workspace user. Idempotent: a given
     * (rule, record) pair is only notified once per user.
     *
     * @return int Number of notifications dispatched.
     */
    public function dispatchDueReminders(): int
    {
        $now      = now();
        $users    = User::all();
        $userMap  = $this->userLookup($users);
        $sent     = 0;

        foreach (ReminderRule::where('enabled', true)->with('entity')->get() as $rule) {
            if (!$rule->entity) {
                continue;
            }

            $windowEnd = $now->copy()->addMinutes($rule->lead_minutes);

            foreach (VirtualData::where('virtual_entity_id', $rule->virtual_entity_id)->get() as $record) {
                $when = $this->parseDate($record->content[$rule->date_field] ?? null);

                if (!$when || $when->lt($now) || $when->gt($windowEnd)) {
                    continue;
                }

                $key   = "{$rule->id}:{$record->id}";
                $title = $this->title($rule, $record);

                // Need-to-know (H6): a rule with an assignee_field targets only the
                // assigned user. Unresolvable assignee → notify nobody (fail closed).
                // No assignee_field → broadcast to every workspace user (non-PHI).
                $recipients = $this->recipientsFor($rule, $record, $users, $userMap);

                foreach ($recipients as $user) {
                    // Dedup via an indexed unique (user_id, reminder_key) row instead
                    // of a LIKE scan over the notifications JSON column (M6). The unique
                    // constraint makes this idempotent even under concurrent runs.
                    $dispatch = ReminderDispatch::firstOrCreate([
                        'user_id'      => $user->id,
                        'reminder_key' => $key,
                    ]);

                    if (!$dispatch->wasRecentlyCreated) {
                        continue;
                    }

                    $user->notify(new AppointmentReminder(
                        $rule->entity->slug,
                        $rule->entity->display_name,
                        (string) $record->id,
                        $title,
                        $when->toIso8601String(),
                        $key,
                    ));

                    $sent++;
                }
            }
        }

        return $sent;
    }

    /**
     * All upcoming appointments for the bound workspace, for the ICS feed.
     *
     * @return Collection<int, array{uid:string,title:string,start:Carbon,all_day:bool,entity:string}>
     */
    public function upcomingEvents(int $daysAhead = 120, bool $includeDetail = false, ?User $forUser = null): Collection
    {
        $now      = now();
        $rangeEnd = $now->copy()->addDays($daysAhead);
        $events   = collect();

        foreach (ReminderRule::where('enabled', true)->with('entity')->get() as $rule) {
            if (!$rule->entity) {
                continue;
            }

            foreach (VirtualData::where('virtual_entity_id', $rule->virtual_entity_id)->get() as $record) {
                // Need-to-know (H6): when the rule names an assignee_field and the
                // feed belongs to a specific user, only that user's records appear.
                if ($rule->assignee_field && $forUser && !$this->recordBelongsTo($rule, $record, $forUser)) {
                    continue;
                }

                $raw  = $record->content[$rule->date_field] ?? null;
                $when = $this->parseDate($raw);

                if (!$when || $when->lt($now) || $when->gt($rangeEnd)) {
                    continue;
                }

                $events->push([
                    'uid'     => "{$rule->id}-{$record->id}",
                    'title'   => $this->title($rule, $record, $includeDetail),
                    'start'   => $when,
                    'all_day' => $this->isDateOnly($raw),
                    'entity'  => $rule->entity->display_name,
                ]);
            }
        }

        return $events->sortBy(fn ($e) => $e['start']->timestamp)->values();
    }

    /**
     * Event label. When $includeDetail is false (the default for the public ICS
     * feed) the per-record title_field — typically a patient name (PHI) — is
     * suppressed in favour of the generic entity name.
     */
    private function title(ReminderRule $rule, VirtualData $record, bool $includeDetail = true): string
    {
        if ($includeDetail && $rule->title_field && !empty($record->content[$rule->title_field])) {
            return (string) $record->content[$rule->title_field];
        }

        return $rule->entity->display_name;
    }

    /**
     * Recipients for a due appointment. With an assignee_field, only the resolved
     * assigned user (fail closed to none if unresolvable). Otherwise all users.
     *
     * @param  Collection<int, User>  $users
     * @param  array<string, User>    $userMap
     * @return iterable<int, User>
     */
    private function recipientsFor(ReminderRule $rule, VirtualData $record, Collection $users, array $userMap): iterable
    {
        if (!$rule->assignee_field) {
            return $users;
        }

        $assignee = $this->resolveAssignee($rule, $record, $userMap);

        return $assignee ? [$assignee] : [];
    }

    /**
     * Whether a record is assigned to the given user (matches id or email).
     */
    private function recordBelongsTo(ReminderRule $rule, VirtualData $record, User $user): bool
    {
        foreach ($this->assigneeKeys($rule, $record) as $key) {
            if ($key === (string) $user->id || $key === mb_strtolower((string) $user->email)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Resolve a record's assignee against a workspace user-lookup map.
     *
     * @param array<string, User> $userMap
     */
    private function resolveAssignee(ReminderRule $rule, VirtualData $record, array $userMap): ?User
    {
        foreach ($this->assigneeKeys($rule, $record) as $key) {
            if (isset($userMap[$key])) {
                return $userMap[$key];
            }
        }

        return null;
    }

    /**
     * Normalised candidate keys (id / email) pulled from the record's assignee_field.
     * A field may hold a scalar or an array (multi-assignee).
     *
     * @return array<int, string>
     */
    private function assigneeKeys(ReminderRule $rule, VirtualData $record): array
    {
        $raw = $record->content[$rule->assignee_field] ?? null;

        if (is_scalar($raw)) {
            $raw = [$raw];
        }

        if (!is_array($raw)) {
            return [];
        }

        return collect($raw)
            ->filter(fn ($v) => is_scalar($v))
            ->map(fn ($v) => mb_strtolower(trim((string) $v)))
            ->filter(fn (string $v) => $v !== '')
            ->values()
            ->all();
    }

    /**
     * Build an id/email → User map for the workspace, for assignee resolution.
     *
     * @param  Collection<int, User>  $users
     * @return array<string, User>
     */
    private function userLookup(Collection $users): array
    {
        $map = [];

        foreach ($users as $user) {
            $map[(string) $user->id]                 = $user;
            $map[mb_strtolower((string) $user->email)] = $user;
        }

        return $map;
    }

    private function parseDate(mixed $value): ?Carbon
    {
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function isDateOnly(mixed $value): bool
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($value)) === 1;
    }
}
