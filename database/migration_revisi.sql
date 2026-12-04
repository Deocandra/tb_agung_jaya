-- ============================================================
-- TB AGUNG JAYA — MIGRASI REVISI PROJECT
-- 1. Guest Checkout (Order tanpa login) + Lacak Pesanan
-- 2. Ambang Gratis Ongkir & Metode Ambil di Toko
-- 3. Estimasi Pengiriman / Pengambilan Diatur Admin
-- 4. Modul Pengeluaran Operasional untuk Laporan Keuangan
-- Jalankan di phpMyAdmin pada database `jaya_material_v5`
-- ============================================================

-- 1. Izinkan pesanan tanpa login (pengguna_id NULL) + kolom SOP & estimasi
ALTER TABLE `pesanan`
    MODIFY COLUMN `pengguna_id` INT(11) NULL DEFAULT NULL,
    ADD COLUMN IF NOT EXISTS `is_guest` TINYINT(1) NOT NULL DEFAULT 0 AFTER `pengguna_id`,
    ADD COLUMN IF NOT EXISTS `guest_token` VARCHAR(64) NULL DEFAULT NULL AFTER `is_guest`,
    ADD COLUMN IF NOT EXISTS `email_penerima` VARCHAR(150) NULL DEFAULT NULL AFTER `telepon_penerima`,
    ADD COLUMN IF NOT EXISTS `metode_pengiriman` ENUM('kirim','ambil') NOT NULL DEFAULT 'kirim' AFTER `alamat_pengiriman`,
    ADD COLUMN IF NOT EXISTS `estimasi_kirim` VARCHAR(150) NULL DEFAULT NULL AFTER `ongkos_kirim`;

CREATE INDEX IF NOT EXISTS `idx_pesanan_guest_token` ON `pesanan` (`guest_token`);

-- 2. Izinkan refund untuk pesanan tamu (pengguna_id NULL)
ALTER TABLE `refund`
    MODIFY COLUMN `pengguna_id` INT(11) NULL DEFAULT NULL;

-- 3. Perbarui trigger notifikasi agar aman untuk pesanan tamu (pengguna_id IS NULL)
DROP TRIGGER IF EXISTS `trg_notif_status_pesanan`;

DELIMITER $$
CREATE TRIGGER `trg_notif_status_pesanan` AFTER UPDATE ON `pesanan` FOR EACH ROW BEGIN
    DECLARE v_judul VARCHAR(150);
    DECLARE v_isi   TEXT;
    DECLARE v_tipe  VARCHAR(20);

    IF NEW.pengguna_id IS NOT NULL AND NEW.status_pesanan != OLD.status_pesanan THEN
        CASE NEW.status_pesanan
            WHEN 'diproses' THEN
                SET v_judul = CONCAT('Pesanan ', NEW.kode_pesanan, ' Sedang Diproses');
                SET v_isi   = 'Pesanan Anda sedang kami siapkan. Terima kasih sudah berbelanja di TB Agung Jaya!';
                SET v_tipe  = 'pesanan';
            WHEN 'dikirim' THEN
                SET v_judul = CONCAT('Pesanan ', NEW.kode_pesanan, ' Sedang Dikirim');
                SET v_isi   = 'Pesanan Anda sudah dalam perjalanan menuju lokasi Anda. Segera diterima ya!';
                SET v_tipe  = 'pesanan';
            WHEN 'selesai' THEN
                SET v_judul = CONCAT('Pesanan ', NEW.kode_pesanan, ' Selesai');
                SET v_isi   = 'Pesanan Anda telah diterima. Jangan lupa berikan ulasan produk Anda!';
                SET v_tipe  = 'pesanan';
            WHEN 'dibatalkan' THEN
                SET v_judul = CONCAT('Pesanan ', NEW.kode_pesanan, ' Dibatalkan');
                SET v_isi   = 'Pesanan Anda telah dibatalkan. Hubungi CS jika ada pertanyaan.';
                SET v_tipe  = 'pesanan';
            ELSE
                SET v_judul = NULL;
        END CASE;

        IF v_judul IS NOT NULL THEN
            INSERT INTO notifikasi (pengguna_id, judul, isi, tipe, referensi, url)
            VALUES (NEW.pengguna_id, v_judul, v_isi, v_tipe, NEW.kode_pesanan,
                    CONCAT('/pesanan.php?detail=', NEW.id));
        END IF;
    END IF;

    IF NEW.pengguna_id IS NOT NULL AND NEW.status_bayar = 'lunas' AND OLD.status_bayar != 'lunas' THEN
        INSERT INTO notifikasi (pengguna_id, judul, isi, tipe, referensi, url)
        VALUES (NEW.pengguna_id,
                CONCAT('Pembayaran ', NEW.kode_pesanan, ' Dikonfirmasi'),
                CONCAT('Pembayaran sebesar Rp ', FORMAT(NEW.total, 0), ' telah kami terima. Pesanan segera diproses.'),
                'pembayaran', NEW.kode_pesanan,
                CONCAT('/pesanan.php?detail=', NEW.id));
    END IF;
END$$
DELIMITER ;

-- 4. Pengaturan Ambang Gratis Ongkir & Estimasi Admin
INSERT INTO `pengaturan` (`kunci`, `nilai`, `tipe`, `label`, `grup`, `keterangan`) VALUES
('gratis_ongkir_minimum', '300000', 'angka', 'Ambang Gratis Ongkir (Rp)', 'pengiriman', 'Ongkir otomatis gratis jika subtotal produk mencapai nilai ini.'),
('ongkir_minimum', '15000', 'angka', 'Ongkir Minimum Pengiriman (Rp)', 'pengiriman', 'Biaya minimum pengiriman jika subtotal belum mencapai ambang gratis ongkir'),
('jam_cutoff_kirim', '14:00', 'teks', 'Batas Jam Kirim Hari yang Sama', 'operasional', 'Order lunas sebelum jam ini diproses kirim hari yang sama')
ON DUPLICATE KEY UPDATE
    `label` = VALUES(`label`),
    `grup` = VALUES(`grup`),
    `keterangan` = VALUES(`keterangan`);

-- 5. Tabel Pengeluaran Operasional (untuk Laporan Keuangan lengkap)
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
