<?php

// Module 05 — Spin Wheel (Settings Hub). Segments (labels, colours, rewards, weights) are edited in Engagement → Spin wheel.
return [
    'label' => 'Spin wheel',
    'description' => 'Free spin interval, queue, auto popup, animation and spin reward budgets. Results are decided on the server.',
    'group' => 'Engagement',
    'order' => 30,
    'can_disable' => true,
    'enabled_default' => true,
    'permission' => 'spin.edit',
    'fields' => [
        ['key' => 'interval_hours', 'type' => 'int', 'label' => 'Free spin every (hours)', 'default' => 24, 'min' => 1, 'max' => 720, 'public' => true, 'group' => 'Queue'],
        ['key' => 'queue_cap', 'type' => 'int', 'label' => 'Queue cap (max saved spins)', 'default' => 5, 'min' => 1, 'max' => 100, 'public' => true, 'group' => 'Queue'],
        ['key' => 'accumulate_offline', 'type' => 'bool', 'label' => 'Grant missed intervals while the player was away', 'default' => false, 'group' => 'Queue', 'help' => 'Off = at most one interval spin is granted when the player returns.'],
        ['key' => 'queue_expiry_days', 'type' => 'int', 'label' => 'Queued spins expire after (days)', 'default' => 0, 'min' => 0, 'max' => 365, 'group' => 'Queue', 'help' => '0 = never.'],
        ['key' => 'auto_popup', 'type' => 'bool', 'label' => 'Auto popup on app / game entry', 'default' => true, 'public' => true, 'group' => 'Popup'],
        ['key' => 'snooze_hours', 'type' => 'int', 'label' => '"Spin later" hides the popup for (hours)', 'default' => 0, 'min' => 0, 'max' => 168, 'group' => 'Popup', 'help' => '0 = until the end of the day (reset timezone of Missions).'],
        ['key' => 'animation_ms', 'type' => 'int', 'label' => 'Spin duration (ms)', 'default' => 4200, 'min' => 1000, 'max' => 12000, 'public' => true, 'group' => 'Animation'],
        ['key' => 'easing', 'type' => 'select', 'label' => 'Smoothness (easing)', 'default' => 'smooth', 'public' => true, 'group' => 'Animation',
            'options' => ['smooth' => 'Smooth (ease-out cubic)', 'snappy' => 'Snappy (ease-out quint)', 'gentle' => 'Gentle (ease-out sine)', 'bounce' => 'Settle with a small bounce']],
        ['key' => 'turns', 'type' => 'int', 'label' => 'Full turns before stopping', 'default' => 6, 'min' => 2, 'max' => 20, 'public' => true, 'group' => 'Animation'],
        ['key' => 'tick_sound', 'type' => 'bool', 'label' => 'Tick sound', 'default' => true, 'public' => true, 'group' => 'Animation'],
        ['key' => 'budget_bac_daily', 'type' => 'decimal', 'label' => 'Spin BAC budget per day', 'default' => 2000, 'min' => 0, 'max' => 100000000, 'scale' => 2, 'group' => 'Budgets', 'help' => '0 = unlimited. When a reward type is out of budget, its segments are skipped for the rest of the window.'],
        ['key' => 'budget_bac_weekly', 'type' => 'decimal', 'label' => 'Spin BAC budget per week', 'default' => 10000, 'min' => 0, 'max' => 100000000, 'scale' => 2, 'group' => 'Budgets'],
        ['key' => 'budget_xp_daily', 'type' => 'int', 'label' => 'Spin XP budget per day', 'default' => 0, 'min' => 0, 'max' => 100000000, 'group' => 'Budgets'],
        ['key' => 'budget_coupon_daily', 'type' => 'int', 'label' => 'Spin coupons per day', 'default' => 0, 'min' => 0, 'max' => 1000000, 'group' => 'Budgets'],
        ['key' => 'budget_ticket_daily', 'type' => 'int', 'label' => 'Spin tickets per day', 'default' => 0, 'min' => 0, 'max' => 1000000, 'group' => 'Budgets'],
        ['key' => 'budget_spin_daily', 'type' => 'int', 'label' => 'Bonus spins won per day', 'default' => 0, 'min' => 0, 'max' => 1000000, 'group' => 'Budgets'],
    ],
];
