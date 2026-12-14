<?php

// Module 18 — support ticket + dispute events (spec 14.2 "Support and announcements" + tournament "dispute update").
// Emitted by App\Support\M18\Tickets / Disputes. `cta_url` is passed per emit to deep-link the ticket/case.
$cta = 'https://battleasia.gg/user/support/tickets';
$dcta = 'https://battleasia.gg/user/support/disputes';

return [
    'support.ticket_created' => [
        'category' => 'support', 'essential' => false, 'label' => 'Ticket created',
        'variables' => ['number', 'subject', 'category', 'first_response'],
        'samples' => ['number' => 'T-000123', 'subject' => 'Deposit not credited', 'category' => 'Wallet & payments', 'first_response' => '2 hours'],
        'default_subject' => 'We got your request {{number}}',
        'default_body' => "Hi {{name}}, your support ticket {{number}} \"{{subject}}\" ({{category}}) is in our queue. Expected first response: within {{first_response}}.",
        'cta_url' => $cta, 'cta_label' => 'View ticket',
    ],
    'support.ticket_replied' => [
        'category' => 'support', 'essential' => false, 'label' => 'Support replied',
        'variables' => ['number', 'subject', 'preview'],
        'samples' => ['number' => 'T-000123', 'subject' => 'Deposit not credited', 'preview' => 'Thanks, we checked the transaction…'],
        'default_subject' => 'New reply on {{number}}',
        'default_body' => "Hi {{name}}, support replied to {{number}} \"{{subject}}\": {{preview}}",
        'cta_url' => $cta, 'cta_label' => 'Read reply',
    ],
    'support.ticket_status_changed' => [
        'category' => 'support', 'essential' => false, 'label' => 'Ticket status changed',
        'variables' => ['number', 'subject', 'status', 'reason'],
        'samples' => ['number' => 'T-000123', 'subject' => 'Deposit not credited', 'status' => 'Waiting for you', 'reason' => 'Please upload the payment screenshot'],
        'default_subject' => '{{number}} is now: {{status}}',
        'default_body' => "Hi {{name}}, your ticket {{number}} \"{{subject}}\" is now {{status}}. {{reason}}",
        'cta_url' => $cta, 'cta_label' => 'View ticket',
    ],
    'support.ticket_resolved' => [
        'category' => 'support', 'essential' => false, 'label' => 'Ticket resolved',
        'variables' => ['number', 'subject', 'reopen_days'],
        'samples' => ['number' => 'T-000123', 'subject' => 'Deposit not credited', 'reopen_days' => '7'],
        'default_subject' => 'Resolved: {{number}}',
        'default_body' => "Hi {{name}}, we marked {{number}} \"{{subject}}\" as resolved. Not fixed? You can reopen it within {{reopen_days}} days. Please rate your support experience.",
        'cta_url' => $cta, 'cta_label' => 'Rate support',
    ],
    'support.ticket_reopened' => [
        'category' => 'support', 'essential' => false, 'label' => 'Ticket reopened',
        'variables' => ['number', 'subject'],
        'samples' => ['number' => 'T-000123', 'subject' => 'Deposit not credited'],
        'default_subject' => 'Reopened: {{number}}',
        'default_body' => "Hi {{name}}, ticket {{number}} \"{{subject}}\" is open again. Our team will reply soon.",
        'cta_url' => $cta, 'cta_label' => 'View ticket',
    ],
    'support.staff_escalation' => [
        'category' => 'support', 'essential' => true, 'label' => 'Staff: ticket escalated / assigned',
        'variables' => ['number', 'subject', 'priority', 'reason'],
        'samples' => ['number' => 'T-000123', 'subject' => 'Deposit not credited', 'priority' => 'Urgent', 'reason' => 'First-response SLA missed'],
        'default_subject' => '[Support] {{number}} needs you ({{priority}})',
        'default_body' => "Ticket {{number}} \"{{subject}}\" needs attention: {{reason}}.",
        'channels' => ['in_app', 'email'],
        'cta_url' => 'https://admin.battleasia.gg/support/tickets', 'cta_label' => 'Open workspace',
    ],
    'support.dispute_opened' => [
        'category' => 'support', 'essential' => true, 'label' => 'Dispute opened',
        'variables' => ['case', 'subject', 'evidence_deadline'],
        'samples' => ['case' => 'D-42', 'subject' => 'Match result: Erangel Classic', 'evidence_deadline' => 'Dec 15, 8:00 PM'],
        'default_subject' => 'Dispute {{case}} opened',
        'default_body' => "Hi {{name}}, your dispute {{case}} \"{{subject}}\" is open. Add any evidence before {{evidence_deadline}}. A reviewer will decide and tell you the result.",
        'cta_url' => $dcta, 'cta_label' => 'View case',
    ],
    'support.dispute_update' => [
        'category' => 'support', 'essential' => false, 'label' => 'Dispute update',
        'variables' => ['case', 'subject', 'status', 'reason'],
        'samples' => ['case' => 'D-42', 'subject' => 'Match result: Erangel Classic', 'status' => 'Needs more evidence', 'reason' => 'Please upload the end-of-match screen'],
        'default_subject' => 'Dispute {{case}}: {{status}}',
        'default_body' => "Hi {{name}}, your dispute {{case}} \"{{subject}}\" is now {{status}}. {{reason}}",
        'cta_url' => $dcta, 'cta_label' => 'View case',
    ],
    'support.dispute_decision' => [
        'category' => 'support', 'essential' => true, 'label' => 'Dispute decision',
        'variables' => ['case', 'subject', 'decision', 'reason', 'outcome', 'appeal_deadline'],
        'samples' => ['case' => 'D-42', 'subject' => 'Match result: Erangel Classic', 'decision' => 'Upheld', 'reason' => 'Screenshot confirms 2nd place', 'outcome' => 'Refund of 25 BAC', 'appeal_deadline' => 'Dec 18'],
        'default_subject' => 'Decision on dispute {{case}}: {{decision}}',
        'default_body' => "Hi {{name}}, a reviewer decided your dispute {{case}} \"{{subject}}\": {{decision}}. Reason: {{reason}}. Outcome: {{outcome}}. You can appeal until {{appeal_deadline}}.",
        'cta_url' => $dcta, 'cta_label' => 'View decision',
    ],
    'support.dispute_appeal' => [
        'category' => 'support', 'essential' => true, 'label' => 'Dispute appeal received / decided',
        'variables' => ['case', 'subject', 'status', 'reason'],
        'samples' => ['case' => 'D-42', 'subject' => 'Match result: Erangel Classic', 'status' => 'Appeal received', 'reason' => ''],
        'default_subject' => 'Dispute {{case}}: {{status}}',
        'default_body' => "Hi {{name}}, dispute {{case}} \"{{subject}}\": {{status}}. {{reason}}",
        'cta_url' => $dcta, 'cta_label' => 'View case',
    ],
    'support.dispute_outcome' => [
        'category' => 'wallet', 'essential' => true, 'label' => 'Dispute refund / correction credited',
        'variables' => ['case', 'amount', 'action', 'reference'],
        'samples' => ['case' => 'D-42', 'amount' => '25 BAC', 'action' => 'Refund', 'reference' => 'L-1201'],
        'default_subject' => '{{action}} credited: {{amount}}',
        'default_body' => "Hi {{name}}, {{amount}} was credited to your wallet for dispute {{case}} ({{action}}). Ledger reference {{reference}}.",
        'cta_url' => 'https://battleasia.gg/user/wallet', 'cta_label' => 'View wallet',
    ],
];
