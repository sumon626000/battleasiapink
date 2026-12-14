<?php

namespace App\Console\Commands;

use App\Models\SpinResult;
use App\Models\User;
use App\Support\M05\Spin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Module 05 — fairness check: N server picks vs configured weights.
 *   php artisan ba:m05-spin-sim --n=2000                 (Spin::pick only, writes nothing)
 *   php artisan ba:m05-spin-sim --n=2000 --play=<user>   (full Spin::play path inside a transaction that is ROLLED BACK:
 *                                                          queue, result, rewards, ledger, audit rows are all discarded)
 */
class M05SpinSimulate extends Command
{
    protected $signature = 'ba:m05-spin-sim {--n=2000} {--play= : user id/username for the full play path (rolled back)}';

    protected $description = 'Simulate spin picks and compare the landing distribution with the configured weights';

    public function handle(): int
    {
        $n = max(1, min(100000, (int) $this->option('n')));
        $wheel = Spin::wheel()->values();
        $total = (int) $wheel->sum('weight');
        if ($total <= 0) {
            $this->error('No active weighted segments');

            return self::FAILURE;
        }
        $hits = array_fill_keys($wheel->pluck('id')->all(), 0);
        $mode = 'pick';
        if ($who = $this->option('play')) {
            $u = ctype_digit((string) $who) ? User::find((int) $who) : User::where('username', $who)->first();
            if (! $u) {
                $this->error('User not found');

                return self::FAILURE;
            }
            $mode = 'play (rolled back)';
            DB::beginTransaction();
            try {
                for ($i = 0; $i < $n; $i++) {
                    Spin::enqueue((int) $u->id, 'admin', 'sim', null, true);
                    $r = Spin::play($u, "sim-{$i}-".bin2hex(random_bytes(4)), '127.0.0.1', 'sim');
                    $hits[(int) $r['segmentId']] = ($hits[(int) $r['segmentId']] ?? 0) + 1;
                }
                $this->line('rows written inside the test transaction: '.SpinResult::where('user_id', $u->id)->where('ip', '127.0.0.1')->where('device_hash', 'sim')->count());
            } finally {
                DB::rollBack();
            }
            $this->line('after rollback: '.SpinResult::where('user_id', $u->id)->where('device_hash', 'sim')->count().' sim rows remain');
        } else {
            $list = $wheel->all();
            for ($i = 0; $i < $n; $i++) {
                $s = Spin::pick($list);
                $hits[$s->id]++;
            }
        }
        $rows = [];
        $chi = 0.0;
        foreach ($wheel as $s) {
            $exp = $n * $s->weight / $total;
            $got = $hits[$s->id] ?? 0;
            $chi += $exp > 0 ? (($got - $exp) ** 2) / $exp : 0;
            $rows[] = [$s->label, $s->weight, round($s->weight * 100 / $total, 2).'%', $got, round($got * 100 / $n, 2).'%', round($exp, 1)];
        }
        $this->info("Mode: {$mode}, spins: {$n}");
        $this->table(['Segment', 'Weight', 'Configured', 'Hits', 'Actual', 'Expected hits'], $rows);
        $df = max(1, count($rows) - 1);
        $this->line(sprintf('chi-square = %.2f (df=%d; 95%% critical ≈ %.2f)', $chi, $df, [1 => 3.84, 2 => 5.99, 3 => 7.81, 4 => 9.49, 5 => 11.07, 6 => 12.59, 7 => 14.07, 8 => 15.51, 9 => 16.92, 10 => 18.31][$df] ?? 0));

        return self::SUCCESS;
    }
}
