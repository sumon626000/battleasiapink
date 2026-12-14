<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\M19\BackupAdminController;
use App\Support\M19\Backup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Module 19: database + files backup.
 *   php artisan ba:backup                 # run now (db + files per Settings Hub)
 *   php artisan ba:backup --db-only       # database only
 *   php artisan ba:backup --scheduled     # what the scheduler calls every 15 min: runs only when due or requested from the admin UI
 *   php artisan ba:backup --prune         # apply retention only
 */
class M19Backup extends Command
{
    protected $signature = 'ba:backup
        {--scheduled : Run only if a scheduled slot is due or an admin queued a backup}
        {--db-only : Skip the uploads/private files archive}
        {--files-only : Skip the database dump}
        {--encrypt : Force encryption on}
        {--no-encrypt : Force encryption off}
        {--php-dump : Use the PHP exporter even if mysqldump/pg_dump is available}
        {--note= : Note stored with the backup}
        {--prune : Only apply the retention policy}';

    protected $description = 'Back up the database (mysqldump / pg_dump / PHP exporter) and uploads+private storage, with checksums and retention';

    public function handle(): int
    {
        if ($this->option('prune')) {
            $this->info('retention: deleted '.Backup::prune().' backup(s)');

            return self::SUCCESS;
        }
        $opt = ['trigger' => 'cli', 'note' => $this->option('note')];
        if ($this->option('scheduled')) {
            $queued = Cache::get(BackupAdminController::QUEUE_KEY);
            if (is_array($queued)) {
                Cache::forget(BackupAdminController::QUEUE_KEY);
                $opt = ['trigger' => 'manual', 'actorId' => $queued['actorId'] ?? null, 'note' => $queued['note'] ?? 'Queued from admin', 'files' => $queued['files'] ?? null];
            } elseif (Backup::isDue()) {
                $opt['trigger'] = 'schedule';
            } else {
                $this->line('backup: not due');

                return self::SUCCESS;
            }
        }
        if ($this->option('db-only')) {
            $opt['files'] = false;
        }
        if ($this->option('files-only')) {
            $opt['db'] = false;
            $opt['files'] = true;
        }
        if ($this->option('encrypt')) {
            $opt['encrypt'] = true;
        }
        if ($this->option('no-encrypt')) {
            $opt['encrypt'] = false;
        }
        if ($this->option('php-dump')) {
            $opt['driver'] = 'php';
        }
        try {
            $row = Backup::run($opt);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        if ($row->status !== 'ok') {
            $this->error('backup failed: '.$row->error);

            return self::FAILURE;
        }
        $this->info(sprintf('backup ok: %s (%s, %s, %.1f MB, %d ms)', $row->uuid, $row->folder, $row->driver ?: 'files', $row->total_bytes / 1048576, $row->duration_ms));
        foreach ((array) json_decode((string) $row->files, true) as $f) {
            $this->line(sprintf('  %-22s %10d bytes  sha256 %s', $f['name'], $f['size'], $f['sha256']));
        }

        return self::SUCCESS;
    }
}
