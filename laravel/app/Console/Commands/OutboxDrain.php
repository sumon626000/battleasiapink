<?php

namespace App\Console\Commands;

use App\Support\Events;
use Illuminate\Console\Command;

/** Foundation (M00): send due emails from notification_outbox. Scheduled every minute (routes/console.php). */
class OutboxDrain extends Command
{
    protected $signature = 'ba:outbox {--limit= : Max emails this run (default: Settings Hub notifications.batch_size)}';

    protected $description = 'Send queued notification emails from the outbox (retries with backoff, dead-letters after max attempts)';

    public function handle(): int
    {
        $limit = $this->option('limit') !== null ? max(1, (int) $this->option('limit')) : null;
        $stats = Events::drain($limit);
        $this->info(sprintf('outbox: sent=%d retried=%d failed=%d suppressed=%d', $stats['sent'], $stats['retried'], $stats['failed'], $stats['suppressed']));

        return self::SUCCESS;
    }
}
