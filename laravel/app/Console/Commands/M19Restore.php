<?php

namespace App\Console\Commands;

use App\Support\Audit;
use App\Support\M19\Backup;
use App\Support\M19\BackupCrypto;
use App\Support\M19\DbDump;
use App\Support\M19\Maintenance;
use App\Support\M19\TarArchive;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Module 19: guarded restore (CLI only — never from the admin UI). See progress/M19-health-backup.md "Restore runbook".
 *
 *   # rehearsal into a scratch database (no maintenance needed):
 *   php artisan ba:restore latest --confirm --database=battleasia_scratch --create-database
 *   # live restore (requires `php artisan down` or an active M19 "full" maintenance window):
 *   php artisan ba:restore <uuid> --confirm [--with-files]
 */
class M19Restore extends Command
{
    protected $signature = 'ba:restore
        {backup : Backup uuid (or its first 8 chars), numeric id, or "latest"}
        {--confirm : Required. You will also be asked to type RESTORE <database>}
        {--typed= : Non-interactive: the confirmation text (must equal "RESTORE <database>")}
        {--database= : Restore into this database instead of the live one (rehearsal / scratch)}
        {--create-database : Create the --database if it does not exist}
        {--with-files : Also restore uploads/private files}
        {--files-only : Restore only files}
        {--files-to= : Extract files here instead of storage/app (rehearsal)}
        {--skip-safety-backup : Do not take a database backup of the live DB before overwriting it}';

    protected $description = 'Restore a backup made by ba:backup (guarded: maintenance mode + typed confirmation; checksums verified first)';

    public function handle(): int
    {
        $t0 = microtime(true);
        if (! $this->option('confirm')) {
            $this->error('Refusing to run without --confirm. Read the restore runbook first.');

            return self::FAILURE;
        }
        $row = $this->findBackup((string) $this->argument('backup'));
        if (! $row) {
            $this->error('Backup not found (or not in status ok).');

            return self::FAILURE;
        }
        $live = DB::connection();
        $liveDb = (string) $live->getDatabaseName();
        $targetDb = (string) ($this->option('database') ?: $liveDb);
        $isLive = $targetDb === $liveDb;
        $restoreDb = ! $this->option('files-only');
        $restoreFiles = $this->option('with-files') || $this->option('files-only');
        $filesTo = $this->option('files-to') ? (string) $this->option('files-to') : storage_path('app');
        $filesLive = ! $this->option('files-to');

        $m19Lock = false;
        if ($isLive && $restoreDb || $filesLive && $restoreFiles) {
            $m = Maintenance::state();
            $m19Lock = ! app()->isDownForMaintenance();
            if (! app()->isDownForMaintenance() && ! ($m['active'] && $m['mode'] === 'full')) {
                $this->error('The site must be in maintenance first: `php artisan down --retry=60` (or start a FULL maintenance window in admin).');

                return self::FAILURE;
            }
        }

        $this->line(sprintf('Backup  : %s (%s) taken %s, driver %s, %s', $row->uuid, $row->folder, $row->finished_at, $row->driver ?: '-', $row->encrypted ? 'encrypted' : 'plain'));
        $this->line(sprintf('Target  : database "%s"%s%s', $targetDb, $isLive ? ' (LIVE)' : ' (scratch)', $restoreFiles ? ', files -> '.$filesTo : ''));
        $this->line('Verifying checksums and archives…');
        $v = Backup::verify($row);
        if (! $v['ok']) {
            $this->error('Verification failed: '.implode('; ', $v['problems']));

            return self::FAILURE;
        }
        $expected = 'RESTORE '.$targetDb;
        $typed = $this->option('typed') !== null ? (string) $this->option('typed') : (string) $this->ask('Type "'.$expected.'" to continue');
        if (trim($typed) !== $expected) {
            $this->error('Confirmation text did not match. Nothing was changed.');

            return self::FAILURE;
        }

        $safety = null;
        if ($isLive && $restoreDb && ! $this->option('skip-safety-backup')) {
            $this->line('Taking a safety backup of the current database…');
            $s = Backup::run(['trigger' => 'pre_restore', 'files' => false, 'note' => 'Safety backup before restoring '.$row->uuid, 'prune' => false]);
            if ($s->status !== 'ok') {
                $this->error('Safety backup failed: '.$s->error.' — aborting. Use --skip-safety-backup only if you already have a copy.');

                return self::FAILURE;
            }
            $safety = $s->uuid;
            $this->info('Safety backup: '.$safety);
        }

        $detail = [];
        $status = 'ok';
        $tmpFiles = [];
        try {
            if ($restoreDb) {
                $dbFile = $this->plainFile($row, 'db', $tmpFiles);
                $conn = $live->getName();
                if (! $isLive) {
                    $cfg = $live->getConfig();
                    if ($this->option('create-database')) {
                        $this->createDatabase($targetDb);
                    }
                    config(['database.connections.m19_restore' => array_merge($cfg, ['database' => $targetDb])]);
                    DB::purge('m19_restore');
                    $conn = 'm19_restore';
                }
                $this->line('Restoring database…');
                $res = DbDump::restore($dbFile, (string) $row->driver, $conn);
                $detail[] = 'db via '.$res['method'];
                $tables = count(DbDump::tables($conn));
                $detail[] = $tables.' tables';
                $this->info('Database restored ('.$res['method'].', '.$tables.' tables).');
            }
            if ($restoreFiles) {
                $f = $this->plainFile($row, 'files', $tmpFiles);
                $this->line('Extracting files…');
                $n = TarArchive::extract($f, $filesTo);
                $detail[] = $n.' files';
                $this->info("Files restored: {$n}.");
            }
        } catch (Throwable $e) {
            $status = 'failed';
            $detail[] = 'error: '.$e->getMessage();
            $this->error('Restore failed: '.$e->getMessage());
            if ($safety) {
                $this->warn('Roll back with: php artisan ba:restore '.$safety.' --confirm');
            }
        } finally {
            foreach ($tmpFiles as $t) {
                @unlink($t);
            }
        }

        DB::purge(DB::getDefaultConnection());
        Maintenance::forget();
        if ($isLive && $restoreDb && $m19Lock && (Maintenance::state()['mode'] ?? null) !== 'full') {
            // The restored DB does not contain the maintenance window that guarded this restore: keep the site closed.
            DB::table('maintenance_windows')->insert([
                'title' => 'Post-restore lock — end it in Admin → Maintenance after checks', 'mode' => 'full', 'modules' => '[]', 'messages' => '{}',
                'allow_ips' => '[]', 'starts_at' => now()->subSecond(), 'ends_at' => null, 'announce' => false, 'is_demo' => false,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            Maintenance::forget();
            $this->warn('A FULL maintenance window was re-created (the restored data did not contain it). End it in Admin → Maintenance when ready.');
        }
        if ($isLive && $restoreDb && $status === 'ok') {
            $added = $this->reindexBackups();
            if ($added) {
                $detail[] = "re-listed {$added} newer backup(s)";
            }
        }
        $operator = (string) (get_current_user() ?: 'cli');
        DB::table('system_restores')->insert([
            'backup_id' => $row->id, 'backup_uuid' => $row->uuid, 'status' => $status, 'target' => trim(($restoreDb ? $targetDb : '').($restoreFiles ? ($restoreDb ? ' + ' : '').'files:'.($filesLive ? 'storage/app' : 'custom dir') : '')),
            'restored_db' => $restoreDb && $status === 'ok', 'restored_files' => $restoreFiles && $status === 'ok', 'safety_backup_uuid' => $safety,
            'operator' => mb_substr($operator, 0, 120), 'duration_ms' => (int) round((microtime(true) - $t0) * 1000),
            'detail' => mb_substr(implode('; ', $detail), 0, 1000), 'is_demo' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Audit::log(null, $status === 'ok' ? 'system.restore.completed' : 'system.restore.failed', 'system_backup', $row->uuid, [],
            ['target' => $targetDb, 'live' => $isLive, 'db' => $restoreDb, 'files' => $restoreFiles, 'safety' => $safety], 'CLI ba:restore', ['operator' => $operator]);
        if ($status === 'ok' && (($isLive && $restoreDb) || ($filesLive && $restoreFiles))) {
            $this->warn('Next: php artisan cache:clear && php artisan up — then reconcile payments/orders made after '.$row->finished_at.' (see runbook).');
        }

        return $status === 'ok' ? self::SUCCESS : self::FAILURE;
    }

    private function findBackup(string $key): ?object
    {
        $q = DB::table('system_backups')->where('status', 'ok')->where('is_demo', false);
        if ($key === 'latest') {
            $row = $q->where('trigger', '!=', 'pre_restore')->orderByDesc('finished_at')->first();

            return $row ? $this->withManifestFiles($row) : null;
        }
        if (ctype_digit($key)) {
            $row = $q->where('id', (int) $key)->first();

            return $row ? $this->withManifestFiles($row) : null;
        }

        $row = strlen($key) >= 8 ? $q->where('uuid', 'like', str_replace(['%', '_'], '', $key).'%')->orderByDesc('id')->first() : null;

        return $row ? $this->withManifestFiles($row) : null;
    }

    /** A row captured inside its own dump has no file list: take it from manifest.json. */
    private function withManifestFiles(object $row): object
    {
        if (json_decode((string) $row->files, true)) {
            return $row;
        }
        $dir = Backup::folderPath($row);
        $m = $dir && is_file($dir.'/manifest.json') ? json_decode((string) file_get_contents($dir.'/manifest.json'), true) : null;
        if (is_array($m) && ($m['uuid'] ?? null) === $row->uuid && ! empty($m['files'])) {
            $row->files = json_encode($m['files']);
            $row->encrypted = (bool) ($m['encrypted'] ?? false);
            $row->driver = $m['dumpDriver'] ?? $row->driver;
            $row->finished_at = $row->finished_at ?: ($m['finishedAt'] ?? $m['createdAt'] ?? $row->started_at);
        }

        return $row;
    }

    /** Path of the (decrypted if needed) archive of $kind. */
    private function plainFile(object $row, string $kind, array &$tmp): string
    {
        foreach ((array) json_decode((string) $row->files, true) as $f) {
            if (($f['kind'] ?? '') !== $kind) {
                continue;
            }
            $p = Backup::filePath($row, (string) $f['name']);
            if (! $p) {
                break;
            }
            if (str_ends_with($p, '.enc')) {
                if (! BackupCrypto::available()) {
                    throw new \RuntimeException('Backup is encrypted but APP_KEY/openssl is not available');
                }
                $out = substr($p, 0, -4).'.restore-tmp';
                BackupCrypto::decryptFile($p, $out);
                $tmp[] = $out;

                return $out;
            }

            return $p;
        }
        throw new \RuntimeException("This backup has no {$kind} archive");
    }

    private function createDatabase(string $name): void
    {
        if (! preg_match('/^[A-Za-z0-9_]{1,63}$/', $name)) {
            throw new \RuntimeException('Invalid database name');
        }
        $db = DB::connection();
        if ($db->getDriverName() === 'pgsql') {
            if (! $db->selectOne('select 1 as x from pg_database where datname = ?', [$name])) {
                $db->statement('CREATE DATABASE "'.$name.'"');
            }
        } else {
            $db->statement('CREATE DATABASE IF NOT EXISTS `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        }
    }

    /** After a live restore, backups made later than the restored point are missing from the table: re-list them from their manifests. */
    private function reindexBackups(): int
    {
        $added = 0;
        try {
            foreach (glob(Backup::dir().'/*/manifest.json') ?: [] as $mf) {
                $m = json_decode((string) file_get_contents($mf), true);
                if (! is_array($m) || empty($m['uuid'])) {
                    continue;
                }
                $existing = DB::table('system_backups')->where('uuid', $m['uuid'])->first();
                if ($existing) {
                    // e.g. the restored backup itself was still "running" when its own dump was taken.
                    if (! in_array($existing->status, ['ok', 'deleted'], true)) {
                        DB::table('system_backups')->where('id', $existing->id)->update([
                            'status' => 'ok', 'files' => json_encode($m['files'] ?? []), 'total_bytes' => (int) collect($m['files'] ?? [])->sum('size'),
                            'finished_at' => $m['finishedAt'] ?? now(), 'driver' => $m['dumpDriver'] ?? $existing->driver, 'error' => null, 'updated_at' => now(),
                        ]);
                        $added++;
                    }
                    continue;
                }
                DB::table('system_backups')->insert([
                    'uuid' => $m['uuid'], 'folder' => basename(dirname($mf)), 'status' => 'ok', 'trigger' => (string) ($m['trigger'] ?? 'cli'), 'driver' => $m['dumpDriver'] ?? null,
                    'db_connection' => $m['dbDriver'] ?? null, 'include_files' => collect($m['files'] ?? [])->contains('kind', 'files'),
                    'encrypted' => (bool) ($m['encrypted'] ?? false), 'pinned' => false, 'files' => json_encode($m['files'] ?? []),
                    'total_bytes' => (int) collect($m['files'] ?? [])->sum('size'), 'started_at' => $m['createdAt'] ?? now(), 'finished_at' => $m['finishedAt'] ?? now(),
                    'note' => mb_substr((string) ($m['note'] ?? 'Re-listed after restore'), 0, 191), 'is_demo' => false, 'created_at' => $m['createdAt'] ?? now(), 'updated_at' => now(),
                ]);
                $added++;
            }
        } catch (Throwable) {
        }

        return $added;
    }
}
