USE bdshopmart;

-- Run this migration once on an existing database.
ALTER TABLE products
    ADD COLUMN cost_price DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER price;

ALTER TABLE order_items
    ADD COLUMN product_image VARCHAR(255) NULL AFTER subtotal,
    ADD COLUMN unit_cost DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER product_image;

-- Correct the sample belt image path to match the bundled uploads filename.
UPDATE products
SET image = 'woven-leather-belt.png'
WHERE LOWER(name) = 'woven leather belt';

-- Backfill image and cost snapshots for previously saved order lines.
UPDATE order_items oi
INNER JOIN products p ON p.id = oi.product_id
SET oi.product_image = p.image,
    oi.unit_cost = p.cost_price
WHERE oi.product_image IS NULL OR oi.product_image = '';
