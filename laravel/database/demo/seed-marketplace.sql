-- Local demo fixture. Run through LocalMarketplaceFixtureSeeder.
UPDATE module_settings
SET data = JSON_SET(COALESCE(data, '{}'), '$.enabled', JSON_EXTRACT('true', '$')), version = version + 1, updated_at = NOW()
WHERE module = 'marketplace';

INSERT INTO market_products
(category_id, supplier_id, slug, sku, name, subtitle, description, rules, product_type, delivery_method, delivery_eta_minutes, region, platform, image, banner, fields, status, publish_at, is_featured, sort_order, seo_title, seo_description, is_demo, created_at, updated_at)
VALUES
(1, 1, 'pubg-mobile-uc', 'BA-PUBG-UC', 'PUBG Mobile UC', 'Fast UC top-up', 'PUBG Mobile UC delivered to your game account.', 'Enter your PUBG player ID carefully before checkout.', 'topup', 'manual', 15, 'Global', 'PUBG Mobile', '/assets/games/pubg.webp', '/assets/games/pubg.webp', '[{"key":"player_id","label":"PUBG Player ID","type":"text","required":true}]', 'published', NOW(), 1, 10, 'PUBG Mobile UC', 'Buy PUBG Mobile UC with BAC.', 1, NOW(), NOW()),
(2, 1, 'free-fire-diamonds', 'BA-FF-DIA', 'Free Fire Diamonds', 'Top-up for Garena Free Fire', 'Free Fire Diamonds for your player account.', 'Verify your Free Fire UID before payment.', 'topup', 'manual', 15, 'Global', 'Free Fire', '/assets/games/freefire.webp', '/assets/games/freefire.webp', '[{"key":"player_id","label":"Free Fire UID","type":"text","required":true}]', 'published', NOW(), 1, 20, 'Free Fire Diamonds', 'Buy Free Fire Diamonds with BAC.', 1, NOW(), NOW()),
(3, 1, 'mlbb-diamonds', 'BA-MLBB-DIA', 'Mobile Legends Diamonds', 'MLBB diamond top-up', 'Mobile Legends diamonds delivered after verification.', 'Provide your MLBB user ID and server ID.', 'topup', 'manual', 20, 'Global', 'Mobile Legends', '/assets/games/mlbb.webp', '/assets/games/mlbb.webp', '[{"key":"player_id","label":"MLBB User ID","type":"text","required":true},{"key":"server_id","label":"Server ID","type":"text","required":true}]', 'published', NOW(), 1, 30, 'Mobile Legends Diamonds', 'Buy MLBB Diamonds with BAC.', 1, NOW(), NOW()),
(4, 1, 'cod-mobile-points', 'BA-COD-CP', 'Call of Duty Mobile Points', 'CODM CP top-up', 'Call of Duty Mobile Points for your account.', 'Use the correct Activision player ID.', 'topup', 'manual', 20, 'Global', 'Call of Duty Mobile', '/assets/games/cod.webp', '/assets/games/cod.webp', '[{"key":"player_id","label":"CODM Player ID","type":"text","required":true}]', 'published', NOW(), 0, 40, 'Call of Duty Mobile Points', 'Buy COD Mobile Points with BAC.', 1, NOW(), NOW()),
(5, 1, 'valorant-points', 'BA-VAL-VP', 'Valorant Points', 'Riot gift top-up', 'Valorant Points delivered as a redeemable code.', 'Region restrictions may apply.', 'topup', 'code', 10, 'Global', 'Valorant', '/assets/games/valorant.webp', '/assets/games/valorant.webp', '[{"key":"region","label":"Account Region","type":"text","required":true}]', 'published', NOW(), 0, 50, 'Valorant Points', 'Buy Valorant Points with BAC.', 1, NOW(), NOW()),
(6, 1, 'gaming-gift-card', 'BA-GIFT-100', 'Gaming Gift Card', 'Multi-game voucher', 'A flexible gaming voucher delivered by the shop team.', 'Gift card availability depends on region.', 'gift_card', 'code', 10, 'Global', 'Gaming', '/assets/games/pubg.webp', '/assets/games/pubg.webp', '[]', 'published', NOW(), 0, 60, 'Gaming Gift Card', 'Buy gaming gift cards with BAC.', 1, NOW(), NOW());

INSERT INTO market_variants
(product_id, sku, name, units, bonus_units, price_bac, discount_type, discount_value, discount_used, stock_mode, stock_available, stock_reserved, stock_sold, low_stock_threshold, per_user_limit, is_active, sort_order, is_demo, created_at, updated_at)
SELECT id, CONCAT(sku, '-60'), '60 units', 60, 0, 60, 'none', 0, 0, 'unlimited', 0, 0, 0, 0, 5, 1, 10, 1, NOW(), NOW() FROM market_products WHERE sku = 'BA-PUBG-UC';
INSERT INTO market_variants
(product_id, sku, name, units, bonus_units, price_bac, discount_type, discount_value, discount_used, stock_mode, stock_available, stock_reserved, stock_sold, low_stock_threshold, per_user_limit, is_active, sort_order, is_demo, created_at, updated_at)
SELECT id, CONCAT(sku, '-100'), '100 units', 100, 0, 100, 'none', 0, 0, 'unlimited', 0, 0, 0, 0, 5, 1, 10, 1, NOW(), NOW() FROM market_products WHERE sku IN ('BA-FF-DIA','BA-MLBB-DIA','BA-COD-CP','BA-VAL-VP','BA-GIFT-100');
INSERT INTO market_variants
(product_id, sku, name, units, bonus_units, price_bac, discount_type, discount_value, discount_used, stock_mode, stock_available, stock_reserved, stock_sold, low_stock_threshold, per_user_limit, is_active, sort_order, is_demo, created_at, updated_at)
SELECT id, CONCAT(sku, '-500'), '500 units', 500, 25, 450, 'none', 0, 0, 'unlimited', 0, 0, 0, 0, 5, 1, 20, 1, NOW(), NOW() FROM market_products WHERE sku IN ('BA-FF-DIA','BA-MLBB-DIA','BA-COD-CP','BA-VAL-VP','BA-GIFT-100');
INSERT INTO market_variants
(product_id, sku, name, units, bonus_units, price_bac, discount_type, discount_value, discount_used, stock_mode, stock_available, stock_reserved, stock_sold, low_stock_threshold, per_user_limit, is_active, sort_order, is_demo, created_at, updated_at)
SELECT id, CONCAT(sku, '-325'), '325 units', 325, 0, 300, 'none', 0, 0, 'unlimited', 0, 0, 0, 0, 5, 1, 20, 1, NOW(), NOW() FROM market_products WHERE sku = 'BA-PUBG-UC';
