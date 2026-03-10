-- ============================================================
--  Migration 002: Full POS System - Multi Outlet
--  Adds: products, brands, product_stock, customers, tables,
--        promos, pos_orders, pos_order_items, settings
--  Updates: users (role enum + outlet_id), categories
-- ============================================================

USE `cashflow_qyudimsum`;
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================
--  UPDATE: users - expand roles + add outlet_id
-- ============================================================
ALTER TABLE `users`
  MODIFY COLUMN `role` ENUM('owner','admin','manager','kasir','staff','user') NOT NULL DEFAULT 'user',
  ADD COLUMN `outlet_id` INT(11) DEFAULT NULL AFTER `role`,
  ADD CONSTRAINT `fk_user_outlet` FOREIGN KEY (`outlet_id`) REFERENCES `outlets` (`id`) ON DELETE SET NULL;

-- Update existing admin user to owner
UPDATE `users` SET `role` = 'owner' WHERE `username` = 'admin';
UPDATE `users` SET `role` = 'kasir', `outlet_id` = 1 WHERE `username` = 'kasir';

-- ============================================================
--  TABEL: brands
-- ============================================================
CREATE TABLE IF NOT EXISTS `brands` (
  `id`          INT(11)      NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(255) NOT NULL,
  `description` TEXT         DEFAULT NULL,
  `is_active`   TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABEL: product_categories (separate from cashflow categories)
-- ============================================================
CREATE TABLE IF NOT EXISTS `product_categories` (
  `id`          INT(11)      NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(255) NOT NULL,
  `icon`        VARCHAR(50)  DEFAULT NULL,
  `description` TEXT         DEFAULT NULL,
  `is_active`   TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABEL: products
-- ============================================================
CREATE TABLE IF NOT EXISTS `products` (
  `id`          INT(11)       NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(255)  NOT NULL,
  `description` TEXT          DEFAULT NULL,
  `price`       DECIMAL(15,2) NOT NULL DEFAULT 0,
  `category_id` INT(11)       DEFAULT NULL,
  `brand_id`    INT(11)       DEFAULT NULL,
  `image_url`   VARCHAR(500)  DEFAULT NULL,
  `sku`         VARCHAR(100)  DEFAULT NULL,
  `is_active`   TINYINT(1)    NOT NULL DEFAULT 1,
  `created_at`  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_product_cat`   (`category_id`),
  KEY `idx_product_brand` (`brand_id`),
  CONSTRAINT `fk_prod_cat`   FOREIGN KEY (`category_id`) REFERENCES `product_categories` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_prod_brand` FOREIGN KEY (`brand_id`)    REFERENCES `brands`             (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABEL: product_stock (stock per outlet)
-- ============================================================
CREATE TABLE IF NOT EXISTS `product_stock` (
  `id`          INT(11) NOT NULL AUTO_INCREMENT,
  `product_id`  INT(11) NOT NULL,
  `outlet_id`   INT(11) NOT NULL,
  `stock`       INT(11) NOT NULL DEFAULT 0,
  `min_stock`   INT(11) NOT NULL DEFAULT 5,
  `updated_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_product_outlet` (`product_id`, `outlet_id`),
  CONSTRAINT `fk_stock_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_stock_outlet`  FOREIGN KEY (`outlet_id`)  REFERENCES `outlets`  (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABEL: customers
-- ============================================================
CREATE TABLE IF NOT EXISTS `customers` (
  `id`          INT(11)      NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(255) NOT NULL,
  `phone`       VARCHAR(50)  DEFAULT NULL,
  `email`       VARCHAR(255) DEFAULT NULL,
  `address`     TEXT         DEFAULT NULL,
  `is_active`   TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABEL: tables (meja)
-- ============================================================
CREATE TABLE IF NOT EXISTS `tables` (
  `id`           INT(11)      NOT NULL AUTO_INCREMENT,
  `table_number` VARCHAR(50)  NOT NULL,
  `capacity`     INT(11)      NOT NULL DEFAULT 4,
  `area`         VARCHAR(100) DEFAULT 'Indoor',
  `status`       ENUM('available','occupied','reserved') NOT NULL DEFAULT 'available',
  `outlet_id`    INT(11)      NOT NULL,
  `is_active`    TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_table_outlet` (`outlet_id`),
  CONSTRAINT `fk_table_outlet` FOREIGN KEY (`outlet_id`) REFERENCES `outlets` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABEL: promos
-- ============================================================
CREATE TABLE IF NOT EXISTS `promos` (
  `id`            INT(11)       NOT NULL AUTO_INCREMENT,
  `name`          VARCHAR(255)  NOT NULL,
  `promo_type`    ENUM('fixed','percentage') NOT NULL DEFAULT 'percentage',
  `promo_value`   DECIMAL(15,2) NOT NULL DEFAULT 0,
  `min_purchase`  DECIMAL(15,2) NOT NULL DEFAULT 0,
  `description`   TEXT          DEFAULT NULL,
  `start_date`    DATE          DEFAULT NULL,
  `end_date`      DATE          DEFAULT NULL,
  `is_active`     TINYINT(1)    NOT NULL DEFAULT 1,
  `created_at`    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABEL: pos_orders
-- ============================================================
CREATE TABLE IF NOT EXISTS `pos_orders` (
  `id`                INT(11)       NOT NULL AUTO_INCREMENT,
  `order_number`      VARCHAR(50)   NOT NULL,
  `outlet_id`         INT(11)       NOT NULL,
  `staff_id`          INT(11)       DEFAULT NULL,
  `customer_id`       INT(11)       DEFAULT NULL,
  `table_id`          INT(11)       DEFAULT NULL,
  `order_type`        ENUM('dine-in','takeaway','delivery') NOT NULL DEFAULT 'dine-in',
  `subtotal`          DECIMAL(15,2) NOT NULL DEFAULT 0,
  `discount`          DECIMAL(15,2) NOT NULL DEFAULT 0,
  `tax`               DECIMAL(15,2) NOT NULL DEFAULT 0,
  `total`             DECIMAL(15,2) NOT NULL DEFAULT 0,
  `payment_method_id` INT(11)       DEFAULT NULL,
  `payment_amount`    DECIMAL(15,2) NOT NULL DEFAULT 0,
  `change_amount`     DECIMAL(15,2) NOT NULL DEFAULT 0,
  `status`            ENUM('pending','processing','ready','completed','canceled') NOT NULL DEFAULT 'pending',
  `notes`             TEXT          DEFAULT NULL,
  `created_at`        TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_order_outlet` (`outlet_id`),
  KEY `idx_order_staff`  (`staff_id`),
  KEY `idx_order_status` (`status`),
  KEY `idx_order_date`   (`created_at`),
  CONSTRAINT `fk_order_outlet`  FOREIGN KEY (`outlet_id`)         REFERENCES `outlets`         (`id`),
  CONSTRAINT `fk_order_staff`   FOREIGN KEY (`staff_id`)          REFERENCES `users`           (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_order_customer` FOREIGN KEY (`customer_id`)      REFERENCES `customers`       (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_order_table`   FOREIGN KEY (`table_id`)          REFERENCES `tables`          (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_order_payment` FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABEL: pos_order_items
-- ============================================================
CREATE TABLE IF NOT EXISTS `pos_order_items` (
  `id`           INT(11)       NOT NULL AUTO_INCREMENT,
  `order_id`     INT(11)       NOT NULL,
  `product_id`   INT(11)       DEFAULT NULL,
  `product_name` VARCHAR(255)  NOT NULL,
  `quantity`     INT(11)       NOT NULL DEFAULT 1,
  `unit_price`   DECIMAL(15,2) NOT NULL,
  `subtotal`     DECIMAL(15,2) NOT NULL,
  `note`         TEXT          DEFAULT NULL,
  `created_at`   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_oi_order` (`order_id`),
  CONSTRAINT `fk_oi_order` FOREIGN KEY (`order_id`) REFERENCES `pos_orders` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABEL: settings
-- ============================================================
CREATE TABLE IF NOT EXISTS `settings` (
  `id`    INT(11)      NOT NULL AUTO_INCREMENT,
  `skey`  VARCHAR(100) NOT NULL,
  `sval`  TEXT         DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_key` (`skey`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
--  DATA AWAL: brands
-- ============================================================
INSERT INTO `brands` (`name`, `description`) VALUES
('Qyudimsum', 'Brand utama dimsum'),
('Premium Select', 'Lini produk premium');

-- ============================================================
--  DATA AWAL: product_categories
-- ============================================================
INSERT INTO `product_categories` (`name`, `icon`, `description`) VALUES
('Dimsum',     '🥟', 'Aneka dimsum'),
('Minuman',    '🥤', 'Minuman panas & dingin'),
('Nasi',       '🍚', 'Menu nasi'),
('Snack',      '🍿', 'Camilan dan snack'),
('Paket',      '📦', 'Paket hemat');

-- ============================================================
--  DATA AWAL: products
-- ============================================================
INSERT INTO `products` (`name`, `description`, `price`, `category_id`, `brand_id`, `image_url`, `sku`) VALUES
('Dimsum Har Kow (4pcs)',    'Dimsum udang kukus',       35000, 1, 1, NULL, 'DSM-001'),
('Dimsum Siu Mai (4pcs)',    'Dimsum babi cincang',       30000, 1, 1, NULL, 'DSM-002'),
('Dimsum Ayam (4pcs)',       'Dimsum ayam original',      25000, 1, 1, NULL, 'DSM-003'),
('Dimsum Udang Spesial',     'Dimsum udang premium',      45000, 1, 2, NULL, 'DSM-004'),
('Nasi Goreng Spesial',      'Nasi goreng ala chef',      45000, 3, 1, NULL, 'NSI-001'),
('Nasi Putih',               'Nasi putih porsi',          8000,  3, 1, NULL, 'NSI-002'),
('Teh Poci',                 'Teh poci panas',            15000, 2, 1, NULL, 'MNM-001'),
('Es Jeruk',                 'Es jeruk segar',            12000, 2, 1, NULL, 'MNM-002'),
('Es Teh Manis',             'Es teh manis',              10000, 2, 1, NULL, 'MNM-003'),
('Teh Spesial',              'Teh premium blend',         20000, 2, 2, NULL, 'MNM-004'),
('Paket Premium A',          '2 porsi dimsum premium + minuman', 250000, 5, 2, NULL, 'PKT-001'),
('Paket Hemat B',            'Nasi + dimsum + teh',       55000, 5, 1, NULL, 'PKT-002'),
('Kerupuk Udang',            'Kerupuk udang renyah',      15000, 4, 1, NULL, 'SNK-001'),
('Lumpia Goreng (3pcs)',     'Lumpia goreng isi sayur',    20000, 4, 1, NULL, 'SNK-002');

-- ============================================================
--  DATA AWAL: product_stock (per outlet)
-- ============================================================
INSERT INTO `product_stock` (`product_id`, `outlet_id`, `stock`, `min_stock`) VALUES
-- Outlet Utama (id=1)
(1, 1, 50, 10), (2, 1, 50, 10), (3, 1, 60, 10), (4, 1, 30, 5),
(5, 1, 40, 10), (6, 1, 100, 20), (7, 1, 80, 15), (8, 1, 80, 15),
(9, 1, 80, 15), (10, 1, 40, 10), (11, 1, 20, 5), (12, 1, 30, 10),
(13, 1, 60, 15), (14, 1, 40, 10),
-- Cabang Selatan (id=2)
(1, 2, 40, 10), (2, 2, 40, 10), (3, 2, 50, 10), (4, 2, 25, 5),
(5, 2, 30, 10), (6, 2, 80, 20), (7, 2, 60, 15), (8, 2, 60, 15),
(9, 2, 60, 15), (10, 2, 30, 10), (11, 2, 15, 5), (12, 2, 25, 10),
(13, 2, 50, 15), (14, 2, 30, 10),
-- Cabang Barat (id=3)
(1, 3, 35, 10), (2, 3, 35, 10), (3, 3, 45, 10), (4, 3, 20, 5),
(5, 3, 25, 10), (6, 3, 70, 20), (7, 3, 50, 15), (8, 3, 50, 15),
(9, 3, 50, 15), (10, 3, 25, 10), (11, 3, 10, 5), (12, 3, 20, 10),
(13, 3, 40, 15), (14, 3, 25, 10);

-- ============================================================
--  DATA AWAL: customers
-- ============================================================
INSERT INTO `customers` (`name`, `phone`, `email`) VALUES
('Budi Santoso',   '08123456789', 'budi@email.com'),
('Siti Rahayu',    '08234567890', 'siti@email.com'),
('Andi Pratama',   '08345678901', 'andi@email.com');

-- ============================================================
--  DATA AWAL: tables
-- ============================================================
INSERT INTO `tables` (`table_number`, `capacity`, `area`, `outlet_id`) VALUES
('T1', 4, 'Indoor',  1), ('T2', 4, 'Indoor',  1), ('T3', 6, 'Indoor',  1),
('T4', 2, 'Outdoor', 1), ('T5', 8, 'VIP',     1),
('T1', 4, 'Indoor',  2), ('T2', 4, 'Indoor',  2), ('T3', 6, 'Outdoor', 2),
('T1', 4, 'Indoor',  3), ('T2', 6, 'Indoor',  3);

-- ============================================================
--  DATA AWAL: settings
-- ============================================================
INSERT INTO `settings` (`skey`, `sval`) VALUES
('app_name',       'Cashflow Qyudimsum'),
('tax_rate',       '0'),
('receipt_footer',  'Terima kasih atas kunjungan Anda!'),
('currency',       'IDR');

-- ============================================================
--  DATA AWAL: extra staff users (password: admin123)
-- ============================================================
INSERT INTO `users` (`username`, `email`, `password`, `full_name`, `role`, `outlet_id`, `is_active`) VALUES
('manager1', 'manager@qyudimsum.com', '$2y$10$rX//TBR/N/fQYBy40L7vCuu/T01W2AiN7XNwnzLzGFR389MNzGXuu', 'Manager Utama', 'manager', NULL, 1),
('kasir2',   'kasir2@qyudimsum.com',  '$2y$10$rX//TBR/N/fQYBy40L7vCuu/T01W2AiN7XNwnzLzGFR389MNzGXuu', 'Kasir Selatan', 'kasir', 2, 1),
('kasir3',   'kasir3@qyudimsum.com',  '$2y$10$rX//TBR/N/fQYBy40L7vCuu/T01W2AiN7XNwnzLzGFR389MNzGXuu', 'Kasir Barat',   'kasir', 3, 1);
