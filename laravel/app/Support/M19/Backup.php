<?php

namespace App\Support\M19;

use App\Support\Audit;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Module 19 — backups. Layout: <backup_dir>/<YYYYmmdd-HHMMSS>-<uuid8>/{db.sql.gz, files.tar.gz}[.enc] + manifest.json.
 * Each file gets a SHA-256 (of the stored bytes). Rows in `system_backups`; deleting = remove files + status "deleted"
 * (row kept as history). Restore is CLI-only (`ba:restore`).
 */
class Backup
{
    public static function dir(): string
    {
        $dir = rtrim((string) config('system_ops.backup_dir'), '/');
        if (! is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        // deny-all marker in case the dir is ever placed under a web root by mistake
        if (is_dir($dir) && ! is_file($dir.'/.htaccess')) {
            @file_put_contents($dir.'/.htaccess', "Require all denied\nDeny from all\n");
        }

        return $dir;
    }

    /**
     * Run a backup now. Options: db(bool) files(bool|null=setting) encrypt(bool|null=setting) trigger(string)
     * actorId(?int) note(?string) driver(?'php') connection(?string). Returns the row (object; status ok|failed).
     * Throws only when another backup holds the lock.
     */
    public static function run(array $opt = []): object
    {
        $lock = \Illuminate\Support\Facades\Cache::lock('m19:backup-run', 7200);
        if (! $lock->get()) {
            throw new RuntimeException('Another backup is already running. Try again in a few minutes.');
        }
        try {
            return self::runLocked($opt);
        } finally {
            $lock->release();
        }
    }

    private static function runLocked(array $opt): object
    {
        @set_time_limit(0);
        @ignore_user_abort(true);
        $includeDb = $opt['db'] ?? true;
        $includeFiles = $opt['files'] ?? (bool) Settings::get('system.backup_include_files', true);
        $encrypt = $opt['encrypt'] ?? (bool) Settings::get('system.backup_encrypt', false);
        if ($encrypt && ! BackupCrypto::available()) {
            $encrypt = false;
        }
        $uuid = (string) Str::uuid();
        $started = now();
        $folder = $started->format('Ymd-His').'-'.substr($uuid, 0, 8);
        $connection = $opt['connection'] ?? null;
        $id = DB::table('system_backups')->insertGetId([
            'uuid' => $uuid, 'folder' => $folder, 'status' => 'running', 'trigger' => (string) ($opt['trigger'] ?? 'manual'),
            'db_connection' => DB::connection($connection)->getDriverName(), 'include_files' => (bool) $includeFiles, 'encrypted' => (bool) $encrypt,
            'pinned' => false, 'started_at' => $started, 'created_by' => $opt['actorId'] ?? null, 'note' => isset($opt['note']) ? mb_substr((string) $opt['note'], 0, 191) : null,
            'is_demo' => false, 'created_at' => $started, 'updated_at' => $started,
        ]);
        $path = null;
        try {
            $root = self::dir();
            if (! is_dir($root) || ! is_writable($root)) {
                throw new RuntimeException('Backup directory is not writable');
            }
            $path = $root.'/'.$folder;
            if (! @mkdir($path, 0700, true) && ! is_dir($path)) {
                throw new RuntimeException('Cannot create backup folder');
            }
            $files = [];
            $driver = null;
            $meta = [];
            if ($includeDb) {
                $res = DbDump::dump($path.'/db.sql.gz', $connection, $opt['driver'] ?? null);
                $driver = $res['driver'];
                $meta['tables'] = $res['tables'];
                $files[] = self::finish($path, 'db.sql.gz', 'db', $encrypt);
            }
            if ($includeFiles) {
                $app = storage_path('app');
                $roots = [];
                foreach ((array) config('system_ops.backup_file_roots', []) as $r) {
                    if (is_dir($app.'/'.$r)) {
                        $roots[$r] = $app.'/'.$r;
                    }
                }
                $stats = TarArchive::create($path.'/files.tar.gz', $roots, [$root, (string) config('system_ops.release_dir'), storage_path('app/private/m19-backups'), storage_path('app/private/m19-releases'), storage_path('app/private/livewire-tmp')]);
                $meta['fileCount'] = $stats['files'];
                $meta['fileBytes'] = $stats['bytes'];
                $files[] = self::finish($path, 'files.tar.gz', 'files', $encrypt);
            }
            $total = array_sum(array_map(fn ($f) => $f['size'], $files));
            $finished = now();
            $manifest = [
                'uuid' => $uuid, 'app' => config('app.name'), 'appVersion' => config('system_ops.app_version'), 'createdAt' => $started->toIso8601String(),
                'finishedAt' => $finished->toIso8601String(), 'dbDriver' => DB::connection($connection)->getDriverName(), 'dumpDriver' => $driver,
                'database' => (string) DB::connection($connection)->getDatabaseName(), 'encrypted' => (bool) $encrypt, 'files' => $files, 'meta' => $meta,
                'trigger' => (string) ($opt['trigger'] ?? 'manual'), 'note' => $opt['note'] ?? null,
            ];
            file_put_contents($path.'/manifest.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            @chmod($path.'/manifest.json', 0600);
            DB::table('system_backups')->where('id', $id)->update([
                'status' => 'ok', 'driver' => $driver, 'files' => json_encode($files), 'total_bytes' => $total,
                'finished_at' => $finished, 'duration_ms' => (int) $started->diffInMilliseconds($finished, true), 'updated_at' => $finished,
            ]);
            Audit::log($opt['actorId'] ?? null, 'system.backup.created', 'system_backup', $uuid, [], ['bytes' => $total, 'driver' => $driver, 'files' => count($files), 'encrypted' => (bool) $encrypt], $opt['note'] ?? null, ['trigger' => $opt['trigger'] ?? 'manual']);
            if (($opt['prune'] ?? true) === true) {
                self::prune();
            }
        } catch (Throwable $e) {
            $msg = mb_substr(LogScanner::scrub($e->getMessage()), 0, 1000);
            Log::error('M19 backup failed: '.$msg);
            if ($path && is_dir($path)) {
                self::rrmdir($path);
            }
            DB::table('system_backups')->where('id', $id)->update([
                'status' => 'failed', 'error' => $msg, 'finished_at' => now(), 'duration_ms' => (int) $started->diffInMilliseconds(now(), true), 'updated_at' => now(),
            ]);
            Audit::log($opt['actorId'] ?? null, 'system.backup.failed', 'system_backup', $uuid, [], ['error' => $msg], $opt['note'] ?? null, ['trigger' => $opt['trigger'] ?? 'manual']);
        }
        Health::forget();

        return DB::table('system_backups')->find($id);
    }

    /** gzip test happens in verify(); here: optional encryption + checksum. */
    private static function finish(string $dir, string $name, string $kind, bool $encrypt): array
    {
        $file = $dir.'/'.$name;
        if ($encrypt) {
            BackupCrypto::encryptFile($file, $file.'.enc');
            @unlink($file);
            $name .= '.enc';
            $file .= '.enc';
        }
        @chmod($file, 0600);

        return ['name' => $name, 'kind' => $kind, 'size' => (int) filesize($file), 'sha256' => hash_file('sha256', $file)];
    }

    /** Is a scheduled backup due now? (called every 15 min by the scheduler) */
    public static function isDue(?Carbon $now = null): bool
    {
        $schedule = (string) Settings::get('system.backup_schedule', 'daily');
        if ($schedule === 'off') {
            return false;
        }
        $tz = (string) Settings::get('core.default_timezone', 'Asia/Dhaka');
        $now = ($now ?? now())->copy()->timezone($tz);
        $time = (string) Settings::get('system.backup_time', '03:30');
        if (! preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $m)) {
            $time = '03:30';
            $m = [null, '03', '30'];
        }
        $slots = [];
        $base = $now->copy()->setTime((int) $m[1], (int) $m[2]);
        if ($schedule === 'twice_daily') {
            foreach ([$base, $base->copy()->addHours(12), $base->copy()->subHours(12), $base->copy()->subDay()] as $s) {
                $slots[] = $s;
            }
        } elseif ($schedule === 'weekly') {
            $slots[] = $base->copy()->startOfWeek(Carbon::SUNDAY)->setTime((int) $m[1], (int) $m[2]);
            $slots[] = $slots[0]->copy()->subWeek();
        } else {
            $slots[] = $base;
            $slots[] = $base->copy()->subDay();
        }
        // the most recent slot that has passed
        $passed = array_filter($slots, fn ($s) => $s->lte($now));
        if (! $passed) {
            return false;
        }
        $slot = max($passed);
        $last = DB::table('system_backups')->where('is_demo', false)->whereIn('trigger', ['schedule'])
            ->whereIn('status', ['ok', 'running', 'failed'])->max('started_at');
        if ($last && Carbon::parse($last)->gte($slot->copy()->timezone(config('app.timezone')))) {
            return false; // already attempted for this slot (failed attempts are not retried until the next slot)
        }

        return true;
    }

    /** Retention: keep the newest N ok backups; older ones are deleted once also older than D days. Pinned never deleted. */
    public static function prune(?int $actorId = null): int
    {
        $keep = max(1, (int) Settings::get('system.backup_keep_count', 7));
        $days = max(1, (int) Settings::get('system.backup_keep_days', 14));
        $rows = DB::table('system_backups')->where('status', 'ok')->where('is_demo', false)->orderByDesc('finished_at')->get();
        $deleted = 0;
        foreach ($rows->slice($keep) as $r) {
            if ($r->pinned || Carbon::parse($r->finished_at)->gt(now()->subDays($days))) {
                continue;
            }
            self::deleteFiles($r, $actorId, 'retention');
            $deleted++;
        }
        // stale "running" rows (process killed) -> failed
        DB::table('system_backups')->where('status', 'running')->where('started_at', '<', now()->subHours(6))
            ->update(['status' => 'failed', 'error' => 'Interrupted (process stopped before finishing)', 'updated_at' => now()]);

        return $deleted;
    }

    public static function deleteFiles(object $r, ?int $actorId, string $reason): void
    {
        $path = self::folderPath($r);
        if ($path && is_dir($path)) {
            self::rrmdir($path);
        }
        DB::table('system_backups')->where('id', $r->id)->update(['status' => 'deleted', 'deleted_files_at' => now(), 'updated_at' => now()]);
        Audit::log($actorId, 'system.backup.deleted', 'system_backup', $r->uuid, ['status' => $r->status], ['status' => 'deleted'], $reason);
    }

    public static function folderPath(object $r): ?string
    {
        if (! $r->folder || ! preg_match('/^[0-9]{8}-[0-9]{6}-[a-f0-9]{8}$/', (string) $r->folder)) {
            return null;
        }

        return self::dir().'/'.$r->folder;
    }

    /** Absolute path of one file of a backup, only if it is listed in the row. */
    public static function filePath(object $r, string $name): ?string
    {
        $files = (array) json_decode((string) $r->files, true);
        foreach ($files as $f) {
            if (($f['name'] ?? null) === $name) {
                $dir = self::folderPath($r);
                $p = $dir ? $dir.'/'.$name : null;

                return $p && is_file($p) ? $p : null;
            }
        }

        return null;
    }

    /** Recompute checksums and test-read every archive (decrypt to temp if needed). */
    public static function verify(object $r, ?int $actorId = null): array
    {
        $problems = [];
        $files = (array) json_decode((string) $r->files, true);
        if ($r->status !== 'ok') {
            $problems[] = 'Backup is not in status ok';
        }
        foreach ($files as $f) {
            $p = self::filePath($r, (string) $f['name']);
            if (! $p) {
                $problems[] = $f['name'].': missing';
                continue;
            }
            if (! hash_equals((string) $f['sha256'], (string) hash_file('sha256', $p))) {
                $problems[] = $f['name'].': checksum mismatch';
                continue;
            }
            try {
                $plain = $p;
                $tmp = null;
                if (str_ends_with($p, '.enc')) {
                    $tmp = $p.'.verify-tmp';
                    BackupCrypto::decryptFile($p, $tmp);
                    $plain = $tmp;
                }
                try {
                    if (($f['kind'] ?? '') === 'files') {
                        TarArchive::extract($plain, null, true);
                    } else {
                        self::gzipTest($plain);
                    }
                } finally {
                    if ($tmp) {
                        @unlink($tmp);
                    }
                }
            } catch (Throwable $e) {
                $problems[] = $f['name'].': '.$e->getMessage();
            }
        }
        $ok = ! $problems;
        DB::table('system_backups')->where('id', $r->id)->update([
            'verified_at' => now(), 'verify_status' => $ok ? 'ok' : 'failed',
            'verify_detail' => $ok ? 'Checksums match; archives readable' : mb_substr(implode('; ', $problems), 0, 500), 'updated_at' => now(),
        ]);
        Audit::log($actorId, 'system.backup.verified', 'system_backup', $r->uuid, [], ['ok' => $ok, 'problems' => $problems]);

        return ['ok' => $ok, 'problems' => $problems];
    }

    private static function gzipTest(string $path): void
    {
        $gz = gzopen($path, 'rb');
        if (! $gz) {
            throw new RuntimeException('not a gzip file');
        }
        $tail = '';
        while (! gzeof($gz)) {
            $chunk = gzread($gz, 1048576);
            if ($chunk === false) {
                throw new RuntimeException('gzip stream is corrupt');
            }
            $tail = substr($tail.$chunk, -200);
        }
        gzclose($gz);
        if ($tail === '') {
            throw new RuntimeException('dump is empty');
        }
    }

    // ------------------------------------------------------------------ signed download links

    public static function signature(int $id, string $file, int $exp, int $adminId): string
    {
        return hash_hmac('sha256', "m19-backup|{$id}|{$file}|{$exp}|{$adminId}", (string) config('app.key'));
    }

    public static function signedUrl(object $r, string $file, int $adminId): array
    {
        $exp = time() + 60 * max(1, (int) Settings::get('system.backup_link_minutes', 5));
        $sig = self::signature((int) $r->id, $file, $exp, $adminId);

        return [
            'url' => '/api/v2/system/backup-files/'.(int) $r->id.'/'.rawurlencode($file).'?exp='.$exp.'&a='.$adminId.'&sig='.$sig,
            'expiresAt' => Carbon::createFromTimestamp($exp)->toIso8601String(),
        ];
    }

    public static function serialize(object $r): array
    {
        $iso = fn ($v) => $v ? Carbon::parse($v)->toIso8601String() : null;

        return [
            'id' => (int) $r->id, 'uuid' => $r->uuid, 'status' => $r->status, 'trigger' => $r->trigger, 'driver' => $r->driver,
            'dbConnection' => $r->db_connection, 'includeFiles' => (bool) $r->include_files, 'encrypted' => (bool) $r->encrypted,
            'pinned' => (bool) $r->pinned, 'files' => (array) json_decode((string) $r->files, true), 'totalBytes' => (int) $r->total_bytes,
            'startedAt' => $iso($r->started_at), 'finishedAt' => $iso($r->finished_at), 'durationMs' => $r->duration_ms !== null ? (int) $r->duration_ms : null,
            'error' => $r->error, 'verifiedAt' => $iso($r->verified_at), 'verifyStatus' => $r->verify_status, 'verifyDetail' => $r->verify_detail,
            'createdBy' => $r->created_by ? (int) $r->created_by : null, 'note' => $r->note, 'isDemo' => (bool) $r->is_demo,
            'deletedFilesAt' => $iso($r->deleted_files_at), 'createdAt' => $iso($r->created_at),
        ];
    }

    public static function rrmdir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            $f->isDir() && ! $f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }
}
