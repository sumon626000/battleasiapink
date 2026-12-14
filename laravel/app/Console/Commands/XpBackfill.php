<?php

namespace App\Console\Commands;

use App\Models\UserLevel;
use App\Support\Xp;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Module 04. Idempotent: imports legacy `user_engagement_state.xp` into `xp_events` (once per user, keyed) and
 * creates/refreshes `user_levels` from the ledger. Levels never go down. Safe to re-run any time.
 *   php artisan ba:xp-backfill            (all users with legacy XP or XP events)
 *   php artisan ba:xp-backfill --demo-clean   (delete ONLY demo XP rows, then rebuild those users' level rows)
 */
class XpBackfill extends Command
{
    protected $signature = 'ba:xp-backfill {--demo-clean : Delete demo XP events (is_demo / DEMO- keys) and rebuild affected users}';

    protected $description = 'Backfill legacy Earn XP into the XP ledger and (re)build user_levels';

    public function handle(): int
    {
        if ($this->option('demo-clean')) {
            $ids = DB::table('xp_events')->where(fn ($q) => $q->where('is_demo', true)->orWhere('idempotency_key', 'like', 'DEMO-%'))->distinct()->pluck('user_id');
            $n = DB::table('xp_events')->where(fn ($q) => $q->where('is_demo', true)->orWhere('idempotency_key', 'like', 'DEMO-%'))->delete();
            // Demo-only rebuild: drop and recompute those users' level rows (no real user is touched: only users that had demo rows,
            // and their non-demo XP is preserved in the ledger and re-summed).
            UserLevel::whereIn('user_id', $ids)->delete();
            foreach ($ids as $id) {
                Xp::summary((int) $id);
            }
            $this->info("Deleted {$n} demo XP events; rebuilt ".count($ids).' level rows.');

            return self::SUCCESS;
        }

        $ids = DB::table('user_engagement_state')->where('xp', '>', 0)->pluck('user_id')
            ->merge(DB::table('xp_events')->distinct()->pluck('user_id'))->unique()->values();
        $imported = 0;
        foreach ($ids as $id) {
            $imported += Xp::backfillLegacy((int) $id);
            // Re-sum the ledger into the materialised row (never lowers level).
            DB::transaction(function () use ($id) {
                $row = UserLevel::where('user_id', $id)->lockForUpdate()->first();
                if ($row) {
                    $row->xp_total = Xp::total((int) $id);
                    $row->save();
                }
            });
            Xp::summary((int) $id);
        }
        $this->info("Users processed: {$ids->count()}; legacy XP imported: {$imported}.");

        return self::SUCCESS;
    }
}
