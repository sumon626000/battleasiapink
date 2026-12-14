<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Module 16 — remove ONLY demo rows (is_demo = true) and reset the demo players' Module 16 columns. */
class M16DemoCleanup extends Command
{
    protected $signature = 'ba:m16-demo-cleanup';

    protected $description = 'Delete Module 16 demo sessions/login attempts/security events/deletion requests and reset demo players';

    public function handle(): int
    {
        $ids = DB::table('users')->where('email', 'like', 'demo-player-%@battleasia.demo')->pluck('id')->all();
        $counts = DB::transaction(function () use ($ids) {
            $c = [
                'sessions' => DB::table('login_sessions')->where('is_demo', true)->delete(),
                'attempts' => DB::table('login_attempts')->where('is_demo', true)->delete(),
                'events' => DB::table('security_events')->where('is_demo', true)->delete(),
                'deletionRequests' => DB::table('account_deletion_requests')->where('is_demo', true)->delete(),
            ];
            DB::table('users')->whereIn('id', $ids)->update([
                'first_name' => null, 'last_name' => null, 'country' => null, 'region' => null, 'city' => null, 'gender' => null,
                'timezone' => null, 'language' => null, 'password_changed_at' => null, 'password_strength_ok' => null,
                'login_alerts' => true, 'devices_reviewed_at' => null, 'wallet_pin_hash' => null, 'wallet_pin_set_at' => null,
                'wallet_pin_failed' => 0, 'wallet_pin_locked_until' => null, 'phone_verified_number' => null, 'phone_verified_at' => null,
                'two_factor_secret' => null, 'two_factor_enabled_at' => null, 'two_factor_pending_secret' => null, 'two_factor_last_step' => null,
            ]);
            DB::table('user_recovery_codes')->whereIn('user_id', $ids)->delete();

            return $c;
        });
        $this->info('M16 demo cleanup: '.json_encode($counts).', reset '.count($ids).' demo players');

        return self::SUCCESS;
    }
}
