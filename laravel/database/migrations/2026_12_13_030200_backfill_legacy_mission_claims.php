<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Module 03 — before the upgrade a claimed mission was only `user_engagement_progress.status = 'claimed'` (paid via
 * the old endpoint). Record those as credited claims so the new engine never pays them a second time.
 * Idempotent (unique user+mission+period+seq). Data only; no schema change.
 */
return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        DB::table('user_engagement_progress as p')
            ->join('engagement_missions as m', 'm.id', '=', 'p.mission_id')
            ->where('p.status', 'claimed')
            ->select('p.id', 'p.user_id', 'p.mission_id', 'p.period_key', 'p.updated_at', 'm.reward_bac')
            ->orderBy('p.id')
            ->chunk(500, function ($rows) use ($now) {
                foreach ($rows as $r) {
                    DB::table('mission_claims')->insertOrIgnore([
                        'user_id' => $r->user_id, 'mission_id' => $r->mission_id, 'progress_id' => $r->id,
                        'period_key' => $r->period_key ?: 'all', 'seq' => 1, 'status' => 'credited',
                        'rewards' => json_encode((float) $r->reward_bac > 0 ? [['type' => 'bac', 'amount' => round((float) $r->reward_bac, 2)]] : []),
                        'granted' => json_encode([['legacy' => true]]),
                        'idempotency_key' => 'legacy-progress:'.$r->id,
                        'credited_at' => $r->updated_at ?? $now, 'created_at' => $r->updated_at ?? $now, 'updated_at' => $now,
                    ]);
                }
            });
    }

    public function down(): void
    {
        DB::table('mission_claims')->where('idempotency_key', 'like', 'legacy-progress:%')->delete();
    }
};
