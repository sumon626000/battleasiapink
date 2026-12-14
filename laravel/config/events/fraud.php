<?php

// Module 20 — fraud center notifications to the affected player (no risk details, never the signals).
return [
    'fraud.verification_required' => [
        'category' => 'account',
        'essential' => true,
        'label' => 'Account verification required',
        'variables' => ['reference'],
        'samples' => ['reference' => 'FC-12'],
        'default_subject' => 'Please verify your account',
        'default_body' => "Hi {{name}}, our team needs to verify your account before withdrawals, transfers and reward claims can continue. Please contact support and quote {{reference}}.",
        'cta_url' => 'https://battleasia.gg/user/support/tickets/new?category=account',
        'cta_label' => 'Contact support',
    ],
    'fraud.wallet_hold' => [
        'category' => 'wallet',
        'essential' => true,
        'label' => 'Wallet under review',
        'variables' => ['reference'],
        'samples' => ['reference' => 'FC-12'],
        'default_subject' => 'Your wallet is under review',
        'default_body' => "Hi {{name}}, withdrawals and transfers on your account are paused while our team reviews recent activity (reference {{reference}}). Your balance is safe. Contact support if you have questions.",
        'cta_url' => 'https://battleasia.gg/user/support/tickets/new?category=wallet',
        'cta_label' => 'Contact support',
    ],
    'fraud.review_cleared' => [
        'category' => 'account',
        'essential' => true,
        'label' => 'Account review finished',
        'variables' => ['reference'],
        'samples' => ['reference' => 'FC-12'],
        'default_subject' => 'Your account review is finished',
        'default_body' => "Hi {{name}}, the review {{reference}} is finished and the restriction on your account has been lifted.",
    ],
];
