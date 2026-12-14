<?php

// Foundation (M00) — platform-wide settings. Read with Settings::get('core.<key>').
return [
    'label' => 'Core platform',
    'description' => 'Site-wide switches and contact details shared by every module.',
    'group' => 'Platform',
    'order' => 1,
    'can_disable' => false,
    'fields' => [
        ['key' => 'maintenance_mode', 'type' => 'bool', 'label' => 'Maintenance mode', 'group' => 'Availability',
            'help' => 'Shows a maintenance banner on the player site and app. Admin panel keeps working.', 'default' => false, 'public' => true],
        ['key' => 'maintenance_message', 'type' => 'text', 'label' => 'Maintenance message', 'group' => 'Availability',
            'help' => 'Shown to players while maintenance mode is on.', 'default' => 'We are upgrading Battle Asia. Please check back shortly.', 'max_length' => 500, 'public' => true],
        ['key' => 'support_email', 'type' => 'string', 'label' => 'Support email', 'group' => 'Contact', 'format' => 'email',
            'help' => 'Public support address used in emails and help pages.', 'default' => 'support@battleasia.gg', 'public' => true],
        ['key' => 'default_timezone', 'type' => 'string', 'label' => 'Default timezone', 'group' => 'Localization', 'format' => 'timezone',
            'help' => 'IANA timezone used for schedules and digests when a user has not set one.', 'default' => 'Asia/Dhaka', 'public' => true],
        ['key' => 'default_locale', 'type' => 'select', 'label' => 'Default language', 'group' => 'Localization',
            'options' => ['en' => 'English', 'bn' => 'Bangla', 'hi' => 'Hindi', 'ur' => 'Urdu', 'zh' => 'Chinese'], 'default' => 'en', 'public' => true],
    ],
];
