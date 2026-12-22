<?php

use App\Jobs\ReleaseExpiredReservations;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new ReleaseExpiredReservations)->everyFiveMinutes();
Schedule::command('sitemap:generate')->daily();
Schedule::command('kyc:check-expiry')->dailyAt('06:00');
