<?php

// Module 17 — CMS (pages, legal pages, game landings, banners, FAQ, footer). Read via App\Support\Settings.
return [
    'label' => 'CMS content',
    'description' => 'Admin-managed pages, legal pages, game landing pages, banners, FAQ and footer links with draft / preview / schedule / publish / rollback.',
    'group' => 'Content & SEO',
    'order' => 10,
    'can_disable' => true,
    'enabled_default' => true,
    'permission' => 'cms.publish',
    'fields' => [
        ['key' => 'preview_ttl_minutes', 'type' => 'int', 'label' => 'Preview link lifetime (minutes)', 'default' => 60, 'min' => 5, 'max' => 1440,
            'help' => 'Signed preview links let staff view a draft on the live site (mobile/desktop) without publishing it.'],
        ['key' => 'legal_fallback', 'type' => 'bool', 'label' => 'Fall back to built-in legal text', 'default' => true,
            'help' => 'When no published CMS version exists for Privacy / Terms, show the built-in translated text.'],
        ['key' => 'max_banners_per_placement', 'type' => 'int', 'label' => 'Max banners shown per placement', 'default' => 3, 'min' => 1, 'max' => 10, 'public' => true],
        ['key' => 'banner_rotate_seconds', 'type' => 'int', 'label' => 'Banner rotation (seconds, 0 = off)', 'default' => 7, 'min' => 0, 'max' => 60, 'public' => true],
        ['key' => 'pages_in_search', 'type' => 'bool', 'label' => 'Include CMS pages in global search', 'default' => true],
    ],
];
