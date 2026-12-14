<?php

// Module 11 — Gaming marketplace order events (emitted by App\Support\M11\Orders). Never put codes in these.
return [
    'market.order_placed' => [
        'category' => 'shop', 'essential' => true, 'label' => 'Order placed',
        'variables' => ['name', 'order', 'items', 'amount', 'reason', 'note'],
        'samples' => ['order' => 'MO-20261213-7K2Q', 'items' => '325 UC × 1', 'amount' => '540.00 BAC', 'reason' => 'Supplier out of stock', 'note' => 'Delivered to UID 5123…'],
        'default_subject' => 'Order {{order}} placed: {{items}}',
        'default_body' => "Hi {{name}}, we received your order {{order}} ({{items}}). {{amount}} is held from your wallet until it is delivered.

Track it any time in My Orders.",
        'in_app_title' => 'Order placed: {{order}}',
        'in_app_body' => '{{items}} · {{amount}} held until delivery',
        'cta_url' => 'https://shop.battleasia.gg/user/store/orders', 'cta_label' => 'Open My Orders',
    ],
    'market.order_on_hold' => [
        'category' => 'shop', 'essential' => true, 'label' => 'Order on hold for review',
        'variables' => ['name', 'order', 'items', 'amount', 'reason', 'note'],
        'samples' => ['order' => 'MO-20261213-7K2Q', 'items' => '325 UC × 1', 'amount' => '540.00 BAC', 'reason' => 'Supplier out of stock', 'note' => 'Delivered to UID 5123…'],
        'default_subject' => 'Order {{order}} is being reviewed',
        'default_body' => "Hi {{name}}, your order {{order}} is waiting for a quick security review before delivery. Your {{amount}} stays held, not spent. We will update you shortly.",
        'in_app_title' => 'Order {{order}} under review',
        'in_app_body' => 'Security review before delivery. {{amount}} stays held.',
        'cta_url' => 'https://shop.battleasia.gg/user/store/orders', 'cta_label' => 'Open My Orders',
    ],
    'market.order_processing' => [
        'category' => 'shop', 'essential' => false, 'label' => 'Order processing',
        'variables' => ['name', 'order', 'items', 'amount', 'reason', 'note'],
        'samples' => ['order' => 'MO-20261213-7K2Q', 'items' => '325 UC × 1', 'amount' => '540.00 BAC', 'reason' => 'Supplier out of stock', 'note' => 'Delivered to UID 5123…'],
        'default_subject' => 'Order {{order}} is being processed',
        'default_body' => "Hi {{name}}, our team has picked up your order {{order}} and is delivering it now.",
        'in_app_title' => 'Processing: {{order}}',
        'in_app_body' => 'Our team is delivering your order now.',
        'cta_url' => 'https://shop.battleasia.gg/user/store/orders', 'cta_label' => 'Open My Orders',
    ],
    'market.order_delivered' => [
        'category' => 'shop', 'essential' => true, 'label' => 'Order delivered',
        'variables' => ['name', 'order', 'items', 'amount', 'reason', 'note'],
        'samples' => ['order' => 'MO-20261213-7K2Q', 'items' => '325 UC × 1', 'amount' => '540.00 BAC', 'reason' => 'Supplier out of stock', 'note' => 'Delivered to UID 5123…'],
        'default_subject' => 'Delivered: {{items}} ({{order}})',
        'default_body' => "Hi {{name}}, {{items}} from order {{order}} has been delivered.

{{note}}

Codes (if any) are shown only in My Orders after you sign in — we never send them by email.",
        'in_app_title' => 'Delivered: {{items}}',
        'in_app_body' => 'Order {{order}} delivered. Open My Orders for details.',
        'cta_url' => 'https://shop.battleasia.gg/user/store/orders', 'cta_label' => 'Open My Orders',
    ],
    'market.order_failed' => [
        'category' => 'shop', 'essential' => true, 'label' => 'Order item failed and refunded',
        'variables' => ['name', 'order', 'items', 'amount', 'reason', 'note'],
        'samples' => ['order' => 'MO-20261213-7K2Q', 'items' => '325 UC × 1', 'amount' => '540.00 BAC', 'reason' => 'Supplier out of stock', 'note' => 'Delivered to UID 5123…'],
        'default_subject' => '{{items}} could not be delivered — {{amount}} refunded',
        'default_body' => "Hi {{name}}, we could not deliver {{items}} from order {{order}}.

Reason: {{reason}}

{{amount}} was returned to your BAC wallet.",
        'in_app_title' => 'Refunded: {{items}}',
        'in_app_body' => '{{amount}} returned to your wallet. {{reason}}',
        'cta_url' => 'https://shop.battleasia.gg/user/store/orders', 'cta_label' => 'Open My Orders',
    ],
    'market.order_cancelled' => [
        'category' => 'shop', 'essential' => true, 'label' => 'Order cancelled',
        'variables' => ['name', 'order', 'items', 'amount', 'reason', 'note'],
        'samples' => ['order' => 'MO-20261213-7K2Q', 'items' => '325 UC × 1', 'amount' => '540.00 BAC', 'reason' => 'Supplier out of stock', 'note' => 'Delivered to UID 5123…'],
        'default_subject' => 'Order {{order}} cancelled — {{amount}} refunded',
        'default_body' => "Hi {{name}}, order {{order}} was cancelled. {{amount}} was returned to your BAC wallet.

Reason: {{reason}}",
        'in_app_title' => 'Cancelled: {{order}}',
        'in_app_body' => '{{amount}} returned to your wallet.',
        'cta_url' => 'https://shop.battleasia.gg/user/store/orders', 'cta_label' => 'Open My Orders',
    ],
    'market.action_required' => [
        'category' => 'shop', 'essential' => true, 'label' => 'Order needs your action',
        'variables' => ['name', 'order', 'items', 'amount', 'reason', 'note'],
        'samples' => ['order' => 'MO-20261213-7K2Q', 'items' => '325 UC × 1', 'amount' => '540.00 BAC', 'reason' => 'Supplier out of stock', 'note' => 'Delivered to UID 5123…'],
        'default_subject' => 'Action needed on order {{order}}',
        'default_body' => "Hi {{name}}, we need something from you to deliver order {{order}}:

{{reason}}

Open the order in My Orders and contact support from there.",
        'in_app_title' => 'Action needed: {{order}}',
        'in_app_body' => '{{reason}}',
        'cta_url' => 'https://shop.battleasia.gg/user/store/orders', 'cta_label' => 'Open My Orders',
    ],
    'market.refund_completed' => [
        'category' => 'shop', 'essential' => true, 'label' => 'Order refund completed',
        'variables' => ['name', 'order', 'items', 'amount', 'reason', 'note'],
        'samples' => ['order' => 'MO-20261213-7K2Q', 'items' => '325 UC × 1', 'amount' => '540.00 BAC', 'reason' => 'Supplier out of stock', 'note' => 'Delivered to UID 5123…'],
        'default_subject' => 'Refund {{amount}} for order {{order}}',
        'default_body' => "Hi {{name}}, {{amount}} for order {{order}} was refunded to your BAC wallet after review.",
        'in_app_title' => 'Refund: {{order}}',
        'in_app_body' => '{{amount}} returned to your wallet.',
        'cta_url' => 'https://shop.battleasia.gg/user/store/orders', 'cta_label' => 'Open My Orders',
    ],
];
