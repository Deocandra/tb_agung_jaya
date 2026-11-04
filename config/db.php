<?php
date_default_timezone_set('Asia/Jakarta');

// ---- Memuat Konfigurasi Lingkungan (.env) ----
require_once __DIR__ . '/env.php';
loadEnv(dirname(__DIR__) . '/.env');

// ---- Pengaturan Database ----
define('DB_HOST',    env('DB_HOST', 'localhost'));
define('DB_USER',    env('DB_USER', 'root'));          // Ganti melalui file .env
define('DB_PASS',    env('DB_PASS', ''));              // Ganti melalui file .env
define('DB_NAME',    env('DB_NAME', 'jaya_material_v5'));
define('DB_CHARSET', env('DB_CHARSET', 'utf8mb4'));

// ---- Pengaturan Aplikasi ----
// APP_URL terdeteksi otomatis — bekerja di Windows (XAMPP/WAMP) maupun Linux.
// Tidak perlu diubah manual saat pindah folder atau rename project.
(function() {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host     = $_SERVER['HTTP_HOST'] ?? 'localhost';

    // ── Langkah 1: Normalisasi semua path ke forward slash (WAJIB untuk Windows) ──
    // __DIR__ di Windows = C:\xampp\htdocs\... harus diubah ke C:/xampp/htdocs/...
    $docRoot = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    // dirname(__DIR__) = naik 1 level dari /config/ ke root project
    $projDir = rtrim(str_replace('\\', '/', dirname(__DIR__)), '/');

    // ── Langkah 2: Hapus DOCUMENT_ROOT dari path project ────────────────────────
    // str_ireplace = case-insensitive agar cocok di Windows (C:\Xampp vs C:\xampp)
    $subPath = str_ireplace($docRoot, '', $projDir);

    // ── Langkah 3: Validasi — jika subPath masih mengandung drive letter Windows ─
    // Berarti DOCUMENT_ROOT tidak cocok (beda case/separator) → fallback sederhana
    if (empty($subPath) || strpos($subPath, ':') !== false) {
        // Gunakan nama folder project langsung dari path filesystem
        // dirname(__DIR__) = C:/xampp/htdocs/jaya-material-kel → basename = jaya-material-kel
        $subPath = '/' . basename($projDir);
    }

    $subPath = '/' . ltrim($subPath, '/');
    define('APP_URL', rtrim($protocol . '://' . $host . $subPath, '/'));
})();
define('APP_NAME',    'TB Agung Jaya');
define('APP_VERSION', '1.0.0');

// ---- Koordinat & Alamat Toko ----
// Peta menggunakan Leaflet.js + OpenStreetMap (GRATIS, TANPA API KEY)
// Cara cari koordinat toko: buka openstreetmap.org → klik kanan → salin lat & lng
define('TOKO_LAT',  -7.1663);    // Latitude toko Anda
define('TOKO_LNG',  112.7607);   // Longitude toko Anda
define('TOKO_ALAMAT', 'Jl. Raya Bangkalan No. 1, Bangkalan, Madura 69111');

// ---- Pengaturan Midtrans Payment Gateway ----
$midtransIsProd = filter_var(env('MIDTRANS_IS_PROD', false), FILTER_VALIDATE_BOOLEAN);
define('MIDTRANS_IS_PROD',     $midtransIsProd);

// Key dibaca aman dari file .env (tidak ditulis langsung di source code)
define('MIDTRANS_SERVER_KEY', env('MIDTRANS_SERVER_KEY', ''));
define('MIDTRANS_CLIENT_KEY', env('MIDTRANS_CLIENT_KEY', ''));

// endpoint SNAP API
define('MIDTRANS_API_URL', MIDTRANS_IS_PROD
    ? 'https://app.midtrans.com/snap/v1/transactions'
    : 'https://app.sandbox.midtrans.com/snap/v1/transactions');

// SNAP JS (frontend)
define('MIDTRANS_SNAP_URL', MIDTRANS_IS_PROD
    ? 'https://app.midtrans.com/snap/snap.js'
    : 'https://app.sandbox.midtrans.com/snap/snap.js');

// ---- Info Transfer Manual ----
define('TRANSFER_BANK',    env('TRANSFER_BANK', 'BCA'));
define('TRANSFER_NO_REK',  env('TRANSFER_NO_REK', '1987081122'));
define('TRANSFER_ATASNAMA',env('TRANSFER_ATASNAMA', 'TB Agung Jaya'));

// ---- Harga Ongkir per KM ----
define('ONGKIR_PER_KM',    3500);   // Rp 3.500/km
define('ONGKIR_MINIMUM',   15000);  // Minimal ongkir
define('ONGKIR_GRATIS_KM', 5);      // Gratis ongkir jika jarak <= 5 km

// ---- WhatsApp CS & Kontak ----
define('WA_NUMBER', env('WA_NUMBER', '6281234567890'));  // Format internasional (tanpa +)
define('APP_PHONE', env('APP_PHONE', '0812-3456-7890'));  // Format telepon toko / CS

// ---- Upload ----
define('UPLOAD_DIR', __DIR__ . '/../uploads/');
define('UPLOAD_URL', APP_URL . '/uploads/');

function getDB(): PDO {
    static $pdo = null;  // Singleton: satu koneksi per request

    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            DB_HOST, DB_NAME, DB_CHARSET
        );
        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // PENTING: harus TRUE agar CALL stored procedure + OUT parameter berjalan
            // dengan benar di semua versi MySQL/MariaDB driver (XAMPP, WAMP, dll)
            PDO::ATTR_EMULATE_PREPARES   => true,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+07:00'",
        ];
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
            $pdo->exec("SET time_zone = '+07:00'");
        } catch (PDOException $e) {
            // Jangan tampilkan error DB di production
            error_log('DB Connection Error: ' . $e->getMessage());
            die(json_encode(['error' => 'Koneksi database gagal. Hubungi administrator.']));
        }
    }
    return $pdo;
}

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly', 1);   // Cegah akses JS ke cookie
    ini_set('session.use_strict_mode', 1);   // Cegah session fixation
    session_start();
}
