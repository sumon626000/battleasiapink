<?php

namespace App\Console\Commands;

use App\Models\TwoFactorChallenge;
use App\Support\M16\DataRights;
use Illuminate\Console\Command;

/** Module 16: build pending data exports, expire old export files, prune stale 2FA challenges. Scheduled every minute. */
class M16AccountData extends Command
{
    protected $signature = 'ba:m16-data {--limit=5}';

    protected $description = 'Module 16 — process account data exports and housekeeping';

    public function handle(): int
    {
        $done = DataRights::processExports(max(1, (int) $this->option('limit')));
        $expired = DataRights::expireExports();
        $pruned = TwoFactorChallenge::where('expires_at', '<', now()->subDay())->delete();
        $this->info("m16: exports={$done} expired={$expired} challengesPruned={$pruned}");

        return self::SUCCESS;
    }
}
