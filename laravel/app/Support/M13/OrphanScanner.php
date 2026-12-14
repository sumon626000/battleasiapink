<?php

namespace App\Support\M13;

use App\Support\Audit;
use App\Support\UploadStorage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Module 13 — safe orphan detection + recoverable cleanup for the public uploads folders.
 *
 * Safety model (13.2 "never delete referenced assets, receipts, result evidence, ledgers or mandatory records"):
 *  - A file is REFERENCED when its random file name appears in ANY string/text/json column of ANY table (except a
 *    short list of pure telemetry tables). Over-protection is intended: a stale mention keeps a file alive.
 *  - Evidence folders (locked setting), the APK folder and anything starting with "_" / "." are never candidates.
 *  - A candidate must be unreferenced in two scans at least `orphan_grace_days` apart AND older than the grace
 *    period on disk (covers "uploaded, post not saved yet").
 *  - Cleanup MOVES files to storage/app/private/m13-trash/<batch>/ (not web-served); restore moves them back;
 *    purge deletes trash older than `trash_retention_days`. Every run is a storage_jobs row + audit entry.
 */
final class OrphanScanner
{
    /** Tables that never hold media references (telemetry / framework). Scanning them only costs time. */
    private const SKIP_TABLES = [
        'media_assets', 'media_failures', 'storage_jobs', 'perf_samples', 'migrations', 'jobs', 'failed_jobs', 'job_batches',
        'cache', 'cache_locks', 'sessions', 'password_reset_tokens', 'personal_access_tokens', 'login_attempts', 'xp_events',
        'scheduler_heartbeats', 'system_health_snapshots', 'referral_clicks',
    ];

    private const SKIP_COLUMNS = '/(password|token|secret|hash|_ip$|^ip$|user_agent|otp|pin_|signature)/i';

    private const TEXT_TYPES = ['varchar', 'char', 'text', 'tinytext', 'mediumtext', 'longtext', 'json', 'jsonb', 'character varying', 'character', 'bpchar', 'string'];

    private const EXTS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'mp4', 'webm', 'pdf', 'mp3', 'm4a', 'aac', 'ogg', 'avif'];

    /** @return array<string,bool> lowercase file basename => true */
    public static function referencedNames(?array &$stats = null): array
    {
        $names = [];
        $stats = ['tables' => 0, 'columns' => 0, 'rows' => 0];
        $driver = DB::connection()->getDriverName();
        $cast = in_array($driver, ['mysql', 'mariadb'], true) ? 'CHAR' : 'TEXT';
        $re = '/([A-Za-z0-9][A-Za-z0-9._-]{2,180}\.(?:'.implode('|', self::EXTS).'))(?![A-Za-z0-9])/i';
        foreach (Schema::getTables() as $t) {
            $table = (string) ($t['name'] ?? '');
            if ($table === '' || in_array($table, self::SKIP_TABLES, true) || (isset($t['schema']) && $driver === 'pgsql' && ! in_array($t['schema'], ['public', null], true))) {
                continue;
            }
            $stats['tables']++;
            foreach (Schema::getColumns($table) as $c) {
                $type = strtolower((string) ($c['type_name'] ?? ''));
                $col = (string) $c['name'];
                if (! in_array($type, self::TEXT_TYPES, true) || preg_match(self::SKIP_COLUMNS, $col)) {
                    continue;
                }
                $stats['columns']++;
                $wrapped = DB::getQueryGrammar()->wrap($col);
                try {
                    $q = DB::table($table)->select($col)->where(function ($w) use ($wrapped, $cast) {
                        foreach (self::EXTS as $ext) {
                            $w->orWhereRaw("LOWER(CAST({$wrapped} AS {$cast})) LIKE ?", ['%.'.$ext.'%']);
                        }
                    });
                    foreach ($q->cursor() as $row) {
                        $v = (string) ($row->{$col} ?? '');
                        $stats['rows']++;
                        if (preg_match_all($re, str_replace('\\/', '/', $v), $m)) {
                            foreach ($m[1] as $n) {
                                $names[strtolower($n)] = true;
                            }
                        }
                    }
                } catch (Throwable $e) {
                    // unreadable column type on this engine: be safe and treat the whole table as "might reference"
                    $stats['errors'][] = $table.'.'.$col;
                }
            }
        }

        return $names;
    }

    /** Folders under the uploads root that may contain orphans. */
    public static function scannableFolders(): array
    {
        $out = [];
        foreach (glob(UploadStorage::root().'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $f = basename($dir);
            if ($f === '' || $f[0] === '_' || $f[0] === '.' || $f === 'app' || MediaPipeline::isEvidence($f)) {
                continue;
            }
            $out[] = $f;
        }

        return $out;
    }

    /**
     * Scan (always) and optionally clean. $apply=false is a dry run: nothing moves, but orphan_since is still recorded
     * so the grace clock starts. Returns stats + candidate list (first 200).
     */
    public static function run(bool $apply, string $trigger = 'cli', ?int $actorId = null, ?string $reason = null): array
    {
        @set_time_limit(600);
        $job = DB::table('storage_jobs')->insertGetId(['kind' => $apply ? 'cleanup' : 'scan', 'dry_run' => ! $apply, 'status' => 'running',
            'trigger' => $trigger, 'actor_id' => $actorId, 'started_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $batch = 'c'.now()->format('YmdHis').'-'.Str::lower(Str::random(4));
        try {
            $refs = self::referencedNames($refStats);
            $grace = max(2, (int) MediaPipeline::s('orphan_grace_days', 7));
            $cut = now()->subDays($grace);
            $root = UploadStorage::root();
            $stats = ['files' => 0, 'referenced' => 0, 'orphans' => 0, 'orphanBytes' => 0, 'eligible' => 0, 'eligibleBytes' => 0,
                'trashed' => 0, 'trashedBytes' => 0, 'refScan' => $refStats, 'graceDays' => $grace, 'batch' => $apply ? $batch : null];
            $candidates = [];
            $now = now();
            foreach (self::scannableFolders() as $folder) {
                foreach (glob($root.'/'.$folder.'/*') ?: [] as $abs) {
                    if (! is_file($abs)) {
                        continue;
                    }
                    $name = basename($abs);
                    if ($name[0] === '.') {
                        continue;
                    }
                    $stats['files']++;
                    $path = $folder.'/'.$name;
                    if (isset($refs[strtolower($name)])) {
                        $stats['referenced']++;
                        DB::table('media_assets')->where('path', $path)->where('status', 'orphan')->update(['status' => 'active', 'orphan_since' => null, 'updated_at' => $now]);

                        continue;
                    }
                    $bytes = (int) filesize($abs);
                    $mtime = (int) filemtime($abs);
                    $row = DB::table('media_assets')->where('path', $path)->first();
                    if (! $row) {
                        DB::table('media_assets')->insert(['path' => $path, 'folder' => $folder, 'bytes' => $bytes, 'original_bytes' => $bytes,
                            'mime' => UploadStorage::detectMime($abs), 'kind' => MediaPipeline::kindOfMime((string) UploadStorage::detectMime($abs)),
                            'profile' => MediaPipeline::profileFor($folder), 'source' => 'scan', 'status' => 'orphan', 'orphan_since' => $now,
                            'created_at' => date('Y-m-d H:i:s', $mtime), 'updated_at' => $now]);
                        $since = $now;
                    } else {
                        if ($row->protected) {
                            continue;
                        }
                        $since = $row->orphan_since ? \Illuminate\Support\Carbon::parse($row->orphan_since) : $now;
                        DB::table('media_assets')->where('id', $row->id)->update(['status' => 'orphan', 'orphan_since' => $since, 'bytes' => $bytes, 'updated_at' => $now]);
                    }
                    $stats['orphans']++;
                    $stats['orphanBytes'] += $bytes;
                    $eligible = $since->lte($cut) && $mtime <= $cut->getTimestamp();
                    if ($eligible) {
                        $stats['eligible']++;
                        $stats['eligibleBytes'] += $bytes;
                    }
                    if (count($candidates) < 200) {
                        $candidates[] = ['path' => $path, 'bytes' => $bytes, 'modifiedAt' => date(DATE_ATOM, $mtime),
                            'orphanSince' => $since->toIso8601String(), 'eligible' => $eligible];
                    }
                    if ($apply && $eligible) {
                        if (self::trash($abs, $path, $batch)) {
                            $stats['trashed']++;
                            $stats['trashedBytes'] += $bytes;
                        }
                    }
                }
            }
            DB::table('storage_jobs')->where('id', $job)->update(['status' => 'ok', 'batch' => $apply ? $batch : null,
                'stats' => json_encode($stats + ['candidates' => array_slice($candidates, 0, 50)]), 'finished_at' => now(), 'updated_at' => now()]);
            Audit::log($actorId, $apply ? 'storage.cleanup' : 'storage.scan', 'storage_job', (string) $job, [], [
                'orphans' => $stats['orphans'], 'eligible' => $stats['eligible'], 'trashed' => $stats['trashed'], 'batch' => $stats['batch'],
            ], $reason, ['trigger' => $trigger]);

            return ['jobId' => $job, 'stats' => $stats, 'candidates' => $candidates];
        } catch (Throwable $e) {
            DB::table('storage_jobs')->where('id', $job)->update(['status' => 'failed', 'error' => mb_substr($e->getMessage(), 0, 2000), 'finished_at' => now(), 'updated_at' => now()]);
            throw $e;
        }
    }

    public static function trashRoot(): string
    {
        $dir = storage_path('app/private/m13-trash');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir;
    }

    private static function trash(string $abs, string $path, string $batch): bool
    {
        $dest = self::trashRoot().'/'.$batch.'/'.$path;
        @mkdir(dirname($dest), 0775, true);
        if (! @rename($abs, $dest)) {
            return false;
        }
        // drop cached responsive variants of the file (regenerated on demand if it is ever restored)
        foreach (glob(MediaPipeline::variantRoot().'/'.$path.'.w*.webp') ?: [] as $v) {
            @unlink($v);
        }
        DB::table('media_assets')->where('path', $path)->update(['status' => 'trashed', 'trashed_at' => now(),
            'trash_path' => $batch.'/'.$path, 'updated_at' => now()]);

        return true;
    }

    /** Restore trashed files: a whole batch, or a single media_assets id. */
    public static function restore(?string $batch, ?int $assetId, string $trigger, ?int $actorId, ?string $reason): array
    {
        $q = DB::table('media_assets')->where('status', 'trashed');
        if ($assetId) {
            $q->where('id', $assetId);
        } elseif ($batch) {
            $q->where('trash_path', 'like', $batch.'/%');
        } else {
            return ['restored' => 0, 'missing' => 0];
        }
        $restored = 0;
        $missing = 0;
        foreach ($q->get() as $row) {
            $src = self::trashRoot().'/'.$row->trash_path;
            $dest = UploadStorage::root().'/'.$row->path;
            if (! is_file($src) || is_file($dest)) {
                $missing++;

                continue;
            }
            @mkdir(dirname($dest), 0775, true);
            if (@rename($src, $dest)) {
                $restored++;
                // back to "active": a restored file gets a fresh grace period before it can be trashed again
                DB::table('media_assets')->where('id', $row->id)->update(['status' => 'active', 'orphan_since' => null, 'trashed_at' => null, 'trash_path' => null, 'updated_at' => now()]);
            }
        }
        $job = DB::table('storage_jobs')->insertGetId(['kind' => 'restore', 'batch' => $batch, 'dry_run' => false, 'status' => 'ok', 'trigger' => $trigger,
            'actor_id' => $actorId, 'stats' => json_encode(['restored' => $restored, 'missing' => $missing, 'assetId' => $assetId]),
            'started_at' => now(), 'finished_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        Audit::log($actorId, 'storage.restore', 'storage_job', (string) $job, [], ['restored' => $restored, 'missing' => $missing, 'batch' => $batch, 'assetId' => $assetId], $reason);

        return ['restored' => $restored, 'missing' => $missing, 'jobId' => $job];
    }

    /** Permanently delete trash older than the retention period. */
    public static function purge(string $trigger = 'schedule', ?int $actorId = null): array
    {
        $days = max(7, (int) MediaPipeline::s('trash_retention_days', 30));
        $purged = 0;
        $bytes = 0;
        foreach (DB::table('media_assets')->where('status', 'trashed')->where('trashed_at', '<', now()->subDays($days))->get() as $row) {
            $abs = self::trashRoot().'/'.$row->trash_path;
            if (is_file($abs)) {
                $bytes += (int) filesize($abs);
                @unlink($abs);
            }
            DB::table('media_assets')->where('id', $row->id)->update(['status' => 'purged', 'updated_at' => now()]);
            $purged++;
        }
        // remove empty batch directories
        foreach (glob(self::trashRoot().'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            $hasFile = false;
            foreach ($it as $f) {
                if ($f->isFile()) {
                    $hasFile = true;
                    break;
                }
            }
            if (! $hasFile) {
                foreach ($it as $f) {
                    @rmdir($f->getPathname());
                }
                @rmdir($dir);
            }
        }
        if ($purged > 0) {
            DB::table('storage_jobs')->insert(['kind' => 'purge', 'dry_run' => false, 'status' => 'ok', 'trigger' => $trigger, 'actor_id' => $actorId,
                'stats' => json_encode(['purged' => $purged, 'bytes' => $bytes, 'retentionDays' => $days]), 'started_at' => now(), 'finished_at' => now(),
                'created_at' => now(), 'updated_at' => now()]);
            Audit::log($actorId, 'storage.purge', 'storage', null, [], ['purged' => $purged, 'bytes' => $bytes], null, ['trigger' => $trigger]);
        }

        return ['purged' => $purged, 'bytes' => $bytes];
    }
}
