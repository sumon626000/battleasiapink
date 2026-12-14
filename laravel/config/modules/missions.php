<?php

// Module 03 — Missions & Rewards (Settings Hub). Mission definitions themselves live in `engagement_missions` (admin CRUD).
return [
    'label' => 'Missions & rewards',
    'description' => 'Daily / weekly / milestone missions: reset windows, reward budgets, claim limits and anti-abuse holds.',
    'group' => 'Engagement',
    'order' => 20,
    'can_disable' => true,
    'enabled_default' => true,
    'permission' => 'missions.edit',
    'fields' => [
        ['key' => 'timezone', 'type' => 'string', 'format' => 'timezone', 'label' => 'Reset timezone', 'default' => 'Asia/Dhaka', 'public' => true, 'group' => 'Schedule', 'help' => 'Daily missions reset at 00:00 and weekly missions at the start of the week in this timezone.'],
        ['key' => 'week_start', 'type' => 'select', 'label' => 'Week starts on', 'default' => 'monday', 'public' => true, 'group' => 'Schedule',
            'options' => ['monday' => 'Monday', 'tuesday' => 'Tuesday', 'wednesday' => 'Wednesday', 'thursday' => 'Thursday', 'friday' => 'Friday', 'saturday' => 'Saturday', 'sunday' => 'Sunday']],
        ['key' => 'max_claims_per_user_day', 'type' => 'int', 'label' => 'Max mission claims per player per day', 'default' => 20, 'min' => 0, 'max' => 1000, 'group' => 'Limits', 'help' => '0 = no limit.'],
        ['key' => 'notify_completed', 'type' => 'bool', 'label' => 'Notify when a mission is completed', 'default' => true, 'group' => 'Notifications'],

        // Budgets (0 = unlimited). Counted per reset window in the reset timezone; held claims reserve nothing until approved.
        ['key' => 'budget_bac_daily', 'type' => 'decimal', 'label' => 'BAC budget per day', 'default' => 5000, 'min' => 0, 'max' => 100000000, 'scale' => 2, 'group' => 'Budgets'],
        ['key' => 'budget_bac_weekly', 'type' => 'decimal', 'label' => 'BAC budget per week', 'default' => 25000, 'min' => 0, 'max' => 100000000, 'scale' => 2, 'group' => 'Budgets'],
        ['key' => 'budget_xp_daily', 'type' => 'int', 'label' => 'XP budget per day', 'default' => 0, 'min' => 0, 'max' => 100000000, 'group' => 'Budgets'],
        ['key' => 'budget_xp_weekly', 'type' => 'int', 'label' => 'XP budget per week', 'default' => 0, 'min' => 0, 'max' => 100000000, 'group' => 'Budgets'],
        ['key' => 'budget_coupon_daily', 'type' => 'int', 'label' => 'Coupons per day', 'default' => 500, 'min' => 0, 'max' => 1000000, 'group' => 'Budgets'],
        ['key' => 'budget_coupon_weekly', 'type' => 'int', 'label' => 'Coupons per week', 'default' => 0, 'min' => 0, 'max' => 1000000, 'group' => 'Budgets'],
        ['key' => 'budget_ticket_daily', 'type' => 'int', 'label' => 'Tickets per day', 'default' => 200, 'min' => 0, 'max' => 1000000, 'group' => 'Budgets'],
        ['key' => 'budget_ticket_weekly', 'type' => 'int', 'label' => 'Tickets per week', 'default' => 0, 'min' => 0, 'max' => 1000000, 'group' => 'Budgets'],
        ['key' => 'budget_spin_daily', 'type' => 'int', 'label' => 'Free spins per day', 'default' => 0, 'min' => 0, 'max' => 1000000, 'group' => 'Budgets'],
        ['key' => 'budget_spin_weekly', 'type' => 'int', 'label' => 'Free spins per week', 'default' => 0, 'min' => 0, 'max' => 1000000, 'group' => 'Budgets'],

        // Anti-abuse: a claim that trips any rule is put on hold (review queue) instead of being paid.
        ['key' => 'risk_enabled', 'type' => 'bool', 'label' => 'Auto-hold suspicious claims', 'default' => true, 'group' => 'Anti-abuse'],
        ['key' => 'risk_min_account_age_days', 'type' => 'int', 'label' => 'Hold if account younger than (days)', 'default' => 2, 'min' => 0, 'max' => 365, 'group' => 'Anti-abuse'],
        ['key' => 'risk_window_minutes', 'type' => 'int', 'label' => 'Same IP / device window (minutes)', 'default' => 60, 'min' => 1, 'max' => 10080, 'group' => 'Anti-abuse'],
        ['key' => 'risk_ip_max_users', 'type' => 'int', 'label' => 'Hold if more players than this claimed from the same IP in the window', 'default' => 3, 'min' => 0, 'max' => 1000, 'group' => 'Anti-abuse', 'help' => '0 = off.'],
        ['key' => 'risk_device_max_users', 'type' => 'int', 'label' => 'Hold if more players than this claimed from the same device in the window', 'default' => 2, 'min' => 0, 'max' => 1000, 'group' => 'Anti-abuse', 'help' => 'Device = X-Device-Id header when the client sends one, else IP + user agent. 0 = off.'],
        ['key' => 'risk_linked_accounts_max', 'type' => 'int', 'label' => 'Hold if the player shares sign-in IPs with more than N other accounts (30 days)', 'default' => 3, 'min' => 0, 'max' => 1000, 'group' => 'Anti-abuse', 'help' => '0 = off.'],
        ['key' => 'risk_hold_bac_over', 'type' => 'decimal', 'label' => 'Always hold claims paying more BAC than', 'default' => 100, 'min' => 0, 'max' => 100000000, 'scale' => 2, 'group' => 'Anti-abuse', 'help' => '0 = off.'],
        ['key' => 'risk_hold_open_fraud', 'type' => 'bool', 'label' => 'Hold claims of players with an open fraud hold', 'default' => true, 'group' => 'Anti-abuse'],

        // Rewards
        ['key' => 'coupon_default_days', 'type' => 'int', 'label' => 'Coupon validity (days, default)', 'default' => 14, 'min' => 1, 'max' => 365, 'group' => 'Rewards'],
        ['key' => 'ticket_default_days', 'type' => 'int', 'label' => 'Ticket validity (days, default)', 'default' => 14, 'min' => 1, 'max' => 365, 'group' => 'Rewards'],
        ['key' => 'tickets_enabled', 'type' => 'bool', 'label' => 'Players can use tickets to join matches', 'default' => true, 'public' => true, 'group' => 'Rewards', 'help' => 'When on, joining a match with "use ticket" consumes a matching ticket instead of the entry fee.'],
    ],
];
