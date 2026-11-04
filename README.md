# TB Agung Jaya — E-Commerce Bahan Bangunan

Proyek website e-commerce bahan bangunan menggunakan PHP Native dan MySQL dengan integrasi pembayaran Midtrans Snap.

## Panduan Instalasi & Menjalankan Proyek

1. **Persiapan Server Lokal:**
   - Gunakan Laragon atau XAMPP dengan PHP versi 8.0 ke atas dan MySQL/MariaDB.
   - Letakkan folder proyek di dalam web root (misal `d:/laragon/www/tb_agung_jaya` atau `c:/xampp/htdocs/tb_agung_jaya`).

2. **Pengaturan Database:**
   - Buat database baru di phpMyAdmin/MySQL dengan nama `jaya_material_v5`.
   - Import file database dari folder `database/` (misalnya `database/jaya_material_june.sql`).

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

## Struktur Folder

```text
tb_agung_jaya/
│
├── config/
│   ├── db.php              ← Konfigurasi database & payment gateway
│   └── env.php             ← Helper pembaca environment (.env)
│
├── includes/
│   ├── header.php          ← Navbar + topbar
│   ├── footer.php          ← Footer + floating WA
│   └── functions.php       ← Semua helper function
│
├── auth/
│   ├── login.php           ← Halaman login pelanggan
│   ├── register.php        ← Halaman registrasi
│   └── logout.php          ← Proses logout
│
├── admin/
│   ├── index.php           ← Dashboard admin
│   ├── produk.php          ← CRUD produk + manajemen stok
│   ├── kategori.php        ← CRUD kategori
│   ├── pesanan.php         ← Manajemen pesanan & verifikasi
│   ├── pelanggan.php       ← CRM pelanggan
│   ├── laporan.php         ← Laporan penjualan + grafik + ekspor
│   ├── login.php           ← Login admin
│   ├── logout.php          ← Logout admin
│   └── includes/
│       └── sidebar.php     ← Sidebar navigasi admin
│
├── api/
│   ├── keranjang.php       ← REST API keranjang (AJAX)
│   └── midtrans.php        ← Webhook notifikasi Midtrans
│
├── assets/
│   ├── css/style.css       ← Stylesheet utama
│   └── js/main.js          ← JavaScript utama
│
├── database/
│   └── jaya_material_june.sql ← Schema DB + Trigger + SP + data awal
│
├── uploads/
│   ├── produk/             ← Gambar produk aktif
│   └── bukti/              ← Bukti transfer
│
├── .env.example            ← Template environment aman untuk GitHub
├── .gitignore              ← Pengabaian file sensitif & cache
├── index.php               ← Beranda toko
├── katalog.php             ← Halaman katalog + filter
├── produk.php              ← Detail produk + galeri
├── keranjang.php           ← Keranjang belanja
├── checkout.php            ← Checkout + estimasi ongkir
├── pembayaran.php          ← Bayar via Midtrans / Transfer
├── pesanan.php             ← Riwayat & tracking pesanan
├── kalkulator.php          ← Kalkulator kebutuhan material
├── profil.php              ← Profil & pengaturan akun
├── .htaccess               ← Konfigurasi Apache & rewrite image
└── README.md               ← Dokumen panduan ini
```

---

### Fitur Utama

#### Database
- **Trigger**: Pengurangan stok otomatis saat pesanan dibuat, dan pengembalian stok saat pesanan dibatalkan.
- **Stored Procedure**: Proses checkout atomik (`sp_buat_pesanan`) dan laporan penjualan periodik.

#### Frontend (Pelanggan)
- Registrasi, Login, dan Logout dengan session aman.
- Beranda: Banner hero, kategori pilihan, produk unggulan, dan testimoni.
- Katalog: Filter kategori, pencarian produk, pengurutan harga/nama, serta paginasi.
- Detail Produk: Galeri foto, spesifikasi teknis (JSON), dan stok real-time.
- Keranjang Belanja: Tambah, ubah jumlah, hapus item (AJAX).
- Checkout: Integrasi peta Leaflet & estimasi ongkir otomatis.
- Pembayaran: Midtrans Snap (QRIS, GoPay, VA, Kartu Kredit) serta transfer bank manual dengan bukti upload.
- Riwayat Pesanan: Status pesanan dengan stepper visual.
- Kalkulator Material: Perhitungan kebutuhan dinding bata, lantai keramik, dan cat.

#### Backend (Admin)
- Dashboard ringkasan pesanan & penjualan.
- Manajemen produk (CRUD) + upload foto.
- Manajemen stok barang masuk & barang keluar.
- Manajemen kategori, pelanggan, dan karyawan.
- Verifikasi pembayaran & penanganan refund.
- Laporan penjualan harian & bulanan serta grafik interaktif.
- Webhook Midtrans untuk pembaruan status pembayaran otomatis.
