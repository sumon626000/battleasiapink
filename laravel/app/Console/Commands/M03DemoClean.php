<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Modules 03 + 05: delete ONLY demo rows created by M03MissionsDemoSeeder (is_demo = true / `DEMO-` fraud holds).
 * Real users' claims, coupons, tickets, spins, ledger and audit rows are never touched.
 */
class M03DemoClean extends Command
{
    protected $signature = 'ba:m03-demo-clean {--force : Do not ask for confirmation}';

    protected $description = 'Delete demo missions, mission claims, coupons, tickets and spin history (is_demo rows only)';

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('Delete all M03/M05 demo rows?')) {
            return self::FAILURE;
        }
        $demoMissions = DB::table('engagement_missions')->where('is_demo', true)->pluck('id');
        $out = [];
        DB::transaction(function () use ($demoMissions, &$out) {
            $out['mission_claims'] = DB::table('mission_claims')->where('is_demo', true)->delete();
            if ($demoMissions->isNotEmpty() && DB::table('mission_claims')->whereIn('mission_id', $demoMissions)->exists()) {
                // real players claimed a demo mission: keep the mission (deactivate) so their history stays valid
                DB::table('engagement_missions')->whereIn('id', $demoMissions)->update(['active' => false, 'updated_at' => now()]);
                $out['engagement_missions (deactivated, real claims exist)'] = $demoMissions->count();
            } else {
                DB::table('user_engagement_progress')->whereIn('mission_id', $demoMissions)->delete();
                $out['engagement_missions'] = DB::table('engagement_missions')->whereIn('id', $demoMissions)->delete();
            }
            $out['fraud_holds'] = DB::table('fraud_holds')->where('kind', 'mission_claim')->where('reason', 'like', 'DEMO-%')->delete();
            $out['engagement_reward_grants'] = DB::table('engagement_reward_grants')->where('is_demo', true)->delete();
            $out['user_coupons'] = DB::table('user_coupons')->where('is_demo', true)->delete();
            $out['user_tickets'] = DB::table('user_tickets')->where('is_demo', true)->delete();
            $out['spin_results'] = DB::table('spin_results')->where('is_demo', true)->delete();
            $out['user_spin_queue'] = DB::table('user_spin_queue')->where('is_demo', true)->delete();
            $out['spin_segments'] = DB::table('spin_segments')->where('is_demo', true)->delete();
        });
        foreach ($out as $k => $n) {
            $this->line(str_pad($k, 52).$n);
        }

        return self::SUCCESS;
    }
}
