<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Messaging: email members about messages left unread for 10 minutes.
Schedule::command('messages:notify-unread')->everyFiveMinutes()->withoutOverlapping();

// Verification retention: purge old rejected/expired/withdrawn files, expire lapsed approvals.
Schedule::command('verification:purge')->daily()->at('03:15')->withoutOverlapping();

// API product: roll yesterday's usage up into daily totals and prune old raw rows.
Schedule::command('api:usage-rollup')->dailyAt('00:20')->withoutOverlapping();

// Retention: audit log rows older than config audit.retention_days, in batches.
Schedule::command('audit:prune')->dailyAt('03:40')->withoutOverlapping();

// Voting: close due motions and send pending voting notifications (the votes list GET no longer closes them).
Schedule::command('votes:close-due')->everyMinute()->withoutOverlapping();
