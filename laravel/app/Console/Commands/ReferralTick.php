<?php

namespace App\Console\Commands;

use App\Support\M10\ReferralEngine;
use Illuminate\Console\Command;

/** Module 10 — scheduler: evaluate open referral journeys, release matured rewards, expire unclaimed rewards. Idempotent. */
class ReferralTick extends Command
{
    protected $signature = 'ba:referral-tick {--limit=300}';

    protected $description = 'Referral program: qualification checks + reward release (runs every 5 minutes)';

    public function handle(): int
    {
        $s = ReferralEngine::tick(max(1, (int) $this->option('limit')));
        $this->info("evaluated {$s['evaluated']}, processed {$s['processed']}, expired {$s['expired']}");

        return self::SUCCESS;
    }
}
