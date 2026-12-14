<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Module 19 — DEMO ONLY (SEED_DEMO=true). History rows for the System pages so the "Show demo history" switch has
 * something to show: 30 days of health snapshots, a few resolved alerts, backup rows (no files on disk), maintenance
 * windows and app releases (no APK file). Every row has is_demo = true: demo windows are never enforced, demo releases
 * are never offered to apps, demo backups cannot be downloaded/restored, and none of them count in health or retention.
 * Idempotent: previous demo rows are replaced.
 *   SEED_DEMO=true php artisan db:seed --class=M19SystemDemoSeeder --force
 *   php artisan ba:m19-demo-clean
 */
class M19SystemDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! filter_var(env('SEED_DEMO', getenv('SEED_DEMO') ?: false), FILTER_VALIDATE_BOOLEAN)) {
            $this->command?->warn('M19SystemDemoSeeder skipped (set SEED_DEMO=true).');

            return;
        }
        self::clean();
        mt_srand(19019);
        $now = now();

        // Health snapshots: one every 2 hours for 30 days, mostly ok.
        $snaps = [];
        for ($h = 30 * 24; $h > 0; $h -= 2) {
            $r = mt_rand(1, 100);
            $status = $r <= 90 ? 'ok' : ($r <= 98 ? 'warn' : 'fail');
            $snaps[] = [
                'status' => $status,
                'checks' => json_encode(['database' => 'ok', 'scheduler' => $status === 'fail' ? 'fail' : 'ok', 'outbox' => $status === 'warn' ? 'warn' : 'ok']),
                'duration_ms' => mt_rand(8, 60), 'is_demo' => true, 'created_at' => $now->copy()->subHours($h),
            ];
        }
        foreach (array_chunk($snaps, 200) as $chunk) {
            DB::table('system_health_snapshots')->insert($chunk);
        }

        $alerts = [
            ['scheduler', 'critical', 'Scheduler (cron): Stale', 'No scheduled task has run for 14 minutes (limit 5).', 9, 40],
            ['outbox', 'warn', 'Email outbox: 61 queued · 0 failed (24h)', '58 emails waiting more than 10 minutes', 5, 25],
            ['disk', 'warn', 'Disk usage: 81% of quota', 'Uploads grew 2.1 GB this week', 3, 300],
        ];
        foreach ($alerts as [$key, $sev, $title, $detail, $daysAgo, $mins]) {
            $first = $now->copy()->subDays($daysAgo);
            DB::table('system_alerts')->insert([
                'check_key' => $key, 'severity' => $sev, 'status' => 'resolved', 'title' => $title, 'detail' => $detail,
                'first_seen_at' => $first, 'last_seen_at' => $first->copy()->addMinutes($mins), 'last_notified_at' => $first,
                'notify_count' => 1, 'resolved_at' => $first->copy()->addMinutes($mins), 'is_demo' => true,
                'created_at' => $first, 'updated_at' => $first->copy()->addMinutes($mins),
            ]);
        }

        for ($d = 6; $d >= 1; $d--) {
            $at = $now->copy()->subDays($d)->setTime(21, 30);
            $ok = $d !== 4;
            $size = mt_rand(40, 60) * 1048576;
            DB::table('system_backups')->insert([
                'uuid' => (string) Str::uuid(), 'folder' => null, 'status' => $ok ? 'ok' : 'failed', 'trigger' => 'schedule',
                'driver' => 'mysqldump', 'db_connection' => 'mysql', 'include_files' => true, 'encrypted' => false, 'pinned' => false,
                'files' => json_encode($ok ? [
                    ['name' => 'db.sql.gz', 'kind' => 'db', 'size' => (int) ($size * 0.2), 'sha256' => hash('sha256', 'demo-db-'.$d)],
                    ['name' => 'files.tar.gz', 'kind' => 'files', 'size' => (int) ($size * 0.8), 'sha256' => hash('sha256', 'demo-files-'.$d)],
                ] : []),
                'total_bytes' => $ok ? $size : 0, 'started_at' => $at, 'finished_at' => $at->copy()->addSeconds(42),
                'duration_ms' => 42000, 'error' => $ok ? null : 'mysqldump: Lost connection to server during query (demo)',
                'note' => 'Demo history', 'is_demo' => true, 'created_at' => $at, 'updated_at' => $at,
            ]);
        }

        $windows = [
            ['Payment provider upgrade', 'read_only', [], -12, 40, 'ended'],
            ['Shop catalogue migration', 'modules', ['shop'], -5, 30, 'ended'],
            ['Server move (demo, never enforced)', 'full', [], 3, 20, null],
        ];
        foreach ($windows as [$title, $mode, $modules, $days, $mins, $state]) {
            $start = $now->copy()->addDays($days)->setTime(20, 0);
            DB::table('maintenance_windows')->insert([
                'title' => $title, 'mode' => $mode, 'modules' => json_encode($modules),
                'messages' => json_encode(['en' => 'Short planned maintenance. Your balance and orders are safe.']),
                'starts_at' => $start, 'ends_at' => $start->copy()->addMinutes($mins), 'announce' => true, 'allow_ips' => json_encode([]),
                'ended_at' => $state === 'ended' ? $start->copy()->addMinutes($mins - 5) : null, 'is_demo' => true,
                'created_at' => $start->copy()->subDay(), 'updated_at' => $start->copy()->subDay(),
            ]);
        }

        foreach ([[1, '1.0.0', 'withdrawn', 40], [2, '1.0.1', 'withdrawn', 25], [3, '1.0.2', 'published', 10]] as [$code, $name, $status, $days]) {
            $at = $now->copy()->subDays($days);
            DB::table('app_releases')->insert([
                'version_code' => $code, 'version_name' => $name, 'status' => $status,
                'changelog' => json_encode(['en' => "• Demo release {$name}\n• Bug fixes"]), 'min_supported_code' => 0, 'force_update' => false,
                'rollout_percent' => 100, 'file_name' => null, 'file_size' => mt_rand(60, 80) * 1048576, 'sha256' => hash('sha256', 'demo-apk-'.$code),
                'package_name' => 'net.battleasia.app', 'manifest_version_code' => $code, 'manifest_version_name' => $name, 'min_sdk' => 24,
                'signature_scheme' => 'v2+', 'published_at' => $at, 'withdrawn_at' => $status === 'withdrawn' ? $at->copy()->addDays(15) : null,
                'is_demo' => true, 'created_at' => $at, 'updated_at' => $at,
            ]);
        }

        $this->command?->info('M19 demo history seeded (snapshots, alerts, backups, maintenance windows, releases — all is_demo).');
    }

    /** @return array<string,int> rows removed per table */
    public static function clean(): array
    {
        $out = [];
        foreach (['system_health_snapshots', 'system_alerts', 'system_backups', 'system_restores', 'maintenance_windows', 'app_releases'] as $t) {
            $out[$t] = DB::table($t)->where('is_demo', true)->delete();
        }

        return $out;
    }
}
