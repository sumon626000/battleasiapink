<?php

// Foundation (M00) / Module 14 core — delivery controls for App\Support\Events.
return [
    'label' => 'Email & notifications',
    'description' => 'Delivery switches, retry policy and test-send allowlist for the unified event system.',
    'group' => 'Platform',
    'order' => 2,
    'can_disable' => false,
    'fields' => [
        ['key' => 'in_app_enabled', 'type' => 'bool', 'label' => 'In-app notifications', 'group' => 'Channels',
            'help' => 'Write events to the player inbox. Essential (security/transaction) events are always delivered.', 'default' => true],
        ['key' => 'email_enabled', 'type' => 'bool', 'label' => 'Email notifications', 'group' => 'Channels',
            'help' => 'Send non-essential event emails. Essential emails are always queued.', 'default' => true],
        ['key' => 'marketing_email_enabled', 'type' => 'bool', 'label' => 'Marketing email stream', 'group' => 'Channels',
            'help' => 'Allow marketing-category emails (players must also opt in).', 'default' => false],
        ['key' => 'max_attempts', 'type' => 'int', 'label' => 'Max delivery attempts', 'group' => 'Delivery',
            'help' => 'After this many failed attempts an email is marked failed (dead letter).', 'default' => 5, 'min' => 1, 'max' => 20],
        ['key' => 'retry_backoff_minutes', 'type' => 'list', 'item_type' => 'int', 'label' => 'Retry backoff (minutes)', 'group' => 'Delivery',
            'help' => 'Wait before attempt 2, 3, ... (last value repeats).', 'default' => [1, 5, 15, 60, 240], 'min' => 1, 'max' => 20],
        ['key' => 'batch_size', 'type' => 'int', 'label' => 'Emails per scheduler run', 'group' => 'Delivery',
            'help' => 'How many queued emails ba:outbox sends per minute (shared-hosting mail limits).', 'default' => 50, 'min' => 1, 'max' => 500],
        ['key' => 'respect_quiet_hours', 'type' => 'bool', 'label' => 'Respect quiet hours', 'group' => 'Delivery',
            'help' => 'Delay non-essential emails until a player\'s quiet hours end.', 'default' => true],
        ['key' => 'test_allowlist', 'type' => 'list', 'item_type' => 'email', 'label' => 'Test-send allowlist', 'group' => 'Testing',
            'help' => 'Only these addresses may receive template test sends from the admin panel.', 'default' => ['admin@battleasia.gg'], 'max' => 50],
        ['key' => 'reply_to', 'type' => 'string', 'format' => 'email', 'label' => 'Reply-to address', 'group' => 'Sender',
            'help' => 'Optional Reply-To header for event emails. Leave empty to use the mail config default.', 'default' => '', 'nullable' => true],
    ],
];
