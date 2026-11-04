-- ============================================================
-- JAYA MATERIAL — DATABASE FIX LOG
-- Fixed by automated audit on 2026-05-09
-- Fixes applied:
--  1. pesanan.status_pesanan: VARCHAR(50) NULL → ENUM DEFAULT 'menunggu'
--  2. token_reset_password.kadaluarsa: Removed ON UPDATE (was resetting expiry on token use)
--  3. sp_buat_pesanan: Added status_pesanan='menunggu' to INSERT
--  4. admin: Hashed plain-text passwords (admin2, admin123) to bcrypt
--  5. zona_ongkir: Removed 24 duplicate rows (32→8 unique zones)
-- ============================================================

-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: May 09, 2026 at 03:39 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `jaya_material`
--

DELIMITER $$
--
-- Procedures
--
CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_buat_pesanan` (IN `p_pengguna_id` INT, IN `p_nama_penerima` VARCHAR(150), IN `p_telepon` VARCHAR(20), IN `p_alamat` TEXT, IN `p_kota` VARCHAR(100), IN `p_provinsi` VARCHAR(100), IN `p_lat` DECIMAL(10,8), IN `p_lng` DECIMAL(11,8), IN `p_jarak_km` DECIMAL(8,2), IN `p_ongkos_kirim` DECIMAL(15,2), IN `p_metode_bayar` VARCHAR(20), IN `p_catatan` TEXT, OUT `p_kode_pesanan` VARCHAR(30), OUT `p_pesanan_id` INT, OUT `p_status` VARCHAR(10), OUT `p_pesan` VARCHAR(255))   main: BEGIN   -- ✅ LABEL DI SINI

    DECLARE v_subtotal      DECIMAL(15,2) DEFAULT 0;
    DECLARE v_total         DECIMAL(15,2) DEFAULT 0;
    DECLARE v_stok_cukup    TINYINT DEFAULT 1;
    DECLARE v_kode          VARCHAR(30);
    
    DECLARE v_err_code  INT     DEFAULT 0;
    DECLARE v_err_msg   VARCHAR(255) DEFAULT '';
    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        GET DIAGNOSTICS CONDITION 1
            v_err_code = MYSQL_ERRNO,
            v_err_msg  = MESSAGE_TEXT;
        ROLLBACK;
        SET p_status = 'ERROR';
        SET p_pesan  = CONCAT('Error #', v_err_code, ': ', LEFT(v_err_msg, 200));
    END;
    
    START TRANSACTION;
    
    SELECT COUNT(*) INTO v_stok_cukup
    FROM keranjang k
    JOIN produk p ON p.id = k.produk_id
    WHERE k.pengguna_id = p_pengguna_id
      AND (p.stok < k.jumlah OR p.status != 'aktif');
    
    IF v_stok_cukup > 0 THEN
        ROLLBACK;
        SET p_status = 'STOK_KURANG';
        SET p_pesan  = 'Beberapa produk stoknya tidak mencukupi.';
        LEAVE main;  -- ✅ PERBAIKAN DI SINI
    END IF;
    
    SELECT SUM(k.jumlah * p.harga)
    INTO v_subtotal
    FROM keranjang k
    JOIN produk p ON p.id = k.produk_id
    WHERE k.pengguna_id = p_pengguna_id;
    
    SET v_total = v_subtotal + p_ongkos_kirim;
    
    -- Kode pesanan: INV-YYYYMMDD-NNNN (dengan sub-detik agar tidak duplikat saat concurrent)
    SET v_kode = CONCAT(
        'INV-',
        DATE_FORMAT(NOW(), '%Y%m%d'),
        '-',
        LPAD(
            (SELECT IFNULL(MAX(CAST(SUBSTRING_INDEX(kode_pesanan, '-', -1) AS UNSIGNED)), 0) + 1
             FROM pesanan
             WHERE kode_pesanan LIKE CONCAT('INV-', DATE_FORMAT(NOW(), '%Y%m%d'), '-%')),
            4, '0'
        )
    );
    
    INSERT INTO pesanan (
        kode_pesanan, pengguna_id, nama_penerima, telepon_penerima,
        alamat_pengiriman, kota_pengiriman, provinsi_pengiriman,
        lat_tujuan, lng_tujuan, jarak_km, ongkos_kirim,
        subtotal, total, metode_bayar, catatan, status_pesanan
    ) VALUES (
        v_kode, p_pengguna_id, p_nama_penerima, p_telepon,
        p_alamat, p_kota, p_provinsi,
        p_lat, p_lng, p_jarak_km, p_ongkos_kirim,
        v_subtotal, v_total, p_metode_bayar, p_catatan, 'menunggu'
    );
    
    SET p_pesanan_id = LAST_INSERT_ID();
    
    -- ================================================================
    -- FIX ERROR #1442: INSERT...SELECT JOIN produk menyebabkan trigger
    -- trg_kurangi_stok tidak bisa UPDATE produk (sudah "dipakai").
    -- Solusi: simpan data ke TEMPORARY TABLE dulu, lalu INSERT dari sana.
    -- CREATE TEMPORARY TABLE tidak menyebabkan implicit commit (aman dalam transaksi).
    -- ================================================================
    DROP TEMPORARY TABLE IF EXISTS _tmp_checkout_items;
    CREATE TEMPORARY TABLE _tmp_checkout_items AS
        SELECT k.produk_id,
               p.nama          AS nama_produk,
               p.harga         AS harga,
               k.jumlah        AS jumlah,
               (k.jumlah * p.harga) AS subtotal
        FROM keranjang k
        JOIN produk p ON p.id = k.produk_id
        WHERE k.pengguna_id = p_pengguna_id;

    -- INSERT ke detail_pesanan membaca dari temp table (bukan produk langsung).
    -- Trigger trg_kurangi_stok sekarang bisa UPDATE produk tanpa konflik.
    INSERT INTO detail_pesanan (pesanan_id, produk_id, nama_produk, harga, jumlah, subtotal)
    SELECT p_pesanan_id, produk_id, nama_produk, harga, jumlah, subtotal
    FROM _tmp_checkout_items;

    DROP TEMPORARY TABLE IF EXISTS _tmp_checkout_items;
    
    DELETE FROM keranjang WHERE pengguna_id = p_pengguna_id;
    
    COMMIT;
    
    SET p_kode_pesanan = v_kode;
    SET p_status       = 'OK';
    SET p_pesan        = 'Pesanan berhasil dibuat.';
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_kirim_notifikasi` (IN `p_pengguna_id` INT, IN `p_judul` VARCHAR(150), IN `p_isi` TEXT, IN `p_tipe` VARCHAR(20), IN `p_referensi` VARCHAR(50), IN `p_url` VARCHAR(255))   BEGIN
    IF p_pengguna_id IS NULL THEN
        INSERT INTO notifikasi (pengguna_id, judul, isi, tipe, referensi, url)
        SELECT id, p_judul, p_isi, p_tipe, p_referensi, p_url
        FROM pengguna WHERE aktif = 1;
    ELSE
        INSERT INTO notifikasi (pengguna_id, judul, isi, tipe, referensi, url)
        VALUES (p_pengguna_id, p_judul, p_isi, p_tipe, p_referensi, p_url);
    END IF;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_laporan_margin` (IN `p_kategori_id` INT)   BEGIN
    SELECT
        p.sku,
        p.nama,
        k.nama         AS kategori,
        p.harga_beli,
        p.harga,
        p.harga - p.harga_beli AS laba_per_unit,
        p.margin_persen,
        p.terjual,
        (p.harga - p.harga_beli) * p.terjual AS total_laba,
        p.stok
    FROM produk p
    JOIN kategori k ON k.id = p.kategori_id
    WHERE (p_kategori_id IS NULL OR p.kategori_id = p_kategori_id)
      AND p.harga_beli > 0
    ORDER BY total_laba DESC;
END$$

CREATE DEFINER=`root`@`localhost` PROCEDURE `sp_laporan_penjualan` (IN `p_dari` DATE, IN `p_sampai` DATE)   BEGIN
    -- Ringkasan per hari
    SELECT
        DATE(p.created_at)          AS tanggal,
        COUNT(p.id)                 AS jumlah_pesanan,
        SUM(p.subtotal)             AS total_penjualan,
        SUM(p.ongkos_kirim)         AS total_ongkir,
        SUM(p.total)                AS total_pendapatan
    FROM pesanan p
    WHERE DATE(p.created_at) BETWEEN p_dari AND p_sampai
      AND p.status_bayar = 'lunas'
    GROUP BY DATE(p.created_at)
    ORDER BY tanggal;
    
    -- Produk terlaris
    SELECT
        pr.nama                     AS produk,
        k.nama                      AS kategori,
        SUM(dp.jumlah)              AS total_terjual,
        SUM(dp.subtotal)            AS total_omset
    FROM detail_pesanan dp
    JOIN pesanan p   ON p.id  = dp.pesanan_id
    JOIN produk pr   ON pr.id = dp.produk_id
    JOIN kategori k  ON k.id  = pr.kategori_id
    WHERE DATE(p.created_at) BETWEEN p_dari AND p_sampai
      AND p.status_bayar = 'lunas'
    GROUP BY dp.produk_id
    ORDER BY total_terjual DESC
    LIMIT 10;
END$$

DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `admin`
--

CREATE TABLE `admin` (
  `id` int(11) NOT NULL,
  `nama` varchar(150) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `role` enum('superadmin','admin','kasir') DEFAULT 'admin',
  `aktif` tinyint(1) DEFAULT 1,
  `last_login` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `admin`
--

INSERT INTO `admin` (`id`, `nama`, `username`, `password`, `role`, `aktif`, `last_login`, `created_at`) VALUES
(1, 'Super Admin', 'admin', '$2y$12$EixZaYVK1fsbw1ZfbX3OXePaWxn96p36WQoeG6Lruj3vjPGga31lW', 'superadmin', 1, NULL, '2026-04-10 05:59:19'),
(332, 'Rifda NR', 'admin2', '$2b$12$FOjGKSW41ktxFc5zd30QQOjMeR/ju8PMtTZsqWkwOdCt8hemJ6Kpu', 'admin', 1, '2026-04-23 13:52:11', '2026-04-21 06:04:58'),
(24159, 'Mutia Syifa', 'admin123', '$2b$12$1aBOklQmWLdc4DwfI.Szl.Ug/JrsDRsvgjA48ppVyP6pNKee3LPdW', 'admin', 1, '2026-05-09 08:54:00', '2026-04-10 07:05:26');

-- --------------------------------------------------------

--
-- Table structure for table `artikel`
--

CREATE TABLE `artikel` (
  `id` int(11) NOT NULL,
  `admin_id` int(11) NOT NULL,
  `judul` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL,
  `ringkasan` varchar(500) DEFAULT NULL,
  `isi` longtext NOT NULL,
  `gambar` varchar(255) DEFAULT NULL,
  `tag` varchar(255) DEFAULT NULL,
  `status` enum('draft','publikasi') DEFAULT 'draft',
  `dilihat` int(11) DEFAULT 0,
  `published_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `banner`
--

CREATE TABLE `banner` (
  `id` int(11) NOT NULL,
  `judul` varchar(150) NOT NULL,
  `subjudul` varchar(255) DEFAULT NULL,
  `gambar` varchar(255) NOT NULL,
  `link_url` varchar(255) DEFAULT NULL,
  `warna_bg` varchar(20) DEFAULT '#1e293b',
  `urutan` int(11) DEFAULT 0,
  `aktif` tinyint(1) DEFAULT 1,
  `berlaku_mulai` date DEFAULT NULL,
  `berlaku_sampai` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `bundle`
--

CREATE TABLE `bundle` (
  `id` int(11) NOT NULL,
  `nama` varchar(150) NOT NULL,
  `slug` varchar(150) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `gambar` varchar(255) DEFAULT NULL,
  `harga_normal` decimal(15,2) NOT NULL,
  `harga_bundle` decimal(15,2) NOT NULL,
  `stok` int(11) DEFAULT 0,
  `aktif` tinyint(1) DEFAULT 1,
  `berlaku_mulai` date DEFAULT NULL,
  `berlaku_sampai` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `bundle_item`
--

CREATE TABLE `bundle_item` (
  `id` int(11) NOT NULL,
  `bundle_id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `detail_pembelian`
--

CREATE TABLE `detail_pembelian` (
  `id` int(11) NOT NULL,
  `pembelian_id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `harga_beli` decimal(15,2) NOT NULL,
  `subtotal` decimal(15,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `detail_pesanan`
--

CREATE TABLE `detail_pesanan` (
  `id` int(11) NOT NULL,
  `pesanan_id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL,
  `nama_produk` varchar(255) NOT NULL,
  `harga` decimal(15,2) NOT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `subtotal` decimal(15,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `detail_pesanan`
--

INSERT INTO `detail_pesanan` (`id`, `pesanan_id`, `produk_id`, `nama_produk`, `harga`, `jumlah`, `subtotal`) VALUES
(4, 11, 1, 'Semen Holcim 40kg', 65000.00, 1, 65000.00),
(5, 11, 2, 'Besi Beton 10mm', 65000.00, 1, 65000.00),
(7, 12, 3, 'Cat Dulux Putih 5kg', 106000.00, 1, 106000.00),
(8, 12, 4, 'Semen Gresik', 68000.00, 1, 68000.00),
(10, 13, 1, 'Semen Holcim 40kg', 65000.00, 1, 65000.00),
(11, 13, 2, 'Besi Beton 10mm', 65000.00, 3, 195000.00),
(12, 13, 3, 'Cat Dulux Putih 5kg', 106000.00, 2, 212000.00),
(13, 13, 5, 'Kran Air Onda', 122000.00, 1, 122000.00),
(14, 13, 6, 'Kran Onda Putar Mix', 136500.00, 1, 136500.00),
(15, 14, 1, 'Semen Holcim 40kg', 65000.00, 3, 195000.00),
(16, 14, 2, 'Besi Beton 10mm', 65000.00, 6, 390000.00),
(17, 14, 3, 'Cat Dulux Putih 5kg', 106000.00, 3, 318000.00),
(18, 14, 4, 'Semen Gresik', 68000.00, 3, 204000.00),
(19, 14, 5, 'Kran Air Onda', 122000.00, 3, 366000.00),
(20, 21, 12, 'Lampu LED Bulb Philips 10 Watt – LED Bulb MyCare', 47500.00, 1, 47500.00),
(21, 21, 1, 'Semen Holcim 40kg', 64998.00, 2, 129996.00),
(23, 22, 1, 'Semen Holcim 40kg', 64998.00, 1, 64998.00);

--
-- Triggers `detail_pesanan`
--
DELIMITER $$
CREATE TRIGGER `trg_kurangi_stok` AFTER INSERT ON `detail_pesanan` FOR EACH ROW BEGIN
    DECLARE stok_lama INT;
    
    -- Ambil stok saat ini
    SELECT stok INTO stok_lama FROM produk WHERE id = NEW.produk_id;
    
    -- Kurangi stok
    UPDATE produk
    SET stok    = stok - NEW.jumlah,
        terjual = terjual + NEW.jumlah
    WHERE id = NEW.produk_id;
    
    -- Catat ke log_stok
    INSERT INTO log_stok (produk_id, tipe, jumlah, stok_sebelum, stok_sesudah, keterangan)
    VALUES (NEW.produk_id, 'keluar', NEW.jumlah, stok_lama, stok_lama - NEW.jumlah,
            CONCAT('Pesanan: ', NEW.pesanan_id));
    
    -- Update status produk jika stok habis
    IF (stok_lama - NEW.jumlah) <= 0 THEN
        UPDATE produk SET status = 'habis' WHERE id = NEW.produk_id;
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `detail_retur`
--

CREATE TABLE `detail_retur` (
  `id` int(11) NOT NULL,
  `retur_id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL,
  `nama_produk` varchar(255) NOT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `kondisi` enum('rusak','salah_kirim','tidak_sesuai','lainnya') NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `kategori`
--

CREATE TABLE `kategori` (
  `id` int(11) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `slug` varchar(100) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `icon` varchar(100) DEFAULT 'fa-box',
  `gambar` varchar(255) DEFAULT NULL,
  `urutan` int(11) DEFAULT 0,
  `aktif` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `kategori`
--

INSERT INTO `kategori` (`id`, `nama`, `slug`, `deskripsi`, `icon`, `gambar`, `urutan`, `aktif`, `created_at`) VALUES
(1, 'Semen', 'semen', 'Semua jenis semen', 'fa-industry', NULL, 1, 1, '2026-04-10 05:59:19'),
(2, 'Besi & Baja', 'besi-baja', 'Besi beton dan baja', 'fa-wrench', NULL, 2, 1, '2026-04-10 05:59:19'),
(3, 'Cat', 'cat', 'Cat tembok dan kayu', 'fa-paint-roller', NULL, 3, 1, '2026-04-10 05:59:19'),
(4, 'Keramik', 'keramik', 'keramik lantai', 'fa-th-large', NULL, 4, 1, '2026-04-11 06:11:34'),
(5, 'Kran', 'kran', 'Kran Air', 'fa-water', NULL, 5, 1, '2026-04-11 06:13:30'),
(6, 'Kelistrikan', 'kelistrikan', 'Menyediakan berbagai macam alat kelistrikan. Ex : saklar, kabel, lampu dll', 'fa-bolt', NULL, 6, 1, '2026-04-21 10:26:01'),
(7, 'Kayu', 'kayu', 'Berbagai macam', 'fa-tree', NULL, 7, 1, '2026-05-04 12:58:26'),
(8, 'Alat', 'alat', 'Berbagai macam alat tukang', 'fa-tools', NULL, 8, 1, '2026-05-04 12:59:13');

-- --------------------------------------------------------

--
-- Table structure for table `keranjang`
--

CREATE TABLE `keranjang` (
  `id` int(11) NOT NULL,
  `pengguna_id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `keranjang`
--

INSERT INTO `keranjang` (`id`, `pengguna_id`, `produk_id`, `jumlah`, `created_at`, `updated_at`) VALUES
(23, 2, 12, 1, '2026-04-23 14:50:06', '2026-04-23 14:50:06'),
(24, 2, 6, 1, '2026-04-23 14:50:21', '2026-04-23 14:50:21');

-- --------------------------------------------------------

--
-- Table structure for table `log_admin`
--

CREATE TABLE `log_admin` (
  `id` int(11) NOT NULL,
  `admin_id` int(11) NOT NULL,
  `aksi` varchar(100) NOT NULL,
  `modul` varchar(50) NOT NULL,
  `target_id` int(11) DEFAULT NULL,
  `detail` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `user_agent` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `log_poin`
--

CREATE TABLE `log_poin` (
  `id` int(11) NOT NULL,
  `pengguna_id` int(11) NOT NULL,
  `tipe` enum('masuk','keluar') NOT NULL,
  `jumlah` int(11) NOT NULL,
  `sumber` enum('pembelian','penukaran','bonus','koreksi','expired') NOT NULL,
  `referensi` varchar(50) DEFAULT NULL,
  `keterangan` varchar(255) DEFAULT NULL,
  `expired_at` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `log_poin`
--

INSERT INTO `log_poin` (`id`, `pengguna_id`, `tipe`, `jumlah`, `sumber`, `referensi`, `keterangan`, `expired_at`, `created_at`) VALUES
(1, 2, 'masuk', 13, 'pembelian', 'JM-20260411-0001', 'Poin dari pesanan JM-20260411-0001', '2027-04-11', '2026-04-11 08:08:37'),
(2, 2, 'masuk', 17, 'pembelian', 'JM-20260411-0002', 'Poin dari pesanan JM-20260411-0002', '2027-04-11', '2026-04-11 08:12:59'),
(3, 1, 'masuk', 73, 'pembelian', 'JM-20260411-0003', 'Poin dari pesanan JM-20260411-0003', '2027-04-11', '2026-04-11 08:41:04'),
(4, 2, 'masuk', 147, 'pembelian', 'JM-20260412-0001', 'Poin dari pesanan JM-20260412-0001', '2027-04-12', '2026-04-12 13:58:11'),
(5, 4, 'masuk', 6, 'pembelian', 'INV-20260423-0002', 'Poin dari pesanan INV-20260423-0002', '2027-04-23', '2026-04-23 15:22:55'),
(6, 2, 'masuk', 17, 'pembelian', 'INV-20260423-0001', 'Poin dari pesanan INV-20260423-0001', '2027-05-04', '2026-05-04 12:24:55');

-- --------------------------------------------------------

--
-- Table structure for table `log_stok`
--

CREATE TABLE `log_stok` (
  `id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL,
  `tipe` enum('masuk','keluar','koreksi') NOT NULL,
  `jumlah` int(11) NOT NULL,
  `stok_sebelum` int(11) NOT NULL,
  `stok_sesudah` int(11) NOT NULL,
  `keterangan` varchar(255) DEFAULT NULL,
  `referensi` varchar(50) DEFAULT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notifikasi`
--

CREATE TABLE `notifikasi` (
  `id` int(11) NOT NULL,
  `pengguna_id` int(11) NOT NULL,
  `judul` varchar(150) NOT NULL,
  `isi` text NOT NULL,
  `tipe` enum('pesanan','pembayaran','promo','sistem','retur') DEFAULT 'sistem',
  `referensi` varchar(50) DEFAULT NULL,
  `url` varchar(255) DEFAULT NULL,
  `dibaca` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `notifikasi`
--

INSERT INTO `notifikasi` (`id`, `pengguna_id`, `judul`, `isi`, `tipe`, `referensi`, `url`, `dibaca`, `created_at`) VALUES
(1, 2, 'Pesanan JM-20260411-0001 Sedang Diproses', 'Pesanan Anda sedang kami siapkan. Terima kasih sudah berbelanja di TB Agung Jaya!', 'pesanan', 'JM-20260411-0001', '/jaya-material/pesanan.php?detail=11', 0, '2026-04-11 08:07:33'),
(2, 2, 'Pembayaran JM-20260411-0001 Dikonfirmasi ✓', 'Pembayaran sebesar Rp 150,362 telah kami terima. Pesanan segera diproses.', 'pembayaran', 'JM-20260411-0001', '/jaya-material/pesanan.php?detail=11', 0, '2026-04-11 08:07:33'),
(3, 2, 'Pesanan JM-20260411-0001 Sedang Dikirim', 'Pesanan Anda sudah dalam perjalanan menuju lokasi Anda. Segera diterima ya!', 'pesanan', 'JM-20260411-0001', '/jaya-material/pesanan.php?detail=11', 0, '2026-04-11 08:08:25'),
(4, 2, 'Pesanan JM-20260411-0001 Selesai', 'Pesanan Anda telah diterima. Jangan lupa berikan ulasan produk Anda!', 'pesanan', 'JM-20260411-0001', '/jaya-material/pesanan.php?detail=11', 0, '2026-04-11 08:08:37'),
(5, 2, 'Pesanan JM-20260411-0002 Sedang Diproses', 'Pesanan Anda sedang kami siapkan. Terima kasih sudah berbelanja di TB Agung Jaya!', 'pesanan', 'JM-20260411-0002', '/jaya-material/pesanan.php?detail=12', 0, '2026-04-11 08:10:39'),
(6, 2, 'Pembayaran JM-20260411-0002 Dikonfirmasi ✓', 'Pembayaran sebesar Rp 194,559 telah kami terima. Pesanan segera diproses.', 'pembayaran', 'JM-20260411-0002', '/jaya-material/pesanan.php?detail=12', 0, '2026-04-11 08:10:39'),
(7, 2, 'Pesanan JM-20260411-0002 Sedang Dikirim', 'Pesanan Anda sudah dalam perjalanan menuju lokasi Anda. Segera diterima ya!', 'pesanan', 'JM-20260411-0002', '/jaya-material/pesanan.php?detail=12', 0, '2026-04-11 08:12:30'),
(8, 2, 'Pesanan JM-20260411-0002 Selesai', 'Pesanan Anda telah diterima. Jangan lupa berikan ulasan produk Anda!', 'pesanan', 'JM-20260411-0002', '/jaya-material/pesanan.php?detail=12', 0, '2026-04-11 08:12:59'),
(9, 1, 'Pesanan JM-20260411-0003 Sedang Diproses', 'Pesanan Anda sedang kami siapkan. Terima kasih sudah berbelanja di TB Agung Jaya!', 'pesanan', 'JM-20260411-0003', '/jaya-material/pesanan.php?detail=13', 0, '2026-04-11 08:40:15'),
(10, 1, 'Pembayaran JM-20260411-0003 Dikonfirmasi ✓', 'Pembayaran sebesar Rp 750,344 telah kami terima. Pesanan segera diproses.', 'pembayaran', 'JM-20260411-0003', '/jaya-material/pesanan.php?detail=13', 0, '2026-04-11 08:40:15'),
(11, 1, 'Pesanan JM-20260411-0003 Sedang Dikirim', 'Pesanan Anda sudah dalam perjalanan menuju lokasi Anda. Segera diterima ya!', 'pesanan', 'JM-20260411-0003', '/jaya-material/pesanan.php?detail=13', 0, '2026-04-11 08:40:39'),
(12, 1, 'Pesanan JM-20260411-0003 Selesai', 'Pesanan Anda telah diterima. Jangan lupa berikan ulasan produk Anda!', 'pesanan', 'JM-20260411-0003', '/jaya-material/pesanan.php?detail=13', 0, '2026-04-11 08:41:04'),
(13, 2, 'Pesanan JM-20260412-0001 Sedang Diproses', 'Pesanan Anda sedang kami siapkan. Terima kasih sudah berbelanja di TB Agung Jaya!', 'pesanan', 'JM-20260412-0001', '/jaya-material/pesanan.php?detail=14', 0, '2026-04-12 13:57:13'),
(14, 2, 'Pembayaran JM-20260412-0001 Dikonfirmasi ✓', 'Pembayaran sebesar Rp 1,493,010 telah kami terima. Pesanan segera diproses.', 'pembayaran', 'JM-20260412-0001', '/jaya-material/pesanan.php?detail=14', 0, '2026-04-12 13:57:13'),
(15, 2, 'Pesanan JM-20260412-0001 Sedang Dikirim', 'Pesanan Anda sudah dalam perjalanan menuju lokasi Anda. Segera diterima ya!', 'pesanan', 'JM-20260412-0001', '/jaya-material/pesanan.php?detail=14', 0, '2026-04-12 13:57:46'),
(16, 2, 'Pesanan JM-20260412-0001 Selesai', 'Pesanan Anda telah diterima. Jangan lupa berikan ulasan produk Anda!', 'pesanan', 'JM-20260412-0001', '/jaya-material/pesanan.php?detail=14', 0, '2026-04-12 13:58:11'),
(17, 2, 'Pesanan INV-20260421134412 Dibatalkan', 'Pesanan Anda telah dibatalkan. Hubungi CS jika ada pertanyaan.', 'pesanan', 'INV-20260421134412', '/jaya-material/pesanan.php?detail=15', 0, '2026-04-21 07:02:14'),
(18, 2, 'Pesanan INV-20260421135506 Dibatalkan', 'Pesanan Anda telah dibatalkan. Hubungi CS jika ada pertanyaan.', 'pesanan', 'INV-20260421135506', '/jaya-material/pesanan.php?detail=16', 0, '2026-04-21 07:02:46'),
(19, 2, 'Pesanan INV-20260421140717 Dibatalkan', 'Pesanan Anda telah dibatalkan. Hubungi CS jika ada pertanyaan.', 'pesanan', 'INV-20260421140717', '/jaya-material/pesanan.php?detail=19', 0, '2026-04-21 07:09:18'),
(20, 2, 'Pesanan INV-20260421140449 Dibatalkan', 'Pesanan Anda telah dibatalkan. Hubungi CS jika ada pertanyaan.', 'pesanan', 'INV-20260421140449', '/jaya-material/pesanan.php?detail=18', 0, '2026-04-21 07:09:29'),
(21, 2, 'Pesanan INV-20260421140311 Dibatalkan', 'Pesanan Anda telah dibatalkan. Hubungi CS jika ada pertanyaan.', 'pesanan', 'INV-20260421140311', '/jaya-material/pesanan.php?detail=17', 0, '2026-04-21 07:09:39'),
(22, 2, 'Pesanan INV-20260421184249 Sedang Dikirim', 'Pesanan Anda sudah dalam perjalanan menuju lokasi Anda. Segera diterima ya!', 'pesanan', 'INV-20260421184249', '/jaya-material/pesanan.php?detail=20', 0, '2026-04-21 12:08:58'),
(23, 2, 'Pembayaran INV-20260421184249 Dikonfirmasi ✓', 'Pembayaran sebesar Rp 20,910 telah kami terima. Pesanan segera diproses.', 'pembayaran', 'INV-20260421184249', '/jaya-material/pesanan.php?detail=20', 0, '2026-04-21 12:08:58'),
(24, 2, 'Pesanan INV-20260421184249 Selesai', 'Pesanan Anda telah diterima. Jangan lupa berikan ulasan produk Anda!', 'pesanan', 'INV-20260421184249', '/jaya-material/pesanan.php?detail=20', 0, '2026-04-21 12:09:14'),
(25, 2, 'Pembayaran INV-20260423-0001 Dikonfirmasi ✓', 'Pembayaran sebesar Rp 198,406 telah kami terima. Pesanan segera diproses.', 'pembayaran', 'INV-20260423-0001', '/jaya-material/pesanan.php?detail=21', 0, '2026-04-23 14:26:52'),
(26, 2, 'Pesanan INV-20260423-0001 Sedang Dikirim', 'Pesanan Anda sudah dalam perjalanan menuju lokasi Anda. Segera diterima ya!', 'pesanan', 'INV-20260423-0001', '/jaya-material/pesanan.php?detail=21', 0, '2026-04-23 14:49:13'),
(27, 4, 'Pembayaran INV-20260423-0002 Dikonfirmasi ✓', 'Pembayaran sebesar Rp 85,908 telah kami terima. Pesanan segera diproses.', 'pembayaran', 'INV-20260423-0002', '/jaya-material/pesanan.php?detail=22', 0, '2026-04-23 15:14:39'),
(28, 4, 'Pesanan INV-20260423-0002 Selesai', 'Pesanan Anda telah diterima. Jangan lupa berikan ulasan produk Anda!', 'pesanan', 'INV-20260423-0002', '/jaya-material/pesanan.php?detail=22', 0, '2026-04-23 15:22:55'),
(29, 2, 'Pesanan INV-20260423-0001 Selesai', 'Pesanan Anda telah diterima. Jangan lupa berikan ulasan produk Anda!', 'pesanan', 'INV-20260423-0001', '/jaya-material/pesanan.php?detail=21', 0, '2026-05-04 12:24:55');

-- --------------------------------------------------------

--
-- Table structure for table `pembelian`
--

CREATE TABLE `pembelian` (
  `id` int(11) NOT NULL,
  `kode_po` varchar(30) NOT NULL,
  `supplier_id` int(11) NOT NULL,
  `admin_id` int(11) NOT NULL,
  `total` decimal(15,2) DEFAULT 0.00,
  `status` enum('draft','dipesan','diterima','dibatalkan') DEFAULT 'draft',
  `catatan` text DEFAULT NULL,
  `tanggal_pesan` date DEFAULT NULL,
  `tanggal_terima` date DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Triggers `pembelian`
--
DELIMITER $$
CREATE TRIGGER `trg_stok_masuk_pembelian` AFTER UPDATE ON `pembelian` FOR EACH ROW BEGIN
    DECLARE done INT DEFAULT 0;
    DECLARE v_produk_id INT;
    DECLARE v_jumlah INT;
    DECLARE stok_lama INT;
    DECLARE cur CURSOR FOR
        SELECT produk_id, jumlah FROM detail_pembelian WHERE pembelian_id = NEW.id;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = 1;

    -- Hanya saat status berubah ke 'diterima'
    IF NEW.status = 'diterima' AND OLD.status != 'diterima' THEN
        OPEN cur;
        baca: LOOP
            FETCH cur INTO v_produk_id, v_jumlah;
            IF done THEN LEAVE baca; END IF;

            SELECT stok INTO stok_lama FROM produk WHERE id = v_produk_id;

            UPDATE produk
            SET stok   = stok + v_jumlah,
                status = IF(stok + v_jumlah > 0, 'aktif', status)
            WHERE id = v_produk_id;

            INSERT INTO log_stok (produk_id, tipe, jumlah, stok_sebelum, stok_sesudah, keterangan, referensi, admin_id)
            VALUES (v_produk_id, 'masuk', v_jumlah, stok_lama, stok_lama + v_jumlah,
                    CONCAT('Pembelian PO: ', NEW.kode_po), NEW.kode_po, NEW.admin_id);
        END LOOP;
        CLOSE cur;
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `pengaturan`
--

CREATE TABLE `pengaturan` (
  `id` int(11) NOT NULL,
  `kunci` varchar(100) NOT NULL,
  `nilai` text DEFAULT NULL,
  `tipe` enum('teks','angka','boolean','json','gambar') DEFAULT 'teks',
  `label` varchar(150) DEFAULT NULL,
  `grup` varchar(50) DEFAULT 'umum',
  `keterangan` varchar(255) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pengaturan`
--

INSERT INTO `pengaturan` (`id`, `kunci`, `nilai`, `tipe`, `label`, `grup`, `keterangan`, `updated_at`) VALUES
(1, 'nama_toko', 'TB Agung Jaya', 'teks', 'Nama Toko', 'umum', NULL, '2026-04-11 06:41:36'),
(2, 'tagline', 'Bahan Bangunan Terlengkap & Terpercaya', 'teks', 'Tagline', 'umum', NULL, '2026-04-11 06:41:36'),
(3, 'logo', '', 'gambar', 'Logo Toko', 'tampilan', NULL, '2026-04-11 06:41:36'),
(4, 'favicon', '', 'gambar', 'Favicon', 'tampilan', NULL, '2026-04-11 06:41:36'),
(5, 'warna_utama', '#f59e0b', 'teks', 'Warna Utama', 'tampilan', NULL, '2026-04-11 06:41:36'),
(6, 'telepon', '081234567890', 'teks', 'Nomor Telepon', 'kontak', NULL, '2026-04-11 06:41:36'),
(7, 'whatsapp', '6281234567890', 'teks', 'Nomor WhatsApp', 'kontak', NULL, '2026-04-11 06:41:36'),
(8, 'email', 'info@tbagungjaya.com', 'teks', 'Email Toko', 'kontak', NULL, '2026-04-11 06:41:36'),
(9, 'alamat', 'Jl. Raya Bangkalan No.1, Madura', 'teks', 'Alamat Toko', 'kontak', NULL, '2026-04-11 06:41:36'),
(10, 'jam_buka', '07:00', 'teks', 'Jam Buka', 'operasional', NULL, '2026-04-11 06:41:36'),
(11, 'jam_tutup', '17:00', 'teks', 'Jam Tutup', 'operasional', NULL, '2026-04-11 06:41:36'),
(12, 'hari_buka', 'Senin,Selasa,Rabu,Kamis,Jumat,Sabtu', 'teks', 'Hari Buka', 'operasional', NULL, '2026-04-11 06:41:36'),
(13, 'toko_lat', '-7.1663', 'angka', 'Latitude Toko (Maps)', 'pengiriman', NULL, '2026-04-11 06:41:36'),
(14, 'toko_lng', '112.7607', 'angka', 'Longitude Toko (Maps)', 'pengiriman', NULL, '2026-04-11 06:41:36'),
(15, 'ongkir_per_km', '3500', 'angka', 'Ongkir per KM (Rp)', 'pengiriman', NULL, '2026-04-11 06:41:36'),
(16, 'ongkir_gratis_km', '5', 'angka', 'Gratis Ongkir ≤ (km)', 'pengiriman', NULL, '2026-04-11 06:41:36'),
(17, 'min_pesanan', '0', 'angka', 'Minimum Order (Rp)', 'transaksi', NULL, '2026-04-11 06:41:36'),
(18, 'gmaps_api_key', '', 'teks', 'Google Maps API Key', 'api', NULL, '2026-04-11 06:41:36'),
(19, 'midtrans_server', '', 'teks', 'Midtrans Server Key', 'api', NULL, '2026-04-11 06:41:36'),
(20, 'midtrans_client', '', 'teks', 'Midtrans Client Key', 'api', NULL, '2026-04-11 06:41:36'),
(21, 'midtrans_prod', '0', 'boolean', 'Mode Production Midtrans', 'api', NULL, '2026-04-11 06:41:36'),
(22, 'bank_nama', 'BCA', 'teks', 'Nama Bank', 'transfer', NULL, '2026-04-11 06:41:36'),
(23, 'bank_norek', '1234567890', 'teks', 'Nomor Rekening', 'transfer', NULL, '2026-04-11 06:41:36'),
(24, 'bank_atasnama', 'TB Agung Jaya', 'teks', 'Atas Nama', 'transfer', NULL, '2026-04-11 06:41:36'),
(25, 'meta_deskripsi', 'Toko bahan bangunan terlengkap', 'teks', 'Meta Description (SEO)', 'seo', NULL, '2026-04-11 06:41:36'),
(26, 'meta_keywords', 'semen,besi,cat,bahan bangunan', 'teks', 'Meta Keywords (SEO)', 'seo', NULL, '2026-04-11 06:41:36'),
(27, 'maintenance', '0', 'boolean', 'Mode Maintenance', 'umum', NULL, '2026-04-11 06:41:36');

-- --------------------------------------------------------

--
-- Table structure for table `pengguna`
--

CREATE TABLE `pengguna` (
  `id` int(11) NOT NULL,
  `nama` varchar(150) NOT NULL,
  `email` varchar(150) NOT NULL,
  `telepon` varchar(20) DEFAULT NULL,
  `password` varchar(255) NOT NULL,
  `alamat` text DEFAULT NULL,
  `kota` varchar(100) DEFAULT NULL,
  `provinsi` varchar(100) DEFAULT NULL,
  `kode_pos` varchar(10) DEFAULT NULL,
  `lat` decimal(10,8) DEFAULT NULL,
  `lng` decimal(11,8) DEFAULT NULL,
  `foto` varchar(255) DEFAULT NULL,
  `tanggal_lahir` date DEFAULT NULL,
  `jenis_kelamin` enum('L','P') DEFAULT NULL,
  `total_pesanan` int(11) DEFAULT 0,
  `total_belanja` decimal(15,2) DEFAULT 0.00,
  `email_verified` tinyint(1) DEFAULT 0,
  `aktif` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pengguna`
--

INSERT INTO `pengguna` (`id`, `nama`, `email`, `telepon`, `password`, `alamat`, `kota`, `provinsi`, `kode_pos`, `lat`, `lng`, `foto`, `tanggal_lahir`, `jenis_kelamin`, `total_pesanan`, `total_belanja`, `email_verified`, `aktif`, `created_at`) VALUES
(1, 'ryan eka', 'ryanekanjut@gmail.com', '085899877654', '$2y$12$pvIxSHSwpRXqBo4X6fRXnOiE34UH3Ii45HmCw.pSbSLCJ5pvsxw3G', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0.00, 0, 1, '2026-04-10 07:36:31'),
(2, 'Agizni', 'agizlatif@gmail.com', '088788766233', '$2y$12$Zmzx87vFqNsKY4.YeP2glel48wBdxdU12XyiTqutT6nky6mDPBxdy', 'Telang Indah Gg 3, Telang, Kamal Bangkalan Jawa Timur', 'Bangkalan', 'Jawa Timur', '69162', NULL, NULL, NULL, NULL, NULL, 0, 0.00, 0, 1, '2026-04-10 15:30:30'),
(3, 'Mutia Syifani', 'syyfayaaa@gmail.com', '085804778722', '$2y$12$Oz6ZSV1Jk7S393yqimtjeOIrDthCQisj1A8euw.BqrNoHltCLxG1m', NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 0, 0.00, 0, 1, '2026-04-21 14:08:40'),
(4, 'Rifda NR', 'rifdanahariyah@gmail.com', '089786564445', '$2y$12$hbyW8aiGKRUfcuio/U1ffuhF3Zbp45qP9qpszI1ph0cxZZoStxqpu', '', '', '', '', NULL, NULL, NULL, NULL, NULL, 0, 0.00, 0, 1, '2026-04-23 15:04:25');

-- --------------------------------------------------------

--
-- Table structure for table `pengiriman`
--

CREATE TABLE `pengiriman` (
  `id` int(11) NOT NULL,
  `pesanan_id` int(11) NOT NULL,
  `kurir` varchar(100) DEFAULT NULL,
  `telepon_kurir` varchar(20) DEFAULT NULL,
  `no_resi` varchar(100) DEFAULT NULL,
  `kendaraan` varchar(50) DEFAULT NULL,
  `catatan_kurir` text DEFAULT NULL,
  `foto_pengiriman` varchar(255) DEFAULT NULL,
  `status` enum('disiapkan','dalam_perjalanan','tiba','gagal') DEFAULT 'disiapkan',
  `estimasi_tiba` date DEFAULT NULL,
  `tiba_pada` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `pesanan`
--

CREATE TABLE `pesanan` (
  `id` int(11) NOT NULL,
  `kode_pesanan` varchar(30) NOT NULL,
  `pengguna_id` int(11) NOT NULL,
  `nama_penerima` varchar(150) NOT NULL,
  `telepon_penerima` varchar(20) NOT NULL,
  `alamat_pengiriman` text NOT NULL,
  `kota_pengiriman` varchar(100) NOT NULL,
  `provinsi_pengiriman` varchar(100) DEFAULT NULL,
  `lat_tujuan` decimal(10,8) DEFAULT NULL,
  `lng_tujuan` decimal(11,8) DEFAULT NULL,
  `zona_ongkir_id` int(11) DEFAULT NULL,
  `jarak_km` decimal(8,2) DEFAULT 0.00,
  `ongkos_kirim` decimal(15,2) DEFAULT 0.00,
  `subtotal` decimal(15,2) NOT NULL DEFAULT 0.00,
  `diskon` decimal(15,2) DEFAULT 0.00,
  `voucher_id` int(11) DEFAULT NULL,
  `kode_voucher` varchar(30) DEFAULT NULL,
  `total` decimal(15,2) NOT NULL DEFAULT 0.00,
  `metode_bayar` enum('midtrans','transfer') NOT NULL,
  `status_bayar` enum('pending','lunas','gagal','refund') DEFAULT 'pending',
  `status_pesanan` enum('menunggu','diproses','dikirim','selesai','dibatalkan') DEFAULT 'menunggu',
  `midtrans_order_id` varchar(100) DEFAULT NULL,
  `midtrans_token` varchar(255) DEFAULT NULL,
  `catatan` text DEFAULT NULL,
  `catatan_internal` text DEFAULT NULL,
  `diproses_oleh` int(11) DEFAULT NULL,
  `bukti_transfer` varchar(255) DEFAULT NULL,
  `tanggal_bayar` timestamp NULL DEFAULT NULL,
  `tanggal_kirim` timestamp NULL DEFAULT NULL,
  `tanggal_selesai` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `pesanan`
--

INSERT INTO `pesanan` (`id`, `kode_pesanan`, `pengguna_id`, `nama_penerima`, `telepon_penerima`, `alamat_pengiriman`, `kota_pengiriman`, `provinsi_pengiriman`, `lat_tujuan`, `lng_tujuan`, `zona_ongkir_id`, `jarak_km`, `ongkos_kirim`, `subtotal`, `diskon`, `voucher_id`, `kode_voucher`, `total`, `metode_bayar`, `status_bayar`, `status_pesanan`, `midtrans_order_id`, `midtrans_token`, `catatan`, `catatan_internal`, `diproses_oleh`, `bukti_transfer`, `tanggal_bayar`, `tanggal_kirim`, `tanggal_selesai`, `created_at`, `updated_at`) VALUES
(11, 'JM-20260411-0001', 2, 'Agizni', '088788766233', 'Taman Kampus UTM, Banyu Ajuh, Bangkalan, Jawa, 69162, Indonesia', 'Bangkalan', 'Jawa Timur', -7.12919500, 112.72352610, NULL, 5.82, 20362.00, 130000.00, 0.00, NULL, NULL, 150362.00, 'midtrans', 'lunas', 'selesai', NULL, NULL, '', NULL, NULL, NULL, '2026-04-11 08:07:33', '2026-04-11 08:08:25', '2026-04-11 08:10:06', '2026-04-11 08:04:09', '2026-04-11 08:10:06'),
(12, 'JM-20260411-0002', 2, 'Agizni', '088788766233', 'Masjid K.H. Abdurrahman Wahid - UTM, Jalan Raya Telang, Perumahan Graha Trunojoyo/Cendana, Tellang, Bangkalan, Jawa, 69162, Indonesia', 'Bangkalan', 'Jawa Timur', -7.12647820, 112.72571770, NULL, 5.87, 20559.00, 174000.00, 0.00, NULL, NULL, 194559.00, 'transfer', 'lunas', 'selesai', NULL, NULL, '', NULL, NULL, 'bukti/img_69da01ca1999a4.64408034.jpg', '2026-04-11 08:11:11', '2026-04-11 08:12:30', '2026-04-11 08:12:59', '2026-04-11 08:09:20', '2026-04-11 08:12:59'),
(13, 'JM-20260411-0003', 1, 'ryan eka', '085899877654', 'Lab. Bisnis Intelijen Sistem (Lab BIS) Lt.2 Jurusan Sistem Informasi - UTM, Jalan Raya Telang, Perumahan Graha Trunojoyo/Cendana, Tellang, Bangkalan, Jawa, 69162, Indonesia', 'Bangkalan', 'Jawa Timur', -7.12881240, 112.72586820, NULL, 5.67, 19844.00, 730500.00, 0.00, NULL, NULL, 750344.00, 'transfer', 'lunas', 'selesai', NULL, NULL, 'jangan lambat ya pengirimannya, butuh cepat', NULL, NULL, 'bukti/img_69da08962b6137.57611254.jpeg', '2026-04-11 08:40:15', '2026-04-11 08:40:39', '2026-04-11 08:41:47', '2026-04-11 08:38:04', '2026-04-11 08:41:47'),
(14, 'JM-20260412-0001', 2, 'Agizni', '088788766233', 'Gedung Cakra - UTM, Jalan Raya Telang, Perumahan Graha Trunojoyo/Cendana, Tellang, Bangkalan, Jawa, 69162, Indonesia', 'Bangkalan', 'Jawa Timur', -7.12928850, 112.72473200, NULL, 5.72, 20010.00, 1473000.00, 0.00, NULL, NULL, 1493010.00, 'transfer', 'lunas', 'selesai', NULL, NULL, 'jangan lama lama', NULL, NULL, 'bukti/img_69dba4910a6299.35003287.png', '2026-04-12 13:57:13', '2026-04-12 13:57:46', '2026-04-12 13:58:11', '2026-04-12 13:56:08', '2026-04-12 13:58:11'),
(15, 'INV-20260421134412', 2, 'Agizni', '088788766233', 'Taman Kampus UTM, Banyu Ajuh, Bangkalan, Jawa, 69162, Indonesia', 'Bangkalan', 'Jawa Timur', -7.12919500, 112.72352610, NULL, 5.82, 20362.00, 0.00, 0.00, NULL, NULL, 20362.00, 'midtrans', 'pending', 'dibatalkan', NULL, NULL, '', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-21 06:44:12', '2026-04-21 07:02:14'),
(16, 'INV-20260421135506', 2, 'Agizni', '088788766233', 'Taman Kampus UTM, Banyu Ajuh, Bangkalan, Jawa, 69162, Indonesia', 'Bangkalan', 'Jawa Timur', -7.12919500, 112.72352610, NULL, 5.82, 20362.00, 0.00, 0.00, NULL, NULL, 20362.00, 'midtrans', 'pending', 'dibatalkan', NULL, NULL, '', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-21 06:55:06', '2026-04-21 07:02:46'),
(17, 'INV-20260421140311', 2, 'Agizni', '088788766233', 'Taman Kampus UTM, Banyu Ajuh, Bangkalan, Jawa, 69162, Indonesia', 'Bangkalan', 'Jawa Timur', -7.12919500, 112.72352610, NULL, 5.82, 20362.00, 0.00, 0.00, NULL, NULL, 20362.00, 'midtrans', 'pending', 'dibatalkan', NULL, NULL, '', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-21 07:03:11', '2026-04-21 07:09:39'),
(18, 'INV-20260421140449', 2, 'Agizni', '088788766233', 'Gedung Pertemuan - UTM, Jalan Raya Telang, Perumahan Graha Trunojoyo/Cendana, Tellang, Bangkalan, Jawa, 69162, Indonesia', 'Bangkalan', 'Jawa Timur', -7.12610940, 112.72476370, NULL, 5.97, 20910.00, 0.00, 0.00, NULL, NULL, 20910.00, 'midtrans', 'pending', 'dibatalkan', NULL, NULL, '', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-21 07:04:49', '2026-04-21 07:09:29'),
(19, 'INV-20260421140717', 2, 'Agizni', '088788766233', 'Gedung Pertemuan - UTM, Jalan Raya Telang, Perumahan Graha Trunojoyo/Cendana, Tellang, Bangkalan, Jawa, 69162, Indonesia', 'Bangkalan', 'Jawa Timur', -7.12610940, 112.72476370, NULL, 5.97, 20910.00, 0.00, 0.00, NULL, NULL, 20910.00, 'midtrans', 'pending', 'dibatalkan', NULL, NULL, '', NULL, NULL, NULL, NULL, NULL, NULL, '2026-04-21 07:07:17', '2026-04-21 07:09:18'),
(20, 'INV-20260421184249', 2, 'Agizni', '088788766233', 'Gedung Pertemuan - UTM, Jalan Raya Telang, Perumahan Graha Trunojoyo/Cendana, Tellang, Bangkalan, Jawa, 69162, Indonesia', 'Bangkalan', 'Jawa Timur', -7.12610940, 112.72476370, NULL, 5.97, 20910.00, 0.00, 0.00, NULL, NULL, 20910.00, 'midtrans', 'lunas', 'selesai', NULL, NULL, '', NULL, NULL, NULL, '2026-04-21 12:08:58', '2026-04-21 12:08:58', '2026-04-21 12:09:23', '2026-04-21 11:42:49', '2026-04-21 12:09:23'),
(21, 'INV-20260423-0001', 2, 'Agizni', '088788766233', 'Gedung Pertemuan - UTM, Jalan Raya Telang, Perumahan Graha Trunojoyo/Cendana, Tellang, Bangkalan, Jawa, 69162, Indonesia', 'Bangkalan', 'Jawa Timur', -7.12610940, 112.72476370, NULL, 5.97, 20910.00, 177496.00, 0.00, NULL, NULL, 198406.00, 'transfer', 'lunas', 'selesai', NULL, NULL, '', NULL, NULL, NULL, '2026-04-23 14:26:52', '2026-04-23 14:49:13', '2026-05-04 12:24:55', '2026-04-23 14:16:56', '2026-05-04 12:24:55'),
(22, 'INV-20260423-0002', 4, 'rifdanahariyah', '089786564445', 'Gedung Pertemuan - UTM, Jalan Raya Telang, Perumahan Graha Trunojoyo/Cendana, Tellang, Bangkalan, Jawa, 69162, Indonesia', 'Bangkalan', '', -7.12610940, 112.72476370, NULL, 5.97, 20910.00, 64998.00, 0.00, NULL, NULL, 85908.00, 'transfer', 'lunas', 'selesai', NULL, NULL, '', NULL, NULL, NULL, '2026-04-23 15:14:39', '2026-04-23 15:14:39', '2026-04-23 15:22:55', '2026-04-23 15:09:50', '2026-04-23 15:22:55');

--
-- Triggers `pesanan`
--
DELIMITER $$
CREATE TRIGGER `trg_kembalikan_stok` AFTER UPDATE ON `pesanan` FOR EACH ROW BEGIN
    DECLARE done INT DEFAULT 0;
    DECLARE v_prod_id INT;
    DECLARE v_qty INT;
    DECLARE v_stok_skrg INT;
    
    DECLARE cur CURSOR FOR SELECT produk_id, jumlah FROM detail_pesanan WHERE pesanan_id = NEW.id;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = 1;

    IF NEW.status_pesanan = 'dibatalkan' AND OLD.status_pesanan != 'dibatalkan' THEN
        OPEN cur;
        read_loop: LOOP
            FETCH cur INTO v_prod_id, v_qty;
            IF done THEN LEAVE read_loop; END IF;
            
            SELECT stok INTO v_stok_skrg FROM produk WHERE id = v_prod_id;
            
            UPDATE produk SET stok = stok + v_qty, status = 'aktif' WHERE id = v_prod_id;
            
            INSERT INTO log_stok (produk_id, tipe, jumlah, stok_sebelum, stok_sesudah, keterangan, referensi)
            VALUES (v_prod_id, 'masuk', v_qty, v_stok_skrg, v_stok_skrg + v_qty, 'Pesanan Dibatalkan', NEW.kode_pesanan);
        END LOOP;
        CLOSE cur;
    END IF;
END
$$
DELIMITER ;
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
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_tambah_poin` AFTER UPDATE ON `pesanan` FOR EACH ROW BEGIN
    DECLARE v_poin  INT;
    DECLARE v_tier  VARCHAR(20);
    DECLARE v_total_poin INT;
    DECLARE v_seumur INT;

    IF NEW.status_pesanan = 'selesai' AND OLD.status_pesanan != 'selesai' THEN
        -- Hitung poin: 1 poin per Rp 10.000
        SET v_poin = FLOOR(NEW.subtotal / 10000);

        IF v_poin > 0 THEN
            -- Pastikan record poin_loyalitas ada
            INSERT INTO poin_loyalitas (pengguna_id, total_poin, poin_seumur_hidup)
            VALUES (NEW.pengguna_id, 0, 0)
            ON DUPLICATE KEY UPDATE pengguna_id = pengguna_id;

            -- Update poin
            UPDATE poin_loyalitas
            SET total_poin         = total_poin + v_poin,
                poin_seumur_hidup  = poin_seumur_hidup + v_poin,
                updated_at         = NOW()
            WHERE pengguna_id = NEW.pengguna_id;

            -- Tentukan tier berdasarkan poin seumur hidup
            SELECT poin_seumur_hidup INTO v_seumur FROM poin_loyalitas WHERE pengguna_id = NEW.pengguna_id;
            SET v_tier = CASE
                WHEN v_seumur >= 5000 THEN 'platinum'
                WHEN v_seumur >= 2000 THEN 'gold'
                WHEN v_seumur >= 500  THEN 'silver'
                ELSE 'bronze'
            END;
            UPDATE poin_loyalitas SET tier = v_tier WHERE pengguna_id = NEW.pengguna_id;

            -- Catat log poin
            INSERT INTO log_poin (pengguna_id, tipe, jumlah, sumber, referensi, keterangan, expired_at)
            VALUES (NEW.pengguna_id, 'masuk', v_poin, 'pembelian', NEW.kode_pesanan,
                    CONCAT('Poin dari pesanan ', NEW.kode_pesanan),
                    DATE_ADD(CURDATE(), INTERVAL 1 YEAR));
        END IF;
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `poin_loyalitas`
--

CREATE TABLE `poin_loyalitas` (
  `id` int(11) NOT NULL,
  `pengguna_id` int(11) NOT NULL,
  `total_poin` int(11) DEFAULT 0,
  `poin_seumur_hidup` int(11) DEFAULT 0,
  `tier` enum('bronze','silver','gold','platinum') DEFAULT 'bronze',
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `poin_loyalitas`
--

INSERT INTO `poin_loyalitas` (`id`, `pengguna_id`, `total_poin`, `poin_seumur_hidup`, `tier`, `updated_at`) VALUES
(1, 2, 194, 194, 'bronze', '2026-05-04 12:24:55'),
(3, 1, 73, 73, 'bronze', '2026-04-11 08:41:04'),
(5, 4, 6, 6, 'bronze', '2026-04-23 15:22:55');

-- --------------------------------------------------------

--
-- Table structure for table `produk`
--

CREATE TABLE `produk` (
  `id` int(11) NOT NULL,
  `kategori_id` int(11) NOT NULL,
  `nama` varchar(255) NOT NULL,
  `slug` varchar(255) NOT NULL,
  `sku` varchar(50) DEFAULT NULL,
  `deskripsi` text DEFAULT NULL,
  `spesifikasi` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`spesifikasi`)),
  `harga` decimal(15,2) NOT NULL DEFAULT 0.00,
  `harga_coret` decimal(15,2) DEFAULT NULL,
  `harga_beli` decimal(15,2) DEFAULT 0.00,
  `margin_persen` decimal(5,2) DEFAULT NULL,
  `stok` int(11) NOT NULL DEFAULT 0,
  `satuan` varchar(20) DEFAULT 'pcs',
  `berat_kg` decimal(8,2) DEFAULT 1.00,
  `gambar_utama` varchar(255) DEFAULT NULL,
  `status` enum('aktif','nonaktif','habis') DEFAULT 'aktif',
  `ditampilkan` tinyint(1) DEFAULT 1,
  `terjual` int(11) DEFAULT 0,
  `rating_avg` decimal(3,2) DEFAULT 0.00,
  `jumlah_ulasan` int(11) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `produk`
--

INSERT INTO `produk` (`id`, `kategori_id`, `nama`, `slug`, `sku`, `deskripsi`, `spesifikasi`, `harga`, `harga_coret`, `harga_beli`, `margin_persen`, `stok`, `satuan`, `berat_kg`, `gambar_utama`, `status`, `ditampilkan`, `terjual`, `rating_avg`, `jumlah_ulasan`, `created_at`, `updated_at`) VALUES
(1, 1, 'Semen Holcim 40kg', 'semen-holcim-40kg', 'SEM-001', 'Semen Holcim 40kg merupakan semen berkualitas tinggi yang diproduksi oleh Holcim, dirancang untuk memberikan kekuatan maksimal dan hasil konstruksi yang tahan lama. Semen ini cocok digunakan untuk berbagai kebutuhan pembangunan, baik untuk proyek rumah tinggal maupun konstruksi skala besar.\r\nDengan formula khusus, Semen Holcim memiliki daya rekat yang kuat serta mudah diaplikasikan, sehingga membantu mempercepat proses pekerjaan dan menghasilkan permukaan yang lebih halus serta minim retak.\r\n\r\nKeunggulan Produk:\r\nKekuatan Tinggi – Struktur bangunan lebih kokoh dan tahan lama\r\nDaya Rekat Optimal – Cocok untuk berbagai aplikasi konstruksi\r\nMudah Digunakan – Tekstur halus dan mudah dicampur\r\nMinim Retak – Hasil akhir lebih rapi dan kuat\r\nKualitas Terjamin – Diproduksi dengan standar industri\r\n\r\nSpesifikasi Umum:\r\nBerat: 40 kg\r\nJenis: Semen Portland\r\nWarna: Abu-abu\r\nPenggunaan: Konstruksi umum\r\n\r\nAplikasi:\r\nPengecoran beton\r\nPlester dan acian\r\nPemasangan bata dan batako\r\nPondasi dan struktur bangunan', '{\"Berat\": \"40kg\", \"SNI\": \"Ya\"}', 64998.00, NULL, 0.00, NULL, 95, 'sak', 40.00, 'produk/img_69e7152b9fe105.00887472.jpeg', 'aktif', 1, 5, 0.00, 0, '2026-04-10 05:59:19', '2026-04-21 11:46:03'),
(2, 2, 'Besi Beton 10mm', 'besi-beton-10mm', 'BSI-001', 'Besi beton SNI panjang 12m', '{\"Diameter\": \"10mm\", \"Panjang\": \"12m\"}', 65000.00, NULL, 0.00, NULL, 40, 'batang', 9.50, 'produk/img_69e71535a85ba7.86682195.jpg', 'aktif', 1, 10, 0.00, 0, '2026-04-10 05:59:19', '2026-04-21 06:14:28'),
(3, 3, 'Cat Dulux Putih 5kg', 'cat-dulux-putih-5kg', 'CAT-001', 'Cat interior premium', '{\"Warna\": \"Putih\", \"Berat\": \"5kg\"}', 107000.00, NULL, 0.00, NULL, 24, 'pcs', 5.00, 'produk/img_69e715479725b4.26621711.jpg', 'aktif', 1, 6, 0.00, 0, '2026-04-10 05:59:19', '2026-04-21 06:14:58'),
(4, 1, 'Semen Gresik', 'semen-gresik', 'SEM-123', 'Semen Gresik merupakan produk semen Portland Komposit (PCC) berkualitas tinggi yang telah menjadi pilihan utama pembangunan infrastruktur dan hunian di Indonesia selama puluhan tahun. Diproduksi dengan teknologi mutakhir, Semen Gresik menawarkan kuat tekan yang stabil dan daya tahan jangka panjang terhadap berbagai kondisi cuaca.', '{\"Berat\":\"40 kg\",\"Standar\":\"SNI\"}', 67999.00, NULL, 0.00, NULL, 46, 'pcs', 50.00, 'produk/img_69e715217df279.30898762.jpg', 'aktif', 1, 4, 0.00, 0, '2026-04-10 13:44:50', '2026-04-21 06:14:16'),
(5, 5, 'Kran Air Onda', 'kran-air-onda', 'KRN-ON-001', 'Kran air merek Onda 5 unit untuk buka tutup air', '{\"Berat\":\"0.5 kg\",\"Standar\":\"SNI\"}', 122000.00, NULL, 0.00, NULL, 11, 'pcs', 0.50, 'produk/img_69e71515505a41.33812308.jpg', 'aktif', 1, 4, 0.00, 0, '2026-04-11 08:30:38', '2026-04-21 06:14:07'),
(6, 5, 'Kran Onda Putar Mix', 'kran-onda-putar-mix', 'KRN-ON-002', 'Kran Onda Mix Putar Geser', '{\"Berat\":\"0.5 kg\",\"Standar\":\"SNI\"}', 136500.00, NULL, 0.00, NULL, 17, 'pcs', 0.50, 'produk/img_69e7150c6f2ef3.76046655.jpg', 'aktif', 1, 1, 0.00, 0, '2026-04-11 08:33:32', '2026-04-21 06:13:58'),
(9, 1, 'Semen Tiga Roda', 'semen-tiga-roda', 'SEM-004', 'Semen Tiga Roda adalah semen berkualitas tinggi yang diproduksi oleh PT Indocement Tunggal Prakarsa Tbk dan telah dikenal luas di Indonesia sebagai bahan bangunan yang kuat, tahan lama, dan terpercaya. Semen ini dirancang untuk berbagai kebutuhan konstruksi, mulai dari pembangunan rumah tinggal, gedung bertingkat, hingga proyek infrastruktur. Dengan komposisi material pilihan dan proses produksi modern, Semen Tiga Roda memberikan hasil akhir yang kokoh serta daya rekat yang optimal.\r\n\r\nKeunggulan Produk:\r\nKekuatan Tinggi – Menghasilkan struktur bangunan yang lebih kokoh dan tahan lama\r\nDaya Rekat Baik – Cocok untuk pasangan bata, plester, dan beton\r\nMudah Digunakan – Tekstur halus sehingga mudah dicampur dan diaplikasikan\r\nTahan Retak – Mengurangi risiko keretakan pada bangunan\r\nStandar Nasional (SNI) – Terjamin kualitas dan keamanannya\r\n\r\nSpesifikasi Umum:\r\nJenis: Semen Portland\r\nKemasan: 40 kg / 50 kg\r\nWarna: Abu-abu\r\nPenggunaan: Konstruksi umum (pondasi, dinding, lantai, dll)\r\n\r\nAplikasi:\r\nPengecoran beton\r\nPlester dan acian\r\nPemasangan bata dan batako\r\nRenovasi maupun pembangunan baru', '{\"Berat\":\"50 kg\",\"Standar\":\"SNI\"}', 76998.00, NULL, 0.00, NULL, 50, 'pcs', 50.00, 'produk/img_69e723e4127224.93861901.jpeg', 'aktif', 1, 0, 0.00, 0, '2026-04-21 07:14:44', '2026-04-21 11:37:28'),
(11, 1, 'Semen Merdeka', 'semen-merdeka', 'SEM-002', 'Semen Merdeka adalah semen berkualitas yang dirancang untuk memenuhi kebutuhan konstruksi modern dengan hasil yang kuat, presisi, dan tahan lama. Diproduksi dengan teknologi terkini serta bahan baku pilihan, Semen Merdeka cocok digunakan untuk berbagai jenis pekerjaan bangunan, baik skala kecil maupun besar. Semen ini memberikan performa optimal dalam setiap aplikasi, mulai dari pengecoran hingga finishing, sehingga menjadi pilihan tepat bagi tukang maupun kontraktor.\r\n\r\nKeunggulan Produk:\r\nKuat & Tahan Lama – Memberikan struktur bangunan yang kokoh dan stabil\r\nDaya Rekat Optimal – Cocok untuk pasangan bata, plester, dan beton\r\nMudah Diaplikasikan – Tekstur halus, mudah dicampur dan diratakan\r\nMinim Retak – Membantu mengurangi risiko retakan pada permukaan\r\nKualitas Terjaga – Diproduksi sesuai standar konstruksi yang berlaku\r\n\r\nSpesifikasi Umum:\r\nJenis: Semen Portland\r\nKemasan: 40 kg / 50 kg\r\nWarna: Abu-abu\r\nPenggunaan: Konstruksi umum (pondasi, dinding, lantai, dll)\r\n\r\nAplikasi:\r\nPengecoran beton\r\nPlester dan acian\r\nPemasangan bata dan batako\r\nRenovasi dan pembangunan baru', '{\"Berat\":\"40 kg\",\"Standar\":\"SNI\"}', 47999.00, NULL, 0.00, NULL, 50, 'pcs', 40.00, 'produk/img_69e72567520e78.92223435.jpeg', 'aktif', 1, 0, 0.00, 0, '2026-04-21 07:21:11', '2026-04-21 11:37:36'),
(12, 6, 'Lampu LED Bulb Philips 10 Watt – LED Bulb MyCare', 'lampu-led-bulb-philips-10-watt-led-bulb-mycare', 'KL-001', 'Lampu LED Bulb Philips 10 Watt – MyCare adalah solusi pencahayaan modern dari Philips yang dirancang untuk memberikan cahaya terang, hemat energi, dan aman bagi kesehatan mata. Dengan teknologi LED terbaru, lampu ini mampu menghasilkan pencahayaan optimal dengan konsumsi listrik yang lebih rendah dibandingkan lampu konvensional. Seri MyCare dikenal dengan kualitas cahaya yang lebih nyaman, minim kedipan (flicker-free), serta mengurangi efek silau sehingga cocok digunakan untuk berbagai aktivitas sehari-hari seperti membaca, bekerja, maupun bersantai.\r\n\r\nKeunggulan Produk:\r\nHemat Energi – Konsumsi daya hanya 10 Watt dengan tingkat kecerahan setara lampu pijar lebih besar\r\nNyaman di Mata (Eye Comfort) – Cahaya stabil, minim kedipan, dan tidak menyilaukan\r\nUmur Panjang – Tahan hingga ribuan jam pemakaian\r\nRamah Lingkungan – Tanpa merkuri dan lebih aman digunakan\r\nNyala Instan – Langsung terang tanpa waktu pemanasan\r\n\r\nSpesifikasi Umum:\r\nDaya: 10 Watt\r\nJenis Lampu: LED Bulb\r\nSeri: MyCare\r\nWarna Cahaya: Putih / Warm White (tergantung varian)\r\nTegangan: 220–240V\r\nFitting: E27 (standar rumah tangga)\r\nUmur Pemakaian: ±15.000 jam\r\n\r\nAplikasi:\r\nRuang tamu\r\nKamar tidur\r\nRuang kerja\r\nDapur dan area rumah lainnya', '{\"Berat\":\"0.5 kg\",\"Standar\":\"SNI\"}', 47500.00, NULL, 0.00, NULL, 50, 'pcs', 0.50, 'produk/img_69e7622d7038f6.25546663.jpeg', 'aktif', 1, 0, 0.00, 0, '2026-04-21 11:40:29', '2026-04-21 11:40:29');

--
-- Triggers `produk`
--
DELIMITER $$
CREATE TRIGGER `trg_hitung_margin` BEFORE INSERT ON `produk` FOR EACH ROW BEGIN
    IF NEW.harga_beli > 0 AND NEW.harga > 0 THEN
        SET NEW.margin_persen = ROUND(((NEW.harga - NEW.harga_beli) / NEW.harga) * 100, 2);
    END IF;
END
$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER `trg_hitung_margin_update` BEFORE UPDATE ON `produk` FOR EACH ROW BEGIN
    IF NEW.harga_beli > 0 AND NEW.harga > 0 THEN
        SET NEW.margin_persen = ROUND(((NEW.harga - NEW.harga_beli) / NEW.harga) * 100, 2);
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `produk_gambar`
--

CREATE TABLE `produk_gambar` (
  `id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL,
  `path` varchar(255) NOT NULL,
  `urutan` int(11) DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `produk_supplier`
--

CREATE TABLE `produk_supplier` (
  `id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL,
  `supplier_id` int(11) NOT NULL,
  `harga_beli` decimal(15,2) DEFAULT 0.00,
  `keterangan` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `retur`
--

CREATE TABLE `retur` (
  `id` int(11) NOT NULL,
  `kode_retur` varchar(30) NOT NULL,
  `pesanan_id` int(11) NOT NULL,
  `pengguna_id` int(11) NOT NULL,
  `alasan` text NOT NULL,
  `foto_bukti` varchar(255) DEFAULT NULL,
  `tipe_solusi` enum('tukar_barang','refund') DEFAULT 'tukar_barang',
  `status` enum('diajukan','diproses','disetujui','ditolak','selesai') DEFAULT 'diajukan',
  `catatan_admin` text DEFAULT NULL,
  `admin_id` int(11) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `supplier`
--

CREATE TABLE `supplier` (
  `id` int(11) NOT NULL,
  `nama` varchar(150) NOT NULL,
  `kontak_nama` varchar(100) DEFAULT NULL,
  `telepon` varchar(20) DEFAULT NULL,
  `email` varchar(150) DEFAULT NULL,
  `alamat` text DEFAULT NULL,
  `kota` varchar(100) DEFAULT NULL,
  `keterangan` text DEFAULT NULL,
  `aktif` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `token_reset_password`
--

CREATE TABLE `token_reset_password` (
  `id` int(11) NOT NULL,
  `pengguna_id` int(11) NOT NULL,
  `token` varchar(100) NOT NULL,
  `kadaluarsa` timestamp NOT NULL DEFAULT current_timestamp(),
  `dipakai` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `token_reset_password`
--

INSERT INTO `token_reset_password` (`id`, `pengguna_id`, `token`, `kadaluarsa`, `dipakai`, `created_at`) VALUES
(19, 3, 'e4ddb936d98749260bae2b1de7c6a0f46a9303c80f5ae1be71de98f774b7301c', '2026-04-23 11:00:21', 0, '2026-04-23 15:00:21'),
(20, 4, '5ab611b04cd15b5653fc24b96822daa7dffda0aa85c8e88fb65f0bf130feb069', '2026-04-23 11:05:43', 0, '2026-04-23 15:05:43'),
(21, 2, '0025bd23d6a78267c584a1ee92357cc9e8c8d46d560166b1601e769ac5e5c22e', '2026-05-09 04:55:10', 0, '2026-05-09 08:55:10');

-- --------------------------------------------------------

--
-- Table structure for table `ulasan`
--

CREATE TABLE `ulasan` (
  `id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL,
  `pengguna_id` int(11) NOT NULL,
  `pesanan_id` int(11) NOT NULL,
  `rating` tinyint(4) NOT NULL CHECK (`rating` between 1 and 5),
  `judul` varchar(100) DEFAULT NULL,
  `isi` text DEFAULT NULL,
  `foto` varchar(255) DEFAULT NULL,
  `status` enum('pending','disetujui','ditolak') DEFAULT 'pending',
  `dibalas` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Triggers `ulasan`
--
DELIMITER $$
CREATE TRIGGER `trg_update_rating` AFTER UPDATE ON `ulasan` FOR EACH ROW BEGIN
    IF NEW.status = 'disetujui' AND OLD.status != 'disetujui' THEN
        UPDATE produk
        SET rating_avg = (
                SELECT AVG(rating)
                FROM ulasan
                WHERE produk_id = NEW.produk_id AND status = 'disetujui'
            ),
            jumlah_ulasan = (
                SELECT COUNT(*)
                FROM ulasan
                WHERE produk_id = NEW.produk_id AND status = 'disetujui'
            )
        WHERE id = NEW.produk_id;
    END IF;
END
$$
DELIMITER ;

-- --------------------------------------------------------

--
-- Table structure for table `voucher`
--

CREATE TABLE `voucher` (
  `id` int(11) NOT NULL,
  `kode` varchar(30) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `tipe_diskon` enum('persen','nominal') NOT NULL,
  `nilai_diskon` decimal(15,2) NOT NULL,
  `min_belanja` decimal(15,2) DEFAULT 0.00,
  `maks_diskon` decimal(15,2) DEFAULT NULL,
  `kuota` int(11) DEFAULT NULL,
  `terpakai` int(11) DEFAULT 0,
  `berlaku_mulai` date NOT NULL,
  `berlaku_sampai` date NOT NULL,
  `hanya_pengguna_baru` tinyint(1) DEFAULT 0,
  `aktif` tinyint(1) DEFAULT 1,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `voucher_penggunaan`
--

CREATE TABLE `voucher_penggunaan` (
  `id` int(11) NOT NULL,
  `voucher_id` int(11) NOT NULL,
  `pengguna_id` int(11) NOT NULL,
  `pesanan_id` int(11) NOT NULL,
  `nilai_hemat` decimal(15,2) NOT NULL,
  `used_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Stand-in structure for view `v_dashboard_hari_ini`
-- (See below for the actual view)
--
CREATE TABLE `v_dashboard_hari_ini` (
`total_pesanan` bigint(21)
,`pesanan_lunas` bigint(21)
,`pesanan_pending` bigint(21)
,`dalam_pengiriman` bigint(21)
,`pendapatan` decimal(37,2)
,`subtotal_produk` decimal(37,2)
,`total_ongkir` decimal(37,2)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `v_produk_lengkap`
-- (See below for the actual view)
--
CREATE TABLE `v_produk_lengkap` (
`id` int(11)
,`kategori_id` int(11)
,`nama` varchar(255)
,`slug` varchar(255)
,`sku` varchar(50)
,`deskripsi` text
,`spesifikasi` longtext
,`harga` decimal(15,2)
,`harga_coret` decimal(15,2)
,`harga_beli` decimal(15,2)
,`margin_persen` decimal(5,2)
,`stok` int(11)
,`satuan` varchar(20)
,`berat_kg` decimal(8,2)
,`gambar_utama` varchar(255)
,`status` enum('aktif','nonaktif','habis')
,`ditampilkan` tinyint(1)
,`terjual` int(11)
,`rating_avg` decimal(3,2)
,`jumlah_ulasan` int(11)
,`created_at` timestamp
,`updated_at` timestamp
,`kategori_nama` varchar(100)
,`kategori_slug` varchar(100)
,`kategori_icon` varchar(100)
,`margin` decimal(5,2)
,`status_stok` varchar(12)
);

-- --------------------------------------------------------

--
-- Stand-in structure for view `v_stok_kritis`
-- (See below for the actual view)
--
CREATE TABLE `v_stok_kritis` (
`id` int(11)
,`nama` varchar(255)
,`sku` varchar(50)
,`stok` int(11)
,`satuan` varchar(20)
,`status` enum('aktif','nonaktif','habis')
,`kategori` varchar(100)
,`supplier_utama` varchar(150)
);

-- --------------------------------------------------------

--
-- Table structure for table `wishlist`
--

CREATE TABLE `wishlist` (
  `id` int(11) NOT NULL,
  `pengguna_id` int(11) NOT NULL,
  `produk_id` int(11) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `zona_ongkir`
--

CREATE TABLE `zona_ongkir` (
  `id` int(11) NOT NULL,
  `nama` varchar(100) NOT NULL,
  `kecamatan` varchar(100) DEFAULT NULL,
  `kota` varchar(100) NOT NULL,
  `provinsi` varchar(100) NOT NULL,
  `estimasi` varchar(50) DEFAULT '1-2 jam',
  `ongkir` decimal(15,2) NOT NULL,
  `maks_berat` decimal(8,2) DEFAULT NULL,
  `aktif` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `zona_ongkir`
--

INSERT INTO `zona_ongkir` (`id`, `nama`, `kecamatan`, `kota`, `provinsi`, `estimasi`, `ongkir`, `maks_berat`, `aktif`) VALUES
(1, 'Kota Bangkalan', NULL, 'Bangkalan', 'Jawa Timur', '30-60 menit', 15000.00, NULL, 1),
(2, 'Kec. Arosbaya', NULL, 'Bangkalan', 'Jawa Timur', '1-2 jam', 20000.00, NULL, 1),
(3, 'Kec. Kwanyar', NULL, 'Bangkalan', 'Jawa Timur', '1-2 jam', 22000.00, NULL, 1),
(4, 'Kota Sampang', NULL, 'Sampang', 'Jawa Timur', '2-3 jam', 35000.00, NULL, 1),
(5, 'Kota Pamekasan', NULL, 'Pamekasan', 'Jawa Timur', '3-4 jam', 50000.00, NULL, 1),
(6, 'Kota Sumenep', NULL, 'Sumenep', 'Jawa Timur', '5-6 jam', 70000.00, NULL, 1),
(7, 'Surabaya Pusat', NULL, 'Surabaya', 'Jawa Timur', '2-3 jam', 40000.00, NULL, 1),
(8, 'Surabaya Timur', NULL, 'Surabaya', 'Jawa Timur', '2-3 jam', 45000.00, NULL, 1);

-- --------------------------------------------------------

--
-- Structure for view `v_dashboard_hari_ini`
--
DROP TABLE IF EXISTS `v_dashboard_hari_ini`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_dashboard_hari_ini`  AS SELECT count(0) AS `total_pesanan`, count(case when `pesanan`.`status_bayar` = 'lunas' then 1 end) AS `pesanan_lunas`, count(case when `pesanan`.`status_bayar` = 'pending' then 1 end) AS `pesanan_pending`, count(case when `pesanan`.`status_pesanan` = 'dikirim' then 1 end) AS `dalam_pengiriman`, coalesce(sum(case when `pesanan`.`status_bayar` = 'lunas' then `pesanan`.`total` end),0) AS `pendapatan`, coalesce(sum(case when `pesanan`.`status_bayar` = 'lunas' then `pesanan`.`subtotal` end),0) AS `subtotal_produk`, coalesce(sum(case when `pesanan`.`status_bayar` = 'lunas' then `pesanan`.`ongkos_kirim` end),0) AS `total_ongkir` FROM `pesanan` WHERE cast(`pesanan`.`created_at` as date) = curdate() ;

-- --------------------------------------------------------

--
-- Structure for view `v_produk_lengkap`
--
DROP TABLE IF EXISTS `v_produk_lengkap`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_produk_lengkap`  AS SELECT `p`.`id` AS `id`, `p`.`kategori_id` AS `kategori_id`, `p`.`nama` AS `nama`, `p`.`slug` AS `slug`, `p`.`sku` AS `sku`, `p`.`deskripsi` AS `deskripsi`, `p`.`spesifikasi` AS `spesifikasi`, `p`.`harga` AS `harga`, `p`.`harga_coret` AS `harga_coret`, `p`.`harga_beli` AS `harga_beli`, `p`.`margin_persen` AS `margin_persen`, `p`.`stok` AS `stok`, `p`.`satuan` AS `satuan`, `p`.`berat_kg` AS `berat_kg`, `p`.`gambar_utama` AS `gambar_utama`, `p`.`status` AS `status`, `p`.`ditampilkan` AS `ditampilkan`, `p`.`terjual` AS `terjual`, `p`.`rating_avg` AS `rating_avg`, `p`.`jumlah_ulasan` AS `jumlah_ulasan`, `p`.`created_at` AS `created_at`, `p`.`updated_at` AS `updated_at`, `k`.`nama` AS `kategori_nama`, `k`.`slug` AS `kategori_slug`, `k`.`icon` AS `kategori_icon`, coalesce(`p`.`margin_persen`,0) AS `margin`, CASE WHEN `p`.`stok` = 0 THEN 'Habis' WHEN `p`.`stok` <= 5 THEN 'Hampir Habis' ELSE 'Tersedia' END AS `status_stok` FROM (`produk` `p` join `kategori` `k` on(`k`.`id` = `p`.`kategori_id`)) ;

-- --------------------------------------------------------

--
-- Structure for view `v_stok_kritis`
--
DROP TABLE IF EXISTS `v_stok_kritis`;

CREATE ALGORITHM=UNDEFINED DEFINER=`root`@`localhost` SQL SECURITY DEFINER VIEW `v_stok_kritis`  AS SELECT `p`.`id` AS `id`, `p`.`nama` AS `nama`, `p`.`sku` AS `sku`, `p`.`stok` AS `stok`, `p`.`satuan` AS `satuan`, `p`.`status` AS `status`, `k`.`nama` AS `kategori`, `s`.`nama` AS `supplier_utama` FROM (((`produk` `p` join `kategori` `k` on(`k`.`id` = `p`.`kategori_id`)) left join `produk_supplier` `ps` on(`ps`.`produk_id` = `p`.`id`)) left join `supplier` `s` on(`s`.`id` = `ps`.`supplier_id`)) WHERE `p`.`stok` <= 10 ORDER BY `p`.`stok` ASC ;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admin`
--
ALTER TABLE `admin`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- Indexes for table `artikel`
--
ALTER TABLE `artikel`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slug` (`slug`),
  ADD KEY `admin_id` (`admin_id`);
ALTER TABLE `artikel` ADD FULLTEXT KEY `ft_artikel` (`judul`,`ringkasan`,`isi`);

--
-- Indexes for table `banner`
--
ALTER TABLE `banner`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `bundle`
--
ALTER TABLE `bundle`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slug` (`slug`);

--
-- Indexes for table `bundle_item`
--
ALTER TABLE `bundle_item`
  ADD PRIMARY KEY (`id`),
  ADD KEY `bundle_id` (`bundle_id`),
  ADD KEY `produk_id` (`produk_id`);

--
-- Indexes for table `detail_pembelian`
--
ALTER TABLE `detail_pembelian`
  ADD PRIMARY KEY (`id`),
  ADD KEY `pembelian_id` (`pembelian_id`),
  ADD KEY `produk_id` (`produk_id`);

--
-- Indexes for table `detail_pesanan`
--
ALTER TABLE `detail_pesanan`
  ADD PRIMARY KEY (`id`),
  ADD KEY `pesanan_id` (`pesanan_id`),
  ADD KEY `produk_id` (`produk_id`);

--
-- Indexes for table `detail_retur`
--
ALTER TABLE `detail_retur`
  ADD PRIMARY KEY (`id`),
  ADD KEY `retur_id` (`retur_id`),
  ADD KEY `produk_id` (`produk_id`);

--
-- Indexes for table `kategori`
--
ALTER TABLE `kategori`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slug` (`slug`);

--
-- Indexes for table `keranjang`
--
ALTER TABLE `keranjang`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_user_produk` (`pengguna_id`,`produk_id`),
  ADD KEY `produk_id` (`produk_id`);

--
-- Indexes for table `log_admin`
--
ALTER TABLE `log_admin`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_log_admin` (`admin_id`,`created_at`);

--
-- Indexes for table `log_poin`
--
ALTER TABLE `log_poin`
  ADD PRIMARY KEY (`id`),
  ADD KEY `pengguna_id` (`pengguna_id`);

--
-- Indexes for table `log_stok`
--
ALTER TABLE `log_stok`
  ADD PRIMARY KEY (`id`),
  ADD KEY `admin_id` (`admin_id`),
  ADD KEY `idx_log_stok_produk` (`produk_id`,`created_at`);

--
-- Indexes for table `notifikasi`
--
ALTER TABLE `notifikasi`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notif_user` (`pengguna_id`,`dibaca`),
  ADD KEY `idx_notifikasi_user` (`pengguna_id`,`dibaca`,`created_at`);

--
-- Indexes for table `pembelian`
--
ALTER TABLE `pembelian`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `kode_po` (`kode_po`),
  ADD KEY `supplier_id` (`supplier_id`),
  ADD KEY `admin_id` (`admin_id`);

--
-- Indexes for table `pengaturan`
--
ALTER TABLE `pengaturan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `kunci` (`kunci`);

--
-- Indexes for table `pengguna`
--
ALTER TABLE `pengguna`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `pengiriman`
--
ALTER TABLE `pengiriman`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `pesanan_id` (`pesanan_id`);

--
-- Indexes for table `pesanan`
--
ALTER TABLE `pesanan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `kode_pesanan` (`kode_pesanan`),
  ADD KEY `voucher_id` (`voucher_id`),
  ADD KEY `zona_ongkir_id` (`zona_ongkir_id`),
  ADD KEY `diproses_oleh` (`diproses_oleh`),
  ADD KEY `idx_pesanan_tgl` (`created_at`,`status_bayar`),
  ADD KEY `idx_pesanan_pengguna` (`pengguna_id`,`status_pesanan`);

--
-- Indexes for table `poin_loyalitas`
--
ALTER TABLE `poin_loyalitas`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `pengguna_id` (`pengguna_id`);

--
-- Indexes for table `produk`
--
ALTER TABLE `produk`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `slug` (`slug`),
  ADD UNIQUE KEY `sku` (`sku`),
  ADD KEY `idx_produk_kategori` (`kategori_id`,`status`,`ditampilkan`),
  ADD KEY `idx_produk_terjual` (`terjual`);

--
-- Indexes for table `produk_gambar`
--
ALTER TABLE `produk_gambar`
  ADD PRIMARY KEY (`id`),
  ADD KEY `produk_id` (`produk_id`);

--
-- Indexes for table `produk_supplier`
--
ALTER TABLE `produk_supplier`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_produk_supplier` (`produk_id`,`supplier_id`),
  ADD KEY `supplier_id` (`supplier_id`);

--
-- Indexes for table `retur`
--
ALTER TABLE `retur`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `kode_retur` (`kode_retur`),
  ADD KEY `pesanan_id` (`pesanan_id`),
  ADD KEY `pengguna_id` (`pengguna_id`),
  ADD KEY `admin_id` (`admin_id`);

--
-- Indexes for table `supplier`
--
ALTER TABLE `supplier`
  ADD PRIMARY KEY (`id`);

--
-- Indexes for table `token_reset_password`
--
ALTER TABLE `token_reset_password`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `token` (`token`),
  ADD KEY `pengguna_id` (`pengguna_id`);

--
-- Indexes for table `ulasan`
--
ALTER TABLE `ulasan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_ulasan` (`pengguna_id`,`produk_id`,`pesanan_id`),
  ADD KEY `pesanan_id` (`pesanan_id`),
  ADD KEY `idx_ulasan_produk` (`produk_id`,`status`,`rating`);

--
-- Indexes for table `voucher`
--
ALTER TABLE `voucher`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `kode` (`kode`);

--
-- Indexes for table `voucher_penggunaan`
--
ALTER TABLE `voucher_penggunaan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_voucher_pesanan` (`voucher_id`,`pesanan_id`),
  ADD KEY `pengguna_id` (`pengguna_id`),
  ADD KEY `pesanan_id` (`pesanan_id`);

--
-- Indexes for table `wishlist`
--
ALTER TABLE `wishlist`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uk_wishlist` (`pengguna_id`,`produk_id`),
  ADD KEY `produk_id` (`produk_id`);

--
-- Indexes for table `zona_ongkir`
--
ALTER TABLE `zona_ongkir`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admin`
--
ALTER TABLE `admin`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=24160;

--
-- AUTO_INCREMENT for table `artikel`
--
ALTER TABLE `artikel`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `banner`
--
ALTER TABLE `banner`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `bundle`
--
ALTER TABLE `bundle`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `bundle_item`
--
ALTER TABLE `bundle_item`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `detail_pembelian`
--
ALTER TABLE `detail_pembelian`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `detail_pesanan`
--
ALTER TABLE `detail_pesanan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=30;

--
-- AUTO_INCREMENT for table `detail_retur`
--
ALTER TABLE `detail_retur`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `kategori`
--
ALTER TABLE `kategori`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `keranjang`
--
ALTER TABLE `keranjang`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=30;

--
-- AUTO_INCREMENT for table `log_admin`
--
ALTER TABLE `log_admin`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `log_poin`
--
ALTER TABLE `log_poin`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `log_stok`
--
ALTER TABLE `log_stok`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notifikasi`
--
ALTER TABLE `notifikasi`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=30;

--
-- AUTO_INCREMENT for table `pembelian`
--
ALTER TABLE `pembelian`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pengaturan`
--
ALTER TABLE `pengaturan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=83;

--
-- AUTO_INCREMENT for table `pengguna`
--
ALTER TABLE `pengguna`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `pengiriman`
--
ALTER TABLE `pengiriman`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pesanan`
--
ALTER TABLE `pesanan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=29;

--
-- AUTO_INCREMENT for table `poin_loyalitas`
--
ALTER TABLE `poin_loyalitas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `produk`
--
ALTER TABLE `produk`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=13;

--
-- AUTO_INCREMENT for table `produk_gambar`
--
ALTER TABLE `produk_gambar`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `produk_supplier`
--
ALTER TABLE `produk_supplier`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `retur`
--
ALTER TABLE `retur`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `supplier`
--
ALTER TABLE `supplier`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `token_reset_password`
--
ALTER TABLE `token_reset_password`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=22;

--
-- AUTO_INCREMENT for table `ulasan`
--
ALTER TABLE `ulasan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `voucher`
--
ALTER TABLE `voucher`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `voucher_penggunaan`
--
ALTER TABLE `voucher_penggunaan`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `wishlist`
--
ALTER TABLE `wishlist`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `zona_ongkir`
--
ALTER TABLE `zona_ongkir`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `artikel`
--
ALTER TABLE `artikel`
  ADD CONSTRAINT `artikel_ibfk_1` FOREIGN KEY (`admin_id`) REFERENCES `admin` (`id`);

--
-- Constraints for table `bundle_item`
--
ALTER TABLE `bundle_item`
  ADD CONSTRAINT `bundle_item_ibfk_1` FOREIGN KEY (`bundle_id`) REFERENCES `bundle` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `bundle_item_ibfk_2` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `detail_pembelian`
--
ALTER TABLE `detail_pembelian`
  ADD CONSTRAINT `detail_pembelian_ibfk_1` FOREIGN KEY (`pembelian_id`) REFERENCES `pembelian` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `detail_pembelian_ibfk_2` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`);

--
-- Constraints for table `detail_pesanan`
--
ALTER TABLE `detail_pesanan`
  ADD CONSTRAINT `detail_pesanan_ibfk_1` FOREIGN KEY (`pesanan_id`) REFERENCES `pesanan` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `detail_pesanan_ibfk_2` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`);

--
-- Constraints for table `detail_retur`
--
ALTER TABLE `detail_retur`
  ADD CONSTRAINT `detail_retur_ibfk_1` FOREIGN KEY (`retur_id`) REFERENCES `retur` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `detail_retur_ibfk_2` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`);

--
-- Constraints for table `keranjang`
--
ALTER TABLE `keranjang`
  ADD CONSTRAINT `keranjang_ibfk_1` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `keranjang_ibfk_2` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `log_admin`
--
ALTER TABLE `log_admin`
  ADD CONSTRAINT `log_admin_ibfk_1` FOREIGN KEY (`admin_id`) REFERENCES `admin` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `log_poin`
--
ALTER TABLE `log_poin`
  ADD CONSTRAINT `log_poin_ibfk_1` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `log_stok`
--
ALTER TABLE `log_stok`
  ADD CONSTRAINT `log_stok_ibfk_1` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `log_stok_ibfk_2` FOREIGN KEY (`admin_id`) REFERENCES `admin` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `notifikasi`
--
ALTER TABLE `notifikasi`
  ADD CONSTRAINT `notifikasi_ibfk_1` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `pembelian`
--
ALTER TABLE `pembelian`
  ADD CONSTRAINT `pembelian_ibfk_1` FOREIGN KEY (`supplier_id`) REFERENCES `supplier` (`id`),
  ADD CONSTRAINT `pembelian_ibfk_2` FOREIGN KEY (`admin_id`) REFERENCES `admin` (`id`);

--
-- Constraints for table `pengiriman`
--
ALTER TABLE `pengiriman`
  ADD CONSTRAINT `pengiriman_ibfk_1` FOREIGN KEY (`pesanan_id`) REFERENCES `pesanan` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `pesanan`
--
ALTER TABLE `pesanan`
  ADD CONSTRAINT `pesanan_ibfk_1` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`),
  ADD CONSTRAINT `pesanan_ibfk_2` FOREIGN KEY (`voucher_id`) REFERENCES `voucher` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `pesanan_ibfk_3` FOREIGN KEY (`zona_ongkir_id`) REFERENCES `zona_ongkir` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `pesanan_ibfk_4` FOREIGN KEY (`diproses_oleh`) REFERENCES `admin` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `poin_loyalitas`
--
ALTER TABLE `poin_loyalitas`
  ADD CONSTRAINT `poin_loyalitas_ibfk_1` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `produk`
--
ALTER TABLE `produk`
  ADD CONSTRAINT `produk_ibfk_1` FOREIGN KEY (`kategori_id`) REFERENCES `kategori` (`id`);

--
-- Constraints for table `produk_gambar`
--
ALTER TABLE `produk_gambar`
  ADD CONSTRAINT `produk_gambar_ibfk_1` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `produk_supplier`
--
ALTER TABLE `produk_supplier`
  ADD CONSTRAINT `produk_supplier_ibfk_1` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `produk_supplier_ibfk_2` FOREIGN KEY (`supplier_id`) REFERENCES `supplier` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `retur`
--
ALTER TABLE `retur`
  ADD CONSTRAINT `retur_ibfk_1` FOREIGN KEY (`pesanan_id`) REFERENCES `pesanan` (`id`),
  ADD CONSTRAINT `retur_ibfk_2` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`),
  ADD CONSTRAINT `retur_ibfk_3` FOREIGN KEY (`admin_id`) REFERENCES `admin` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `token_reset_password`
--
ALTER TABLE `token_reset_password`
  ADD CONSTRAINT `token_reset_password_ibfk_1` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `ulasan`
--
ALTER TABLE `ulasan`
  ADD CONSTRAINT `ulasan_ibfk_1` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ulasan_ibfk_2` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `ulasan_ibfk_3` FOREIGN KEY (`pesanan_id`) REFERENCES `pesanan` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `voucher_penggunaan`
--
ALTER TABLE `voucher_penggunaan`
  ADD CONSTRAINT `voucher_penggunaan_ibfk_1` FOREIGN KEY (`voucher_id`) REFERENCES `voucher` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `voucher_penggunaan_ibfk_2` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `voucher_penggunaan_ibfk_3` FOREIGN KEY (`pesanan_id`) REFERENCES `pesanan` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `wishlist`
--
ALTER TABLE `wishlist`
  ADD CONSTRAINT `wishlist_ibfk_1` FOREIGN KEY (`pengguna_id`) REFERENCES `pengguna` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `wishlist_ibfk_2` FOREIGN KEY (`produk_id`) REFERENCES `produk` (`id`) ON DELETE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
