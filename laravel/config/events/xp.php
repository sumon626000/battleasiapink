<?php

// Module 04 — Level & XP events. Emitted by App\Support\Xp after the XP change commits.
return [
    'xp.level_up' => [
        'category' => 'rewards',
        'essential' => false,
        'label' => 'Level up',
        'variables' => ['name', 'level', 'previous_level', 'rank', 'xp_total'],
        'samples' => ['level' => '6', 'previous_level' => '5', 'rank' => 'Challenger', 'xp_total' => '510'],
        'default_subject' => 'Level up! You reached level {{level}}',
        'default_body' => "GG {{name}}! You just reached level {{level}} ({{rank}}) with {{xp_total}} XP. Your level is yours to keep — keep playing to climb higher.",
        'in_app_title' => 'Level up! Level {{level}}',
        'in_app_body' => 'You reached level {{level}} ({{rank}}) with {{xp_total}} XP.',
        'channels' => ['in_app'],
        'cta_url' => 'https://battleasia.gg/user/xp',
        'cta_label' => 'See your level',
    ],
    'xp.rank_up' => [
        'category' => 'rewards',
        'essential' => false,
        'label' => 'New rank unlocked',
        'variables' => ['name', 'rank', 'previous_rank', 'level', 'benefits'],
        'samples' => ['rank' => 'Challenger', 'previous_rank' => 'Rookie', 'level' => '6', 'benefits' => 'Challenger badge on profile and leaderboards'],
        'default_subject' => 'New rank: {{rank}}',
        'default_body' => "Congratulations {{name}}! You climbed from {{previous_rank}} to {{rank}} at level {{level}}.\n\nUnlocked: {{benefits}}",
        'in_app_title' => 'New rank unlocked: {{rank}}',
        'in_app_body' => 'You climbed from {{previous_rank}} to {{rank}} at level {{level}}.',
        'channels' => ['in_app', 'email'],
        'cta_url' => 'https://battleasia.gg/user/xp',
        'cta_label' => 'View rank benefits',
    ],
];
