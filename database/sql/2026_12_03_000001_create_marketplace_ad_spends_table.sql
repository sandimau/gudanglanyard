-- MySQL / MariaDB: pilih database aplikasi sebelum mengimpor file ini.
-- Setara dengan migrasi 2026_12_03_000001_create_marketplace_ad_spends_table.
-- Tabel ini untuk input iklan manual versi sebelumnya; perhitungan API sekarang
-- tidak menggunakan tabel ini.

CREATE TABLE IF NOT EXISTS `marketplace_ad_spends` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `marketplace_id` BIGINT UNSIGNED NOT NULL,
    `bulan` DATE NOT NULL,
    `jumlah` DECIMAL(15, 2) NOT NULL,
    `created_at` TIMESTAMP NULL DEFAULT NULL,
    `updated_at` TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `marketplace_ad_spends_marketplace_id_bulan_unique` (`marketplace_id`, `bulan`),
    CONSTRAINT `marketplace_ad_spends_marketplace_id_foreign`
        FOREIGN KEY (`marketplace_id`) REFERENCES `marketplaces` (`id`)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catat migrasi supaya Artisan tidak mencoba membuat ulang tabel ini.
SET @marketplace_ad_spends_batch := (SELECT COALESCE(MAX(`batch`), 0) + 1 FROM `migrations`);

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_12_03_000001_create_marketplace_ad_spends_table', @marketplace_ad_spends_batch
WHERE NOT EXISTS (
    SELECT 1 FROM `migrations`
    WHERE `migration` = '2026_12_03_000001_create_marketplace_ad_spends_table'
);
