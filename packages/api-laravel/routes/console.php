<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Appointment reminders: scan EAV date fields hourly and queue in-app notifications.
Schedule::command('notifications:dispatch-reminders')
    ->hourly()
    ->withoutOverlapping();
