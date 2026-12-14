<?php

namespace App\Console\Commands;

use App\Models\AppSettings;
use App\Models\ReferralEvent;
use App\Models\User;
use App\Support\M10\Referral;
use App\Support\M10\ReferralEngine;
use App\Support\Settings;
use Illuminate\Console\Command;

/**
 * Module 10 — one-time (idempotent) migration of existing referrals into the new journey model.
 *  - gives every account without a referral code a code (existing codes are never changed),
 *  - creates a `legacy` journey for every existing users.referred_by link (old referrals, commissions and balances untouched),
 *  - evaluates those journeys (legacy journeys count for milestones / leaderboards but are not paid unless
 *    `referral.reward_legacy_referrals` is on),
 *  - imports custom milestone tiers from the old app_settings.engagement.referralMilestones once (if the hub has no value yet).
 */
class ReferralBackfill extends Command
{
    protected $signature = 'ba:referral-backfill {--no-evaluate : Only create rows}';

    protected $description = 'Backfill referral codes + legacy referral journeys (safe to re-run)';

    public function handle(): int
    {
        $codes = 0;
        User::where(fn ($q) => $q->whereNull('referral_code')->orWhere('referral_code', ''))->orderBy('id')->chunkById(500, function ($users) use (&$codes) {
            foreach ($users as $u) {
                Referral::ensureCode($u);
                $codes++;
            }
        });

        $created = 0;
        User::whereNotNull('referred_by')->orderBy('id')->chunkById(500, function ($users) use (&$created) {
            foreach ($users as $u) {
                if ((int) $u->referred_by === (int) $u->id || ReferralEvent::where('referred_user_id', $u->id)->exists()) {
                    continue;
                }
                $e = ReferralEvent::create([
                    'referrer_id' => $u->referred_by, 'referred_user_id' => $u->id, 'code_used' => '', 'source' => 'legacy',
                    'stage' => 'registered', 'status' => 'pending', 'status_reason' => 'Imported from the previous referral system',
                    'matches_required' => (int) Referral::cfg('qualify_matches', 3), 'legacy' => true,
                    'expires_at' => now()->addDays(max(1, (int) Referral::cfg('attribution_days', 30))),
                    'next_check_at' => now(), 'created_at' => $u->created_at ?? now(), 'is_demo' => str_ends_with((string) $u->email, '@battleasia.demo'),
                ]);
                Referral::log($e, null, 'registered', null, 'pending', 'Imported legacy referral', null);
                $created++;
            }
        });

        $imported = false;
        if (! array_key_exists('milestones', Settings::saved('referral'))) {
            $raw = (array) (((array) AppSettings::get('engagement', []))['referralMilestones']['tiers'] ?? []);
            if ($raw) {
                $tiers = [];
                foreach ($raw as $key => $t) {
                    if (($t['enabled'] ?? true) === false) {
                        continue;
                    }
                    $tiers[] = ['key' => (string) $key, 'threshold' => max(1, (int) ($t['threshold'] ?? 1)), 'title' => (string) ($t['title'] ?? $key),
                        'description' => (string) ($t['description'] ?? ''), 'rewards' => [['type' => 'bac', 'amount' => max(1, (float) ($t['bacAmount'] ?? 1))]]];
                }
                if ($tiers) {
                    Settings::update('referral', ['milestones' => $tiers], 'Imported legacy milestone tiers (ba:referral-backfill)', null);
                    $imported = true;
                }
            }
        }

        $evaluated = 0;
        if (! $this->option('no-evaluate')) {
            foreach (ReferralEvent::where('legacy', true)->where('status', 'pending')->pluck('id') as $id) {
                ReferralEngine::evaluate((int) $id);
                $evaluated++;
            }
        }
        $this->info("codes assigned: {$codes}; legacy journeys created: {$created}; evaluated: {$evaluated}; milestones imported: ".($imported ? 'yes' : 'no'));

        return self::SUCCESS;
    }
}
