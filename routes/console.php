<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Yesterday's demand-signal digest, raised in the Workbench bell. Runs after
// the day has closed in SAST, and stays quiet on a day with no activity - see
// the command for why. Cron-driven artisan is not subject to the php-fpm
// ProtectSystem restriction, so writing the notification spool is fine here.
Schedule::command('openric:daily-digest')
    ->dailyAt('06:30')
    ->timezone('Africa/Johannesburg')
    ->withoutOverlapping();

// Rebuild the public SPARQL graph from the API serializer after the 02:20
// demonstration reset (docs/plans/2026-10-19-sparql-graph-resync-design.md).
// A run that finds nothing changed swaps nothing; a failed check keeps the old
// graph and raises a bell notification.
Schedule::command('openric:rebuild-graph')
    ->dailyAt('03:00')
    ->timezone('Africa/Johannesburg')
    ->withoutOverlapping();

// A webhook delivery that failed is tried again when it is due: after 1, 2, 4 and 8 minutes, then given up.
Schedule::command('ahg:webhook-retry')
    ->everyMinute()
    ->withoutOverlapping(10);
