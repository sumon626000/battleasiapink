<?php

namespace App\Console\Commands;

use App\Support\M13\Maintenance;
use Illuminate\Console\Command;

/** Module 13 scheduler: log rotation, metrics retention, trash purge, scheduled orphan scan/cleanup, disk alerts. */
class M13StorageMaintain extends Command
{
    protected $signature = 'ba:storage-maintain {--force-scan : run the orphan scan now regardless of the schedule}';

    protected $description = 'Storage housekeeping: rotate logs, prune metrics, purge expired trash, scheduled orphan scan, disk alerts';

    public function handle(): int
    {
        $this->line(json_encode(Maintenance::tick((bool) $this->option('force-scan'))));

        return self::SUCCESS;
    }
}
