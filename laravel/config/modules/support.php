<?php

// Module 18 — Advanced Support & Dispute Management (+ Module 07 Help center). Read via App\Support\Settings.
return [
    'label' => 'Support & disputes',
    'description' => 'Ticket categories, priorities, SLA targets, business hours, escalation, attachments, reopen window, satisfaction survey, disputes and retention.',
    'group' => 'Support',
    'order' => 10,
    'can_disable' => true,
    'enabled_default' => true,
    'permission' => 'support.manage',
    'fields' => [
        // ---- Tickets ----
        ['key' => 'categories', 'type' => 'json', 'group' => 'Tickets', 'public' => true, 'label' => 'Ticket categories',
            'help' => 'List of {key, label, default_priority (low|normal|high|urgent), enabled}. Keys are stored on tickets; do not rename keys that are in use.',
            'default' => [
                ['key' => 'account', 'label' => 'Account', 'default_priority' => 'normal', 'enabled' => true],
                ['key' => 'wallet', 'label' => 'Wallet & payments', 'default_priority' => 'high', 'enabled' => true],
                ['key' => 'tournament', 'label' => 'Tournament & matches', 'default_priority' => 'normal', 'enabled' => true],
                ['key' => 'shop', 'label' => 'Shop & orders', 'default_priority' => 'normal', 'enabled' => true],
                ['key' => 'referral', 'label' => 'Referral & rewards', 'default_priority' => 'low', 'enabled' => true],
                ['key' => 'technical', 'label' => 'Technical problem', 'default_priority' => 'normal', 'enabled' => true],
            ]],
        ['key' => 'priority_labels', 'type' => 'json', 'group' => 'Tickets', 'label' => 'Priority labels',
            'help' => 'Display labels for the fixed priorities low, normal, high, urgent.',
            'default' => ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent']],
        ['key' => 'tags', 'type' => 'list', 'item_type' => 'string', 'group' => 'Tickets', 'label' => 'Suggested tags', 'max' => 60,
            'default' => ['vip', 'bug', 'payment-proof', 'refund', 'fraud-check', 'follow-up']],
        ['key' => 'max_open_tickets', 'type' => 'int', 'group' => 'Tickets', 'label' => 'Max open tickets per user', 'default' => 5, 'min' => 1, 'max' => 50, 'public' => true],
        ['key' => 'subject_max', 'type' => 'int', 'group' => 'Tickets', 'label' => 'Subject max length', 'default' => 120, 'min' => 20, 'max' => 200],
        ['key' => 'message_max', 'type' => 'int', 'group' => 'Tickets', 'label' => 'Message max length', 'default' => 4000, 'min' => 200, 'max' => 20000, 'public' => true],

        // ---- SLA & business hours ----
        ['key' => 'sla_first_response_minutes', 'type' => 'json', 'group' => 'SLA & business hours', 'label' => 'First-response target (minutes, by priority)',
            'default' => ['low' => 1440, 'normal' => 480, 'high' => 120, 'urgent' => 30]],
        ['key' => 'sla_resolution_minutes', 'type' => 'json', 'group' => 'SLA & business hours', 'label' => 'Resolution target (minutes, by priority)',
            'default' => ['low' => 4320, 'normal' => 2880, 'high' => 1440, 'urgent' => 240]],
        ['key' => 'business_hours_enabled', 'type' => 'bool', 'group' => 'SLA & business hours', 'label' => 'Count SLA only in business hours', 'default' => false],
        ['key' => 'business_hours', 'type' => 'json', 'group' => 'SLA & business hours', 'label' => 'Business hours',
            'help' => '{timezone, days (1=Mon..7=Sun), start "HH:MM", end "HH:MM"}', 'public' => true,
            'default' => ['timezone' => 'Asia/Dhaka', 'days' => [1, 2, 3, 4, 5, 6, 7], 'start' => '10:00', 'end' => '22:00']],
        ['key' => 'due_soon_minutes', 'type' => 'int', 'group' => 'SLA & business hours', 'label' => '"Due soon" warning (minutes before target)', 'default' => 60, 'min' => 5, 'max' => 1440],

        // ---- Escalation ----
        ['key' => 'escalate_on_breach', 'type' => 'bool', 'group' => 'Escalation', 'label' => 'Escalate tickets that miss the first-response target', 'default' => true],
        ['key' => 'escalation_bump_priority', 'type' => 'bool', 'group' => 'Escalation', 'label' => 'Raise priority one step on escalation', 'default' => true],
        ['key' => 'escalation_notify_assignee', 'type' => 'bool', 'group' => 'Escalation', 'label' => 'Notify the assignee when a ticket escalates', 'default' => true],
        ['key' => 'escalation_rules', 'type' => 'json', 'group' => 'Escalation', 'label' => 'Extra escalation rules',
            'help' => 'List of {category?, priority?, unanswered_minutes} — a ticket matching the rule that waits longer than unanswered_minutes for staff escalates.',
            'default' => [['category' => 'wallet', 'unanswered_minutes' => 240]]],

        // ---- Attachments ----
        ['key' => 'attachment_max_mb', 'type' => 'decimal', 'group' => 'Attachments', 'label' => 'Max file size (MB)', 'default' => 5, 'min' => 0.1, 'max' => 50, 'scale' => 1, 'public' => true],
        ['key' => 'attachment_max_per_message', 'type' => 'int', 'group' => 'Attachments', 'label' => 'Max files per message', 'default' => 5, 'min' => 1, 'max' => 10, 'public' => true],
        ['key' => 'attachment_types', 'type' => 'list', 'item_type' => 'string', 'group' => 'Attachments', 'label' => 'Allowed types', 'public' => true,
            'options' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf', 'video/mp4'],
            'default' => ['image/jpeg', 'image/png', 'image/webp', 'application/pdf']],
        ['key' => 'reencode_images', 'type' => 'bool', 'group' => 'Attachments', 'label' => 'Re-encode images (strips metadata and hidden payloads)', 'default' => true],
        ['key' => 'signed_url_ttl_seconds', 'type' => 'int', 'group' => 'Attachments', 'label' => 'Evidence link lifetime (seconds)', 'default' => 300, 'min' => 30, 'max' => 3600],

        // ---- Reopen & survey ----
        ['key' => 'reopen_window_days', 'type' => 'int', 'group' => 'Reopen & survey', 'label' => 'Reopen window after resolve (days)', 'default' => 7, 'min' => 0, 'max' => 90, 'public' => true],
        ['key' => 'max_reopens', 'type' => 'int', 'group' => 'Reopen & survey', 'label' => 'Max reopens per ticket', 'default' => 2, 'min' => 0, 'max' => 10, 'public' => true],
        ['key' => 'auto_close_days', 'type' => 'int', 'group' => 'Reopen & survey', 'label' => 'Auto-close resolved tickets after (days)', 'default' => 7, 'min' => 1, 'max' => 90, 'public' => true],
        ['key' => 'waiting_user_autoclose_days', 'type' => 'int', 'group' => 'Reopen & survey', 'label' => 'Resolve tickets waiting for the user after (days, 0 = never)', 'default' => 0, 'min' => 0, 'max' => 90],
        ['key' => 'survey_enabled', 'type' => 'bool', 'group' => 'Reopen & survey', 'label' => 'Ask for a satisfaction rating after resolve', 'default' => true, 'public' => true],
        ['key' => 'survey_question', 'type' => 'string', 'group' => 'Reopen & survey', 'label' => 'Survey question', 'default' => 'How happy are you with the support you received?', 'max_length' => 160, 'public' => true],

        // ---- Disputes ----
        ['key' => 'dispute_evidence_hours', 'type' => 'int', 'group' => 'Disputes', 'label' => 'Evidence deadline after opening (hours)', 'default' => 48, 'min' => 1, 'max' => 720, 'public' => true],
        ['key' => 'dispute_decision_hours', 'type' => 'int', 'group' => 'Disputes', 'label' => 'Decision target after opening (hours)', 'default' => 72, 'min' => 1, 'max' => 720],
        ['key' => 'dispute_appeal_days', 'type' => 'int', 'group' => 'Disputes', 'label' => 'Appeal window after decision (days, 0 = no appeals)', 'default' => 3, 'min' => 0, 'max' => 60, 'public' => true],
        ['key' => 'appeal_different_reviewer', 'type' => 'bool', 'group' => 'Disputes', 'label' => 'Appeal must be decided by a different reviewer', 'default' => true],
        ['key' => 'max_refund_bac', 'type' => 'decimal', 'group' => 'Disputes', 'label' => 'Max refund / compensation per case (BAC)', 'default' => 5000, 'min' => 0, 'max' => 1000000, 'scale' => 2],
        ['key' => 'refund_second_approver', 'type' => 'bool', 'group' => 'Disputes', 'label' => 'Financial outcome must be executed by a different staff member than the decider', 'default' => false],
        ['key' => 'dispute_linked_types', 'type' => 'list', 'item_type' => 'string', 'group' => 'Disputes', 'label' => 'What can be disputed', 'public' => true,
            'options' => ['match', 'transaction', 'deposit', 'withdrawal', 'order', 'market_order'], 'default' => ['match', 'transaction', 'deposit', 'withdrawal', 'order', 'market_order']], // market_order: M11

        // ---- Notifications ----
        ['key' => 'notify_on_reply', 'type' => 'bool', 'group' => 'Notifications', 'label' => 'Notify users of staff replies', 'default' => true],
        ['key' => 'notify_on_status', 'type' => 'bool', 'group' => 'Notifications', 'label' => 'Notify users of status changes', 'default' => true],
        ['key' => 'notify_staff_new_ticket', 'type' => 'bool', 'group' => 'Notifications', 'label' => 'Notify the assignee of new user replies', 'default' => true],

        // ---- Abuse limits ----
        ['key' => 'tickets_per_hour', 'type' => 'int', 'group' => 'Abuse limits', 'label' => 'New tickets per user per hour', 'default' => 5, 'min' => 1, 'max' => 100],
        ['key' => 'replies_per_minute', 'type' => 'int', 'group' => 'Abuse limits', 'label' => 'Replies per user per minute', 'default' => 10, 'min' => 1, 'max' => 120],
        ['key' => 'uploads_per_hour', 'type' => 'int', 'group' => 'Abuse limits', 'label' => 'Uploads per user per hour', 'default' => 40, 'min' => 1, 'max' => 500],
        ['key' => 'disputes_per_day', 'type' => 'int', 'group' => 'Abuse limits', 'label' => 'Disputes per user per day', 'default' => 5, 'min' => 1, 'max' => 100],

        // ---- Retention ----
        ['key' => 'retention_days', 'type' => 'int', 'group' => 'Retention', 'label' => 'Purge closed tickets after (days, 0 = keep forever)',
            'help' => 'Message bodies are replaced with a retention notice and evidence files deleted. Tickets / disputes on legal hold are never purged; dispute decision history is kept.', 'default' => 365, 'min' => 0, 'max' => 3650],
        ['key' => 'orphan_upload_hours', 'type' => 'int', 'group' => 'Retention', 'label' => 'Delete uploads never attached to a ticket after (hours)', 'default' => 24, 'min' => 1, 'max' => 168],

        // ---- Help center ----
        ['key' => 'help_center_enabled', 'type' => 'bool', 'group' => 'Help center', 'label' => 'Show the help center', 'default' => true, 'public' => true],
        ['key' => 'contact_hint', 'type' => 'string', 'group' => 'Help center', 'label' => '"Still need help?" text', 'default' => 'Our team replies inside the SLA shown on your ticket.', 'max_length' => 200, 'public' => true],
    ],
];
