-- ============================================================
-- SCRIPT MIGRASI: Rebranding "Jaya Material" -> "TB Agung Jaya"
-- File   : database/rebranding_tb_agung_jaya.sql
-- ============================================================

-- 1. Update Pengaturan Toko
UPDATE `pengaturan` SET `nilai` = 'TB Agung Jaya' WHERE `kunci` = 'nama_toko';
UPDATE `pengaturan` SET `nilai` = 'TB Agung Jaya' WHERE `kunci` = 'bank_atasnama';
UPDATE `pengaturan` SET `nilai` = 'info@tbagungjaya.com' WHERE `kunci` = 'email';

-- 2. Update Deskripsi Kategori
UPDATE `kategori` 
SET `deskripsi` = REPLACE(REPLACE(`deskripsi`, 'Toko Jaya Material', 'TB Agung Jaya'), 'Jaya Material', 'TB Agung Jaya')
WHERE `deskripsi` LIKE '%Jaya Material%';

-- 3. Update Notifikasi Pelanggan
UPDATE `notifikasi`
SET `judul` = REPLACE(`judul`, 'Jaya Material', 'TB Agung Jaya'),
    `isi`   = REPLACE(`isi`, 'Jaya Material', 'TB Agung Jaya')
WHERE `judul` LIKE '%Jaya Material%' OR `isi` LIKE '%Jaya Material%';

-- 4. Perbarui Trigger Notifikasi Status Pesanan
DROP TRIGGER IF EXISTS `trg_notif_status_pesanan`;

DELIMITER $$
CREATE TRIGGER `trg_notif_status_pesanan` AFTER UPDATE ON `pesanan` FOR EACH ROW BEGIN
    DECLARE v_judul VARCHAR(150);
    DECLARE v_isi   TEXT;
    DECLARE v_tipe  VARCHAR(20);

    IF NEW.status_pesanan != OLD.status_pesanan THEN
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
                    CONCAT('/jaya-material/pesanan.php?detail=', NEW.id));
        END IF;
    END IF;

    -- Notifikasi saat pembayaran lunas
    IF NEW.status_bayar = 'lunas' AND OLD.status_bayar != 'lunas' THEN
        INSERT INTO notifikasi (pengguna_id, judul, isi, tipe, referensi, url)
        VALUES (NEW.pengguna_id,
                CONCAT('Pembayaran ', NEW.kode_pesanan, ' Dikonfirmasi ✓'),
                CONCAT('Pembayaran sebesar Rp ', FORMAT(NEW.total, 0), ' telah kami terima. Pesanan segera diproses.'),
                'pembayaran', NEW.kode_pesanan,
                CONCAT('/jaya-material/pesanan.php?detail=', NEW.id));
    END IF;
END$$
DELIMITER ;
