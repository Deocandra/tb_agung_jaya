-- ============================================================
-- FILE: database/jaya_material_tambahan.sql
-- Tambahan tabel & atribut untuk Jaya Material
-- Jalankan SETELAH jaya_material.sql sudah ter-import
-- ============================================================

USE jaya_material;

-- ============================================================
-- [1] ULASAN & RATING PRODUK
-- Pelanggan bisa memberi bintang + komentar setelah pesanan selesai
-- Relasi: pengguna → pesanan (selesai) → produk → ulasan
-- ============================================================
CREATE TABLE ulasan (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    produk_id       INT NOT NULL,
    pengguna_id     INT NOT NULL,
    pesanan_id      INT NOT NULL,               -- wajib sudah beli (anti fake review)
    rating          TINYINT NOT NULL CHECK (rating BETWEEN 1 AND 5),
    judul           VARCHAR(100),
    isi             TEXT,
    foto            VARCHAR(255),               -- foto ulasan opsional
    status          ENUM('pending','disetujui','ditolak') DEFAULT 'pending',
    dibalas         TEXT,                       -- balasan dari admin/toko
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_ulasan (pengguna_id, produk_id, pesanan_id), -- 1 ulasan per produk per pesanan
    FOREIGN KEY (produk_id)   REFERENCES produk(id)   ON DELETE CASCADE,
    FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE CASCADE,
    FOREIGN KEY (pesanan_id)  REFERENCES pesanan(id)  ON DELETE CASCADE
) ENGINE=InnoDB;

-- Trigger: update rata-rata rating produk otomatis saat ulasan disetujui
DELIMITER $$
CREATE TRIGGER trg_update_rating
AFTER UPDATE ON ulasan
FOR EACH ROW
BEGIN
    IF NEW.status = 'disetujui' AND OLD.status != 'disetujui' THEN
        -- Kita simpan rata-rata & jumlah ulasan di tabel produk (perlu kolom tambahan)
        UPDATE produk
        SET rating_avg   = (SELECT AVG(rating) FROM ulasan WHERE produk_id = NEW.produk_id AND status = 'disetujui'),
            jumlah_ulasan = (SELECT COUNT(*)   FROM ulasan WHERE produk_id = NEW.produk_id AND status = 'disetujui')
        WHERE id = NEW.produk_id;
    END IF;
END$$
DELIMITER ;

-- Tambah kolom rating ke tabel produk
ALTER TABLE produk
    ADD COLUMN rating_avg    DECIMAL(3,2) DEFAULT 0.00 AFTER terjual,
    ADD COLUMN jumlah_ulasan INT          DEFAULT 0    AFTER rating_avg;

-- ============================================================
-- [2] WISHLIST / FAVORIT
-- Pelanggan bisa simpan produk ke daftar favorit
-- ============================================================
CREATE TABLE wishlist (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    pengguna_id INT NOT NULL,
    produk_id   INT NOT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_wishlist (pengguna_id, produk_id),
    FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE CASCADE,
    FOREIGN KEY (produk_id)   REFERENCES produk(id)   ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- [3] VOUCHER & KODE PROMO
-- Diskon berbasis kode: persentase atau nominal, bisa dibatasi produk/kategori
-- ============================================================
CREATE TABLE voucher (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    kode            VARCHAR(30) NOT NULL UNIQUE,        -- ex: JAYA10, HALLO50K
    nama            VARCHAR(100) NOT NULL,              -- deskripsi admin
    tipe_diskon     ENUM('persen','nominal') NOT NULL,  -- % atau Rp flat
    nilai_diskon    DECIMAL(15,2) NOT NULL,             -- 10 (%) atau 50000 (Rp)
    min_belanja     DECIMAL(15,2) DEFAULT 0,            -- minimal transaksi
    maks_diskon     DECIMAL(15,2) DEFAULT NULL,         -- batas max diskon (untuk tipe persen)
    kuota           INT DEFAULT NULL,                   -- NULL = unlimited
    terpakai        INT DEFAULT 0,
    berlaku_mulai   DATE NOT NULL,
    berlaku_sampai  DATE NOT NULL,
    hanya_pengguna_baru TINYINT(1) DEFAULT 0,          -- khusus member baru
    aktif           TINYINT(1) DEFAULT 1,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Log penggunaan voucher per pengguna
CREATE TABLE voucher_penggunaan (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    voucher_id  INT NOT NULL,
    pengguna_id INT NOT NULL,
    pesanan_id  INT NOT NULL,
    nilai_hemat DECIMAL(15,2) NOT NULL,           -- nominal diskon yang diterima
    used_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_voucher_pesanan (voucher_id, pesanan_id),
    FOREIGN KEY (voucher_id)  REFERENCES voucher(id)  ON DELETE CASCADE,
    FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE CASCADE,
    FOREIGN KEY (pesanan_id)  REFERENCES pesanan(id)  ON DELETE CASCADE
) ENGINE=InnoDB;

-- Tambah kolom voucher ke pesanan
ALTER TABLE pesanan
    ADD COLUMN voucher_id   INT          DEFAULT NULL AFTER diskon,
    ADD COLUMN kode_voucher VARCHAR(30)  DEFAULT NULL AFTER voucher_id,
    ADD FOREIGN KEY (voucher_id) REFERENCES voucher(id) ON DELETE SET NULL;

-- ============================================================
-- [4] SUPPLIER / VENDOR
-- Sumber pengadaan barang — untuk manajemen pembelian stok
-- ============================================================
CREATE TABLE supplier (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    nama        VARCHAR(150) NOT NULL,
    kontak_nama VARCHAR(100),
    telepon     VARCHAR(20),
    email       VARCHAR(150),
    alamat      TEXT,
    kota        VARCHAR(100),
    keterangan  TEXT,
    aktif       TINYINT(1) DEFAULT 1,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Relasi produk ke supplier (1 produk bisa dari beberapa supplier)
CREATE TABLE produk_supplier (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    produk_id   INT NOT NULL,
    supplier_id INT NOT NULL,
    harga_beli  DECIMAL(15,2) DEFAULT 0,          -- harga modal dari supplier
    keterangan  VARCHAR(255),
    UNIQUE KEY uk_produk_supplier (produk_id, supplier_id),
    FOREIGN KEY (produk_id)   REFERENCES produk(id)   ON DELETE CASCADE,
    FOREIGN KEY (supplier_id) REFERENCES supplier(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- [5] PEMBELIAN STOK (Purchase Order)
-- Pencatatan pengadaan barang dari supplier
-- ============================================================
CREATE TABLE pembelian (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    kode_po         VARCHAR(30) NOT NULL UNIQUE,   -- PO-20250601-001
    supplier_id     INT NOT NULL,
    admin_id        INT NOT NULL,                  -- siapa yang buat PO
    total           DECIMAL(15,2) DEFAULT 0,
    status          ENUM('draft','dipesan','diterima','dibatalkan') DEFAULT 'draft',
    catatan         TEXT,
    tanggal_pesan   DATE,
    tanggal_terima  DATE,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (supplier_id) REFERENCES supplier(id) ON DELETE RESTRICT,
    FOREIGN KEY (admin_id)    REFERENCES admin(id)    ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE detail_pembelian (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    pembelian_id INT NOT NULL,
    produk_id   INT NOT NULL,
    jumlah      INT NOT NULL DEFAULT 1,
    harga_beli  DECIMAL(15,2) NOT NULL,
    subtotal    DECIMAL(15,2) NOT NULL,
    FOREIGN KEY (pembelian_id) REFERENCES pembelian(id) ON DELETE CASCADE,
    FOREIGN KEY (produk_id)    REFERENCES produk(id)    ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Trigger: tambah stok otomatis saat status pembelian = 'diterima'
DELIMITER $$
CREATE TRIGGER trg_stok_masuk_pembelian
AFTER UPDATE ON pembelian
FOR EACH ROW
BEGIN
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
END$$
DELIMITER ;

-- ============================================================
-- [6] RETUR BARANG
-- Pelanggan mengajukan retur — admin memvalidasi
-- ============================================================
CREATE TABLE retur (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    kode_retur      VARCHAR(30) NOT NULL UNIQUE,   -- RTR-20250601-001
    pesanan_id      INT NOT NULL,
    pengguna_id     INT NOT NULL,
    alasan          TEXT NOT NULL,
    foto_bukti      VARCHAR(255),
    tipe_solusi     ENUM('tukar_barang','refund') DEFAULT 'tukar_barang',
    status          ENUM('diajukan','diproses','disetujui','ditolak','selesai') DEFAULT 'diajukan',
    catatan_admin   TEXT,
    admin_id        INT DEFAULT NULL,              -- admin yang menangani
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (pesanan_id)  REFERENCES pesanan(id)  ON DELETE RESTRICT,
    FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE RESTRICT,
    FOREIGN KEY (admin_id)    REFERENCES admin(id)    ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE detail_retur (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    retur_id        INT NOT NULL,
    produk_id       INT NOT NULL,
    nama_produk     VARCHAR(255) NOT NULL,
    jumlah          INT NOT NULL DEFAULT 1,
    kondisi         ENUM('rusak','salah_kirim','tidak_sesuai','lainnya') NOT NULL,
    FOREIGN KEY (retur_id)  REFERENCES retur(id)   ON DELETE CASCADE,
    FOREIGN KEY (produk_id) REFERENCES produk(id)  ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ============================================================
-- [7] NOTIFIKASI IN-APP
-- Pemberitahuan untuk pelanggan (pesanan diproses, dikirim, dll.)
-- ============================================================
CREATE TABLE notifikasi (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    pengguna_id INT NOT NULL,
    judul       VARCHAR(150) NOT NULL,
    isi         TEXT NOT NULL,
    tipe        ENUM('pesanan','pembayaran','promo','sistem','retur') DEFAULT 'sistem',
    referensi   VARCHAR(50)  DEFAULT NULL,  -- ex: kode pesanan
    url         VARCHAR(255) DEFAULT NULL,  -- link tujuan klik notif
    dibaca      TINYINT(1) DEFAULT 0,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE CASCADE,
    INDEX idx_notif_user (pengguna_id, dibaca)
) ENGINE=InnoDB;

-- Stored Procedure: kirim notifikasi ke satu / semua pengguna
DELIMITER $$
CREATE PROCEDURE sp_kirim_notifikasi(
    IN p_pengguna_id INT,           -- NULL = broadcast ke semua pengguna aktif
    IN p_judul       VARCHAR(150),
    IN p_isi         TEXT,
    IN p_tipe        VARCHAR(20),
    IN p_referensi   VARCHAR(50),
    IN p_url         VARCHAR(255)
)
BEGIN
    IF p_pengguna_id IS NULL THEN
        -- Broadcast ke semua pelanggan aktif
        INSERT INTO notifikasi (pengguna_id, judul, isi, tipe, referensi, url)
        SELECT id, p_judul, p_isi, p_tipe, p_referensi, p_url
        FROM pengguna WHERE aktif = 1;
    ELSE
        INSERT INTO notifikasi (pengguna_id, judul, isi, tipe, referensi, url)
        VALUES (p_pengguna_id, p_judul, p_isi, p_tipe, p_referensi, p_url);
    END IF;
END$$
DELIMITER ;

-- Trigger: notifikasi otomatis saat status pesanan berubah
DELIMITER $$
CREATE TRIGGER trg_notif_status_pesanan
AFTER UPDATE ON pesanan
FOR EACH ROW
BEGIN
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

-- ============================================================
-- [8] BANNER / SLIDER BERANDA
-- Admin bisa atur banner promosi dari dashboard
-- ============================================================
CREATE TABLE banner (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    judul       VARCHAR(150) NOT NULL,
    subjudul    VARCHAR(255),
    gambar      VARCHAR(255) NOT NULL,
    link_url    VARCHAR(255),                       -- arah klik banner
    warna_bg    VARCHAR(20) DEFAULT '#1e293b',      -- warna background fallback
    urutan      INT DEFAULT 0,
    aktif       TINYINT(1) DEFAULT 1,
    berlaku_mulai DATE DEFAULT NULL,                -- penjadwalan banner
    berlaku_sampai DATE DEFAULT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ============================================================
-- [9] PENGATURAN TOKO (key-value store)
-- Admin bisa ubah nama toko, logo, jam buka dll. tanpa edit kode
-- ============================================================
CREATE TABLE pengaturan (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    kunci       VARCHAR(100) NOT NULL UNIQUE,       -- ex: nama_toko, logo, jam_buka
    nilai       TEXT,
    tipe        ENUM('teks','angka','boolean','json','gambar') DEFAULT 'teks',
    label       VARCHAR(150),                       -- label di halaman setting admin
    grup        VARCHAR(50) DEFAULT 'umum',         -- pengelompokan: umum, kontak, tampilan
    keterangan  VARCHAR(255),
    updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Data awal pengaturan toko
INSERT INTO pengaturan (kunci, nilai, tipe, label, grup) VALUES
('nama_toko',       'TB Agung Jaya',                       'teks',    'Nama Toko',              'umum'),
('tagline',         'Bahan Bangunan Terlengkap & Terpercaya','teks',  'Tagline',                'umum'),
('logo',            '',                                    'gambar',  'Logo Toko',              'tampilan'),
('favicon',         '',                                    'gambar',  'Favicon',                'tampilan'),
('warna_utama',     '#f59e0b',                             'teks',    'Warna Utama',            'tampilan'),
('telepon',         '081234567890',                        'teks',    'Nomor Telepon',          'kontak'),
('whatsapp',        '6281234567890',                       'teks',    'Nomor WhatsApp',         'kontak'),
('email',           'info@tbagungjaya.com',               'teks',    'Email Toko',             'kontak'),
('alamat',          'Jl. Raya Bangkalan No.1, Madura',     'teks',    'Alamat Toko',            'kontak'),
('jam_buka',        '07:00',                               'teks',    'Jam Buka',               'operasional'),
('jam_tutup',       '17:00',                               'teks',    'Jam Tutup',              'operasional'),
('hari_buka',       'Senin,Selasa,Rabu,Kamis,Jumat,Sabtu', 'teks',   'Hari Buka',              'operasional'),
('toko_lat',        '-7.1663',                             'angka',   'Latitude Toko (Maps)',   'pengiriman'),
('toko_lng',        '112.7607',                            'angka',   'Longitude Toko (Maps)',  'pengiriman'),
('ongkir_per_km',   '3500',                                'angka',   'Ongkir per KM (Rp)',     'pengiriman'),
('ongkir_gratis_km','5',                                   'angka',   'Gratis Ongkir ≤ (km)',   'pengiriman'),
('min_pesanan',     '0',                                   'angka',   'Minimum Order (Rp)',     'transaksi'),
('gmaps_api_key',   '',                                    'teks',    'Google Maps API Key',    'api'),
('midtrans_server', '',                                    'teks',    'Midtrans Server Key',    'api'),
('midtrans_client', '',                                    'teks',    'Midtrans Client Key',    'api'),
('midtrans_prod',   '0',                                   'boolean', 'Mode Production Midtrans','api'),
('bank_nama',       'BCA',                                 'teks',    'Nama Bank',              'transfer'),
('bank_norek',      '1234567890',                          'teks',    'Nomor Rekening',         'transfer'),
('bank_atasnama',   'TB Agung Jaya',                       'teks',    'Atas Nama',              'transfer'),
('meta_deskripsi',  'Toko bahan bangunan terlengkap',      'teks',    'Meta Description (SEO)', 'seo'),
('meta_keywords',   'semen,besi,cat,bahan bangunan',       'teks',    'Meta Keywords (SEO)',    'seo'),
('maintenance',     '0',                                   'boolean', 'Mode Maintenance',       'umum');

-- ============================================================
-- [10] LOG AKTIVITAS ADMIN (Audit Trail)
-- Rekam semua aksi admin: siapa, kapan, apa yang diubah
-- ============================================================
CREATE TABLE log_admin (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    admin_id    INT NOT NULL,
    aksi        VARCHAR(100) NOT NULL,              -- ex: 'hapus_produk', 'verifikasi_bayar'
    modul       VARCHAR(50)  NOT NULL,              -- ex: 'produk', 'pesanan', 'pengguna'
    target_id   INT DEFAULT NULL,                   -- ID record yang diubah
    detail      TEXT,                               -- JSON detail perubahan (before/after)
    ip_address  VARCHAR(45),
    user_agent  VARCHAR(255),
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_log_admin (admin_id, created_at),
    FOREIGN KEY (admin_id) REFERENCES admin(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- [11] TOKEN LUPA PASSWORD
-- Untuk fitur "Lupa Password" via email
-- ============================================================
CREATE TABLE token_reset_password (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    pengguna_id INT NOT NULL,
    token       VARCHAR(100) NOT NULL UNIQUE,       -- random secure token
    kadaluarsa  TIMESTAMP NOT NULL,                 -- expired dalam 1 jam
    dipakai     TINYINT(1) DEFAULT 0,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- [12] PRODUK BUNDLE / PAKET
-- Kelompokkan beberapa produk jadi satu paket harga spesial
-- Contoh: "Paket Pondasi" = Semen + Pasir + Besi
-- ============================================================
CREATE TABLE bundle (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    nama        VARCHAR(150) NOT NULL,
    slug        VARCHAR(150) NOT NULL UNIQUE,
    deskripsi   TEXT,
    gambar      VARCHAR(255),
    harga_normal DECIMAL(15,2) NOT NULL,            -- total harga satuan
    harga_bundle DECIMAL(15,2) NOT NULL,            -- harga setelah diskon paket
    stok        INT DEFAULT 0,
    aktif       TINYINT(1) DEFAULT 1,
    berlaku_mulai DATE DEFAULT NULL,
    berlaku_sampai DATE DEFAULT NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE bundle_item (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    bundle_id   INT NOT NULL,
    produk_id   INT NOT NULL,
    jumlah      INT NOT NULL DEFAULT 1,
    FOREIGN KEY (bundle_id) REFERENCES bundle(id) ON DELETE CASCADE,
    FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- [13] PENGIRIMAN / TRACKING
-- Detail info pengiriman per pesanan (resi, kurir, dll.)
-- ============================================================
CREATE TABLE pengiriman (
    id              INT AUTO_INCREMENT PRIMARY KEY,
    pesanan_id      INT NOT NULL UNIQUE,
    kurir           VARCHAR(100),                   -- nama driver / ekspedisi
    telepon_kurir   VARCHAR(20),
    no_resi         VARCHAR(100),                   -- nomor resi jika pakai ekspedisi
    kendaraan       VARCHAR(50),                    -- ex: Motor, Pickup, Truk
    catatan_kurir   TEXT,
    foto_pengiriman VARCHAR(255),                   -- bukti foto barang terkirim
    status          ENUM('disiapkan','dalam_perjalanan','tiba','gagal') DEFAULT 'disiapkan',
    estimasi_tiba   DATE,
    tiba_pada       TIMESTAMP NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (pesanan_id) REFERENCES pesanan(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============================================================
-- [14] POIN LOYALITAS
-- Program poin reward untuk pelanggan setia
-- Akumulasi dari setiap transaksi, bisa ditukar diskon
-- ============================================================
CREATE TABLE poin_loyalitas (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    pengguna_id INT NOT NULL UNIQUE,
    total_poin  INT DEFAULT 0,
    poin_seumur_hidup INT DEFAULT 0,               -- total poin yang pernah dikumpulkan
    tier        ENUM('bronze','silver','gold','platinum') DEFAULT 'bronze',
    updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE log_poin (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    pengguna_id INT NOT NULL,
    tipe        ENUM('masuk','keluar') NOT NULL,
    jumlah      INT NOT NULL,
    sumber      ENUM('pembelian','penukaran','bonus','koreksi','expired') NOT NULL,
    referensi   VARCHAR(50),                        -- kode pesanan
    keterangan  VARCHAR(255),
    expired_at  DATE DEFAULT NULL,                  -- poin bisa kadaluarsa
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (pengguna_id) REFERENCES pengguna(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Trigger: tambah poin otomatis saat pesanan selesai
-- Aturan: setiap Rp 10.000 belanja = 1 poin
DELIMITER $$
CREATE TRIGGER trg_tambah_poin
AFTER UPDATE ON pesanan
FOR EACH ROW
BEGIN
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
END$$
DELIMITER ;

-- ============================================================
-- [15] ARTIKEL / BLOG
-- Konten tips konstruksi, panduan material — bagus untuk SEO
-- ============================================================
CREATE TABLE artikel (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    admin_id    INT NOT NULL,
    judul       VARCHAR(255) NOT NULL,
    slug        VARCHAR(255) NOT NULL UNIQUE,
    ringkasan   VARCHAR(500),
    isi         LONGTEXT NOT NULL,
    gambar      VARCHAR(255),
    tag         VARCHAR(255),                       -- comma-separated: semen,tutorial,tips
    status      ENUM('draft','publikasi') DEFAULT 'draft',
    dilihat     INT DEFAULT 0,
    published_at TIMESTAMP NULL,
    created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES admin(id) ON DELETE RESTRICT,
    FULLTEXT INDEX ft_artikel (judul, ringkasan, isi)
) ENGINE=InnoDB;

-- ============================================================
-- [16] AREA PENGIRIMAN & ZONA ONGKIR
-- Alternatif ongkir berbasis zona wilayah (bukan hanya GPS)
-- Berguna jika Google Maps tidak selalu tersedia
-- ============================================================
CREATE TABLE zona_ongkir (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    nama        VARCHAR(100) NOT NULL,              -- ex: Kota Bangkalan, Sampang
    kecamatan   VARCHAR(100),
    kota        VARCHAR(100) NOT NULL,
    provinsi    VARCHAR(100) NOT NULL,
    estimasi    VARCHAR(50) DEFAULT '1-2 jam',      -- estimasi waktu kirim
    ongkir      DECIMAL(15,2) NOT NULL,
    maks_berat  DECIMAL(8,2) DEFAULT NULL,          -- NULL = unlimited
    aktif       TINYINT(1) DEFAULT 1
) ENGINE=InnoDB;

-- Data awal zona ongkir Madura
INSERT INTO zona_ongkir (nama, kota, provinsi, estimasi, ongkir) VALUES
('Kota Bangkalan',   'Bangkalan', 'Jawa Timur', '30-60 menit',  15000),
('Kec. Arosbaya',    'Bangkalan', 'Jawa Timur', '1-2 jam',       20000),
('Kec. Kwanyar',     'Bangkalan', 'Jawa Timur', '1-2 jam',       22000),
('Kota Sampang',     'Sampang',   'Jawa Timur', '2-3 jam',       35000),
('Kota Pamekasan',   'Pamekasan', 'Jawa Timur', '3-4 jam',       50000),
('Kota Sumenep',     'Sumenep',   'Jawa Timur', '5-6 jam',       70000),
('Surabaya Pusat',   'Surabaya',  'Jawa Timur', '2-3 jam',       40000),
('Surabaya Timur',   'Surabaya',  'Jawa Timur', '2-3 jam',       45000);

-- ============================================================
-- [17] TAMBAHAN ATRIBUT YANG HILANG DI TABEL LAMA
-- ============================================================

-- Tambah info pengiriman ke tabel pesanan
ALTER TABLE pesanan
    ADD COLUMN zona_ongkir_id INT DEFAULT NULL AFTER lng_tujuan,
    ADD FOREIGN KEY (zona_ongkir_id) REFERENCES zona_ongkir(id) ON DELETE SET NULL;

-- Tambah kode pos & informasi lebih detail ke pengguna
ALTER TABLE pengguna
    ADD COLUMN tanggal_lahir DATE DEFAULT NULL AFTER foto,
    ADD COLUMN jenis_kelamin ENUM('L','P') DEFAULT NULL AFTER tanggal_lahir,
    ADD COLUMN total_pesanan INT DEFAULT 0 AFTER jenis_kelamin,   -- cache counter
    ADD COLUMN total_belanja DECIMAL(15,2) DEFAULT 0 AFTER total_pesanan;

-- Tambah catatan internal ke tabel admin (admin bisa buat catatan ke pesanan)
ALTER TABLE pesanan
    ADD COLUMN catatan_internal TEXT DEFAULT NULL AFTER catatan,
    ADD COLUMN diproses_oleh INT DEFAULT NULL AFTER catatan_internal,
    ADD FOREIGN KEY (diproses_oleh) REFERENCES admin(id) ON DELETE SET NULL;

-- Tambah kolom harga beli ke produk (untuk kalkulasi margin)
ALTER TABLE produk
    ADD COLUMN harga_beli     DECIMAL(15,2) DEFAULT 0    AFTER harga_coret,
    ADD COLUMN margin_persen  DECIMAL(5,2)  DEFAULT NULL AFTER harga_beli;

-- Trigger hitung margin otomatis saat harga diperbarui
DELIMITER $$
CREATE TRIGGER trg_hitung_margin
BEFORE INSERT ON produk
FOR EACH ROW
BEGIN
    IF NEW.harga_beli > 0 AND NEW.harga > 0 THEN
        SET NEW.margin_persen = ROUND(((NEW.harga - NEW.harga_beli) / NEW.harga) * 100, 2);
    END IF;
END$$

CREATE TRIGGER trg_hitung_margin_update
BEFORE UPDATE ON produk
FOR EACH ROW
BEGIN
    IF NEW.harga_beli > 0 AND NEW.harga > 0 THEN
        SET NEW.margin_persen = ROUND(((NEW.harga - NEW.harga_beli) / NEW.harga) * 100, 2);
    END IF;
END$$
DELIMITER ;

-- ============================================================
-- [18] VIEW BERGUNA (query siap pakai)
-- ============================================================

-- View: Produk dengan info lengkap (rating, margin, kategori)
CREATE OR REPLACE VIEW v_produk_lengkap AS
SELECT
    p.*,
    k.nama        AS kategori_nama,
    k.slug        AS kategori_slug,
    k.icon        AS kategori_icon,
    COALESCE(p.margin_persen, 0) AS margin,
    CASE
        WHEN p.stok = 0 THEN 'Habis'
        WHEN p.stok <= 5 THEN 'Hampir Habis'
        ELSE 'Tersedia'
    END AS status_stok
FROM produk p
JOIN kategori k ON k.id = p.kategori_id;

-- View: Rangkuman pelanggan dengan statistik
CREATE OR REPLACE VIEW v_pelanggan_summary AS
SELECT
    pg.*,
    COUNT(DISTINCT p.id)                                         AS total_semua_pesanan,
    COUNT(DISTINCT CASE WHEN p.status_bayar='lunas' THEN p.id END) AS total_pesanan_lunas,
    COALESCE(SUM(CASE WHEN p.status_bayar='lunas' THEN p.total END), 0) AS total_belanja,
    MAX(p.created_at)                                            AS pesanan_terakhir,
    pl.total_poin                                                AS poin,
    pl.tier
FROM pengguna pg
LEFT JOIN pesanan p         ON p.pengguna_id = pg.id
LEFT JOIN poin_loyalitas pl ON pl.pengguna_id = pg.id
GROUP BY pg.id;

-- View: Dashboard penjualan hari ini
CREATE OR REPLACE VIEW v_dashboard_hari_ini AS
SELECT
    COUNT(*)                                                      AS total_pesanan,
    COUNT(CASE WHEN status_bayar = 'lunas'   THEN 1 END)         AS pesanan_lunas,
    COUNT(CASE WHEN status_bayar = 'pending' THEN 1 END)         AS pesanan_pending,
    COUNT(CASE WHEN status_pesanan = 'dikirim' THEN 1 END)       AS dalam_pengiriman,
    COALESCE(SUM(CASE WHEN status_bayar='lunas' THEN total END),0) AS pendapatan,
    COALESCE(SUM(CASE WHEN status_bayar='lunas' THEN subtotal END),0) AS subtotal_produk,
    COALESCE(SUM(CASE WHEN status_bayar='lunas' THEN ongkos_kirim END),0) AS total_ongkir
FROM pesanan
WHERE DATE(created_at) = CURDATE();

-- View: Stok kritis (stok ≤ 10)
CREATE OR REPLACE VIEW v_stok_kritis AS
SELECT
    p.id, p.nama, p.sku, p.stok, p.satuan, p.status,
    k.nama AS kategori,
    s.nama AS supplier_utama
FROM produk p
JOIN kategori k ON k.id = p.kategori_id
LEFT JOIN produk_supplier ps ON ps.produk_id = p.id
LEFT JOIN supplier s ON s.id = ps.supplier_id
WHERE p.stok <= 10
ORDER BY p.stok ASC;

-- ============================================================
-- STORED PROCEDURE TAMBAHAN
-- ============================================================

-- SP: Tukar poin menjadi voucher diskon
DELIMITER $$
CREATE PROCEDURE sp_tukar_poin(
    IN  p_pengguna_id INT,
    IN  p_jumlah_poin INT,        -- poin yang ingin ditukar
    OUT p_kode_voucher VARCHAR(30),
    OUT p_status       VARCHAR(10),
    OUT p_pesan        VARCHAR(255)
)
BEGIN
    DECLARE v_poin_ada INT;
    DECLARE v_nilai_diskon DECIMAL(15,2);

    DECLARE EXIT HANDLER FOR SQLEXCEPTION
    BEGIN
        ROLLBACK;
        SET p_status = 'ERROR';
        SET p_pesan  = 'Terjadi kesalahan sistem.';
    END;

    -- Cek poin yang dimiliki
    SELECT COALESCE(total_poin, 0) INTO v_poin_ada
    FROM poin_loyalitas WHERE pengguna_id = p_pengguna_id;

    IF v_poin_ada < p_jumlah_poin THEN
        SET p_status = 'GAGAL';
        SET p_pesan  = CONCAT('Poin tidak cukup. Poin Anda: ', v_poin_ada);
        LEAVE sp_tukar_poin;
    END IF;

    IF p_jumlah_poin < 100 THEN
        SET p_status = 'GAGAL';
        SET p_pesan  = 'Minimal penukaran 100 poin.';
        LEAVE sp_tukar_poin;
    END IF;

    START TRANSACTION;

    -- 1 poin = Rp 100
    SET v_nilai_diskon = p_jumlah_poin * 100;

    -- Generate kode voucher unik
    SET p_kode_voucher = CONCAT('POIN', p_pengguna_id, UNIX_TIMESTAMP());

    -- Buat voucher
    INSERT INTO voucher (kode, nama, tipe_diskon, nilai_diskon, min_belanja, kuota, berlaku_mulai, berlaku_sampai)
    VALUES (p_kode_voucher, CONCAT('Penukaran Poin — ', p_pengguna_id), 'nominal', v_nilai_diskon,
            50000, 1, CURDATE(), DATE_ADD(CURDATE(), INTERVAL 30 DAY));

    -- Kurangi poin
    UPDATE poin_loyalitas
    SET total_poin = total_poin - p_jumlah_poin
    WHERE pengguna_id = p_pengguna_id;

    -- Catat log
    INSERT INTO log_poin (pengguna_id, tipe, jumlah, sumber, keterangan)
    VALUES (p_pengguna_id, 'keluar', p_jumlah_poin, 'penukaran',
            CONCAT('Ditukar voucher: ', p_kode_voucher));

    COMMIT;

    SET p_status = 'OK';
    SET p_pesan  = CONCAT('Berhasil! Kode voucher: ', p_kode_voucher, ' (berlaku 30 hari, min. belanja Rp 50.000)');
END$$

-- SP: Laporan margin produk
CREATE PROCEDURE sp_laporan_margin(
    IN p_kategori_id INT   -- NULL = semua kategori
)
BEGIN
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

DELIMITER ;

-- ============================================================
-- INDEX TAMBAHAN untuk performa query
-- ============================================================
CREATE INDEX idx_pesanan_tgl        ON pesanan (created_at, status_bayar);
CREATE INDEX idx_pesanan_pengguna   ON pesanan (pengguna_id, status_pesanan);
CREATE INDEX idx_produk_kategori    ON produk  (kategori_id, status, ditampilkan);
CREATE INDEX idx_produk_terjual     ON produk  (terjual DESC);
CREATE INDEX idx_log_stok_produk    ON log_stok(produk_id, created_at);
CREATE INDEX idx_notifikasi_user    ON notifikasi(pengguna_id, dibaca, created_at);
CREATE INDEX idx_ulasan_produk      ON ulasan  (produk_id, status, rating);
CREATE INDEX idx_voucher_kode       ON voucher (kode, aktif, berlaku_sampai);
