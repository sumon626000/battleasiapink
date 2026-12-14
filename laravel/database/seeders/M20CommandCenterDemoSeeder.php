<?php

namespace Database\Seeders;

use App\Support\M20\Cases;
use App\Support\M20\Risk;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * DEMO ONLY (SEED_DEMO=true). Module 20: activity days for the demo players (so DAU/retention charts have a demo
 * layer that the "include demo" toggle switches on), three fraud cases in different states with history, and stored
 * risk scores for the demo players. Every row is flagged (is_demo / demo users / reason prefix DEMO-).
 * Idempotent: re-running replaces the previous demo rows. Cleanup: clean() / `php artisan ba:m20-demo-clean`.
 */
class M20CommandCenterDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! filter_var(env('SEED_DEMO', getenv('SEED_DEMO') ?: false), FILTER_VALIDATE_BOOLEAN)) {
            $this->command?->warn('M20CommandCenterDemoSeeder skipped (set SEED_DEMO=true).');

            return;
        }
        $ids = DB::table('users')->where('email', 'like', 'demo-player-%@'.DemoPlayersSeeder::EMAIL_DOMAIN)->orderBy('email')->pluck('id', 'email');
        if ($ids->isEmpty()) {
            $this->command?->warn('No demo players found — run DemoPlayersSeeder first.');

            return;
        }
        self::clean();
        $users = $ids->values()->all();

        // ---- activity days: deterministic pattern over 70 days, decaying engagement per player
        $rows = [];
        $today = \App\Support\M20\Time::today();
        foreach ($users as $i => $uid) {
            $loyal = 1 + ($i % 5); // 1..5: higher = plays more often
            for ($d = 0; $d < 70; $d++) {
                if ((($d * 7 + $i * 3) % 10) < 2 * $loyal - ($d > 40 ? 1 : 0)) {
                    $rows[] = ['day' => $today->subDays($d)->toDateString(), 'user_id' => $uid, 'client' => $i % 3 === 0 ? 'app' : 'web'];
                }
            }
        }
        foreach (array_chunk($rows, 500) as $c) {
            DB::table('analytics_user_days')->insertOrIgnore($c);
        }

        // ---- fraud cases (demo)
        $admin = DB::table('users')->where('role_type', 'admin')->orderBy('id')->value('id');
        $cases = [
            [3, 'DEMO — shared payment account with two players', 'high', 'investigating', 'Deposits from the same bKash number on three accounts within a week.'],
            [9, 'DEMO — referral farming suspected', 'medium', 'actioned', 'Five invitees signed up from one device; rewards held.'],
            [14, 'DEMO — failed sign-in burst', 'low', 'dismissed', 'Credential-stuffing burst; owner confirmed and changed the password.'],
        ];
        $made = 0;
        foreach ($cases as [$n, $title, $sev, $status, $summary]) {
            $uid = $users[$n - 1] ?? null;
            if (! $uid) {
                continue;
            }
            $id = DB::table('fraud_cases')->insertGetId([
                'user_id' => $uid, 'status' => $status, 'severity' => $sev, 'title' => $title, 'summary' => $summary,
                'risk_score' => 0, 'risk_snapshot' => json_encode(['level' => 'none', 'signals' => [], 'explanation' => 'Demo case']),
                'opened_by' => $admin, 'assigned_to' => $admin, 'is_demo' => true,
                'closed_at' => $status === 'dismissed' ? now()->subDay() : null, 'closed_by' => $status === 'dismissed' ? $admin : null,
                'resolution' => $status === 'dismissed' ? 'Owner verified; no abuse found.' : null,
                'created_at' => now()->subDays(3 + $n % 4), 'updated_at' => now()->subHours($n),
            ]);
            DB::table('fraud_cases')->where('id', $id)->update(['case_number' => 'FC-'.$id]);
            Cases::event($id, $admin, 'opened', $summary, null, ['demo' => true]);
            Cases::event($id, $admin, 'note', 'Checked linked accounts and recent wallet activity.', null, ['demo' => true]);
            if ($status === 'actioned') {
                DB::table('fraud_holds')->insert(['user_id' => $uid, 'kind' => 'wallet', 'status' => 'open', 'created_by' => $admin,
                    'reason' => 'DEMO-FC-'.$id.': referral farming review', 'created_at' => now()->subDays(2), 'updated_at' => now()->subDays(2)]);
                Cases::event($id, $admin, 'action', 'Hold wallet while referral rewards are reviewed.', 'hold_wallet', ['demo' => true]);
            }
            if ($status === 'dismissed') {
                Cases::event($id, $admin, 'status', 'Owner verified; no abuse found.', null, ['from' => ['status' => 'open'], 'to' => ['status' => 'dismissed']]);
            }
            $made++;
        }

        // ---- risk scores for every demo player
        foreach ($users as $uid) {
            Risk::store((int) $uid);
        }
        \Illuminate\Support\Facades\Cache::forget('m20:cc:demo');
        $this->command?->info('M20 demo: '.count($rows)." activity days, {$made} fraud cases, ".count($users).' risk scores.');
    }

    /** Delete ONLY Module 20 demo rows. @return array<string,int> */
    public static function clean(): array
    {
        $demoUsers = DB::table('users')->where('email', 'like', '%@'.DemoPlayersSeeder::EMAIL_DOMAIN)->select('id');
        $caseIds = DB::table('fraud_cases')->where('is_demo', true)->pluck('id');

        return [
            'case_events' => DB::table('fraud_case_events')->whereIn('case_id', $caseIds)->delete(),
            'cases' => DB::table('fraud_cases')->where('is_demo', true)->delete(),
            'holds' => DB::table('fraud_holds')->whereIn('kind', ['wallet', 'verification'])->where('reason', 'like', 'DEMO-%')->delete(),
            'scores' => DB::table('fraud_risk_scores')->where('is_demo', true)->delete(),
            'activity_days' => DB::table('analytics_user_days')->whereIn('user_id', $demoUsers)->delete(),
        ];
    }
}
