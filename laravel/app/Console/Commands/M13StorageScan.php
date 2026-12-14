<?php

namespace App\Console\Commands;

use App\Support\M13\OrphanScanner;
use Illuminate\Console\Command;

/** Module 13: orphan scan (dry run by default), cleanup to recoverable trash, restore. */
class M13StorageScan extends Command
{
    protected $signature = 'ba:storage-scan {--apply : move eligible orphans to the trash} {--restore= : restore a cleanup batch} {--id= : restore one media_assets id} {--purge : delete trash past retention}';

    protected $description = 'Find unreferenced uploads (dry run), move eligible ones to the recoverable trash, or restore them';

    public function handle(): int
    {
        if ($this->option('restore') || $this->option('id')) {
            $r = OrphanScanner::restore($this->option('restore') ?: null, $this->option('id') ? (int) $this->option('id') : null, 'cli', null, 'cli restore');
            $this->info(json_encode($r));

            return self::SUCCESS;
        }
        if ($this->option('purge')) {
            $this->info(json_encode(OrphanScanner::purge('cli')));

            return self::SUCCESS;
        }
        $r = OrphanScanner::run((bool) $this->option('apply'), 'cli', null, 'cli');
        $this->info(json_encode($r['stats']));
        foreach (array_slice($r['candidates'], 0, 30) as $c) {
            $this->line(sprintf('  %-60s %8d B  since %s  %s', $c['path'], $c['bytes'], $c['orphanSince'], $c['eligible'] ? 'ELIGIBLE' : 'grace'));
        }

        return self::SUCCESS;
    }
}
