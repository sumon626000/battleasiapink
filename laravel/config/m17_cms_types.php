<?php

// Module 17 — CMS content types. Field types: string | text | markdown | url | image | select | int | date | list (of objects with `fields`).
// `url` (public path) uses {key}. Every type gets per-locale content + per-locale SEO (title, description, image, noindex).
return [
    'page' => [
        'label' => 'Page',
        'description' => 'Standalone public page at /p/{slug} (about, how-to, campaign pages).',
        'url' => '/p/{key}',
        'key_pattern' => '[a-z0-9][a-z0-9-]{1,79}',
        'fields' => [
            ['key' => 'title', 'type' => 'string', 'label' => 'Title', 'required' => true, 'max' => 160],
            ['key' => 'subtitle', 'type' => 'string', 'label' => 'Subtitle', 'max' => 300],
            ['key' => 'image', 'type' => 'image', 'label' => 'Hero image URL'],
            ['key' => 'body', 'type' => 'markdown', 'label' => 'Body', 'required' => true, 'max' => 60000],
            ['key' => 'cta_label', 'type' => 'string', 'label' => 'Button label', 'max' => 60],
            ['key' => 'cta_url', 'type' => 'url', 'label' => 'Button link'],
        ],
    ],
    'legal' => [
        'label' => 'Legal / policy page',
        'description' => 'Privacy policy and terms. Until a version is published the built-in translated text is shown.',
        'url_map' => ['privacy' => '/privacy-policy', 'terms' => '/terms-and-conditions'],
        'url' => '/p/{key}',
        'keys' => ['privacy', 'terms', 'cookies', 'refunds', 'fair-play'],
        'key_pattern' => '[a-z0-9][a-z0-9-]{1,79}',
        'fields' => [
            ['key' => 'title', 'type' => 'string', 'label' => 'Title', 'required' => true, 'max' => 160],
            ['key' => 'lead', 'type' => 'text', 'label' => 'Lead paragraph', 'max' => 600],
            ['key' => 'intro', 'type' => 'text', 'label' => 'Intro', 'max' => 2000],
            ['key' => 'effective_date', 'type' => 'date', 'label' => 'Effective date'],
            ['key' => 'sections', 'type' => 'list', 'label' => 'Sections', 'max' => 40, 'required' => true, 'fields' => [
                ['key' => 'heading', 'type' => 'string', 'label' => 'Heading', 'required' => true, 'max' => 160],
                ['key' => 'body', 'type' => 'markdown', 'label' => 'Body', 'required' => true, 'max' => 20000],
            ]],
        ],
    ],
    'game' => [
        'label' => 'Game landing page',
        'description' => 'Public landing page per game at /games/{slug}, with its upcoming tournaments.',
        'url' => '/games/{key}',
        'key_pattern' => '[a-z0-9][a-z0-9-]{1,79}',
        'fields' => [
            ['key' => 'title', 'type' => 'string', 'label' => 'Title', 'required' => true, 'max' => 160],
            ['key' => 'tagline', 'type' => 'string', 'label' => 'Tagline', 'max' => 300],
            ['key' => 'game_id', 'type' => 'int', 'label' => 'Linked game id (tournaments shown)', 'min' => 0],
            ['key' => 'image', 'type' => 'image', 'label' => 'Hero image URL'],
            ['key' => 'body', 'type' => 'markdown', 'label' => 'About the game', 'max' => 30000],
            ['key' => 'cta_label', 'type' => 'string', 'label' => 'Button label', 'max' => 60],
            ['key' => 'cta_url', 'type' => 'url', 'label' => 'Button link'],
        ],
    ],
    'banner' => [
        'label' => 'Banner',
        'description' => 'Scheduled promo banner shown in a placement (landing hero strip, play page, shop).',
        'placements' => ['landing_hero' => 'Landing — under the hero', 'landing_strip' => 'Landing — mid-page strip', 'play_top' => 'Signed-in Play — top', 'shop_top' => 'Shop — top'],
        'key_pattern' => '[a-z0-9][a-z0-9-]{1,79}',
        'fields' => [
            ['key' => 'eyebrow', 'type' => 'string', 'label' => 'Eyebrow', 'max' => 40],
            ['key' => 'title', 'type' => 'string', 'label' => 'Title', 'required' => true, 'max' => 120],
            ['key' => 'subtitle', 'type' => 'string', 'label' => 'Subtitle', 'max' => 240],
            ['key' => 'image', 'type' => 'image', 'label' => 'Image URL'],
            ['key' => 'cta_label', 'type' => 'string', 'label' => 'Button label', 'max' => 40],
            ['key' => 'cta_url', 'type' => 'url', 'label' => 'Button link'],
            ['key' => 'tone', 'type' => 'select', 'label' => 'Style', 'options' => ['violet' => 'Violet', 'navy' => 'Navy', 'gold' => 'Gold', 'light' => 'Light'], 'default' => 'violet'],
        ],
    ],
    'faq' => [
        'label' => 'FAQ list',
        'description' => 'Question/answer list. Key "landing" replaces the landing-page FAQ.',
        'keys' => ['landing', 'support'],
        'key_pattern' => '[a-z0-9][a-z0-9-]{1,79}',
        'fields' => [
            ['key' => 'title', 'type' => 'string', 'label' => 'Heading', 'max' => 120],
            ['key' => 'items', 'type' => 'list', 'label' => 'Questions', 'max' => 60, 'required' => true, 'fields' => [
                ['key' => 'q', 'type' => 'string', 'label' => 'Question', 'required' => true, 'max' => 240],
                ['key' => 'a', 'type' => 'text', 'label' => 'Answer', 'required' => true, 'max' => 3000],
                ['key' => 'topic', 'type' => 'select', 'label' => 'Topic', 'options' => ['payments' => 'Payments', 'fair' => 'Fair play', 'rooms' => 'Rooms', 'account' => 'Account', 'general' => 'General'], 'default' => 'general'],
            ]],
        ],
    ],
    'footer' => [
        'label' => 'Footer links',
        'description' => 'Extra footer link columns and note. Key "main".',
        'keys' => ['main'],
        'key_pattern' => '[a-z0-9][a-z0-9-]{1,79}',
        'fields' => [
            ['key' => 'note', 'type' => 'text', 'label' => 'Footer note', 'max' => 600],
            ['key' => 'columns', 'type' => 'list', 'label' => 'Link columns', 'max' => 6, 'fields' => [
                ['key' => 'title', 'type' => 'string', 'label' => 'Column title', 'required' => true, 'max' => 60],
                ['key' => 'links', 'type' => 'text', 'label' => 'Links (one per line: Label | /path or https://…)', 'max' => 3000],
            ]],
        ],
    ],
];
