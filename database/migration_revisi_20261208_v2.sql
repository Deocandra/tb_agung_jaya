-- =====================================================================
-- Migrasi Revisi v2 - TB. Agung Jaya
-- 1. Tabel rekening_bank untuk pilihan bank dinamis saat Transfer Bank
-- 2. Kolom bank tujuan pada tabel pesanan (aman untuk data lama)
-- =====================================================================

CREATE TABLE IF NOT EXISTS rekening_bank (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nama_bank VARCHAR(60) NOT NULL,
    nomor_rekening VARCHAR(50) NOT NULL,
    atas_nama VARCHAR(120) NOT NULL,
    keterangan VARCHAR(255) DEFAULT NULL,
    aktif TINYINT(1) NOT NULL DEFAULT 1,
    urutan INT NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_bank_norek (nama_bank, nomor_rekening)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed awal hanya dari data rekening yang sudah ada pada konfigurasi proyek (.env / config/db.php).
-- Admin dapat mengubah atau menambah rekening melalui menu Admin -> Pengaturan sebelum digunakan.
INSERT IGNORE INTO rekening_bank (nama_bank, nomor_rekening, atas_nama, keterangan, aktif, urutan)
VALUES (
    'BCA',
    '1987081122',
    'TB. Agung Jaya',
    'Data awal dari konfigurasi proyek - harap periksa/sesuaikan melalui Pengaturan Admin sebelum dipakai transaksi.',
    1,
    1
);

-- Tambahkan kolom rekening bank tujuan pada tabel pesanan secara idempoten
DROP PROCEDURE IF EXISTS sp_migrasi_bank_pesanan_v2;
DELIMITER //
CREATE PROCEDURE sp_migrasi_bank_pesanan_v2()
BEGIN
    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pesanan' AND COLUMN_NAME = 'rekening_bank_id'
    ) THEN
        ALTER TABLE pesanan ADD COLUMN rekening_bank_id INT UNSIGNED DEFAULT NULL AFTER metode_bayar;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pesanan' AND COLUMN_NAME = 'bank_tujuan'
    ) THEN
        ALTER TABLE pesanan ADD COLUMN bank_tujuan VARCHAR(60) DEFAULT NULL AFTER rekening_bank_id;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pesanan' AND COLUMN_NAME = 'rekening_tujuan'
    ) THEN
        ALTER TABLE pesanan ADD COLUMN rekening_tujuan VARCHAR(50) DEFAULT NULL AFTER bank_tujuan;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pesanan' AND COLUMN_NAME = 'atas_nama_tujuan'
    ) THEN
        ALTER TABLE pesanan ADD COLUMN atas_nama_tujuan VARCHAR(120) DEFAULT NULL AFTER rekening_tujuan;
    END IF;
END //
DELIMITER ;

CALL sp_migrasi_bank_pesanan_v2();
DROP PROCEDURE IF EXISTS sp_migrasi_bank_pesanan_v2;
