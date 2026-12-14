<?php

namespace App\Console\Commands;

use App\Support\M13\MediaOptimizer;
use Illuminate\Console\Command;

/** Module 13: backed-up, reversible in-place optimisation of existing uploads (same URL + format). Dry run by default. */
class M13MediaOptimize extends Command
{
    protected $signature = 'ba:media-optimize {--apply : actually re-compress (originals are backed up first)} {--folder= : only this uploads folder} {--limit=500} {--restore= : put back the originals of a batch}';

    protected $description = 'Re-compress oversized legacy uploads in place with a backup (dry run unless --apply); --restore=<batch> reverts';

    public function handle(): int
    {
        if ($batch = $this->option('restore')) {
            $this->info(json_encode(MediaOptimizer::restore((string) $batch, 'cli', null, 'cli restore')));

            return self::SUCCESS;
        }
        $r = MediaOptimizer::run((bool) $this->option('apply'), $this->option('folder') ?: null, max(1, (int) $this->option('limit')), 'cli', null, 'cli');
        $this->info(json_encode($r['stats']));
        foreach (array_slice($r['items'], 0, 40) as $i) {
            $this->line(sprintf('  %-60s %s %8d → %s', $i['path'], $i['format'], $i['before'], $i['after'] ?? ($i['result'] ?? 'candidate')));
        }

        return self::SUCCESS;
    }
}
