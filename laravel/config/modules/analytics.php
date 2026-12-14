<?php

// Module 20 — Command Center & Analytics. Read with Settings::get('analytics.<key>').
// Analytics are admin-only (permission analytics.view); nothing here is public.
return [
    'label' => 'Command center & analytics',
    'description' => 'Admin home KPIs, action inbox, analytics time series, rollups and exports.',
    'group' => 'Platform',
    'order' => 40,
    'can_disable' => false,
    'permission' => 'settings.edit',
    'fields' => [
        ['key' => 'kpi_cache_seconds', 'type' => 'int', 'label' => 'Command center cache (seconds)', 'default' => 20, 'min' => 5, 'max' => 300, 'group' => 'Command center',
            'help' => 'KPI tiles are computed at most once per this many seconds and shared by every admin.'],
        ['key' => 'poll_seconds', 'type' => 'int', 'label' => 'Command center refresh (seconds)', 'default' => 30, 'min' => 10, 'max' => 600, 'group' => 'Command center',
            'help' => 'How often an open command center polls (visibility-aware, with backoff).'],
        ['key' => 'inbox_stale_hours', 'type' => 'int', 'label' => 'Inbox "old" threshold (hours)', 'default' => 24, 'min' => 1, 'max' => 720, 'group' => 'Command center',
            'help' => 'Queue items older than this are highlighted in the action inbox.'],
        ['key' => 'analytics_cache_seconds', 'type' => 'int', 'label' => 'Analytics cache (seconds)', 'default' => 120, 'min' => 0, 'max' => 3600, 'group' => 'Analytics'],
        ['key' => 'max_range_days', 'type' => 'int', 'label' => 'Maximum date range (days)', 'default' => 400, 'min' => 7, 'max' => 1500, 'group' => 'Analytics'],
        ['key' => 'use_rollup', 'type' => 'bool', 'label' => 'Read closed days from the nightly rollup', 'default' => true, 'group' => 'Analytics',
            'help' => 'When on, days before today come from analytics_daily (fast); today is always live. Demo-inclusive views are always live.'],
        ['key' => 'rollup_days_back', 'type' => 'int', 'label' => 'Rollup: days recomputed per run', 'default' => 3, 'min' => 1, 'max' => 60, 'group' => 'Analytics',
            'help' => 'The nightly rollup recomputes this many past days (idempotent upsert) so late corrections are picked up.'],
        ['key' => 'active_definition', 'type' => 'select', 'label' => 'Active user definition', 'default' => 'presence',
            'options' => ['presence' => 'Seen online (heartbeat / sign-in / match join)'], 'group' => 'Analytics', 'locked' => true],
        ['key' => 'export_max_rows', 'type' => 'int', 'label' => 'CSV export row limit', 'default' => 20000, 'min' => 100, 'max' => 100000, 'group' => 'Exports'],
    ],
];
