<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('notifications:send-installment-reminders')->dailyAt('08:00')->timezone('Africa/Kinshasa')->withoutOverlapping(30);

Schedule::command('queue:work database --queue=push --stop-when-empty --max-time=50 --timeout=60 --tries=3 --backoff=60')->everyMinute()->withoutOverlapping(5)->runInBackground();
