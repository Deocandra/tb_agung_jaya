-- ============================================================
-- MIGRASI: Tabel media_files untuk penyimpanan gambar di DB
-- File   : database/create_media_files.sql
-- Proyek : Jaya Material v5
-- ============================================================

CREATE TABLE IF NOT EXISTS `media_files` (
    `id`          INT          NOT NULL AUTO_INCREMENT,
    `file_path`   VARCHAR(255) NOT NULL COMMENT 'Path relatif, contoh: produk/img_xxx.jpg atau bukti/img_xxx.png',
    `mime_type`   VARCHAR(50)  NOT NULL DEFAULT 'image/jpeg',
    `file_size`   INT          NOT NULL COMMENT 'Ukuran file dalam bytes setelah kompresi',
    `image_data`  MEDIUMBLOB   NOT NULL COMMENT 'Data biner gambar (terkompresi JPEG)',
    `created_at`  TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_file_path` (`file_path`),
    INDEX `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
  COMMENT='Penyimpanan gambar produk & bukti transfer sebagai BLOB terkompresi';
