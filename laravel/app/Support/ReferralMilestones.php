<?php

namespace App\Support;

use App\Models\User;
use App\Support\M10\ReferralEngine;

/**
 * Referral milestone tiers — legacy facade kept for existing callers (engagement home, wallet stats, claim endpoint).
 * Module 10: tiers come from the Settings Hub (`referral.milestones`, default 5/10/25/50/100) and count only QUALIFIED
 * referrals; claims are stored in user_engagement_state.referral_claims (old claims are honoured) and paid by
 * App\Support\M10\ReferralEngine::claimMilestone.
 */
class ReferralMilestones
{
    /** Default legacy keys (the real list is dynamic: see keys()). */
    public const KEYS = ['tier_5', 'tier_10', 'tier_25'];

    /** @return array<int,string> */
    public static function keys(): array
    {
        return array_column(ReferralEngine::milestoneTiers(), 'key');
    }

    /** @return array{enabled:bool,tiers:array<string,array>} */
    public static function settings(): array
    {
        $tiers = [];
        foreach (ReferralEngine::milestoneTiers() as $t) {
            $bac = 0.0;
            foreach ($t['rewards'] as $r) {
                $bac += $r['type'] === 'bac' ? (float) $r['amount'] : 0;
            }
            $tiers[$t['key']] = ['enabled' => true, 'title' => $t['title'], 'description' => $t['description'], 'icon' => $t['icon'],
                'threshold' => $t['threshold'], 'bacAmount' => $bac];
        }

        return ['enabled' => \App\Support\M10\Referral::on('milestones_enabled'), 'tiers' => $tiers];
    }

    /** Qualified referrals (held / rejected / reversed / expired never count). */
    public static function referralCount(User $user): int
    {
        return ReferralEngine::qualifiedCount((int) $user->id);
    }

    /** Shape the player Referral page + APK read: { key, target, progress, claimed, status, canClaim, title, bacAmount, ... }. */
    public static function forUser(User $user): array
    {
        return ReferralEngine::milestonesFor($user);
    }
}
