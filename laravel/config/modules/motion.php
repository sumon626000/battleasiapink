<?php

// Module 15 — Global Live Data & Motion System. Read on the web apps via GET /api/v2/settings/public (`motion.*`)
// and on the API with Settings::get('motion.<key>'). The `enabled` switch (auto-added) is the master motion switch:
// turning it off disables animation only — live data, server-synchronised countdowns and exact financial values
// keep working (they are safety/accuracy features and cannot be disabled).
$modules = [
    'public' => 'Public pages (landing, legal)',
    'user' => 'Player pages (profile, stats, feed)',
    'tournaments' => 'Tournaments & matches',
    'leaderboards' => 'Leaderboards',
    'referral' => 'Referral',
    'missions' => 'Missions & earn',
    'notifications' => 'Notifications',
    'shop' => 'Gaming shop',
    'wallet' => 'BAC wallet',
    'admin' => 'Admin panel',
];

$components = [
    'entry' => 'Entry transitions (cards, sections, lists)',
    'count_up' => 'Count-up numbers',
    'progress' => 'Progress bars & rings',
    'live_badge' => 'Live / stale badges pulse',
    'countdown_flip' => 'Countdown digit transition',
];

return [
    'label' => 'Motion & live data',
    'description' => 'Site-wide count-up, entry motion, progress animation, countdown display and live-update transport.',
    'group' => 'Platform',
    'order' => 5,
    'can_disable' => true,
    'enabled_default' => true,
    'permission' => 'settings.edit',
    'fields' => [
        // ---- master switch (declared explicitly so the hub explains it correctly) ----
        ['key' => 'enabled', 'type' => 'bool', 'label' => 'Motion master switch', 'group' => 'Animation', 'public' => true, 'default' => true,
            'help' => 'Off = every count-up, entry and progress animation stops site-wide. Live data, countdowns and exact money values keep working.'],
        // ---- what animates ----
        ['key' => 'entry_animation', 'type' => 'bool', 'label' => 'Entry animation', 'group' => 'Animation', 'public' => true, 'default' => true,
            'help' => 'Cards, sections and lists fade and move in slightly on first view. Never delays interaction.'],
        ['key' => 'count_up', 'type' => 'bool', 'label' => 'Count-up numbers', 'group' => 'Animation', 'public' => true, 'default' => true,
            'help' => 'Numeric statistics count from zero (or the last cached value) to the real value. Financial amounts never animate.'],
        ['key' => 'progress_animation', 'type' => 'bool', 'label' => 'Progress animation', 'group' => 'Animation', 'public' => true, 'default' => true,
            'help' => 'Progress bars and rings fill smoothly to the real value.'],

        // ---- timing ----
        ['key' => 'count_duration_ms', 'type' => 'int', 'label' => 'Count-up duration (ms)', 'group' => 'Timing', 'public' => true,
            'default' => 650, 'min' => 200, 'max' => 1500, 'help' => 'Recommended 400–800 ms.'],
        ['key' => 'entry_duration_ms', 'type' => 'int', 'label' => 'Entry duration (ms)', 'group' => 'Timing', 'public' => true,
            'default' => 240, 'min' => 100, 'max' => 600, 'help' => 'Recommended 150–300 ms.'],
        ['key' => 'stagger_ms', 'type' => 'int', 'label' => 'Stagger between items (ms)', 'group' => 'Timing', 'public' => true,
            'default' => 40, 'min' => 0, 'max' => 150, 'help' => 'Small delay between sibling cards. Capped so long lists never wait.'],
        ['key' => 'easing', 'type' => 'select', 'label' => 'Easing', 'group' => 'Timing', 'public' => true, 'default' => 'ease_out_cubic',
            'options' => ['ease_out_cubic' => 'Ease-out (cubic)', 'ease_out_quart' => 'Ease-out (quart)', 'ease_out_expo' => 'Ease-out (expo)', 'linear' => 'Linear']],

        // ---- countdowns ----
        ['key' => 'countdown_display', 'type' => 'select', 'label' => 'Countdown display', 'group' => 'Countdowns', 'public' => true, 'default' => 'auto',
            'options' => ['auto' => 'Auto (2d 4h · 04:12:09 · 08:09)', 'clock' => 'Clock (HH:MM:SS)', 'compact' => 'Compact (2h 14m)', 'long' => 'Long (2 h 14 min 9 s)'],
            'help' => 'Countdowns always use server timestamps and a synchronised clock; only the format is configurable.'],
        ['key' => 'server_clock_sync', 'type' => 'bool', 'label' => 'Server clock synchronisation', 'group' => 'Countdowns', 'public' => true,
            'default' => true, 'locked' => true, 'help' => 'Mandatory: countdowns are computed from server time. Cannot be disabled.'],
        ['key' => 'financial_exact', 'type' => 'bool', 'label' => 'Exact financial values', 'group' => 'Countdowns', 'public' => true,
            'default' => true, 'locked' => true, 'help' => 'Mandatory: BAC balances, payments and order amounts always render the exact value with no animation.'],

        // ---- live transport ----
        ['key' => 'transport', 'type' => 'select', 'label' => 'Live-update transport', 'group' => 'Live data', 'public' => true, 'default' => 'polling',
            'options' => ['polling' => 'Polling (works on shared hosting)', 'sse' => 'Server-sent events (no SSE stream deployed yet — clients keep polling)'],
            'help' => 'Production hosting has no websockets. SSE is optional and always falls back to polling.'],
        ['key' => 'poll_interval_seconds', 'type' => 'int', 'label' => 'Public stats poll interval (s)', 'group' => 'Live data', 'public' => true,
            'default' => 30, 'min' => 10, 'max' => 600, 'help' => 'How often visible pages refresh live counters. Hidden tabs pause.'],
        ['key' => 'poll_max_backoff_seconds', 'type' => 'int', 'label' => 'Max retry backoff (s)', 'group' => 'Live data', 'public' => true,
            'default' => 300, 'min' => 30, 'max' => 1800, 'help' => 'Failed polls back off exponentially up to this limit; reconnect retries immediately.'],
        ['key' => 'presence_window_seconds', 'type' => 'int', 'label' => 'Online window (s)', 'group' => 'Live data', 'public' => true,
            'default' => 120, 'min' => 60, 'max' => 900, 'help' => 'A signed-in player counts as online while their last heartbeat is newer than this.'],
        ['key' => 'heartbeat_interval_seconds', 'type' => 'int', 'label' => 'Presence heartbeat interval (s)', 'group' => 'Live data', 'public' => true,
            'default' => 45, 'min' => 20, 'max' => 300, 'help' => 'Signed-in visible tabs send an authenticated heartbeat at this interval. Must be shorter than the online window.'],

        // ---- overrides ----
        ['key' => 'disabled_modules', 'type' => 'list', 'item_type' => 'string', 'label' => 'Motion off for modules', 'group' => 'Overrides', 'public' => true,
            'default' => [], 'options' => $modules, 'max' => count($modules),
            'help' => 'Per-module override: these areas show final values instantly (data stays live).'],
        ['key' => 'disabled_components', 'type' => 'list', 'item_type' => 'string', 'label' => 'Motion off for components', 'group' => 'Overrides', 'public' => true,
            'default' => [], 'options' => $components, 'max' => count($components),
            'help' => 'Per-component override across the whole site.'],
    ],
];
