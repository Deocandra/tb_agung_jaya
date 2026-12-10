-- ============================================================
-- TB. AGUNG JAYA — MIGRASI DATABASE REVISI (2026-12-08)
-- Kompatibel MySQL 8.0 & MariaDB, idempoten, aman untuk data lama
-- Jalankan pada database `jaya_material_v5`
-- ============================================================

DELIMITER $$

DROP PROCEDURE IF EXISTS `sp_migrasi_20261208`$$
CREATE PROCEDURE `sp_migrasi_20261208`()
BEGIN
    -- 1. Tambah kolom pendukung pada tabel `pesanan` jika belum ada
    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pesanan' AND COLUMN_NAME = 'email_penerima') THEN
        ALTER TABLE `pesanan` ADD COLUMN `email_penerima` VARCHAR(150) NULL DEFAULT NULL AFTER `telepon_penerima`;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pesanan' AND COLUMN_NAME = 'metode_pengiriman') THEN
        ALTER TABLE `pesanan` ADD COLUMN `metode_pengiriman` ENUM('kirim','ambil') NOT NULL DEFAULT 'kirim' AFTER `alamat_pengiriman`;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pesanan' AND COLUMN_NAME = 'estimasi_kirim') THEN
        ALTER TABLE `pesanan` ADD COLUMN `estimasi_kirim` VARCHAR(150) NULL DEFAULT NULL AFTER `ongkos_kirim`;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pesanan' AND COLUMN_NAME = 'estimasi_tanggal_kirim') THEN
        ALTER TABLE `pesanan` ADD COLUMN `estimasi_tanggal_kirim` DATE NULL DEFAULT NULL AFTER `estimasi_kirim`;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pesanan' AND COLUMN_NAME = 'estimasi_jam_kirim') THEN
        ALTER TABLE `pesanan` ADD COLUMN `estimasi_jam_kirim` VARCHAR(30) NULL DEFAULT NULL AFTER `estimasi_tanggal_kirim`;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pesanan' AND COLUMN_NAME = 'catatan_estimasi') THEN
        ALTER TABLE `pesanan` ADD COLUMN `catatan_estimasi` TEXT NULL DEFAULT NULL AFTER `estimasi_jam_kirim`;
    END IF;

    -- 2. Tambah kolom penerimaan barang di toko pada tabel `retur` (Tugas 9)
    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'retur' AND COLUMN_NAME = 'barang_diterima_toko') THEN
        ALTER TABLE `retur` ADD COLUMN `barang_diterima_toko` TINYINT(1) NOT NULL DEFAULT 0 AFTER `status`;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'retur' AND COLUMN_NAME = 'tanggal_diterima_toko') THEN
        ALTER TABLE `retur` ADD COLUMN `tanggal_diterima_toko` TIMESTAMP NULL DEFAULT NULL AFTER `barang_diterima_toko`;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'retur' AND COLUMN_NAME = 'diterima_oleh') THEN
        ALTER TABLE `retur` ADD COLUMN `diterima_oleh` INT(11) NULL DEFAULT NULL AFTER `tanggal_diterima_toko`;
    END IF;
END$$

DELIMITER ;

CALL `sp_migrasi_20261208`();
DROP PROCEDURE IF EXISTS `sp_migrasi_20261208`;

-- 3. Pastikan tabel `pengeluaran_operasional` tersedia (untuk laporan keuangan)
CREATE TABLE IF NOT EXISTS `pengeluaran_operasional` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `tanggal` DATE NOT NULL,
    `kategori` VARCHAR(80) NOT NULL,
    `keterangan` VARCHAR(255) NOT NULL,
    `nominal` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    `admin_id` INT(11) NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_pengeluaran_tgl` (`tanggal`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Perbarui pengaturan lokasi, kontak, jam buka, dan aturan ongkir TB. Agung Jaya
INSERT INTO `pengaturan` (`kunci`, `nilai`, `tipe`, `label`, `grup`, `keterangan`) VALUES
('nama_toko', 'TB. Agung Jaya', 'teks', 'Nama Toko', 'umum', 'Nama resmi toko'),
('alamat', 'Ngedaro, Desa Cepoko, Kecamatan Ngrambe, Kabupaten Ngawi, Jawa Timur 63263 (di pinggir jalan raya)', 'teks', 'Alamat Toko', 'kontak', 'Alamat lengkap toko'),
('plus_code', 'G6G5+WRH', 'teks', 'Plus Code Lokasi', 'kontak', 'Google Maps Plus Code toko'),
('telepon', '+62 853-2500-0600', 'teks', 'Nomor Telepon', 'kontak', 'Nomor telepon resmi toko'),
('whatsapp', '6285325000600', 'teks', 'Nomor WhatsApp', 'kontak', 'Nomor WhatsApp format internasional tanpa +'),
('toko_lat', '-7.472688', 'angka', 'Latitude Toko (Maps)', 'pengiriman', 'Koordinat latitude toko'),
('toko_lng', '111.209609', 'angka', 'Longitude Toko (Maps)', 'pengiriman', 'Koordinat longitude toko'),
('jam_buka', '06:45', 'teks', 'Jam Buka', 'operasional', 'Jam buka setiap hari (WIB)'),
('jam_tutup', '16:30', 'teks', 'Jam Tutup Normal', 'operasional', 'Jam tutup Senin-Kamis, Sabtu, Minggu (WIB)'),
('jam_tutup_jumat', '11:30', 'teks', 'Jam Tutup Jumat', 'operasional', 'Jam tutup khusus hari Jumat (WIB)'),
('hari_buka', 'Senin,Selasa,Rabu,Kamis,Jumat,Sabtu,Minggu', 'teks', 'Hari Buka', 'operasional', 'Hari operasional toko'),
('gratis_ongkir_minimum', '300000', 'angka', 'Ambang Gratis Ongkir Tier 1 (Rp)', 'pengiriman', 'Gratis s.d. 20 km untuk belanja Rp300.000 - Rp700.000'),
('gratis_ongkir_tier2', '700000', 'angka', 'Ambang Gratis Ongkir Tier 2 (Rp)', 'pengiriman', 'Gratis s.d. 40 km untuk belanja di atas Rp700.000'),
('ongkir_per_km', '3500', 'angka', 'Tarif Ongkir Normal per KM (Rp)', 'pengiriman', 'Tarif normal per kilometer'),
('ongkir_minimum', '15000', 'angka', 'Ongkir Minimum Tarif Normal (Rp)', 'pengiriman', 'Biaya dasar minimum tarif normal')
ON DUPLICATE KEY UPDATE
    `nilai` = VALUES(`nilai`),
    `label` = VALUES(`label`),
    `grup` = VALUES(`grup`),
    `keterangan` = VALUES(`keterangan`);
