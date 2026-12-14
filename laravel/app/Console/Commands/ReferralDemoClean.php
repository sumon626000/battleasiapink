<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Module 10 — delete ONLY demo-flagged referral rows (never real users, balances or ledger rows). */
class ReferralDemoClean extends Command
{
    protected $signature = 'ba:referral-demo-clean';

    protected $description = 'Remove demo referral data (is_demo rows only)';

    public function handle(): int
    {
        $events = DB::table('referral_events')->where('is_demo', true)->pluck('id');
        $n = [
            'logs' => DB::table('referral_event_logs')->whereIn('event_id', $events)->delete(),
            'rewards' => DB::table('referral_rewards')->where('is_demo', true)->delete(),
            'flags' => DB::table('referral_risk_flags')->where('is_demo', true)->delete(),
            'appeals' => DB::table('referral_appeals')->where('is_demo', true)->delete(),
            'events' => DB::table('referral_events')->where('is_demo', true)->delete(),
            'clicks' => DB::table('referral_clicks')->where('is_demo', true)->delete(),
            'codes' => DB::table('referral_codes')->where('is_demo', true)->delete(),
            'ambassadors' => DB::table('ambassadors')->where('is_demo', true)->delete(),
            'applications' => DB::table('ambassador_applications')->where('is_demo', true)->delete(),
            'campaigns' => DB::table('referral_campaigns')->where('is_demo', true)->delete(),
        ];
        // demo players' referrer links (only accounts of the demo domain)
        $n['links'] = DB::table('users')->where('email', 'like', '%@battleasia.demo')->whereNotNull('referred_by')->update(['referred_by' => null]);
        foreach ($n as $k => $v) {
            $this->line("{$k}: {$v}");
        }

        return self::SUCCESS;
    }
}
