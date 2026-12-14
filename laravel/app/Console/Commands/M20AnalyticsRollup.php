<?php

namespace App\Console\Commands;

use App\Support\M20\Rollup;
use Illuminate\Console\Command;

/**
 * Module 20 — analytics rollup. Scheduled: --presence-only every 15 minutes (captures who was online today/yesterday),
 * full run nightly. Idempotent: re-running the same range upserts identical rows.
 */
class M20AnalyticsRollup extends Command
{
    protected $signature = 'ba:analytics-rollup
        {--days= : Recompute this many closed days (default Settings analytics.rollup_days_back)}
        {--from= : First day (YYYY-MM-DD), overrides --days}
        {--to= : Last day (YYYY-MM-DD, default yesterday)}
        {--backfill= : Also backfill active-user days from sign-ins / sessions / match joins for N days}
        {--presence-only : Only capture today\'s online players into analytics_user_days}';

    protected $description = 'Module 20: capture active players and roll up analytics_daily (real data only)';

    public function handle(): int
    {
        $p = Rollup::capturePresence();
        $this->line("presence: {$p} new active-day rows");
        if ($this->option('presence-only')) {
            return self::SUCCESS;
        }
        if ($b = (int) $this->option('backfill')) {
            $this->line('backfill: '.Rollup::backfillActivity(min(730, $b)).' new active-day rows');
        }
        foreach (['from', 'to'] as $o) {
            if ($this->option($o) && ! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $this->option($o))) {
                $this->error("--{$o} must be YYYY-MM-DD");

                return self::FAILURE;
            }
        }
        $res = Rollup::rollDays($this->option('days') !== null ? (int) $this->option('days') : null, $this->option('from') ?: null, $this->option('to') ?: null);
        $this->info("rollup {$res['from']} .. {$res['to']}: {$res['rows']} rows upserted");

        return self::SUCCESS;
    }
}
