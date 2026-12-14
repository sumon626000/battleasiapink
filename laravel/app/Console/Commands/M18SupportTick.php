<?php

namespace App\Console\Commands;

use App\Support\M18\Tickets;
use Illuminate\Console\Command;

/** Module 18 scheduler: SLA breach escalation, escalation rules, auto-close, retention purge, orphan uploads, dispute deadlines. Idempotent. */
class M18SupportTick extends Command
{
    protected $signature = 'ba:support-tick';

    protected $description = 'Support desk housekeeping: SLA escalation, auto-close, reopen window, retention, dispute deadlines';

    public function handle(): int
    {
        $stats = Tickets::tick();
        $this->line(json_encode($stats));

        return self::SUCCESS;
    }
}
