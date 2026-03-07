-- ============================================================
--  Cashflow Qyudimsum - Database Setup
--  Versi  : 1.0
--  Dibuat : 2026-03-07
--
--  Cara import:
--    mysql -u root -p < database.sql
--  atau melalui phpMyAdmin → Import → pilih file ini
-- ============================================================

-- Buat & gunakan database
CREATE DATABASE IF NOT EXISTS `cashflow_qyudimsum`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `cashflow_qyudimsum`;

-- ============================================================
--  BUAT USER MySQL (opsional, sesuaikan password jika perlu)
-- ============================================================
-- CREATE USER IF NOT EXISTS 'cashflow_user'@'localhost' IDENTIFIED BY 'cashflow_pass_2024';
-- GRANT ALL PRIVILEGES ON cashflow_qyudimsum.* TO 'cashflow_user'@'localhost';
-- FLUSH PRIVILEGES;

SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================
--  TABEL: users
-- ============================================================
DROP TABLE IF EXISTS `users`;
CREATE TABLE `users` (
  `id`         INT(11)      NOT NULL AUTO_INCREMENT,
  `username`   VARCHAR(100) NOT NULL,
  `email`      VARCHAR(255) DEFAULT NULL,
  `password`   VARCHAR(255) NOT NULL,
  `full_name`  VARCHAR(255) DEFAULT NULL,
  `role`       ENUM('admin','user') NOT NULL DEFAULT 'user',
  `is_active`  TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_username` (`username`),
  UNIQUE KEY `uq_email`    (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABEL: outlets
-- ============================================================
DROP TABLE IF EXISTS `outlets`;
CREATE TABLE `outlets` (
  `id`         INT(11)      NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(255) NOT NULL,
  `address`    TEXT         DEFAULT NULL,
  `phone`      VARCHAR(50)  DEFAULT NULL,
  `is_active`  TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABEL: payment_methods
-- ============================================================
DROP TABLE IF EXISTS `payment_methods`;
CREATE TABLE `payment_methods` (
  `id`           INT(11)      NOT NULL AUTO_INCREMENT,
  `name`         VARCHAR(255) NOT NULL,
  `category`     VARCHAR(100) NOT NULL DEFAULT 'Tunai',
  `sub_category` VARCHAR(100) DEFAULT NULL,
  `fee_type`     ENUM('none','percentage','flat') NOT NULL DEFAULT 'none',
  `fee_value`    DECIMAL(15,4) NOT NULL DEFAULT 0,
  `is_enabled`   TINYINT(1)   NOT NULL DEFAULT 1,
  `created_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABEL: categories
-- ============================================================
DROP TABLE IF EXISTS `categories`;
CREATE TABLE `categories` (
  `id`          INT(11)      NOT NULL AUTO_INCREMENT,
  `name`        VARCHAR(255) NOT NULL,
  `type`        ENUM('income','expense') NOT NULL,
  `description` TEXT         DEFAULT NULL,
  `is_default`  TINYINT(1)   NOT NULL DEFAULT 0,
  `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABEL: transactions
-- ============================================================
DROP TABLE IF EXISTS `transactions`;
CREATE TABLE `transactions` (
  `id`                INT(11)       NOT NULL AUTO_INCREMENT,
  `title`             VARCHAR(500)  NOT NULL,
  `type`              ENUM('income','expense') NOT NULL,
  `amount`            DECIMAL(15,2) NOT NULL,
  `fee_amount`        DECIMAL(15,2) NOT NULL DEFAULT 0,
  `category_id`       INT(11)       DEFAULT NULL,
  `payment_method_id` INT(11)       DEFAULT NULL,
  `outlet_id`         INT(11)       DEFAULT NULL,
  `description`       TEXT          DEFAULT NULL,
  `note`              TEXT          DEFAULT NULL,
  `image_url`         VARCHAR(500)  DEFAULT NULL,
  `transaction_date`  DATE          NOT NULL,
  `transaction_time`  TIME          NOT NULL DEFAULT '00:00:00',
  `created_by`        INT(11)       DEFAULT NULL,
  `created_at`        TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at`        TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_date`       (`transaction_date`),
  KEY `idx_type`       (`type`),
  KEY `idx_outlet`     (`outlet_id`),
  KEY `idx_category`   (`category_id`),
  KEY `idx_payment`    (`payment_method_id`),
  KEY `idx_created_by` (`created_by`),
  CONSTRAINT `fk_tx_category`  FOREIGN KEY (`category_id`)       REFERENCES `categories`      (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tx_payment`   FOREIGN KEY (`payment_method_id`) REFERENCES `payment_methods` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tx_outlet`    FOREIGN KEY (`outlet_id`)         REFERENCES `outlets`         (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_tx_user`      FOREIGN KEY (`created_by`)        REFERENCES `users`           (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
--  TABEL: transaction_items  (rincian produk / nota)
-- ============================================================
DROP TABLE IF EXISTS `transaction_items`;
CREATE TABLE `transaction_items` (
  `id`             INT(11)       NOT NULL AUTO_INCREMENT,
  `transaction_id` INT(11)       NOT NULL,
  `product_name`   VARCHAR(500)  NOT NULL,
  `quantity`       INT(11)       NOT NULL DEFAULT 1,
  `unit_price`     DECIMAL(15,2) NOT NULL,
  `total_price`    DECIMAL(15,2) NOT NULL,
  `sort_order`     INT(11)       NOT NULL DEFAULT 0,
  `created_at`     TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_tx_items` (`transaction_id`),
  CONSTRAINT `fk_item_tx` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================
--  DATA AWAL: users
--  Password semua akun: admin123
-- ============================================================
INSERT INTO `users` (`username`, `email`, `password`, `full_name`, `role`, `is_active`) VALUES
('admin',  'admin@qyudimsum.com',  '$2y$10$rX//TBR/N/fQYBy40L7vCuu/T01W2AiN7XNwnzLzGFR389MNzGXuu', 'Administrator',  'admin', 1),
('kasir',  'kasir@qyudimsum.com',  '$2y$10$rX//TBR/N/fQYBy40L7vCuu/T01W2AiN7XNwnzLzGFR389MNzGXuu', 'Kasir Utama',    'user',  1);

-- ============================================================
--  DATA AWAL: outlets
-- ============================================================
INSERT INTO `outlets` (`name`, `address`, `phone`, `is_active`) VALUES
('Outlet Utama',    'Jl. Dimsum No. 1, Jakarta Pusat',     '021-1234567', 1),
('Cabang Selatan',  'Jl. Makan Enak No. 5, Jakarta Selatan', '021-7654321', 1),
('Cabang Barat',    'Jl. Kuliner No. 3, Jakarta Barat',    '021-9876543', 1);

-- ============================================================
--  DATA AWAL: payment_methods
-- ============================================================
INSERT INTO `payment_methods` (`name`, `category`, `sub_category`, `fee_type`, `fee_value`, `is_enabled`) VALUES
('Tunai',         'Tunai',    NULL,      'none',       0,      1),
('Transfer Bank', 'Transfer', NULL,      'none',       0,      1),
('GoPay',         'E-Wallet', NULL,      'none',       0,      1),
('OVO',           'E-Wallet', NULL,      'none',       0,      1),
('QRIS',          'QRIS',     NULL,      'percentage', 0.7000, 1),
('Kartu Kredit',  'Kartu',    'Visa/MC', 'percentage', 2.0000, 1),
('Dana',          'E-Wallet', NULL,      'none',       0,      1);

-- ============================================================
--  DATA AWAL: categories
-- ============================================================
INSERT INTO `categories` (`name`, `type`, `description`, `is_default`) VALUES
-- Pemasukan
('Penjualan',           'income',  'Pendapatan dari penjualan produk',         1),
('Pendapatan Lainnya',  'income',  'Pendapatan di luar penjualan utama',        1),
('Modal',               'income',  'Setoran modal dari pemilik',               1),
-- Pengeluaran
('Bahan Baku',          'expense', 'Pembelian bahan baku dan bahan pendukung', 1),
('Gaji Karyawan',       'expense', 'Pembayaran gaji dan tunjangan karyawan',   1),
('Sewa Tempat',         'expense', 'Biaya sewa lokasi usaha',                  1),
('Listrik & Air',       'expense', 'Tagihan listrik, air, dan internet',       1),
('Peralatan',           'expense', 'Pembelian peralatan dan perlengkapan',     1),
('Marketing',           'expense', 'Biaya iklan dan promosi',                  1),
('Operasional',         'expense', 'Biaya operasional harian lainnya',         1);

-- ============================================================
--  DATA CONTOH: transactions
-- ============================================================
INSERT INTO `transactions`
  (`title`, `type`, `amount`, `fee_amount`, `category_id`, `payment_method_id`, `outlet_id`, `description`, `transaction_date`, `transaction_time`, `created_by`)
VALUES
('Penjualan Dimsum Set A',        'income',  850000,  0,     1, 1, 1, 'Penjualan siang hari',       CURDATE(), '12:00:00', 1),
('Penjualan Dimsum Premium',      'income',  760000,  5320,  1, 5, 2, 'Via QRIS fee 0.7%',          CURDATE(), '13:30:00', 1),
('Beli Bahan Baku',               'expense', 450000,  0,     4, 1, 1, 'Bahan baku harian',          CURDATE(), '09:00:00', 1),
('Gaji Karyawan Bulan Ini',       'expense', 3500000, 0,     5, 2, 1, 'Transfer gaji',              CURDATE(), '10:00:00', 1),
('Penjualan Sore',                'income',  650000,  0,     1, 3, 1, 'Penjualan via GoPay',        CURDATE(), '17:00:00', 1),
('Listrik Bulan Ini',             'expense', 380000,  0,     7, 2, 1, 'Tagihan PLN',                CURDATE(), '08:00:00', 1),
('Penjualan Cabang Selatan',      'income',  1200000, 0,     1, 1, 2, 'Penjualan akhir pekan',      CURDATE(), '14:00:00', 1),
('Biaya Marketing Instagram',     'expense', 250000,  0,     9, 1, 1, 'Boost post Instagram',       CURDATE(), '11:00:00', 1);

-- ============================================================
--  DATA CONTOH: transaction_items  (nota untuk transaksi #1 & #2)
-- ============================================================
INSERT INTO `transaction_items` (`transaction_id`, `product_name`, `quantity`, `unit_price`, `total_price`, `sort_order`) VALUES
-- Nota transaksi 1: Penjualan Dimsum Set A
(1, 'Dimsum Har Kow (4pcs)',     2, 35000,  70000,  1),
(1, 'Dimsum Siu Mai (4pcs)',     3, 30000,  90000,  2),
(1, 'Dim Sum Ayam',              5, 25000, 125000,  3),
(1, 'Nasi Goreng Spesial',       2, 45000,  90000,  4),
(1, 'Teh Poci',                  3, 15000,  45000,  5),
(1, 'Es Jeruk',                  4, 12000,  48000,  6),
-- Nota transaksi 2: Penjualan Dimsum Premium
(2, 'Paket Premium A',           2, 250000, 500000, 1),
(2, 'Dimsum Udang Spesial',      4,  45000, 180000, 2),
(2, 'Minuman Teh Spesial',       4,  20000,  80000, 3);

-- ============================================================
--  SELESAI
--  Login: admin / admin123  |  kasir / admin123
-- ============================================================
