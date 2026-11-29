<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Scheduled Nightly Room Charge Posting (runs at 00:05 Africa/Lagos)
Schedule::command('hotel:post-nightly-charges')
    ->dailyAt('00:05')
    ->timezone('Africa/Lagos')
    ->withoutOverlapping();
