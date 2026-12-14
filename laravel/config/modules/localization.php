<?php

// Module 17 — Localization: locale activation, fallback, RTL, user language, formatting.
return [
    'label' => 'Languages & localization',
    'description' => 'Active languages, fallback language, right-to-left languages, number/date formatting and the user language preference.',
    'group' => 'Content & SEO',
    'order' => 40,
    'can_disable' => false,
    'permission' => 'translations.edit',
    'fields' => [
        ['key' => 'enabled_locales', 'type' => 'list', 'item_type' => 'string', 'public' => true, 'label' => 'Active languages',
            'options' => ['en' => 'English', 'bn' => 'বাংলা', 'hi' => 'हिन्दी', 'ur' => 'اردو', 'zh' => '中文'],
            'default' => ['en', 'bn', 'hi', 'ur', 'zh']],
        ['key' => 'default_locale', 'type' => 'select', 'public' => true, 'label' => 'Default language',
            'options' => ['en' => 'English', 'bn' => 'বাংলা', 'hi' => 'हिन्दी', 'ur' => 'اردو', 'zh' => '中文'], 'default' => 'en'],
        ['key' => 'fallback_locale', 'type' => 'select', 'public' => true, 'label' => 'Fallback language (missing strings / content)',
            'options' => ['en' => 'English', 'bn' => 'বাংলা'], 'default' => 'en'],
        ['key' => 'rtl_locales', 'type' => 'list', 'item_type' => 'string', 'public' => true, 'label' => 'Right-to-left languages',
            'options' => ['ur' => 'اردو', 'en' => 'English', 'bn' => 'বাংলা', 'hi' => 'हिन्दी', 'zh' => '中文'], 'default' => ['ur']],
        ['key' => 'detect_browser_language', 'type' => 'bool', 'public' => true, 'label' => 'Use the browser language on first visit', 'default' => true],
        ['key' => 'sync_user_language', 'type' => 'bool', 'public' => true, 'label' => 'Save the language on the account (follows the user across devices)', 'default' => true],
        ['key' => 'intl_tags', 'type' => 'json', 'public' => true, 'label' => 'Formatting locale per language (Intl tag)',
            'help' => 'Used for number/date/time display only. Money calculations never depend on the display language.',
            'default' => ['en' => 'en-GB', 'bn' => 'bn-BD', 'hi' => 'hi-IN', 'ur' => 'ur-PK', 'zh' => 'zh-CN']],
        ['key' => 'native_digits', 'type' => 'bool', 'public' => true, 'label' => 'Use native digits (e.g. ১২৩ for Bangla)', 'default' => false],
        ['key' => 'default_timezone', 'type' => 'string', 'format' => 'timezone', 'public' => true, 'label' => 'Default display timezone', 'default' => 'Asia/Dhaka'],
    ],
];
