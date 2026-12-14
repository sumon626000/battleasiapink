<?php

namespace App\Console\Commands;

use App\Support\M17\Cms;
use App\Support\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Module 17 — publish due CMS schedules, close banner windows, prune old search logs. Idempotent; scheduled every minute. */
class M17CmsTick extends Command
{
    protected $signature = 'ba:cms-tick';

    protected $description = 'M17: publish scheduled CMS content, end banner windows, prune search logs';

    public function handle(): int
    {
        $res = Cms::tick();
        $pruned = 0;
        if (Schema::hasTable('search_queries') && now()->minute % 30 === 0) {
            $pruned = DB::table('search_queries')->where('created_at', '<', now()->subDays((int) Settings::get('search.retention_days', 90)))->limit(5000)->delete();
        }
        $this->info("published={$res['published']} unpublished={$res['unpublished']} pruned={$pruned}");

        return self::SUCCESS;
    }
}
