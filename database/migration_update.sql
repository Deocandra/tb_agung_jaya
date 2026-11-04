-- ============================================================
-- JAYA MATERIAL — Migration Update
-- Jalankan di phpMyAdmin atau MySQL CLI
-- Database: jaya_material_v5 (atau sesuai config/db.php)
-- ============================================================

-- Gunakan database yang sesuai (ganti jika perlu)
-- USE jaya_material_v5;

-- 1. Tambah kolom baru ke tabel pesanan (jika belum ada)
-- received_at: saat customer konfirmasi terima barang
-- completed_at: saat transaksi benar-benar selesai
-- catatan_batal: alasan pembatalan dari admin

ALTER TABLE `pesanan`
    ADD COLUMN IF NOT EXISTS `received_at`   TIMESTAMP NULL DEFAULT NULL
        COMMENT 'Waktu customer konfirmasi terima barang'
        AFTER `tanggal_selesai`,
    ADD COLUMN IF NOT EXISTS `completed_at`  TIMESTAMP NULL DEFAULT NULL
        COMMENT 'Waktu pesanan selesai (= tanggal_selesai, disimpan terpisah untuk history)'
        AFTER `received_at`,
    ADD COLUMN IF NOT EXISTS `catatan_batal` TEXT NULL DEFAULT NULL
        COMMENT 'Alasan pembatalan oleh admin'
        AFTER `completed_at`;

-- 2. Buat tabel refund (jika belum ada)
CREATE TABLE IF NOT EXISTS `refund` (
    `id`            INT AUTO_INCREMENT PRIMARY KEY,
    `pesanan_id`    INT NOT NULL,
    `pengguna_id`   INT NOT NULL,
    `kode_pesanan`  VARCHAR(30) NOT NULL,
    `refund_amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `refund_method` ENUM('transfer','tunai','midtrans') DEFAULT 'transfer',
    `refund_status` ENUM('menunggu','diproses','berhasil','ditolak') DEFAULT 'menunggu',
    `refund_date`   TIMESTAMP NULL DEFAULT NULL
        COMMENT 'Tanggal refund diproses oleh admin',
    `refund_notes`  TEXT NULL
        COMMENT 'Catatan admin saat memproses refund',
    `created_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (`pesanan_id`)  REFERENCES `pesanan`(`id`)   ON DELETE CASCADE,
    FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna`(`id`)  ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Index performa
CREATE INDEX IF NOT EXISTS `idx_refund_pesanan` ON `refund`(`pesanan_id`);
CREATE INDEX IF NOT EXISTS `idx_refund_status`  ON `refund`(`refund_status`);

-- 4. Update ENUM notifikasi (tambah tipe 'refund')
ALTER TABLE `notifikasi`
    MODIFY COLUMN `tipe`
        ENUM('pesanan','pembayaran','promo','sistem','retur','refund')
        DEFAULT 'sistem';

-- Selesai ✓
