<?php

// Module 07 — Squad Finder (LFG) + persistent squads. Auto-discovered by the Settings Hub.
// Every business rule of App\Support\M07\Lfg / SquadService reads from here (defaults only live in code).
return [
    'label' => 'Squad Finder & squads',
    'description' => 'LFG posts, applications, persistent squads, invites, limits and the word filter.',
    'group' => 'Community',
    'order' => 20,
    'can_disable' => true,
    'enabled_default' => true,
    'permission' => 'lfg.moderate',
    'fields' => [
        // ---- posts
        ['key' => 'games', 'type' => 'list', 'item_type' => 'string', 'label' => 'Games available in Squad Finder', 'group' => 'Posts', 'public' => true,
            'options' => ['pubg', 'freefire', 'cod', 'mlbb', 'valorant'], 'default' => ['pubg', 'freefire', 'cod', 'mlbb', 'valorant'], 'max' => 10],
        ['key' => 'max_open_posts', 'type' => 'int', 'label' => 'Open posts per player', 'help' => 'Open + filled posts a player may have at the same time.', 'default' => 2, 'min' => 1, 'max' => 20, 'group' => 'Posts', 'public' => true],
        ['key' => 'post_cooldown_seconds', 'type' => 'int', 'label' => 'Cooldown between posts (seconds)', 'default' => 300, 'min' => 0, 'max' => 86400, 'group' => 'Posts', 'public' => true],
        ['key' => 'max_posts_per_day', 'type' => 'int', 'label' => 'Posts per player per day', 'default' => 10, 'min' => 1, 'max' => 200, 'group' => 'Posts', 'public' => true],
        ['key' => 'default_expiry_hours', 'type' => 'int', 'label' => 'Default post lifetime (hours)', 'default' => 6, 'min' => 1, 'max' => 168, 'group' => 'Posts', 'public' => true],
        ['key' => 'max_expiry_hours', 'type' => 'int', 'label' => 'Longest post lifetime (hours)', 'default' => 48, 'min' => 1, 'max' => 336, 'group' => 'Posts', 'public' => true],
        ['key' => 'max_schedule_days', 'type' => 'int', 'label' => 'Schedule up to (days ahead)', 'default' => 7, 'min' => 0, 'max' => 60, 'group' => 'Posts', 'public' => true],
        ['key' => 'expiring_notice_minutes', 'type' => 'int', 'label' => '"Post expiring" notice (minutes before)', 'help' => '0 = never notify.', 'default' => 30, 'min' => 0, 'max' => 1440, 'group' => 'Posts'],
        ['key' => 'note_max_length', 'type' => 'int', 'label' => 'Post note max length', 'default' => 280, 'min' => 20, 'max' => 500, 'group' => 'Posts', 'public' => true],
        ['key' => 'max_slots', 'type' => 'int', 'label' => 'Max teammates per post', 'default' => 4, 'min' => 1, 'max' => 10, 'group' => 'Posts', 'public' => true],
        ['key' => 'enforce_level_range', 'type' => 'bool', 'label' => 'Only players inside the level range can apply', 'default' => true, 'group' => 'Posts', 'public' => true],
        ['key' => 'regions', 'type' => 'list', 'item_type' => 'string', 'label' => 'Regions / servers', 'group' => 'Posts', 'public' => true,
            'default' => ['Bangladesh', 'India', 'Pakistan', 'Nepal', 'Asia', 'Middle East', 'Europe'], 'max' => 40],
        ['key' => 'languages', 'type' => 'list', 'item_type' => 'string', 'label' => 'Languages (code:Label)', 'group' => 'Posts', 'public' => true,
            'help' => 'One per line as code:Label, e.g. bn:Bangla.',
            'default' => ['bn:Bangla', 'en:English', 'hi:Hindi', 'ur:Urdu', 'ne:Nepali', 'ar:Arabic'], 'max' => 40],
        ['key' => 'roles_per_game', 'type' => 'json', 'label' => 'Roles per game', 'group' => 'Posts', 'public' => true,
            'help' => 'Object game key -> list of role names. Edit in Community -> Squad Finder -> Roles.',
            'default' => [
                'pubg' => ['IGL', 'Fragger', 'Support', 'Sniper', 'Scout'],
                'freefire' => ['IGL', 'Rusher', 'Support', 'Sniper', 'Bomber'],
                'cod' => ['IGL', 'Slayer', 'Objective', 'Anchor', 'Sniper'],
                'mlbb' => ['Tank', 'Fighter', 'Assassin', 'Mage', 'Marksman', 'Support'],
                'valorant' => ['IGL', 'Duelist', 'Initiator', 'Controller', 'Sentinel'],
            ]],

        // ---- applications
        ['key' => 'max_pending_applications', 'type' => 'int', 'label' => 'Pending applications per player', 'default' => 10, 'min' => 1, 'max' => 100, 'group' => 'Applications', 'public' => true],
        ['key' => 'max_applications_per_day', 'type' => 'int', 'label' => 'Applications per player per day', 'default' => 30, 'min' => 1, 'max' => 500, 'group' => 'Applications'],
        ['key' => 'application_message_max', 'type' => 'int', 'label' => 'Application message max length', 'default' => 160, 'min' => 0, 'max' => 300, 'group' => 'Applications', 'public' => true],

        // ---- squads
        ['key' => 'squads_enabled', 'type' => 'bool', 'label' => 'Persistent squads', 'default' => true, 'group' => 'Squads', 'public' => true],
        ['key' => 'max_squad_size', 'type' => 'json', 'label' => 'Max squad size per mode', 'group' => 'Squads', 'public' => true,
            'help' => 'Object mode -> size including substitutes, e.g. {"duo":2,"squad":6}.', 'default' => ['duo' => 3, 'squad' => 6]],
        ['key' => 'name_min', 'type' => 'int', 'label' => 'Squad name min length', 'default' => 3, 'min' => 1, 'max' => 20, 'group' => 'Squads', 'public' => true],
        ['key' => 'name_max', 'type' => 'int', 'label' => 'Squad name max length', 'default' => 24, 'min' => 4, 'max' => 60, 'group' => 'Squads', 'public' => true],
        ['key' => 'tag_max', 'type' => 'int', 'label' => 'Squad tag max length', 'default' => 5, 'min' => 2, 'max' => 8, 'group' => 'Squads', 'public' => true],
        ['key' => 'logo_max_kb', 'type' => 'int', 'label' => 'Squad logo max size (KB)', 'default' => 512, 'min' => 32, 'max' => 4096, 'group' => 'Squads', 'public' => true],
        ['key' => 'invite_expiry_hours', 'type' => 'int', 'label' => 'Username invite lifetime (hours)', 'default' => 72, 'min' => 1, 'max' => 720, 'group' => 'Squads', 'public' => true],
        ['key' => 'link_expiry_hours', 'type' => 'int', 'label' => 'Invite link lifetime (hours)', 'default' => 48, 'min' => 1, 'max' => 720, 'group' => 'Squads', 'public' => true],
        ['key' => 'link_max_uses', 'type' => 'int', 'label' => 'Joins per invite link', 'default' => 5, 'min' => 1, 'max' => 50, 'group' => 'Squads'],
        ['key' => 'max_pending_invites', 'type' => 'int', 'label' => 'Pending invites per squad', 'default' => 20, 'min' => 1, 'max' => 200, 'group' => 'Squads'],
        ['key' => 'chat_max_length', 'type' => 'int', 'label' => 'Squad chat message max length', 'default' => 500, 'min' => 20, 'max' => 2000, 'group' => 'Squads', 'public' => true],
        ['key' => 'recent_matches', 'type' => 'int', 'label' => 'Recent matches on the squad page', 'default' => 10, 'min' => 0, 'max' => 50, 'group' => 'Squads'],

        // ---- moderation
        ['key' => 'block_links', 'type' => 'bool', 'label' => 'Reject links in notes, names and chat', 'default' => true, 'group' => 'Moderation'],
        ['key' => 'word_filter', 'type' => 'list', 'item_type' => 'string', 'label' => 'Blocked words', 'group' => 'Moderation', 'max' => 500,
            'help' => 'Case-insensitive, whole words; common character swaps (0→o, 1→i, @→a, $→s) are matched too.',
            'default' => ['fuck', 'shit', 'bitch', 'bastard', 'slut', 'whore', 'motherfucker', 'chutiya', 'madarchod', 'bhenchod', 'magi', 'khanki']],
        ['key' => 'filter_action', 'type' => 'select', 'label' => 'When the filter matches', 'options' => ['reject' => 'Reject the text', 'mask' => 'Mask the word with ***'], 'default' => 'reject', 'group' => 'Moderation'],
    ],
];
