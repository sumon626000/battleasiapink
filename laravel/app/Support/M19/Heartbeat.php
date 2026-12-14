<?php

namespace App\Support\M19;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Module 19 — scheduler heartbeat. Every scheduled task (from any module) records last start/finish/duration/exit code
 * via the framework's ScheduledTask* events (wired in M19SystemServiceProvider), so the health dashboard can tell
 * whether the production cron (`php artisan schedule:run` every minute) is actually running. Never throws.
 */
class Heartbeat
{
    /** @var array<string,float> start times (microtime) by task */
    private static array $started = [];

    public static function taskName(Event $event): string
    {
        $cmd = (string) ($event->command ?? '');
        if ($cmd !== '') {
            // "'/usr/bin/php' 'artisan' ba:outbox --x" -> "ba:outbox --x"
            if (preg_match("/artisan'?\s+(.+)$/", $cmd, $m)) {
                $cmd = trim($m[1]);
            }
            $cmd = preg_replace('/\s*>\s*.*$/', '', $cmd) ?? $cmd; // drop output redirection
        } else {
            $cmd = (string) ($event->description ?: 'closure');
        }

        return mb_substr(trim($cmd, " '\""), 0, 191);
    }

    public static function starting(Event $event): void
    {
        $task = self::taskName($event);
        self::$started[$task] = microtime(true);
        self::upsert($task, $event->expression, ['last_started_at' => now()]);
    }

    public static function finished(Event $event, float $runtimeSeconds): void
    {
        $task = self::taskName($event);
        $exit = $event->exitCode;
        $ms = (int) round($runtimeSeconds * 1000);
        if ($ms <= 0 && isset(self::$started[$task])) {
            $ms = (int) round((microtime(true) - self::$started[$task]) * 1000);
        }
        $failed = $exit !== null && (int) $exit !== 0;
        self::upsert($task, $event->expression, [
            'last_finished_at' => now(),
            'last_duration_ms' => $ms,
            'last_exit_code' => $exit === null ? 0 : (int) $exit,
            'last_error' => $failed ? 'Exited with code '.(int) $exit : null,
        ], true, $failed);
    }

    public static function failed(Event $event, Throwable $e): void
    {
        $task = self::taskName($event);
        self::upsert($task, $event->expression, [
            'last_finished_at' => now(),
            'last_exit_code' => 1,
            'last_error' => mb_substr(get_class($e).': '.$e->getMessage(), 0, 500),
        ], true, true);
    }

    public static function skipped(Event $event): void
    {
        self::upsert(self::taskName($event), $event->expression, ['last_skipped_at' => now()]);
    }

    /** Most recent moment any scheduled task started (null = never). */
    public static function lastBeat(): ?\Illuminate\Support\Carbon
    {
        try {
            $v = DB::table('scheduler_heartbeats')->max('last_started_at');

            return $v ? \Illuminate\Support\Carbon::parse($v) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<int,array<string,mixed>> */
    public static function all(): array
    {
        try {
            return DB::table('scheduler_heartbeats')->orderBy('task')->get()->map(fn ($r) => [
                'task' => $r->task,
                'expression' => $r->expression,
                'lastStartedAt' => self::iso($r->last_started_at),
                'lastFinishedAt' => self::iso($r->last_finished_at),
                'lastSkippedAt' => self::iso($r->last_skipped_at),
                'lastDurationMs' => $r->last_duration_ms !== null ? (int) $r->last_duration_ms : null,
                'lastExitCode' => $r->last_exit_code !== null ? (int) $r->last_exit_code : null,
                'lastError' => $r->last_error,
                'runCount' => (int) $r->run_count,
                'failCount' => (int) $r->fail_count,
            ])->all();
        } catch (Throwable) {
            return [];
        }
    }

    private static function iso($v): ?string
    {
        return $v ? \Illuminate\Support\Carbon::parse($v)->toIso8601String() : null;
    }

    private static function upsert(string $task, ?string $expression, array $values, bool $countRun = false, bool $failed = false): void
    {
        try {
            $now = now();
            $exists = DB::table('scheduler_heartbeats')->where('task', $task)->exists();
            if (! $exists) {
                DB::table('scheduler_heartbeats')->insertOrIgnore([
                    'task' => $task, 'expression' => $expression, 'run_count' => 0, 'fail_count' => 0,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
            $update = $values + ['expression' => $expression, 'updated_at' => $now];
            if ($countRun) {
                $update['run_count'] = DB::raw('run_count + 1');
                if ($failed) {
                    $update['fail_count'] = DB::raw('fail_count + 1');
                }
            }
            DB::table('scheduler_heartbeats')->where('task', $task)->update($update);
        } catch (Throwable $e) {
            Log::warning('M19 heartbeat write failed: '.$e->getMessage());
        }
    }
}
