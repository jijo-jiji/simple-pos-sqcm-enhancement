-- C1 - M2: Manage Stock Notifications + Send Low Stock Alert
-- Run this migration on an existing `simple-pos` database to apply C1 schema changes.

-- Add per-product reorder threshold (defaults to 5 units for existing products).
ALTER TABLE `products`
  ADD COLUMN `min_stock_level` int(11) NOT NULL DEFAULT 5 AFTER `quantity`;

-- Store active and historical low-stock / out-of-stock alerts for Admin visibility.
CREATE TABLE IF NOT EXISTS `stock_notifications` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `product_id` int(11) NOT NULL,
  `order_id` int(11) DEFAULT NULL,
  `current_quantity` int(11) NOT NULL,
  `min_stock_level` int(11) NOT NULL,
  `severity` varchar(20) NOT NULL DEFAULT 'LOW_STOCK',
  `status` varchar(20) NOT NULL DEFAULT 'UNREAD',
  `message` varchar(255) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `resolved_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `product_id` (`product_id`),
  KEY `order_id` (`order_id`),
  KEY `status` (`status`),
  CONSTRAINT `stock_notifications_ibfk_1` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE ON UPDATE RESTRICT,
  CONSTRAINT `stock_notifications_ibfk_2` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Seed initial UNREAD alerts for products that are already at or below their minimum stock
-- level after upgrading an existing database, so Admin sees them immediately on login.
-- Admin can also re-sync at any time via "Check & Send Low Stock Alerts".
INSERT INTO `stock_notifications`
  (`product_id`, `order_id`, `current_quantity`, `min_stock_level`, `severity`, `status`, `message`)
SELECT
  p.`id`,
  NULL,
  p.`quantity`,
  p.`min_stock_level`,
  CASE WHEN p.`quantity` <= 0 THEN 'OUT_OF_STOCK' ELSE 'LOW_STOCK' END,
  'UNREAD',
  CASE
    WHEN p.`quantity` <= 0
      THEN CONCAT('OUT OF STOCK: ', p.`name`, ' has 0 units remaining (minimum level: ', p.`min_stock_level`, ').')
    ELSE CONCAT('LOW STOCK: ', p.`name`, ' has ', p.`quantity`, ' unit(s) remaining (minimum level: ', p.`min_stock_level`, ').')
  END
FROM `products` p
WHERE p.`quantity` <= p.`min_stock_level`
  AND NOT EXISTS (
    SELECT 1
    FROM `stock_notifications` sn
    WHERE sn.`product_id` = p.`id`
      AND sn.`status` IN ('UNREAD', 'READ')
  );
