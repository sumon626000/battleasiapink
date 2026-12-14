<?php

namespace App\Support\M19;

use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Module 19 — health checks. Every value is measured live (never simulated) except rows flagged is_demo in history.
 *
 *   Health::summary();         // compact, for the M20 command center: {status, checkedAt, counts, checks[{key,label,status,value}], openAlerts}
 *   Health::run($fresh=false); // full report used by the admin dashboard (cached 20s unless $fresh)
 *   Health::publicStatus();    // minimal, safe for the public /api/v2/health endpoint (no versions, paths or counts)
 *
 * Statuses: ok | warn | fail | info. Overall = worst of ok/warn/fail.
 */
class Health
{
    private const CACHE_KEY = 'm19:health:report';

    private const DIR_CACHE_KEY = 'm19:health:dirsizes';

    public static function summary(): array
    {
        $r = self::run();

        return [
            'status' => $r['status'],
            'checkedAt' => $r['checkedAt'],
            'counts' => $r['counts'],
            'openAlerts' => $r['openAlerts'],
            'checks' => array_map(fn ($c) => ['key' => $c['key'], 'label' => $c['label'], 'status' => $c['status'], 'value' => $c['value']], $r['checks']),
            'url' => '/system/health',
        ];
    }

    public static function run(bool $fresh = false): array
    {
        if (! $fresh) {
            try {
                $cached = Cache::get(self::CACHE_KEY);
                if (is_array($cached)) {
                    return $cached;
                }
            } catch (Throwable) {
                // cache broken: measure anyway
            }
        }
        $t0 = microtime(true);
        $checks = [];
        foreach (['database', 'cache', 'scheduler', 'queue', 'outbox', 'mail', 'errors', 'disk', 'backups', 'maintenance', 'runtime'] as $key) {
            try {
                $checks[] = self::{'check'.ucfirst($key)}();
            } catch (Throwable $e) {
                $checks[] = self::make($key, ucfirst($key), 'fail', 'Check crashed', mb_substr($e->getMessage(), 0, 200));
            }
        }
        $counts = ['ok' => 0, 'warn' => 0, 'fail' => 0, 'info' => 0];
        foreach ($checks as $c) {
            $counts[$c['status']] = ($counts[$c['status']] ?? 0) + 1;
        }
        $status = $counts['fail'] > 0 ? 'fail' : ($counts['warn'] > 0 ? 'warn' : 'ok');
        $report = [
            'status' => $status,
            'checkedAt' => now()->toIso8601String(),
            'durationMs' => (int) round((microtime(true) - $t0) * 1000),
            'counts' => $counts,
            'checks' => $checks,
            'openAlerts' => self::openAlertCount(),
            'app' => [
                'name' => (string) config('app.name'),
                'env' => (string) config('app.env'),
                'version' => (string) config('system_ops.app_version', 'dev'),
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
                'timezone' => (string) config('app.timezone'),
            ],
        ];
        try {
            Cache::put(self::CACHE_KEY, $report, 20);
        } catch (Throwable) {
        }

        return $report;
    }

    public static function forget(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
            Cache::forget(self::DIR_CACHE_KEY);
        } catch (Throwable) {
        }
    }

    /** Public, minimal: DB reachability only + app status. Never exposes versions, hosts, paths or counts. */
    public static function publicStatus(): array
    {
        $dbOk = true;
        try {
            DB::select('select 1');
        } catch (Throwable) {
            $dbOk = false;
        }
        $m = Maintenance::state();

        return [
            'status' => $dbOk ? ($m['active'] ? 'maintenance' : 'ok') : 'down',
            'time' => now()->toIso8601String(),
            'maintenance' => (bool) $m['active'],
        ];
    }

    // ------------------------------------------------------------------ checks

    private static function checkDatabase(): array
    {
        $warn = (int) Settings::get('system.db_latency_warn_ms', 250);
        $t = microtime(true);
        DB::select('select 1');
        $ms = (microtime(true) - $t) * 1000;
        $driver = DB::connection()->getDriverName();
        $version = null;
        try {
            $version = $driver === 'pgsql'
                ? (string) (DB::selectOne('show server_version')->server_version ?? '')
                : (string) (DB::selectOne('select version() as v')->v ?? '');
        } catch (Throwable) {
        }
        $status = $ms > $warn ? 'warn' : 'ok';

        return self::make('database', 'Database', $status, sprintf('%s · %.1f ms', $driver, $ms),
            $status === 'warn' ? "Query round-trip above {$warn} ms" : null,
            ['driver' => $driver, 'latencyMs' => round($ms, 2), 'serverVersion' => $version, 'thresholdMs' => $warn]);
    }

    private static function checkCache(): array
    {
        $warn = (int) Settings::get('system.cache_latency_warn_ms', 200);
        $store = (string) config('cache.default');
        $key = 'm19:health:probe:'.bin2hex(random_bytes(4));
        $t = microtime(true);
        Cache::put($key, 'ok', 30);
        $read = Cache::get($key);
        Cache::forget($key);
        $ms = (microtime(true) - $t) * 1000;
        if ($read !== 'ok') {
            return self::make('cache', 'Cache', 'fail', $store.' · write/read failed', 'A value written to the cache could not be read back.', ['store' => $store]);
        }
        $status = $ms > $warn ? 'warn' : 'ok';

        return self::make('cache', 'Cache', $status, sprintf('%s · %.1f ms', $store, $ms), null,
            ['store' => $store, 'latencyMs' => round($ms, 2), 'thresholdMs' => $warn]);
    }

    private static function checkScheduler(): array
    {
        $staleMin = (int) Settings::get('system.scheduler_stale_minutes', 5);
        $last = Heartbeat::lastBeat();
        $tasks = Heartbeat::all();
        $failing = array_values(array_filter($tasks, fn ($t) => ($t['lastExitCode'] ?? 0) !== 0 && $t['lastExitCode'] !== null));
        $data = ['lastBeat' => $last?->toIso8601String(), 'staleMinutes' => $staleMin, 'tasks' => $tasks,
            'failing' => array_map(fn ($t) => $t['task'], $failing),
            'cron' => '* * * * * cd '.base_path().' && php artisan schedule:run >> /dev/null 2>&1'];
        if (! $last) {
            return self::make('scheduler', 'Scheduler (cron)', 'fail', 'Never ran',
                'No scheduled task has ever run. Add the 1-minute cron job in hPanel → Advanced → Cron Jobs.', $data);
        }
        $age = (int) floor($last->diffInSeconds(now(), true) / 60);
        if ($age >= $staleMin) {
            return self::make('scheduler', 'Scheduler (cron)', 'fail', "Stale · last run {$age} min ago",
                "No scheduled task has run for {$age} minutes (limit {$staleMin}). The hPanel cron is probably missing or failing.", $data);
        }
        if ($failing) {
            return self::make('scheduler', 'Scheduler (cron)', 'warn', count($failing).' task(s) failing',
                'Last run exited non-zero: '.implode(', ', array_slice($data['failing'], 0, 5)), $data);
        }

        return self::make('scheduler', 'Scheduler (cron)', 'ok', $age <= 0 ? 'Ran this minute' : "Last run {$age} min ago", null, $data);
    }

    private static function checkQueue(): array
    {
        $warnBacklog = (int) Settings::get('system.queue_backlog_warn', 100);
        $warnFailed = (int) Settings::get('system.failed_jobs_warn', 1);
        $pending = Schema::hasTable('jobs') ? (int) DB::table('jobs')->count() : 0;
        $oldest = Schema::hasTable('jobs') ? DB::table('jobs')->min('created_at') : null;
        $failed24 = 0;
        $failedTotal = 0;
        if (Schema::hasTable('failed_jobs')) {
            $failedTotal = (int) DB::table('failed_jobs')->count();
            $failed24 = (int) DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
        }
        $oldestAge = $oldest ? (int) floor((time() - (int) $oldest) / 60) : null;
        $data = ['connection' => (string) config('queue.default'), 'pending' => $pending, 'oldestMinutes' => $oldestAge,
            'failed24h' => $failed24, 'failedTotal' => $failedTotal];
        $status = 'ok';
        $detail = null;
        if ($failed24 >= $warnFailed) {
            $status = 'warn';
            $detail = "{$failed24} failed job(s) in the last 24 h";
        }
        if ($pending >= $warnBacklog) {
            $status = 'warn';
            $detail = trim(($detail ? $detail.'; ' : '')."{$pending} jobs waiting");
        }

        return self::make('queue', 'Queue & failed jobs', $status, "{$pending} pending · {$failed24} failed (24h)", $detail, $data);
    }

    private static function checkOutbox(): array
    {
        if (! Schema::hasTable('notification_outbox')) {
            return self::make('outbox', 'Email outbox', 'info', 'Not installed');
        }
        $warnBacklog = (int) Settings::get('system.outbox_backlog_warn', 50);
        $warnFailed = (int) Settings::get('system.outbox_failed_warn', 10);
        $q = DB::table('notification_outbox');
        $queued = (int) (clone $q)->where('status', 'queued')->count();
        $stuck = (int) (clone $q)->whereIn('status', ['queued', 'sending'])->where('created_at', '<', now()->subMinutes(10))
            ->where(fn ($w) => $w->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<', now()))->count();
        $failed24 = (int) (clone $q)->where('status', 'failed')->where('updated_at', '>=', now()->subDay())->count();
        $lastSent = (clone $q)->where('status', 'sent')->max('sent_at');
        $data = ['queued' => $queued, 'stuck' => $stuck, 'failed24h' => $failed24, 'lastSentAt' => $lastSent ? Carbon::parse($lastSent)->toIso8601String() : null];
        $status = 'ok';
        $detail = null;
        if ($stuck >= $warnBacklog) {
            $status = 'fail';
            $detail = "{$stuck} emails waiting more than 10 minutes (is the scheduler running?)";
        } elseif ($stuck > 0) {
            $status = 'warn';
            $detail = "{$stuck} emails waiting more than 10 minutes";
        }
        if ($failed24 >= $warnFailed) {
            $status = $status === 'fail' ? 'fail' : 'warn';
            $detail = trim(($detail ? $detail.'; ' : '')."{$failed24} failed in 24 h");
        }

        return self::make('outbox', 'Email outbox', $status, "{$queued} queued · {$failed24} failed (24h)", $detail, $data);
    }

    private static function checkMail(): array
    {
        $mailer = (string) config('mail.default');
        $transport = (string) config("mail.mailers.{$mailer}.transport", $mailer);
        $from = (string) config('mail.from.address');
        $prod = app()->environment('production');
        $data = ['mailer' => $mailer, 'transport' => $transport, 'fromSet' => $from !== '' && $from !== 'hello@example.com'];
        if (in_array($transport, ['log', 'array'], true)) {
            return self::make('mail', 'Mail transport', $prod ? 'fail' : 'info', $transport.' (not delivered)',
                'Emails are written to the log, not sent. Fine for development only.', $data);
        }
        if (! $data['fromSet']) {
            return self::make('mail', 'Mail transport', 'warn', $transport, 'MAIL_FROM_ADDRESS is not set.', $data);
        }

        return self::make('mail', 'Mail transport', 'ok', $transport, null, $data);
    }

    private static function checkErrors(): array
    {
        $scan = LogScanner::scan((int) Settings::get('system.log_tail_kb', 1024) * 1024);
        $warn = (int) Settings::get('system.error_rate_warn', 20);
        $fail = (int) Settings::get('system.error_rate_fail', 200);
        $n = (int) $scan['errorsLastHour'];
        $status = $n >= $fail ? 'fail' : ($n >= $warn ? 'warn' : 'ok');
        if (! $scan['file']) {
            return self::make('errors', 'Error rate (logs)', 'info', 'No log file yet', null, $scan);
        }

        return self::make('errors', 'Error rate (logs)', $status, "{$n} errors in the last hour",
            $status !== 'ok' ? "Threshold: warn {$warn} / critical {$fail} per hour" : null, $scan);
    }

    private static function checkDisk(): array
    {
        $sizes = self::dirSizes();
        $free = null;
        $total = null;
        if (function_exists('disk_free_space') && function_exists('disk_total_space')) {
            $free = @disk_free_space(storage_path()) ?: null;
            $total = @disk_total_space(storage_path()) ?: null;
        }
        $used = array_sum(array_map(fn ($d) => $d['bytes'], $sizes['dirs']));
        $quotaGb = (float) Settings::get('system.disk_quota_gb', 0);
        $warnPct = (int) Settings::get('system.disk_warn_percent', 80);
        $failPct = (int) Settings::get('system.disk_fail_percent', 92);
        $pct = null;
        $basis = null;
        if ($quotaGb > 0) {
            $pct = round($used / ($quotaGb * 1024 ** 3) * 100, 1);
            $basis = 'quota';
        } elseif ($free !== null && $total) {
            $pct = round((1 - $free / $total) * 100, 1);
            $basis = 'volume';
        }
        $status = 'ok';
        if ($pct !== null) {
            $status = $pct >= $failPct ? 'fail' : ($pct >= $warnPct ? 'warn' : 'ok');
        }
        $data = ['dirs' => $sizes['dirs'], 'measuredAt' => $sizes['measuredAt'], 'appBytes' => $used, 'freeBytes' => $free,
            'totalBytes' => $total, 'percentUsed' => $pct, 'basis' => $basis, 'quotaGb' => $quotaGb, 'warnPercent' => $warnPct, 'failPercent' => $failPct];
        $value = self::bytes($used).' used by the app'.($pct !== null ? " · {$pct}% of {$basis}" : '');

        return self::make('disk', 'Disk usage', $status, $value,
            $status !== 'ok' ? "Usage above {$warnPct}% — prune backups/logs or raise the quota" : null, $data);
    }

    private static function checkBackups(): array
    {
        if (! Schema::hasTable('system_backups')) {
            return self::make('backups', 'Backups', 'info', 'Not installed');
        }
        $maxAge = (int) Settings::get('system.backup_max_age_hours', 30);
        $schedule = (string) Settings::get('system.backup_schedule', 'daily');
        $last = DB::table('system_backups')->where('status', 'ok')->where('is_demo', false)->orderByDesc('finished_at')->first();
        $lastFail = DB::table('system_backups')->where('status', 'failed')->where('is_demo', false)->orderByDesc('created_at')->first();
        $data = ['schedule' => $schedule, 'maxAgeHours' => $maxAge,
            'lastOkAt' => $last?->finished_at ? Carbon::parse($last->finished_at)->toIso8601String() : null,
            'lastOkBytes' => $last ? (int) $last->total_bytes : null,
            'lastFailedAt' => $lastFail?->created_at ? Carbon::parse($lastFail->created_at)->toIso8601String() : null,
            'lastError' => $lastFail?->error, 'dir' => basename((string) config('system_ops.backup_dir'))];
        $failedAfterOk = $lastFail && (! $last || Carbon::parse($lastFail->created_at)->gt(Carbon::parse($last->finished_at)));
        if (! $last) {
            // W3: first-deploy grace — until the module has been running for backup_max_age_hours (no backup slot could
            // have passed yet), a missing first backup is a warning, not a critical alert email on the first cron minute.
            $since = rescue(fn () => DB::table('system_health_snapshots')->where('is_demo', false)->min('created_at'), null, false);
            $young = ! $since || Carbon::parse($since)->gt(now()->subHours($maxAge));
            if ($young && ! $failedAfterOk) {
                return self::make('backups', 'Backups', 'warn', 'First backup pending',
                    'No backup has run yet. The first scheduled backup runs at the configured time, or use "Back up now".', $data);
            }

            return self::make('backups', 'Backups', $schedule === 'off' ? 'warn' : 'fail', 'No successful backup yet',
                $failedAfterOk ? 'Last attempt failed: '.mb_substr((string) $lastFail->error, 0, 200) : 'Run "Back up now" or wait for the scheduled run.', $data);
        }
        $ageH = Carbon::parse($last->finished_at)->diffInMinutes(now(), true) / 60;
        $value = 'Last good '.self::ago((int) round($ageH * 60)).' · '.self::bytes((int) $last->total_bytes);
        if ($ageH > $maxAge) {
            return self::make('backups', 'Backups', 'fail', $value, sprintf('Last good backup is %.0f h old (limit %d h).', $ageH, $maxAge), $data);
        }
        if ($failedAfterOk) {
            return self::make('backups', 'Backups', 'warn', $value, 'Latest attempt failed: '.mb_substr((string) $lastFail->error, 0, 200), $data);
        }

        return self::make('backups', 'Backups', 'ok', $value, null, $data);
    }

    private static function checkMaintenance(): array
    {
        $s = Maintenance::state();
        $up = Maintenance::upcoming();
        $data = ['state' => $s, 'upcoming' => $up];
        if ($s['active']) {
            return self::make('maintenance', 'Maintenance', 'warn', 'Active · '.$s['mode'], $s['endsAt'] ? 'Ends '.$s['endsAt'] : 'Until ended manually', $data);
        }

        return self::make('maintenance', 'Maintenance', 'info', $up ? count($up).' scheduled' : 'Off', null, $data);
    }

    private static function checkRuntime(): array
    {
        $required = ['pdo', 'mbstring', 'openssl', 'json', 'zlib', 'fileinfo', 'curl', 'gd'];
        $optional = ['zip', 'intl', 'pdo_mysql', 'pdo_pgsql', 'imagick', 'bcmath'];
        $ext = [];
        $missing = [];
        foreach (array_merge($required, $optional) as $e) {
            $loaded = extension_loaded($e);
            $ext[] = ['name' => $e, 'loaded' => $loaded, 'version' => $loaded ? (phpversion($e) ?: null) : null, 'required' => in_array($e, $required, true)];
            if (! $loaded && in_array($e, $required, true)) {
                $missing[] = $e;
            }
        }
        $disabled = array_values(array_filter(array_map('trim', explode(',', (string) ini_get('disable_functions')))));
        $relevant = array_values(array_intersect($disabled, ['proc_open', 'exec', 'shell_exec', 'popen', 'disk_free_space', 'symlink']));
        $debug = (bool) config('app.debug');
        $prod = app()->environment('production');
        $data = ['php' => PHP_VERSION, 'sapi' => PHP_SAPI, 'extensions' => $ext, 'disabledFunctions' => $relevant,
            'ini' => [
                'memory_limit' => ini_get('memory_limit'), 'max_execution_time' => ini_get('max_execution_time'),
                'upload_max_filesize' => ini_get('upload_max_filesize'), 'post_max_size' => ini_get('post_max_size'),
            ],
            'appVersion' => (string) config('system_ops.app_version', 'dev'), 'laravel' => app()->version(), 'env' => (string) config('app.env'), 'debug' => $debug];
        if ($missing) {
            return self::make('runtime', 'PHP runtime', 'fail', 'PHP '.PHP_VERSION, 'Missing extensions: '.implode(', ', $missing), $data);
        }
        if ($prod && $debug) {
            return self::make('runtime', 'PHP runtime', 'warn', 'PHP '.PHP_VERSION, 'APP_DEBUG is on in production — error pages may leak details.', $data);
        }

        return self::make('runtime', 'PHP runtime', 'ok', 'PHP '.PHP_VERSION.' · app '.$data['appVersion'], null, $data);
    }

    // ------------------------------------------------------------------ helpers

    /** Directory sizes (bounded walk, cached 10 min). */
    public static function dirSizes(bool $fresh = false): array
    {
        if (! $fresh) {
            try {
                $c = Cache::get(self::DIR_CACHE_KEY);
                if (is_array($c)) {
                    return $c;
                }
            } catch (Throwable) {
            }
        }
        $paths = (array) config('system_ops.disk_paths', []);
        $paths['backups'] = (string) config('system_ops.backup_dir');
        $paths['releases'] = (string) config('system_ops.release_dir');
        $dirs = [];
        foreach ($paths as $label => $path) {
            [$bytes, $files, $truncated] = self::walk((string) $path);
            $dirs[] = ['label' => (string) $label, 'bytes' => $bytes, 'files' => $files, 'truncated' => $truncated, 'exists' => is_dir((string) $path)];
        }
        // backups/releases may live inside storage/app/private -> avoid double counting in the total.
        $privateDir = realpath(storage_path('app/private')) ?: '';
        foreach ($dirs as &$d) {
            if (in_array($d['label'], ['backups', 'releases'], true)) {
                $real = realpath((string) $paths[$d['label']]) ?: '';
                $d['insidePrivate'] = $privateDir !== '' && $real !== '' && str_starts_with($real, $privateDir);
            }
        }
        unset($d);
        $out = ['dirs' => $dirs, 'measuredAt' => now()->toIso8601String()];
        try {
            Cache::put(self::DIR_CACHE_KEY, $out, 600);
        } catch (Throwable) {
        }

        return $out;
    }

    /** @return array{0:int,1:int,2:bool} bytes, files, truncated */
    private static function walk(string $path, int $maxFiles = 150000): array
    {
        if ($path === '' || ! is_dir($path)) {
            return [0, 0, false];
        }
        $bytes = 0;
        $files = 0;
        try {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $f) {
                if ($f->isFile()) {
                    $bytes += (int) $f->getSize();
                    if (++$files >= $maxFiles) {
                        return [$bytes, $files, true];
                    }
                }
            }
        } catch (Throwable) {
        }

        return [$bytes, $files, false];
    }

    private static function openAlertCount(): int
    {
        try {
            return (int) DB::table('system_alerts')->where('status', 'open')->where('is_demo', false)->count();
        } catch (Throwable) {
            return 0;
        }
    }

    private static function make(string $key, string $label, string $status, string $value, ?string $detail = null, array $data = []): array
    {
        return ['key' => $key, 'label' => $label, 'status' => $status, 'value' => $value, 'detail' => $detail, 'data' => $data,
            'measuredAt' => now()->toIso8601String()];
    }

    public static function bytes(int|float|null $b): string
    {
        $b = (float) ($b ?? 0);
        foreach (['B', 'KB', 'MB', 'GB', 'TB'] as $u) {
            if ($b < 1024 || $u === 'TB') {
                return ($u === 'B' ? (int) $b : round($b, 1)).' '.$u;
            }
            $b /= 1024;
        }

        return (string) $b;
    }

    private static function ago(int $minutes): string
    {
        if ($minutes < 60) {
            return "{$minutes} min ago";
        }
        if ($minutes < 2880) {
            return round($minutes / 60, 1).' h ago';
        }

        return round($minutes / 1440).' d ago';
    }
}
