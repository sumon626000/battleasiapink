<?php

// Module 04 — Level & XP. Auto-discovered by the Settings Hub (admin: System → Settings Hub → "Level & XP",
// or the dedicated Engagement → "XP & Levels" page for the level/rank tables).
// Every value here is only a DEFAULT; admins edit them live. Read through App\Support\Xp, never directly.

$sources = [
    // source key => [label, xp per unit, daily cap (XP, 0 = no cap), cooldown seconds, help]
    'match_join' => ['Match join', 10, 100, 0, 'Awarded once per match when a player joins (leaving and re-joining does not award again).'],
    'match_win' => ['Match win', 50, 200, 0, 'Awarded to the 1st-place player when an admin distributes the winnings of a match.'],
    'kill' => ['Kill', 5, 150, 0, 'XP per kill, credited from the admin result sheet when winnings are distributed.'],
    'mission_complete' => ['Mission complete', 20, 200, 0, 'Awarded when a mission reward is claimed on the Earn page.'],
    'streak_day' => ['Daily streak', 10, 10, 0, 'Awarded on the daily streak / check-in claim.'],
    'post_create' => ['Feed post', 5, 25, 600, 'Awarded for publishing a feed post. Cooldown stops spam-posting for XP.'],
    'referral_qualified' => ['Qualified referral', 100, 500, 0, 'Awarded when a referred friend qualifies (Module 10 calls Xp::earn).'],
    'profile_complete' => ['Profile complete', 50, 50, 0, 'One-time award for completing the profile (Module 16 calls Xp::earn).'],
];

$fields = [
    ['key' => 'global_daily_cap', 'type' => 'int', 'label' => 'Global daily XP cap', 'default' => 1000, 'min' => 0, 'max' => 1000000,
        'group' => 'Limits', 'public' => true,
        'help' => 'Maximum rule-based XP one player can earn per day across all sources (0 = no global cap). Admin adjustments are not capped.'],
    ['key' => 'day_timezone', 'type' => 'string', 'label' => 'Day boundary timezone', 'default' => 'Asia/Dhaka', 'format' => 'timezone',
        'group' => 'Limits', 'help' => 'Daily caps reset at midnight in this timezone.'],
];

foreach ($sources as $key => [$label, $xp, $cap, $cooldown, $help]) {
    $fields[] = ['key' => "{$key}_xp", 'type' => 'int', 'label' => "{$label} — XP", 'default' => $xp, 'min' => 0, 'max' => 100000,
        'group' => "Rule: {$label}", 'public' => true, 'help' => $help];
    $fields[] = ['key' => "{$key}_daily_cap", 'type' => 'int', 'label' => "{$label} — daily cap (XP)", 'default' => $cap, 'min' => 0, 'max' => 1000000,
        'group' => "Rule: {$label}", 'public' => true, 'help' => '0 = no per-source cap.'];
    $fields[] = ['key' => "{$key}_cooldown", 'type' => 'int', 'label' => "{$label} — cooldown (seconds)", 'default' => $cooldown, 'min' => 0, 'max' => 604800,
        'group' => "Rule: {$label}", 'public' => true, 'help' => 'Minimum seconds between two XP awards from this source (anti-farming). 0 = none.'];
}

// Minimum total XP to reach each level (spec example: Rookie 1–5 0–500, Challenger 6–10 501–1,500,
// Contender 11–18 1,501–3,500, Elite 19–25 3,501–6,500, Legend 26–30+ 6,501+).
$levels = [
    [1, 0], [2, 100], [3, 200], [4, 300], [5, 400],
    [6, 501], [7, 701], [8, 901], [9, 1101], [10, 1301],
    [11, 1501], [12, 1751], [13, 2001], [14, 2251], [15, 2501], [16, 2751], [17, 3001], [18, 3251],
    [19, 3501], [20, 3951], [21, 4401], [22, 4851], [23, 5301], [24, 5751], [25, 6201],
    [26, 6501], [27, 7301], [28, 8101], [29, 8901], [30, 9701],
];

$fields[] = ['key' => 'levels', 'type' => 'json', 'label' => 'Level thresholds', 'group' => 'Levels & ranks', 'public' => true,
    'help' => 'List of {"level": n, "xp": minimum total XP}. Level 1 is always 0. Editing never lowers a level a player already reached.',
    'default' => array_map(fn ($l) => ['level' => $l[0], 'xp' => $l[1]], $levels)];
$fields[] = ['key' => 'xp_per_level_after_max', 'type' => 'int', 'label' => 'XP per level beyond the table', 'default' => 1000, 'min' => 0, 'max' => 1000000,
    'group' => 'Levels & ranks', 'public' => true, 'help' => 'After the last level in the table, every N more XP adds a level (Legend 30+). 0 = cap at the last level.'];
$fields[] = ['key' => 'ranks', 'type' => 'json', 'label' => 'Ranks / tiers', 'group' => 'Levels & ranks', 'public' => true,
    'help' => 'List of {"key","name","min_level","tone" (bronze|silver|gold|platinum|diamond|master),"badge","benefits":[...]}. Sorted by min_level.',
    'default' => [
        ['key' => 'rookie', 'name' => 'Rookie', 'min_level' => 1, 'tone' => 'bronze', 'badge' => 'R',
            'benefits' => ['Daily missions, streak and lucky spin', 'Rookie badge on profile and leaderboards']],
        ['key' => 'challenger', 'name' => 'Challenger', 'min_level' => 6, 'tone' => 'silver', 'badge' => 'C',
            'benefits' => ['Challenger badge on profile and leaderboards', 'Level-up notification for every milestone']],
        ['key' => 'contender', 'name' => 'Contender', 'min_level' => 11, 'tone' => 'gold', 'badge' => 'Ct',
            'benefits' => ['Contender badge on profile and leaderboards', 'Eligible for Contender-gated events and covers']],
        ['key' => 'elite', 'name' => 'Elite', 'min_level' => 19, 'tone' => 'platinum', 'badge' => 'E',
            'benefits' => ['Elite badge on profile and leaderboards', 'Eligible for Elite-gated events and covers']],
        ['key' => 'legend', 'name' => 'Legend', 'min_level' => 26, 'tone' => 'master', 'badge' => 'L',
            'benefits' => ['Legend badge on profile and leaderboards', 'Eligible for Legend-gated events and covers']],
    ]];
$fields[] = ['key' => 'level_up_rewards', 'type' => 'json', 'label' => 'Level-up BAC rewards', 'group' => 'Levels & ranks', 'default' => [],
    'help' => 'Optional. List of {"level": n, "bac": amount}. Credited once through the BAC ledger when the level is first reached. Empty = none.'];
$fields[] = ['key' => 'notify_level_up', 'type' => 'bool', 'label' => 'Send level-up notifications', 'default' => true, 'group' => 'Levels & ranks'];

return [
    'label' => 'Level & XP',
    'description' => 'XP rules per source with daily caps and anti-farming cooldowns, level thresholds, ranks/tiers and level-up rewards. XP never mixes with BAC.',
    'group' => 'Engagement',
    'order' => 20,
    'can_disable' => true,
    'enabled_default' => true,
    'permission' => 'xp.edit',
    'fields' => $fields,
];
