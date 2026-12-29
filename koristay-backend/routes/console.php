<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('sanctum:prune-expired --hours=24')->daily();
Schedule::command('bookings:remind-transfer-proofs')->hourly()->withoutOverlapping();
Schedule::command('bookings:cancel-expired')->everyMinute()->withoutOverlapping();
Schedule::command('calendars:sync')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('websites:check-domains')->everyTenMinutes()->withoutOverlapping();
