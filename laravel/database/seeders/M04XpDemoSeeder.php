<?php

namespace Database\Seeders;

use App\Support\Xp;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * DEMO ONLY (SEED_DEMO=true). Module 04: back-dated XP histories for the demo players
 * (`demo-player-*@battleasia.demo`, from DemoPlayersSeeder) so the XP leaderboard, level badges and
 * history screens have data. Rows are `is_demo = true` with `DEMO-xp-` idempotency keys: re-running is a no-op.
 * Inserted directly (no caps, no notifications). Never touches real users.
 *
 *   SEED_DEMO=true php artisan db:seed --class=M04XpDemoSeeder
 *   php artisan ba:xp-backfill --demo-clean      (cleanup: deletes ONLY demo XP rows)
 */
class M04XpDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! filter_var(env('SEED_DEMO', getenv('SEED_DEMO') ?: false), FILTER_VALIDATE_BOOLEAN)) {
            $this->command?->warn('M04XpDemoSeeder skipped (set SEED_DEMO=true).');

            return;
        }
        $users = DB::table('users')->where('email', 'like', 'demo-player-%@'.DemoPlayersSeeder::EMAIL_DOMAIN)->orderBy('id')->pluck('id');
        if ($users->isEmpty()) {
            $this->command?->warn('No demo players found — run DemoPlayersSeeder first.');

            return;
        }
        $plan = [
            ['match_join', 10], ['kill', 5], ['match_win', 50], ['mission_complete', 20], ['streak_day', 10], ['post_create', 5],
        ];
        $inserted = 0;
        foreach ($users as $i => $uid) {
            mt_srand(4040 + (int) $uid);
            $days = 6 + ($i * 7) % 60;            // spread players across ranks
            $n = 0;
            for ($d = $days; $d >= 1; $d--) {
                $events = mt_rand(1, 4 + intdiv($i, 4));
                for ($e = 0; $e < $events; $e++) {
                    [$src, $base] = $plan[mt_rand(0, count($plan) - 1)];
                    $units = $src === 'kill' ? mt_rand(1, 8) : 1;
                    $key = "DEMO-xp-{$uid}-{$n}";
                    $n++;
                    $inserted += DB::table('xp_events')->insertOrIgnore([
                        'user_id' => $uid, 'amount' => $base * $units, 'reason' => $src, 'source' => $src,
                        'idempotency_key' => $key, 'is_demo' => true,
                        'meta' => json_encode(['demo' => true] + ($src === 'kill' ? ['kills' => $units, 'units' => $units] : [])),
                        'created_at' => now()->subDays($d)->subMinutes(mt_rand(0, 600)),
                    ]);
                }
            }
            $total = Xp::total((int) $uid);
            $level = Xp::levelForXp($total);
            $existing = DB::table('user_levels')->where('user_id', $uid)->first();
            $level = max($level, (int) ($existing->level ?? 1));
            DB::table('user_levels')->updateOrInsert(['user_id' => $uid], [
                'xp_total' => $total, 'level' => $level, 'highest_level' => max($level, (int) ($existing->highest_level ?? 1)),
                'rank_key' => Xp::rankFor($level)['key'], 'updated_at' => now(), 'created_at' => $existing->created_at ?? now(),
            ]);
        }
        $this->command?->info("M04 demo XP: {$inserted} events for {$users->count()} demo players.");
    }
}
