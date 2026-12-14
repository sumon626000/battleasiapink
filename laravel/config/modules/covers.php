<?php

// Module 12 — Advanced profile cover photo system. Auto-discovered by the Settings Hub (System → Settings Hub → "Profile covers").
// Values here are only DEFAULTS; admins edit them live. Catalog data (categories, covers, prices, discounts, unlock rules)
// lives in the database and is managed in Admin → Engagement → Profile covers.
return [
    'label' => 'Profile covers',
    'description' => 'Cover gallery, BAC purchases, unlocks, custom uploads and moderation.',
    'group' => 'Experience',
    'order' => 20,
    'can_disable' => true,
    'enabled_default' => true,
    'permission' => 'covers.edit',
    'fields' => [
        // ---- uploads
        ['key' => 'custom_upload_enabled', 'type' => 'bool', 'label' => 'Allow custom cover uploads', 'default' => true, 'public' => true, 'group' => 'Custom uploads'],
        ['key' => 'animated_upload_enabled', 'type' => 'bool', 'label' => 'Allow animated (GIF) uploads', 'default' => false, 'public' => true, 'group' => 'Custom uploads'],
        ['key' => 'upload_formats', 'type' => 'list', 'item_type' => 'string', 'label' => 'Allowed upload formats', 'default' => ['jpeg', 'png', 'webp', 'gif'],
            'options' => ['jpeg', 'png', 'webp', 'gif'], 'public' => true, 'group' => 'Custom uploads', 'help' => 'Real file content is checked; the extension is ignored. GIF is only accepted as animated when animated uploads are on (a single-frame GIF is treated as a still).'],
        ['key' => 'upload_max_kb', 'type' => 'int', 'label' => 'Max upload size (KB)', 'default' => 5120, 'min' => 100, 'max' => 20480, 'public' => true, 'group' => 'Custom uploads'],
        ['key' => 'upload_min_width', 'type' => 'int', 'label' => 'Min width (px)', 'default' => 800, 'min' => 100, 'max' => 4000, 'public' => true, 'group' => 'Custom uploads'],
        ['key' => 'upload_min_height', 'type' => 'int', 'label' => 'Min height (px)', 'default' => 200, 'min' => 50, 'max' => 4000, 'public' => true, 'group' => 'Custom uploads'],
        ['key' => 'upload_max_width', 'type' => 'int', 'label' => 'Max width (px)', 'default' => 6000, 'min' => 400, 'max' => 10000, 'public' => true, 'group' => 'Custom uploads'],
        ['key' => 'upload_max_height', 'type' => 'int', 'label' => 'Max height (px)', 'default' => 6000, 'min' => 100, 'max' => 10000, 'public' => true, 'group' => 'Custom uploads'],
        ['key' => 'animated_max_kb', 'type' => 'int', 'label' => 'Max animated size (KB)', 'default' => 3072, 'min' => 100, 'max' => 20480, 'public' => true, 'group' => 'Custom uploads'],
        ['key' => 'animated_max_frames', 'type' => 'int', 'label' => 'Max animation frames', 'default' => 120, 'min' => 2, 'max' => 1000, 'public' => true, 'group' => 'Custom uploads'],
        ['key' => 'animated_max_seconds', 'type' => 'int', 'label' => 'Max animation duration (s)', 'default' => 10, 'min' => 1, 'max' => 60, 'public' => true, 'group' => 'Custom uploads'],
        ['key' => 'max_pending_uploads', 'type' => 'int', 'label' => 'Pending uploads per user', 'default' => 2, 'min' => 1, 'max' => 20, 'group' => 'Custom uploads'],
        ['key' => 'daily_upload_limit', 'type' => 'int', 'label' => 'Uploads per user per day', 'default' => 5, 'min' => 1, 'max' => 100, 'group' => 'Custom uploads'],
        // ---- moderation
        ['key' => 'require_moderation', 'type' => 'bool', 'label' => 'Uploads need moderator approval', 'default' => true, 'group' => 'Moderation',
            'help' => 'Off = uploads are approved automatically after validation (not recommended). The current cover stays until approval.'],
        ['key' => 'report_threshold', 'type' => 'int', 'label' => 'Reports to move a cover into the Reported queue', 'default' => 1, 'min' => 1, 'max' => 100, 'group' => 'Moderation'],
        ['key' => 'auto_hide_reports', 'type' => 'int', 'label' => 'Reports to hide a cover until review (0 = never)', 'default' => 5, 'min' => 0, 'max' => 1000, 'group' => 'Moderation'],
        ['key' => 'rejection_reasons', 'type' => 'list', 'item_type' => 'string', 'label' => 'Rejection reasons (presets)', 'max' => 30, 'group' => 'Moderation',
            'default' => ['Nudity or sexual content', 'Violence or gore', 'Hate or harassment', 'Copyrighted or trademarked material', 'Personal information', 'Spam or advertising', 'Low quality or unreadable', 'Impersonation']],
        ['key' => 'appeal_text', 'type' => 'text', 'label' => 'Appeal instructions shown to rejected users', 'public' => true, 'group' => 'Moderation',
            'default' => 'Think this was a mistake? Contact Support with your upload number and we will review it again.'],
        // ---- media
        ['key' => 'output_max_width', 'type' => 'int', 'label' => 'Stored cover width (px)', 'default' => 1920, 'min' => 640, 'max' => 3840, 'group' => 'Media'],
        ['key' => 'webp_quality', 'type' => 'int', 'label' => 'WebP quality', 'default' => 82, 'min' => 40, 'max' => 100, 'group' => 'Media'],
        ['key' => 'target_kb', 'type' => 'int', 'label' => 'Cover size budget (KB)', 'default' => 250, 'min' => 50, 'max' => 2000, 'group' => 'Media', 'help' => 'Spec 13.1 budget. Quality/size is stepped down until it fits.'],
        ['key' => 'thumb_width', 'type' => 'int', 'label' => 'Thumbnail width (px)', 'default' => 480, 'min' => 160, 'max' => 1200, 'group' => 'Media'],
        // ---- store
        ['key' => 'daily_purchase_limit', 'type' => 'int', 'label' => 'Cover purchases per user per day (0 = no limit)', 'default' => 20, 'min' => 0, 'max' => 1000, 'group' => 'Store'],
        ['key' => 'refund_window_hours', 'type' => 'int', 'label' => 'Refund window (hours after purchase)', 'default' => 72, 'min' => 0, 'max' => 8760, 'group' => 'Store',
            'help' => 'Refunds are done by admins (Entitlements → Purchases). Outside the window a refund needs the covers.refund_override reason.'],
        ['key' => 'refund_policy', 'type' => 'text', 'label' => 'Refund & revocation policy (shown before purchase)', 'public' => true, 'group' => 'Store',
            'default' => 'Covers are digital items. Purchases are final once the cover is used, except for billing errors reported to Support within 72 hours. A refunded or revoked cover is removed from your collection; your purchase receipt stays in your history. Covers you own are never removed when an offer ends, unless the cover was sold as time-limited (shown before purchase).'],
        ['key' => 'history_size', 'type' => 'int', 'label' => 'Previous covers kept per user', 'default' => 8, 'min' => 1, 'max' => 30, 'public' => true, 'group' => 'Store'],
        // ---- notifications
        ['key' => 'notify_unlocks', 'type' => 'bool', 'label' => 'Notify players when a cover unlocks', 'default' => true, 'group' => 'Notifications'],
    ],
];
