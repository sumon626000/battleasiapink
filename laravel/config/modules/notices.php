<?php

// Module 08 — Advanced User Notice System (banner / modal / notice center).
return [
    'label' => 'User notices',
    'description' => 'Top banners, modals and the notice center: limits, placement and gameplay suppression.',
    'group' => 'Engagement',
    'order' => 20,
    'can_disable' => true,
    'enabled_default' => true,
    'permission' => 'notices.manage',
    'fields' => [
        ['key' => 'max_modals_per_session', 'type' => 'int', 'label' => 'Max modals per session', 'group' => 'Display',
            'help' => 'How many modal notices a player can see in one browser session (queued by priority).', 'default' => 1, 'min' => 0, 'max' => 10, 'public' => true],
        ['key' => 'max_banners', 'type' => 'int', 'label' => 'Max stacked banners', 'group' => 'Display',
            'help' => 'Maximum banners shown at once (highest priority first).', 'default' => 3, 'min' => 0, 'max' => 10, 'public' => true],
        ['key' => 'banner_position', 'type' => 'select', 'label' => 'Default banner position', 'group' => 'Display',
            'options' => ['below_header' => 'Below the header (scrolls with page)', 'sticky' => 'Sticky under the header'], 'default' => 'below_header', 'public' => true],
        ['key' => 'gameplay_suppression', 'type' => 'bool', 'label' => 'Suppress during gameplay', 'group' => 'Behaviour',
            'help' => 'Hold non-essential banners/modals while a player is in a match room or copying room credentials. Danger-type notices still show.', 'default' => true, 'public' => true],
        ['key' => 'guest_notices', 'type' => 'bool', 'label' => 'Show notices to guests', 'group' => 'Behaviour',
            'help' => 'Signed-out visitors see banner/modal notices targeted at "All users" (state kept in their browser only).', 'default' => true, 'public' => true],
        ['key' => 'poll_minutes', 'type' => 'int', 'label' => 'Refresh interval (minutes)', 'group' => 'Behaviour',
            'help' => 'How often open pages re-check for new notices (paused while the tab is hidden).', 'default' => 5, 'min' => 1, 'max' => 60, 'public' => true],
        ['key' => 'game_recent_days', 'type' => 'int', 'label' => 'Game targeting window (days)', 'group' => 'Targeting',
            'help' => 'A player counts as playing a game if they joined one of its matches in this many days (or have an upcoming/live match).', 'default' => 30, 'min' => 1, 'max' => 365],
    ],
];
