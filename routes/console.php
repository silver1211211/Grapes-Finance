<?php

use Illuminate\Support\Facades\Schedule;

// Process due investments every minute, no overlapping runs
Schedule::command('investments:process-due')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::job(new \App\Jobs\RecheckDueInvestmentsJob)
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

// Refresh OxaPay supported currencies every 6 hours
Schedule::command('oxapay:sync-currencies')
    ->everySixHours()
    ->runInBackground();

// Demo/fake activity poster — runs every minute, command decides internally whether to send
Schedule::job(new \App\Jobs\SyncTreasuryBalanceJob)
    ->everyMinute()->withoutOverlapping();

Schedule::command('lucky-draw:process')->everyMinute()->withoutOverlapping(5);

Schedule::command('telegram:check-user-access')
    ->everyTenMinutes()
    ->withoutOverlapping(15)
    ->runInBackground();

Schedule::command('app:prune-operational-data')
    ->dailyAt('03:20')
    ->withoutOverlapping(30)
    ->runInBackground();
