<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/**
 * Schedule an artisan command. Hostinger shared hosting disables proc_open, so Laravel cannot spawn the usual
 * `php artisan <cmd>` child process there. In that case the command runs in-process via Artisan::call inside a
 * named callback (overlap locks, timezones and the M19 heartbeat keep working because the task name is the command).
 */
$baTask = function (string $command): \Illuminate\Console\Scheduling\Event {
    if (function_exists('proc_open')) {
        return \Illuminate\Support\Facades\Schedule::command($command);
    }

    return \Illuminate\Support\Facades\Schedule::call(function () use ($command) {
        $code = Artisan::call($command);
        if ($code !== 0) {
            throw new \RuntimeException("{$command} exited with code {$code}");
        }
    })->name($command);
};

// ---- Foundation (M00) scheduler: run by a 1-minute cron in production (`php artisan schedule:run`). ----
$baTask('ba:outbox')->everyMinute()->withoutOverlapping(10);
$baTask('queue:work --stop-when-empty --max-time=50')->everyMinute()->withoutOverlapping(5);

// ---- Module 01: match reminders + room-ready notices (idempotent per match/user/offset). ----
$baTask('ba:match-reminders')->everyMinute()->withoutOverlapping(5);

// ---- Module 16: account data exports + 2FA challenge housekeeping. ----
$baTask('ba:m16-data')->everyMinute()->withoutOverlapping(5);

// ---- Module 07: Squad Finder post expiry + "expiring soon" notices + squad invite expiry. ----
$baTask('ba:lfg-sweep')->everyMinute()->withoutOverlapping(5);

// ---- Module 06: optional FX auto-refresh (no-op unless enabled + configured in Settings Hub `wallet`). ----
$baTask('ba:wallet-fx')->everyFifteenMinutes()->withoutOverlapping(10);

// ---- Module 18: support SLA escalation, auto-close, retention purge, orphan uploads, dispute deadlines. ----
$baTask('ba:support-tick')->everyFiveMinutes()->withoutOverlapping(10);

// ---- Module 10: referral qualification checks + reward release (idempotent). ----
$baTask('ba:referral-tick')->everyFiveMinutes()->withoutOverlapping(10);

// ---- Module 13: storage housekeeping (log rotation, metrics retention, trash purge, scheduled orphan scan, disk alerts). ----
$baTask('ba:storage-maintain')->everyFifteenMinutes()->withoutOverlapping(30);

// ---- Module 20: analytics presence capture (15 min), nightly rollup (idempotent upsert), fraud risk scores (30 min). ----
$baTask('ba:analytics-rollup --presence-only')->everyFifteenMinutes()->withoutOverlapping(10);
$baTask('ba:analytics-rollup')->dailyAt('00:20')->timezone(rescue(fn () => \App\Support\LiveStats::timezone(), 'Asia/Dhaka', false))->withoutOverlapping(60);
$baTask('ba:fraud-score')->everyThirtyMinutes()->withoutOverlapping(25);

// Module 17 — scheduled CMS publish / banner windows / search-log pruning
$baTask('ba:cms-tick')->everyMinute()->withoutOverlapping(5);

// ---- Module 19: health snapshot + alerts (5 min), scheduled/queued backups (checked every minute; runs only when a slot is due or an admin queued one). Kept LAST so a long backup never delays other tasks in the same minute. ----
$baTask('ba:health-check')->everyFiveMinutes()->withoutOverlapping(10);
$baTask('ba:backup --scheduled')->everyMinute()->withoutOverlapping(180);

if (app()->environment('local')) {
    \Illuminate\Support\Facades\Schedule::call(fn()=>\App\Http\Controllers\Api\M06\AgentDesk::expireTrials())
        ->name('agent-trial-expiry')->everyMinute()->withoutOverlapping(5);
}

\Illuminate\Support\Facades\Schedule::call(fn()=>\App\Http\Controllers\Api\M06\AgentManual::expire())
    ->name('agent-manual-expiry')->everyMinute()->withoutOverlapping(5);
