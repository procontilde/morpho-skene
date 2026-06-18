<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Workspace;
use App\Services\AppointmentReminderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\Response;

class CalendarController extends Controller
{
    /**
     * Authenticated: return the personal subscription URL for the device calendar app.
     */
    public function subscribe(Request $request): JsonResponse
    {
        $user  = $request->user();
        $token = $user->ensureCalendarToken();

        return response()->json($this->subscriptionPayload($token, (bool) $user->calendar_show_detail));
    }

    /**
     * Rotate the personal token, invalidating any previously shared feed URL.
     */
    public function rotate(Request $request): JsonResponse
    {
        $user  = $request->user();
        $token = $user->rotateCalendarToken();

        return response()->json($this->subscriptionPayload($token, (bool) $user->calendar_show_detail));
    }

    /**
     * Toggle whether the public feed exposes per-record detail (PHI) or generic titles.
     */
    public function settings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'show_detail' => ['required', 'boolean'],
        ]);

        $user = $request->user();
        $user->update(['calendar_show_detail' => $validated['show_detail']]);

        return response()->json(['show_detail' => $user->calendar_show_detail]);
    }

    /**
     * @return array{url:string,webcal:string,show_detail:bool}
     */
    private function subscriptionPayload(string $token, bool $showDetail): array
    {
        $url = url("/api/calendar/{$token}.ics");

        return [
            'url'         => $url,
            'webcal'      => preg_replace('#^https?://#', 'webcal://', $url),
            'show_detail' => $showDetail,
        ];
    }

    /**
     * Public (token-authenticated): the ICS feed consumed by Google/Apple/Outlook.
     */
    public function feed(string $token, AppointmentReminderService $service): Response
    {
        $user = User::where('calendar_token', $token)->first();

        abort_if(!$user, 404);

        $workspace = Workspace::find($user->workspace_id);

        abort_if(!$workspace, 404);

        // Bind workspace so BelongsToWorkspace scopes resolve for the EAV scan.
        app()->instance('current_workspace', $workspace);

        // Generic titles by default; only this user's opt-in exposes PHI in the feed.
        // Scoped to this user for rules that declare an assignee_field (need-to-know / H6).
        $events = $service->upcomingEvents(120, (bool) $user->calendar_show_detail, $user);

        $ics = $this->buildIcs($events, $workspace->name);

        return response($ics, 200, [
            'Content-Type'        => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="morphoskene.ics"',
            'Cache-Control'       => 'no-cache, private',
        ]);
    }

    /**
     * @param Collection<int, array{uid:string,title:string,start:\Carbon\Carbon,all_day:bool,entity:string}> $events
     */
    private function buildIcs(Collection $events, string $calName): string
    {
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//MorphoSkene//Calendar//ES',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'X-WR-CALNAME:' . $this->escape($calName),
        ];

        $stamp = now()->utc()->format('Ymd\THis\Z');

        foreach ($events as $event) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:' . $event['uid'] . '@morphoskene';
            $lines[] = 'DTSTAMP:' . $stamp;

            if ($event['all_day']) {
                $lines[] = 'DTSTART;VALUE=DATE:' . $event['start']->format('Ymd');
                $lines[] = 'DTEND;VALUE=DATE:' . $event['start']->copy()->addDay()->format('Ymd');
            } else {
                $start = $event['start']->copy()->utc();
                $lines[] = 'DTSTART:' . $start->format('Ymd\THis\Z');
                $lines[] = 'DTEND:' . $start->copy()->addHour()->format('Ymd\THis\Z');
            }

            $lines[] = 'SUMMARY:' . $this->escape($event['title']);
            $lines[] = 'DESCRIPTION:' . $this->escape($event['entity']);
            $lines[] = 'END:VEVENT';
        }

        $lines[] = 'END:VCALENDAR';

        // ICS requires CRLF line endings.
        return implode("\r\n", $lines) . "\r\n";
    }

    private function escape(string $value): string
    {
        return str_replace(
            ["\\", ';', ',', "\n", "\r"],
            ['\\\\', '\\;', '\\,', '\\n', ''],
            $value,
        );
    }
}
