<?php

// Module 11 — BAC Gaming Marketplace (the "Gaming Shop" on shop.battleasia.gg). Auto-discovered by the Settings Hub.
// Values here are only DEFAULTS; admins edit them live (System → Settings Hub → "Gaming marketplace").
// Catalogue data (games, categories, products, variants, prices, discounts, stock, codes, suppliers) lives in the DB and
// is managed in Admin → Gaming shop. Security invariants (ledger, idempotency, owner-only codes, one refund per item)
// are NOT settings and cannot be switched off.
return [
    'label' => 'Gaming marketplace',
    'description' => 'Gaming shop: checkout with BAC, limits, risk holds, fulfilment, reviews and storefront visibility.',
    'group' => 'Commerce',
    'order' => 10,
    'can_disable' => true,
    'enabled_default' => true,
    'permission' => 'marketplace.settings',
    'fields' => [
        // ---- storefront
        ['key' => 'checkout_enabled', 'type' => 'bool', 'label' => 'Checkout open', 'default' => true, 'public' => true, 'group' => 'Storefront',
            'help' => 'Off = the catalogue stays visible but nobody can place an order (maintenance / stock count).'],
        ['key' => 'closed_message', 'type' => 'string', 'label' => 'Message while checkout is closed', 'default' => 'Checkout is paused for a moment. Please try again later.', 'public' => true, 'max_length' => 200, 'group' => 'Storefront'],
        ['key' => 'announcement', 'type' => 'string', 'label' => 'Shop announcement banner', 'default' => '', 'public' => true, 'max_length' => 240, 'group' => 'Storefront'],
        ['key' => 'show_sold_count', 'type' => 'bool', 'label' => 'Show “sold” counters', 'default' => true, 'public' => true, 'group' => 'Storefront', 'help' => 'Real delivered units only.'],
        ['key' => 'show_stock', 'type' => 'bool', 'label' => 'Show stock left on limited items', 'default' => true, 'public' => true, 'group' => 'Storefront'],
        ['key' => 'show_countdown', 'type' => 'bool', 'label' => 'Show offer countdowns', 'default' => true, 'public' => true, 'group' => 'Storefront'],
        ['key' => 'show_recent_feed', 'type' => 'bool', 'label' => 'Show anonymised “recently delivered” feed', 'default' => true, 'public' => true, 'group' => 'Storefront'],
        ['key' => 'reviews_enabled', 'type' => 'bool', 'label' => 'Verified reviews', 'default' => true, 'public' => true, 'group' => 'Storefront'],
        ['key' => 'review_window_days', 'type' => 'int', 'label' => 'Days after delivery a buyer may review', 'default' => 30, 'min' => 1, 'max' => 365, 'group' => 'Storefront'],
        ['key' => 'wishlist_enabled', 'type' => 'bool', 'label' => 'Wishlist', 'default' => true, 'public' => true, 'group' => 'Storefront'],
        ['key' => 'display_currencies', 'type' => 'list', 'item_type' => 'string', 'label' => 'Approximate price shown in (display only)', 'default' => ['BDT', 'USD'], 'max' => 8, 'public' => true, 'group' => 'Storefront',
            'help' => 'Currency codes from Wallet → Currencies. Orders are always charged in BAC; this is only a guide using the current rate.'],

        // ---- checkout & limits
        ['key' => 'max_items_per_order', 'type' => 'int', 'label' => 'Max lines per order (cart)', 'default' => 10, 'min' => 1, 'max' => 50, 'public' => true, 'group' => 'Checkout & limits'],
        ['key' => 'max_quantity_per_item', 'type' => 'int', 'label' => 'Max quantity per line', 'default' => 10, 'min' => 1, 'max' => 100, 'public' => true, 'group' => 'Checkout & limits'],
        ['key' => 'max_order_bac', 'type' => 'decimal', 'label' => 'Max order total (BAC, 0 = no cap)', 'default' => 0, 'min' => 0, 'max' => 10000000, 'scale' => 2, 'group' => 'Checkout & limits'],
        ['key' => 'daily_order_limit', 'type' => 'int', 'label' => 'Orders per player per day (0 = no limit)', 'default' => 20, 'min' => 0, 'max' => 1000, 'group' => 'Checkout & limits'],
        ['key' => 'require_wallet_pin', 'type' => 'bool', 'label' => 'Ask for the wallet PIN at checkout (players who set one)', 'default' => true, 'public' => true, 'group' => 'Checkout & limits'],
        ['key' => 'buyer_cancel_enabled', 'type' => 'bool', 'label' => 'Buyer may cancel before staff picks the order up', 'default' => true, 'public' => true, 'group' => 'Checkout & limits'],

        // ---- risk holds
        ['key' => 'hold_enabled', 'type' => 'bool', 'label' => 'Risk holds on new orders', 'default' => true, 'group' => 'Risk holds',
            'help' => 'A held order keeps the BAC in escrow and waits in Admin → Gaming shop → Fulfilment (“On hold”). Nothing is delivered until staff release it.'],
        ['key' => 'hold_amount_threshold_bac', 'type' => 'decimal', 'label' => 'Hold orders at or above (BAC, 0 = off)', 'default' => 20000, 'min' => 0, 'max' => 10000000, 'scale' => 2, 'group' => 'Risk holds'],
        ['key' => 'hold_velocity_count', 'type' => 'int', 'label' => 'Hold when a player places this many orders… (0 = off)', 'default' => 5, 'min' => 0, 'max' => 1000, 'group' => 'Risk holds'],
        ['key' => 'hold_velocity_minutes', 'type' => 'int', 'label' => '…within this many minutes', 'default' => 10, 'min' => 1, 'max' => 1440, 'group' => 'Risk holds'],
        ['key' => 'hold_new_account_hours', 'type' => 'int', 'label' => 'Hold orders from accounts younger than (hours, 0 = off)', 'default' => 0, 'min' => 0, 'max' => 720, 'group' => 'Risk holds'],
        ['key' => 'hold_recent_security_change_hours', 'type' => 'int', 'label' => 'Hold after a password/email/phone/PIN change within (hours, 0 = off)', 'default' => 24, 'min' => 0, 'max' => 720, 'group' => 'Risk holds'],

        // ---- fulfilment
        ['key' => 'delivery_sla_minutes', 'type' => 'int', 'label' => 'Delivery target (minutes) for manual orders', 'default' => 60, 'min' => 5, 'max' => 10080, 'group' => 'Fulfilment',
            'help' => 'Sets the “due” time in the fulfilment queue. Overdue orders are highlighted; nothing is auto-refunded or retried blindly.'],
        ['key' => 'instant_code_delivery', 'type' => 'bool', 'label' => 'Deliver stocked codes instantly at checkout', 'default' => true, 'group' => 'Fulfilment',
            'help' => 'For products that deliver from imported code inventory. Held orders are never delivered until released.'],
        ['key' => 'proof_required', 'type' => 'bool', 'label' => 'Require delivery proof (supplier reference, code or screenshot) for manual delivery', 'default' => true, 'locked' => true, 'group' => 'Fulfilment'],
        ['key' => 'supplier_api_enabled', 'type' => 'bool', 'label' => 'Send orders to supplier APIs (when a supplier driver is configured)', 'default' => false, 'group' => 'Fulfilment',
            'help' => 'Only the manual driver is live today. API drivers are stubs that report “not available”, so orders fall back to the manual queue — never a fake success.'],
        ['key' => 'dispute_window_days', 'type' => 'int', 'label' => 'Days after delivery a buyer may open a dispute', 'default' => 14, 'min' => 1, 'max' => 180, 'public' => true, 'group' => 'Fulfilment'],
        ['key' => 'low_stock_alert', 'type' => 'bool', 'label' => 'Flag low-stock variants in admin', 'default' => true, 'group' => 'Fulfilment'],
    ],
];
