# TB Agung Jaya — E-Commerce Bahan Bangunan & ERP Internal

Proyek website e-commerce dan manajemen inventaris bahan bangunan menggunakan **PHP Native (PHP 8+)**, **MySQL**, **Bootstrap 5**, dan integrasi payment gateway **Midtrans Snap**.

---

## Panduan Instalasi Lokal (Development)

1. **Persiapan Server Lokal:**
   - Gunakan Laragon atau XAMPP dengan PHP versi 8.0 ke atas dan MySQL/MariaDB.
   - Letakkan folder proyek di dalam web root (misal `d:/laragon/www/tb_agung_jaya` atau `c:/xampp/htdocs/tb_agung_jaya`).

2. **Pengaturan Database:**
   - Buat database baru di phpMyAdmin/MySQL dengan nama `jaya_material_v5`.
   - Lakukan impor database secara berurutan sesuai panduan deployment di bawah.

3. **Konfigurasi Environment (.env):**
   - Salin file `.env.example` menjadi `.env`:
     ```bash
     copy .env.example .env
     ```
   - Buka file `.env` dan sesuaikan:
     - Kredensial MySQL (`DB_HOST`, `DB_USER`, `DB_PASS`, `DB_NAME`).
     - Kunci Midtrans (`MIDTRANS_SERVER_KEY`, `MIDTRANS_CLIENT_KEY`, dan `MIDTRANS_IS_PROD`).

4. **Akses Website:**
   - Buka browser dan arahkan ke: `http://localhost/tb_agung_jaya`
   - Halaman Admin dapat diakses di: `http://localhost/tb_agung_jaya/admin/login.php`

---

## Panduan Deployment (Server Produksi)

Bagian ini memuat instruksi langkah demi langkah untuk mempersiapkan dan menjalankan aplikasi pada lingkungan server produksi (*Live Server / VPS / Shared Hosting*):

### 1. Urutan Impor Skema Basis Data
Pastikan database MySQL telah dibuat dengan collation `utf8mb4_unicode_ci` dan mode `ONLY_FULL_GROUP_BY` aktif. Impor file-file SQL di folder `database/` dengan urutan berikut:
1. `database/jaya_material_june.sql` (Skema baseline tabel inti, trigger stok pesanan, stored procedure checkout).
2. `database/migration_update.sql` (Pembaruan kolom tracking pesanan `received_at`, `completed_at`, `catatan_batal`, dan tabel `refund`).
3. `database/migration_penggajian.sql` (Skema modul karyawan dan mutasi gaji `karyawan`, `mutasi_gaji`).
4. *(Opsional)* `database/create_media_files.sql` (Skema tabel `media_files` jika mengaktifkan penyimpanan foto di basis data BLOB).

### 2. Verifikasi Trigger & Stored Procedure
Setelah seluruh file SQL diimpor, jalankan query berikut di konsol MySQL untuk memastikan objek trigger dan procedure terpasang sempurna:
```sql
-- Ganti 'nama_database' dengan nama database Anda
SHOW TRIGGERS FROM nama_database;
SHOW PROCEDURE STATUS WHERE Db = 'nama_database';
```
*Objek yang wajib ada:*
- **Trigger:** `trg_kurangi_stok`, `trg_kembalikan_stok`, `trg_stok_masuk_pembelian`.
- **Stored Procedure:** `sp_buat_pesanan`, `sp_laporan_penjualan`, `sp_kirim_notifikasi`, `sp_laporan_margin`.

### 3. Konfigurasi Environment (`.env`)
Salin template `.env.example` ke `.env` pada server produksi. **Jangan pernah mengunggah file `.env` ke repositori publik.**
Sesuaikan variabel berikut:
```ini
DB_HOST=localhost
DB_USER=user_db_produksi
DB_PASS=password_db_kuat
DB_NAME=nama_db_produksi
DB_CHARSET=utf8mb4

# Mode Produksi Midtrans (Ubah ke true)
MIDTRANS_IS_PROD=true
MIDTRANS_SERVER_KEY=Mid-server-xxxxxxxxxxxxxxxxx
MIDTRANS_CLIENT_KEY=Mid-client-xxxxxxxxxxxxxxxxx

TRANSFER_BANK=BCA
TRANSFER_NO_REK=1987081122
TRANSFER_ATASNAMA="TB Agung Jaya"

WA_NUMBER=6281234567890
APP_PHONE="0812-3456-7890"
```

### 4. Konfigurasi Payment Gateway Midtrans Produksi
1. Buka [Dashboard Midtrans Production](https://dashboard.midtrans.com/).
2. Salin **Production Server Key** dan **Production Client Key** ke file `.env`.
3. Set `MIDTRANS_IS_PROD=true` di `.env`. File `config/db.php` akan secara otomatis mengalihkan endpoint Snap API dan library Snap JS ke URL produksi Midtrans.
4. Pada dashboard Midtrans, atur **Notification URL / Webhook** ke:
   ```text
   https://domain-anda.com/api/midtrans.php
   ```

### 5. Penyesuaian Halaman Error di `.htaccess`
Jika website dijalankan langsung pada root domain (misal `https://tbagungjaya.com/` di mana DocumentRoot adalah folder proyek), buka file `.htaccess` dan pastikan direktif error menggunakan path root:
```apache
ErrorDocument 403 /error/403.html
ErrorDocument 404 /error/404.html
ErrorDocument 500 /error/500.html
```
*(Catatan: Saat di lingkungan lokal Laragon subdirektori, path diarahkan ke `/tb_agung_jaya/error/...`).*

### 6. Hak Akses File & Keamanan Akun Database
- **Folder Uploads:** Pastikan folder `uploads/produk/` dan `uploads/bukti/` memiliki hak akses tulis yang cukup bagi web server (`chmod 755` atau `chmod 775`).
- **Akun Database Produksi:** Buat user MySQL khusus dengan hak akses terbatas pada database terkait (`SELECT, INSERT, UPDATE, DELETE, CREATE TEMPORARY TABLES, EXECUTE, TRIGGER`), hindari menggunakan user `root` tanpa sandi di server produksi.

---

## Struktur Direktori

```text
tb_agung_jaya/
├── config/
│   ├── db.php                     ← Konfigurasi PDO singleton, konstanta, & Midtrans
│   └── env.php                    ← Parser environment (.env loader)
│
├── includes/
│   ├── header.php                 ← Navbar publik & navigasi akun
│   ├── footer.php                 ← Footer toko & floating WhatsApp
│   ├── functions.php              ← Helper sistem (CSRF, Rupiah, Flash, Upload, Ongkir)
│   ├── validation.php             ← Validator regex (Telepon, NIK, Angka, Kode Pos)
│   └── image_db_helper.php        ← Helper kompresi dan serving foto dari DB
│
├── auth/
│   ├── login.php                  ← Login pelanggan (Bcrypt + CSRF)
│   ├── register.php               ← Registrasi pelanggan baru
│   ├── logout.php                 ← Pembersihan sesi
│   ├── lupa-password.php          ← Pengajuan reset password (token random)
│   └── reset-password.php         ← Form ubah sandi ber-token kadaluarsa
│
├── admin/
│   ├── index.php                  ← Dashboard metrik omset & grafik Chart.js
│   ├── produk.php                 ← CRUD produk, spesifikasi JSON, & stok
│   ├── kategori.php               ← CRUD kategori material
│   ├── supplier.php               ← Manajemen supplier & relasi produk
│   ├── barang-masuk.php           ← Purchase Order (PO) & penerimaan stok otomatis
│   ├── barang-keluar.php          ← Monitoring penjualan & pengeluaran manual
│   ├── laporan-stok.php           ← Buku mutasi stok (Awal + Masuk - Keluar +/- Koreksi = Akhir)
│   ├── pesanan.php                ← Pemrosesan order, verifikasi transfer, & cetak invoice
│   ├── refund.php                 ← Manajemen pengajuan dan status refund
│   ├── karyawan.php               ← Manajemen SDM (Khusus Superadmin)
│   ├── mutasi-gaji.php            ← Input penggajian, tunjangan, kasbon (Khusus Superadmin)
│   ├── laporan-gaji.php           ← Rekap gaji, ekspor CSV, & cetak slip gaji (Khusus Superadmin)
│   ├── pelanggan.php              ← CRM pelanggan & riwayat belanja
│   ├── laporan.php                ← Laporan penjualan periodik (Harian/Mingguan/Bulanan)
│   ├── login.php                  ← Login administrator
│   ├── logout.php                 ← Logout administrator
│   └── includes/
│       └── sidebar.php            ← Sidebar navigasi dengan proteksi RBAC superadmin
│
├── api/
│   ├── keranjang.php              ← REST API keranjang belanja (AJAX)
│   └── midtrans.php               ← Webhook notifikasi status transaksi Midtrans
│
├── error/
│   ├── 403.html                   ← Halaman statis 403 Akses Ditolak
│   ├── 404.html                   ← Halaman statis 404 Tidak Ditemukan
│   └── 500.html                   ← Halaman statis 500 Kendala Sistem
│
├── assets/
│   ├── css/style.css              ← Stylesheet kustom tema TB Agung Jaya
│   └── js/main.js                 ← JavaScript DOM, AJAX cart, & validasi regex
│
├── database/
│   ├── jaya_material_june.sql     ← Skema utama database, trigger, & SP awal
│   ├── migration_update.sql       ← Migrasi tracking pesanan & refund
│   ├── migration_penggajian.sql   ← Migrasi modul karyawan & mutasi gaji
│   └── create_media_files.sql     ← Migrasi tabel media BLOB foto
│
├── uploads/
│   ├── produk/                    ← Folder fisik upload produk
│   └── bukti/                     ← Folder fisik upload bukti transfer
│
├── .env.example                   ← Template variabel lingkungan (Aman di Git)
├── .gitignore                     ← Daftar file yang diabaikan Git (.env, *.bak, *.log)
├── .htaccess                      ← Konfigurasi Apache, proteksi file, & ErrorDocument
├── index.php                      ← Beranda toko
├── katalog.php                    ← Katalog produk dengan filter, pencarian, & paginasi
├── produk.php                     ← Detail produk, spesifikasi, & galeri foto
├── keranjang.php                  ← Keranjang belanja pelanggan
├── checkout.php                   ← Checkout peta Leaflet OSM & rute OSRM
├── pembayaran.php                 ← Pembayaran Midtrans Snap & transfer manual
├── pesanan.php                    ← Riwayat pesanan & stepper pelacakan
├── kalkulator.php                 ← Estimasi kebutuhan bata, plester, keramik, cat
├── profil.php                     ← Profil pelanggan & ubah kata sandi
├── image.php                      ← Serving gambar dinamis dari basis data
└── README.md                      ← Dokumentasi resmi proyek
```

---

## Fitur Unggulan Proyek

1. **Keamanan Kredensial & Lingkungan:**
   - Isolasi kredensial basis data dan API keys menggunakan `.env` parser (`config/env.php`).
   - Proteksi CSRF Token pada seluruh request mutasi data (`POST`).
   - Prepared Statements PDO secara penuh untuk menangkal serangan SQL Injection.
   - Enkripsi password menggunakan `password_hash()` (Bcrypt).
   - Pencegahan akses langsung file sensitif (`.sql`, `.log`, `.env`, `.git`) via `.htaccess`.
2. **Kalkulator Kebutuhan Material Konstruksi:**
   - Perhitungan volume kebutuhan bata merah, semen, pasir, keramik lantai, dan cat dinding dengan perhitungan faktor cadangan material (*waste factor*) 10%.
3. **Peta Interaktif & Perhitungan Rute Otomatis:**
   - Integrasi peta OpenStreetMap via Leaflet.js, pencarian alamat via Nominatim API, serta penentuan jarak rute jalan menggunakan OSRM API dengan algoritma *Haversine* sebagai *fallback*.
4. **Audit Mutasi Stok (Stock Ledger):**
   - Pelacakan alur fisik barang secara transparan: *Stok Awal + Masuk Supplier - Keluar Penjualan +/- Koreksi = Stok Akhir*.
5. **Manajemen Penggajian & HR (SDM):**
   - Modul khusus Superadmin untuk pencatatan tunjangan, bonus lembur, potongan, kasbon cicilan, serta cetak slip gaji karyawan berbasis CSS cetak (`@media print`).
