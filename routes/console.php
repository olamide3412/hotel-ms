<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// --------------------------------------------------------------------------
// Unified Hotel Automation Schedule (triggered by single cron: schedule:run)
// --------------------------------------------------------------------------

// Release expired unpaid tentative online reservation holds every 5 minutes
Schedule::command('reservations:release-expired-holds')
    ->everyFiveMinutes()
    ->timezone('Africa/Lagos')
    ->withoutOverlapping()
    ->onFailure(function () {
        Log::error('Scheduled release of expired unpaid reservation holds failed.');
    });

// Nightly room charge posting for in-house guests (00:05 Africa/Lagos)
Schedule::command('hotel:post-nightly-charges')
    ->dailyAt('00:05')
    ->timezone('Africa/Lagos')
    ->withoutOverlapping()
    ->onFailure(function () {
        Log::error('Scheduled nightly room charge posting failed.');
    });

// Automatically mark past-due unarrived reservations as No-Show (06:00 Africa/Lagos)
Schedule::command('reservations:mark-no-shows')
    ->dailyAt('06:00')
    ->timezone('Africa/Lagos')
    ->withoutOverlapping()
    ->onFailure(function () {
        Log::error('Scheduled No-Show reservation release failed.');
    });

// Automatically process queued background jobs (SMS, emails, notifications) every minute
Schedule::command('queue:work --stop-when-empty --tries=3')
    ->everyMinute()
    ->withoutOverlapping();
