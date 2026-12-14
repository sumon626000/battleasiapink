<?php

namespace App\Providers;

use App\Support\M19\Heartbeat;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** Module 19 — records a heartbeat for every scheduled task of every module (no per-command changes needed). */
class M19SystemServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Named limiters keyed per admin (or per IP + bucket for public routes) so unrelated traffic never shares a counter.
        $by = fn (Request $r, string $bucket) => 'm19:'.$bucket.':'.($r->attributes->get('userId') ?: $r->ip());
        RateLimiter::for('m19-public', fn (Request $r) => Limit::perMinute(240)->by($by($r, 'pub:'.($r->route()?->uri() ?? ''))));
        RateLimiter::for('m19-download', fn (Request $r) => Limit::perMinute(30)->by($by($r, 'dl')));
        RateLimiter::for('m19-admin', fn (Request $r) => Limit::perMinute(120)->by($by($r, 'adm')));
        RateLimiter::for('m19-backup', fn (Request $r) => Limit::perMinute(6)->by($by($r, 'bak')));
        RateLimiter::for('m19-chunk', fn (Request $r) => Limit::perMinute(1200)->by($by($r, 'chunk')));

        if (! $this->app->runningInConsole()) {
            return;
        }
        Event::listen(ScheduledTaskStarting::class, fn (ScheduledTaskStarting $e) => Heartbeat::starting($e->task));
        Event::listen(ScheduledTaskFinished::class, fn (ScheduledTaskFinished $e) => Heartbeat::finished($e->task, (float) $e->runtime));
        Event::listen(ScheduledTaskFailed::class, fn (ScheduledTaskFailed $e) => Heartbeat::failed($e->task, $e->exception));
        Event::listen(ScheduledTaskSkipped::class, fn (ScheduledTaskSkipped $e) => Heartbeat::skipped($e->task));
    }
}
