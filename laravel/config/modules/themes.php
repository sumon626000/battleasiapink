<?php

// Module 02 — User color themes. Admin UI: Admin -> System -> Color themes (dedicated editor) or the Settings Hub.
// Keys are fixed (violet, blue, cyan, emerald, orange, rose, crimson, gold); names, colours and enable flags are editable.
// Clients always receive a sanitised copy via App\Support\Themes (GET /api/v2/themes) — never raw hub JSON.
return [
    'label' => 'Color themes',
    'description' => 'Eight selectable color themes. Only primary, accent, border and highlight colours change; layout, cards and buttons stay the same.',
    'group' => 'Experience',
    'order' => 5,
    'can_disable' => true,
    'enabled_default' => true,
    'fields' => [
        ['key' => 'default_theme', 'type' => 'select', 'label' => 'Default theme', 'group' => 'General',
            'help' => 'Shown to guests, new players and anyone whose saved theme is disabled. Always kept enabled.',
            'options' => [
                'violet' => 'Violet', 'blue' => 'Blue', 'cyan' => 'Cyan', 'emerald' => 'Emerald',
                'orange' => 'Orange', 'rose' => 'Rose', 'crimson' => 'Crimson', 'gold' => 'Gold',
            ],
            'default' => 'violet', 'public' => true],
        ['key' => 'allow_guest_choice', 'type' => 'bool', 'label' => 'Guests can pick a theme', 'group' => 'General',
            'help' => 'Signed-out visitors may preview/choose a theme (stored only in their browser).', 'default' => true, 'public' => true],
        ['key' => 'themes', 'type' => 'json', 'label' => 'Theme palettes', 'group' => 'Palettes',
            'help' => 'List of 8 themes {key, name, primary, primary_2, primary_3, accent, highlight, border, enabled}. Use the Color themes page for a validated editor; invalid colours fall back to the shipped palette.',
            'default' => \App\Support\Themes::defaults(), 'public' => true],
    ],
];
