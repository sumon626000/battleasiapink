<?php

namespace App\Console\Commands;

use App\Support\M20\Risk;
use Illuminate\Console\Command;

/** Module 20 — recompute stored risk scores for every user with a signal (scheduled every 30 minutes). */
class M20FraudScore extends Command
{
    protected $signature = 'ba:fraud-score {--user= : Score one user and print the explanation}';

    protected $description = 'Module 20: recompute fraud risk scores (ranking only — never bans)';

    public function handle(): int
    {
        if ($u = $this->option('user')) {
            $r = Risk::store((int) $u);
            $this->info("user {$u}: score {$r['score']} ({$r['level']})".($r['ipOnly'] ? ' [IP-only, capped]' : ''));
            foreach ($r['signals'] as $s) {
                $this->line("  +{$s['points']}  {$s['label']} [{$s['module']}] — {$s['detail']}");
            }

            return self::SUCCESS;
        }
        $res = Risk::recomputeAll();
        $this->info("scored {$res['scored']} users, {$res['flagged']} at watch level or above");

        return self::SUCCESS;
    }
}
