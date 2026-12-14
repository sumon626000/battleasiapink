<?php

// Module 10 — Advanced Referral & Ambassador System. Auto-discovered by the Settings Hub.
// Every value here is only a DEFAULT; admins edit them live (System → Settings Hub → Referral, or the
// Referral Management Center). Read through App\Support\M10\* — never hardcode business rules.

$reward = 'List of rewards: [{"type":"bac|xp|badge|coupon|ticket|spin","amount":N,"ref":"badge id / coupon or ticket template (optional)"}]. Granted only after the referral qualifies — never for registration alone.';

return [
    'label' => 'Referral & ambassadors',
    'description' => 'Invite codes and links, double-sided rewards after verification + matches, milestones, leaderboards, ambassadors, anti-fraud and deposit commission.',
    'group' => 'Engagement',
    'order' => 20,
    'can_disable' => true,
    'enabled_default' => true,
    'permission' => 'referral.manage',
    'fields' => [
        // ---- sub-features ----
        ['key' => 'codes_enabled', 'type' => 'bool', 'label' => 'Invite codes, links, QR & invite card', 'default' => true, 'group' => 'Features', 'public' => true],
        ['key' => 'rewards_enabled', 'type' => 'bool', 'label' => 'Double-sided rewards', 'default' => true, 'group' => 'Features', 'public' => true],
        ['key' => 'milestones_enabled', 'type' => 'bool', 'label' => 'Milestones', 'default' => true, 'group' => 'Features', 'public' => true],
        ['key' => 'leaderboard_enabled', 'type' => 'bool', 'label' => 'Referral leaderboard', 'default' => true, 'group' => 'Features', 'public' => true],
        ['key' => 'ambassador_enabled', 'type' => 'bool', 'label' => 'Ambassador program', 'default' => true, 'group' => 'Features', 'public' => true],
        ['key' => 'campaigns_enabled', 'type' => 'bool', 'label' => 'Campaigns', 'default' => true, 'group' => 'Features', 'public' => true],
        ['key' => 'appeals_enabled', 'type' => 'bool', 'label' => 'Player appeals', 'default' => true, 'group' => 'Features', 'public' => true],
        ['key' => 'deep_links_enabled', 'type' => 'bool', 'label' => 'Invite to Battle / Build Your Squad deep links', 'default' => true, 'group' => 'Features', 'public' => true],
        ['key' => 'squad_challenge_enabled', 'type' => 'bool', 'label' => 'Squad Challenge reward', 'default' => true, 'group' => 'Features', 'public' => true,
            'help' => 'Extra reward (both sides, once per pair) when the inviter and the invited player complete a match together.'],
        ['key' => 'commission_enabled', 'type' => 'bool', 'label' => 'Deposit commission (single level)', 'default' => false, 'group' => 'Features', 'public' => true,
            'help' => 'OFF by default (production never paid commission before this switch existed). When on, the direct inviter earns commission_rate % of each approved deposit of the invited player. Single level only — there is never a multi-level commission.'],
        ['key' => 'late_apply_hours', 'type' => 'int', 'label' => 'Apply a code after sign-up (hours)', 'default' => 72, 'min' => 0, 'max' => 720, 'group' => 'Features', 'public' => true,
            'help' => 'Players who signed up without a code may enter one once within this many hours. 0 = only at sign-up. The referrer can never be changed once set.'],

        // ---- codes & links ----
        ['key' => 'code_format', 'type' => 'select', 'label' => 'New code format', 'default' => 'username', 'group' => 'Codes & links',
            'options' => ['username' => 'Username prefix + random (ABCD1X2Y3Z)', 'random' => 'Random letters + digits', 'numeric' => 'Digits only']],
        ['key' => 'code_length', 'type' => 'int', 'label' => 'Code length', 'default' => 10, 'min' => 6, 'max' => 16, 'group' => 'Codes & links'],
        ['key' => 'code_prefix', 'type' => 'string', 'label' => 'Code prefix', 'default' => '', 'max_length' => 6, 'group' => 'Codes & links', 'help' => 'Optional, e.g. "BA". Letters and digits only.'],
        ['key' => 'custom_codes_enabled', 'type' => 'bool', 'label' => 'Players may request a custom code', 'default' => true, 'group' => 'Codes & links', 'public' => true],
        ['key' => 'custom_code_requires_approval', 'type' => 'bool', 'label' => 'Custom codes need admin approval', 'default' => true, 'group' => 'Codes & links'],
        ['key' => 'custom_code_min_length', 'type' => 'int', 'label' => 'Custom code min length', 'default' => 4, 'min' => 3, 'max' => 20, 'group' => 'Codes & links', 'public' => true],
        ['key' => 'custom_code_max_length', 'type' => 'int', 'label' => 'Custom code max length', 'default' => 16, 'min' => 4, 'max' => 40, 'group' => 'Codes & links', 'public' => true],
        ['key' => 'blocked_words', 'type' => 'list', 'item_type' => 'string', 'label' => 'Blocked words in custom codes', 'default' => ['admin', 'battleasia', 'support', 'official', 'staff'], 'max' => 200, 'group' => 'Codes & links'],
        ['key' => 'link_expiry_days', 'type' => 'int', 'label' => 'Invite link expiry (days)', 'default' => 30, 'min' => 0, 'max' => 365, 'group' => 'Codes & links', 'public' => true,
            'help' => 'How long a clicked invite link stays attached to the visitor before sign-up. 0 = never expires.'],
        ['key' => 'attribution_days', 'type' => 'int', 'label' => 'Attribution window (days)', 'default' => 30, 'min' => 1, 'max' => 365, 'group' => 'Codes & links', 'public' => true,
            'help' => 'The invited player must qualify within this many days after sign-up, otherwise the referral expires.'],

        // ---- eligibility ----
        ['key' => 'eligible_countries', 'type' => 'list', 'item_type' => 'string', 'label' => 'Eligible countries', 'default' => [], 'max' => 250, 'group' => 'Eligibility',
            'help' => 'ISO-2 country codes (BD, PK…) or phone dial codes (880). Empty = all countries.'],
        ['key' => 'eligible_games', 'type' => 'list', 'item_type' => 'string', 'label' => 'Games whose matches count', 'default' => [], 'max' => 100, 'group' => 'Eligibility',
            'help' => 'Game IDs. Empty = every game.'],
        ['key' => 'min_referrer_level', 'type' => 'int', 'label' => 'Minimum inviter level (XP tier)', 'default' => 0, 'min' => 0, 'max' => 1000, 'group' => 'Eligibility', 'public' => true],

        // ---- qualification ----
        ['key' => 'qualify_matches', 'type' => 'int', 'label' => 'Completed matches to qualify', 'default' => 3, 'min' => 0, 'max' => 100, 'group' => 'Qualification', 'public' => true],
        ['key' => 'min_account_age_hours', 'type' => 'int', 'label' => 'Minimum account age (hours)', 'default' => 24, 'min' => 0, 'max' => 8760, 'group' => 'Qualification', 'public' => true],
        ['key' => 'require_email_verified', 'type' => 'bool', 'label' => 'Require verified email', 'default' => true, 'group' => 'Qualification', 'public' => true],
        ['key' => 'uid_requirement', 'type' => 'select', 'label' => 'Game UID requirement', 'default' => 'any', 'group' => 'Qualification', 'public' => true,
            'options' => ['none' => 'Not required', 'any' => 'A game UID is saved', 'verified' => 'A game UID is verified by staff']],
        ['key' => 'require_phone_verified', 'type' => 'bool', 'label' => 'Require verified phone', 'default' => false, 'group' => 'Qualification', 'public' => true],

        // ---- rewards ----
        ['key' => 'inviter_rewards', 'type' => 'json', 'label' => 'Inviter rewards', 'group' => 'Rewards', 'public' => true, 'help' => $reward,
            'default' => [['type' => 'bac', 'amount' => 20], ['type' => 'xp', 'amount' => 100]]],
        ['key' => 'invitee_rewards', 'type' => 'json', 'label' => 'New player rewards', 'group' => 'Rewards', 'public' => true, 'help' => $reward,
            'default' => [['type' => 'xp', 'amount' => 50], ['type' => 'bac', 'amount' => 10]]],
        ['key' => 'squad_challenge_rewards', 'type' => 'json', 'label' => 'Squad Challenge rewards (each side)', 'group' => 'Rewards', 'public' => true, 'help' => $reward,
            'default' => [['type' => 'xp', 'amount' => 50]]],
        ['key' => 'hold_hours', 'type' => 'int', 'label' => 'Hold time before crediting (hours)', 'default' => 24, 'min' => 0, 'max' => 720, 'group' => 'Rewards', 'public' => true],
        ['key' => 'claim_method', 'type' => 'select', 'label' => 'Claim method', 'default' => 'auto', 'group' => 'Rewards', 'public' => true,
            'options' => ['auto' => 'Credited automatically after the hold', 'manual' => 'Player taps Claim after the hold']],
        ['key' => 'reward_expiry_days', 'type' => 'int', 'label' => 'Unclaimed reward expiry (days, manual claim)', 'default' => 30, 'min' => 0, 'max' => 365, 'group' => 'Rewards', 'public' => true],
        ['key' => 'cooldown_minutes', 'type' => 'int', 'label' => 'Inviter reward cooldown (minutes)', 'default' => 0, 'min' => 0, 'max' => 10080, 'group' => 'Rewards'],
        ['key' => 'daily_limit', 'type' => 'int', 'label' => 'Rewarded referrals per inviter per day', 'default' => 10, 'min' => 0, 'max' => 100000, 'group' => 'Limits & budget', 'help' => '0 = no limit. Over the limit the reward waits until the limit resets.'],
        ['key' => 'monthly_limit', 'type' => 'int', 'label' => 'Rewarded referrals per inviter per month', 'default' => 100, 'min' => 0, 'max' => 1000000, 'group' => 'Limits & budget'],
        ['key' => 'lifetime_limit', 'type' => 'int', 'label' => 'Rewarded referrals per inviter (lifetime)', 'default' => 0, 'min' => 0, 'max' => 10000000, 'group' => 'Limits & budget', 'help' => '0 = no limit. Over the limit the reward is held for review.'],
        ['key' => 'per_user_bac_cap', 'type' => 'decimal', 'label' => 'Lifetime BAC per inviter from referrals', 'default' => 0, 'min' => 0, 'max' => 100000000, 'scale' => 2, 'group' => 'Limits & budget', 'help' => '0 = no cap.'],
        ['key' => 'total_budget_bac', 'type' => 'decimal', 'label' => 'Total program BAC budget', 'default' => 0, 'min' => 0, 'max' => 1000000000, 'scale' => 2, 'group' => 'Limits & budget', 'help' => '0 = unlimited. Rewards beyond the budget are held for review.'],
        ['key' => 'reward_legacy_referrals', 'type' => 'bool', 'label' => 'Reward referrals made before this system', 'default' => false, 'group' => 'Limits & budget',
            'help' => 'Off: old referrals still count for milestones/leaderboards when they qualify, but do not receive new double-sided rewards.'],

        // ---- milestones & leaderboard ----
        ['key' => 'milestones', 'type' => 'json', 'label' => 'Milestones (qualified referrals)', 'group' => 'Milestones & leaderboard', 'public' => true,
            'help' => '[{"key":"tier_5","threshold":5,"title":"...","description":"...","rewards":[{"type":"bac","amount":50}]}]. Counts only qualified referrals.',
            'default' => [
                ['key' => 'tier_5', 'threshold' => 5, 'title' => 'Referral Starter', 'description' => 'Bring 5 friends who qualify.', 'rewards' => [['type' => 'bac', 'amount' => 50]]],
                ['key' => 'tier_10', 'threshold' => 10, 'title' => 'Referral Builder', 'description' => 'Grow your squad to 10 qualified friends.', 'rewards' => [['type' => 'bac', 'amount' => 100]]],
                ['key' => 'tier_25', 'threshold' => 25, 'title' => 'Referral Champion', 'description' => '25 qualified friends.', 'rewards' => [['type' => 'bac', 'amount' => 250]]],
                ['key' => 'tier_50', 'threshold' => 50, 'title' => 'Squad Commander', 'description' => '50 qualified friends.', 'rewards' => [['type' => 'bac', 'amount' => 400], ['type' => 'xp', 'amount' => 300]]],
                ['key' => 'tier_100', 'threshold' => 100, 'title' => 'Arena Legend', 'description' => '100 qualified friends.', 'rewards' => [['type' => 'bac', 'amount' => 1000], ['type' => 'xp', 'amount' => 500]]],
            ]],
        ['key' => 'milestone_claim', 'type' => 'select', 'label' => 'Milestone claim method', 'default' => 'manual', 'group' => 'Milestones & leaderboard', 'public' => true,
            'options' => ['manual' => 'Player taps Claim', 'auto' => 'Credited automatically']],
        ['key' => 'leaderboard_periods', 'type' => 'list', 'item_type' => 'string', 'label' => 'Leaderboard periods', 'default' => ['daily', 'weekly', 'monthly', 'all'], 'max' => 4,
            'options' => ['daily', 'weekly', 'monthly', 'all'], 'group' => 'Milestones & leaderboard', 'public' => true],
        ['key' => 'leaderboard_size', 'type' => 'int', 'label' => 'Leaderboard size', 'default' => 50, 'min' => 5, 'max' => 200, 'group' => 'Milestones & leaderboard', 'public' => true],
        ['key' => 'leaderboard_timezone', 'type' => 'string', 'label' => 'Leaderboard day boundary timezone', 'default' => 'Asia/Dhaka', 'format' => 'timezone', 'group' => 'Milestones & leaderboard'],

        // ---- anti-fraud ----
        ['key' => 'risk_hold_threshold', 'type' => 'int', 'label' => 'Hold for review at risk score ≥', 'default' => 50, 'min' => 1, 'max' => 1000, 'group' => 'Anti-fraud'],
        ['key' => 'risk_reject_threshold', 'type' => 'int', 'label' => 'Auto-reject at risk score ≥ (0 = never)', 'default' => 0, 'min' => 0, 'max' => 1000, 'group' => 'Anti-fraud',
            'help' => 'A shared IP alone can never reject or ban: auto-reject needs at least one non-IP signal.'],
        ['key' => 'weight_self_referral', 'type' => 'int', 'label' => 'Weight: self-referral (same email/phone/UID as inviter)', 'default' => 100, 'min' => 0, 'max' => 1000, 'group' => 'Anti-fraud'],
        ['key' => 'weight_device_ip', 'type' => 'int', 'label' => 'Weight: same device and IP as inviter', 'default' => 40, 'min' => 0, 'max' => 1000, 'group' => 'Anti-fraud'],
        ['key' => 'weight_same_ip', 'type' => 'int', 'label' => 'Weight: same IP as inviter (alone never a ban reason)', 'default' => 10, 'min' => 0, 'max' => 1000, 'group' => 'Anti-fraud'],
        ['key' => 'weight_duplicate_uid', 'type' => 'int', 'label' => 'Weight: game UID used by another account', 'default' => 60, 'min' => 0, 'max' => 1000, 'group' => 'Anti-fraud'],
        ['key' => 'weight_duplicate_phone', 'type' => 'int', 'label' => 'Weight: phone used by another account', 'default' => 50, 'min' => 0, 'max' => 1000, 'group' => 'Anti-fraud'],
        ['key' => 'weight_abnormal_matches', 'type' => 'int', 'label' => 'Weight: abnormal qualifying matches', 'default' => 20, 'min' => 0, 'max' => 1000, 'group' => 'Anti-fraud',
            'help' => 'All qualifying matches tiny (≤2 players) or no kills/placement in any of them.'],
        ['key' => 'weight_velocity', 'type' => 'int', 'label' => 'Weight: inviter sign-up burst', 'default' => 20, 'min' => 0, 'max' => 1000, 'group' => 'Anti-fraud'],
        ['key' => 'velocity_signups_24h', 'type' => 'int', 'label' => 'Burst = more sign-ups than this in 24 h', 'default' => 10, 'min' => 1, 'max' => 100000, 'group' => 'Anti-fraud'],
        ['key' => 'weight_disposable_email', 'type' => 'int', 'label' => 'Weight: disposable email domain', 'default' => 30, 'min' => 0, 'max' => 1000, 'group' => 'Anti-fraud'],
        ['key' => 'disposable_domains', 'type' => 'list', 'item_type' => 'string', 'label' => 'Disposable email domains', 'max' => 2000, 'group' => 'Anti-fraud',
            'default' => ['mailinator.com', 'yopmail.com', 'guerrillamail.com', '10minutemail.com', 'tempmail.com', 'temp-mail.org', 'trashmail.com', 'getnada.com']],

        // ---- finance ----
        ['key' => 'dual_approval_bac', 'type' => 'decimal', 'label' => 'Dual approval at BAC ≥', 'default' => 500, 'min' => 0, 'max' => 100000000, 'scale' => 2, 'group' => 'Finance & approvals',
            'help' => 'Approving/reversing a reward, or raising a campaign/ambassador budget, by at least this much needs a second admin. 0 = always single approval.'],
        ['key' => 'reversal_allow_negative', 'type' => 'bool', 'label' => 'Reversal may make a balance negative', 'default' => false, 'group' => 'Finance & approvals',
            'help' => 'Off: a reversal takes at most the current balance; the shortfall is recorded on the reward.'],
        ['key' => 'commission_rate', 'type' => 'decimal', 'label' => 'Deposit commission rate (%)', 'default' => 10, 'min' => 0, 'max' => 100, 'scale' => 2, 'group' => 'Finance & approvals', 'public' => true],
        ['key' => 'commission_requires_qualified', 'type' => 'bool', 'label' => 'Commission only after the referral qualifies', 'default' => false, 'group' => 'Finance & approvals'],
        ['key' => 'commission_max_per_deposit', 'type' => 'decimal', 'label' => 'Max commission per deposit (BAC)', 'default' => 0, 'min' => 0, 'max' => 100000000, 'scale' => 2, 'group' => 'Finance & approvals', 'help' => '0 = no cap.'],

        // ---- ambassadors ----
        ['key' => 'ambassador_min_audience', 'type' => 'int', 'label' => 'Ambassador minimum audience', 'default' => 500, 'min' => 0, 'max' => 100000000, 'group' => 'Ambassadors', 'public' => true],
        ['key' => 'ambassador_reapply_days', 'type' => 'int', 'label' => 'Days before re-applying after a rejection', 'default' => 30, 'min' => 0, 'max' => 365, 'group' => 'Ambassadors', 'public' => true],
        ['key' => 'ambassador_inviter_rewards', 'type' => 'json', 'label' => 'Default ambassador rewards (per qualified referral)', 'group' => 'Ambassadors', 'help' => $reward,
            'default' => [['type' => 'bac', 'amount' => 30], ['type' => 'xp', 'amount' => 100]]],

        // ---- appeals ----
        ['key' => 'appeal_window_days', 'type' => 'int', 'label' => 'Appeal window (days after the decision)', 'default' => 14, 'min' => 1, 'max' => 365, 'group' => 'Appeals', 'public' => true],
        ['key' => 'appeal_max_open', 'type' => 'int', 'label' => 'Max open appeals per player', 'default' => 3, 'min' => 1, 'max' => 50, 'group' => 'Appeals', 'public' => true],

        // ---- appearance ----
        ['key' => 'page_title', 'type' => 'string', 'label' => 'Page title', 'default' => 'Claim-Based Invites', 'max_length' => 60, 'group' => 'Appearance', 'public' => true],
        ['key' => 'page_lead', 'type' => 'string', 'label' => 'Page subtitle', 'default' => 'Invite friends, they verify and play their first matches, and you both claim rewards.', 'max_length' => 200, 'group' => 'Appearance', 'public' => true],
        ['key' => 'banner_text', 'type' => 'string', 'label' => 'Banner text (empty = hidden)', 'default' => '', 'max_length' => 160, 'group' => 'Appearance', 'public' => true],
        ['key' => 'banner_link', 'type' => 'string', 'label' => 'Banner action link', 'default' => '', 'max_length' => 255, 'group' => 'Appearance', 'public' => true],
        ['key' => 'invite_card_title', 'type' => 'string', 'label' => 'Invite card title', 'default' => 'Join me on BattleAsia', 'max_length' => 60, 'group' => 'Appearance', 'public' => true],
        ['key' => 'invite_card_subtitle', 'type' => 'string', 'label' => 'Invite card subtitle', 'default' => 'Use my code — we both earn rewards after your first matches.', 'max_length' => 120, 'group' => 'Appearance', 'public' => true],
        ['key' => 'share_text', 'type' => 'text', 'label' => 'Share text', 'default' => 'Join me on BattleAsia! Use my code {{code}} and we both earn rewards: {{link}}', 'max_length' => 400, 'group' => 'Appearance', 'public' => true,
            'help' => 'Variables: {{code}}, {{link}}, {{username}}.'],
        ['key' => 'action_label', 'type' => 'string', 'label' => 'Invite card action label', 'default' => 'Join the battle', 'max_length' => 40, 'group' => 'Appearance', 'public' => true],
        ['key' => 'how_steps', 'type' => 'json', 'label' => 'How it works steps', 'group' => 'Appearance', 'public' => true,
            'default' => [
                ['title' => 'Invite a Friend', 'sub' => 'Share your link, QR code or invite card.'],
                ['title' => 'Friend Verifies & Plays', 'sub' => 'They verify email + game UID and finish their first matches.'],
                ['title' => 'Both Claim Rewards', 'sub' => 'After a short review, rewards land for both of you.'],
            ]],
        ['key' => 'faq', 'type' => 'json', 'label' => 'FAQ', 'group' => 'Appearance', 'public' => true,
            'default' => [
                ['q' => 'When do I get my reward?', 'a' => 'After your friend verifies their email and game UID, completes the required matches, and the short review/hold period ends.'],
                ['q' => 'Do I earn anything just for a sign-up?', 'a' => 'No. Rewards are only for qualified friends — registration alone never pays out.'],
                ['q' => 'Why is my referral held?', 'a' => 'Some referrals are checked by our team (for example shared devices). Sharing an internet connection alone is never a reason to reject.'],
                ['q' => 'Can I change who invited me?', 'a' => 'No. The inviter is fixed once your account is linked.'],
                ['q' => 'Is there a multi-level commission?', 'a' => 'No. Only direct (single-level) referrals earn rewards.'],
                ['q' => 'My referral was rejected — what can I do?', 'a' => 'Open the invite and send an appeal with any details. Our team reviews every appeal.'],
            ]],
    ],
];
