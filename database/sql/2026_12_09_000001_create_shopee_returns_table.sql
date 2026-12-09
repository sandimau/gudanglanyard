-- SQL manual fitur Retur Shopee (MySQL / MariaDB).
-- Setara dengan migrasi 2026_12_09_000001_create_shopee_returns_table.
-- Pilih database aplikasi terlebih dahulu, lalu impor file ini.
-- Tidak perlu dijalankan jika migrasi tersebut sudah tercatat di tabel `migrations`.
--
-- Catatan: kolom `project_mps.retur` dan `project_mps.retur_status` sudah dibuat
-- oleh migrasi 2026_01_20_000001_create_project_mps_table, jadi tidak perlu ALTER.
-- Jika database lama belum punya kolom tersebut, lihat blok opsional di bagian bawah.
-- Jika server masih MySQL < 5.7 / MariaDB < 10.2, ganti tipe `JSON` menjadi `LONGTEXT`.

CREATE TABLE IF NOT EXISTS `shopee_returns` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `cabang_id` BIGINT UNSIGNED NULL,
    `marketplace_id` BIGINT UNSIGNED NULL,
    `project_mp_id` BIGINT UNSIGNED NULL,
    `shop_id` VARCHAR(50) NULL,
    `return_sn` VARCHAR(100) NOT NULL,
    `order_sn` VARCHAR(100) NULL,
    `nota` VARCHAR(100) NULL,
    `status` VARCHAR(30) NULL,
    `return_solution` VARCHAR(30) NULL,
    `reason` VARCHAR(255) NULL,
    `text_reason` TEXT NULL,
    `buyer_username` VARCHAR(100) NULL,
    `refund_amount` DECIMAL(15, 2) NULL,
    `currency` VARCHAR(10) NULL,
    `tracking_number` VARCHAR(100) NULL,
    `logistics_status` VARCHAR(100) NULL,
    `return_refund_request_type` VARCHAR(100) NULL,
    `validation_type` VARCHAR(100) NULL,
    `items` JSON NULL,
    `raw_payload` JSON NULL,
    `due_date` TIMESTAMP NULL DEFAULT NULL,
    `shopee_create_time` TIMESTAMP NULL DEFAULT NULL,
    `shopee_update_time` TIMESTAMP NULL DEFAULT NULL,
    `last_synced_at` TIMESTAMP NULL DEFAULT NULL,
    `detail_synced_at` TIMESTAMP NULL DEFAULT NULL,
    `stock_restored_at` TIMESTAMP NULL DEFAULT NULL,
    `stock_restore_note` VARCHAR(500) NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `shopee_returns_return_sn_unique` (`return_sn`),
    KEY `shopee_returns_order_sn_index` (`order_sn`),
    KEY `shopee_returns_status_index` (`status`),
    KEY `shopee_returns_cabang_id_status_index` (`cabang_id`, `status`),
    KEY `shopee_returns_shopee_create_time_index` (`shopee_create_time`),
    CONSTRAINT `shopee_returns_cabang_id_foreign`
        FOREIGN KEY (`cabang_id`) REFERENCES `cabangs` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `shopee_returns_marketplace_id_foreign`
        FOREIGN KEY (`marketplace_id`) REFERENCES `marketplaces` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `shopee_returns_project_mp_id_foreign`
        FOREIGN KEY (`project_mp_id`) REFERENCES `project_mps` (`id`)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catat migrasi supaya Artisan tidak mencoba membuat ulang tabel ini.
SET @shopee_returns_batch := (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_09_000001_create_shopee_returns_table', @shopee_returns_batch
WHERE NOT EXISTS (
    SELECT 1 FROM `migrations`
    WHERE `migration` = '2026_12_09_000001_create_shopee_returns_table'
);

-- =====================================================================
-- OPSIONAL: hanya jalankan jika `project_mps` BELUM punya kolom retur.
-- Cek dulu dengan:
--   SHOW COLUMNS FROM `project_mps` LIKE 'retur%';
-- Jika kolom sudah ada, JANGAN jalankan ALTER di bawah (akan error duplicate).
-- =====================================================================
-- ALTER TABLE `project_mps`
--     ADD COLUMN `retur` TINYINT(1) NULL AFTER `provinsi`,
--     ADD COLUMN `retur_status` VARCHAR(10) NULL AFTER `retur`;
