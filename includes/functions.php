<?php

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/image_db_helper.php';
require_once __DIR__ . '/validation.php';

// ---- Autentikasi --------------------------------------------------------

/**
 * Cek apakah pengguna (pelanggan) sudah login
 */
function cekLogin(): bool {
    return isset($_SESSION['pengguna_id']) && !empty($_SESSION['pengguna_id']);
}

/**
 * Paksa redirect ke halaman login jika belum login
 */
function requireLogin(string $redirect = '/auth/login.php'): void {
    if (!cekLogin()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
        header('Location: ' . APP_URL . $redirect);
        exit;
    }
}

/**
 * Cek apakah admin sudah login
 */
function cekAdminLogin(): bool {
    return isset($_SESSION['admin_id']) && !empty($_SESSION['admin_id']);
}

/**
 * Paksa redirect ke login admin jika belum login
 */
function requireAdminLogin(): void {
    if (!cekAdminLogin()) {
        header('Location: ' . APP_URL . '/admin/login.php');
        exit;
    }
}

/**
 * Paksa role superadmin, redirect atau 403 jika bukan
 */
function requireSuperadmin(): void {
    requireAdminLogin();
    if (($_SESSION['admin_role'] ?? '') !== 'superadmin') {
        http_response_code(403);
        redirectDenganPesan(APP_URL . '/admin/index.php', 'error', 'Akses ditolak. Halaman ini hanya untuk Superadmin.');
    }
}

/**
 * Ambil data pengguna yang sedang login
 */
function getPengguna(): ?array {
    if (!cekLogin()) return null;
    $db  = getDB();
    $stmt = $db->prepare('SELECT * FROM pengguna WHERE id = ? AND aktif = 1');
    $stmt->execute([$_SESSION['pengguna_id']]);
    return $stmt->fetch() ?: null;
}

// ---- Keamanan -----------------------------------------------------------

/**
 * Bersihkan input dari karakter berbahaya (XSS prevention)
 */
function bersihkan(string $input): string {
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

/**
 * Validasi token CSRF
 */
function generateCSRF(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validasiCSRF(string $token): bool {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

// ---- Format & Utilitas --------------------------------------------------

/**
 * Format angka ke format rupiah
 * Contoh: formatRupiah(65000) => "Rp 65.000"
 */
function formatRupiah(float $nominal): string {
    return 'Rp ' . number_format($nominal, 0, ',', '.');
}

/**
 * Format tanggal ke Bahasa Indonesia
 */
function formatTanggal(string $tanggal, bool $tampilJam = false): string {
    $bulan = ['','Januari','Februari','Maret','April','Mei','Juni',
              'Juli','Agustus','September','Oktober','November','Desember'];
    $ts    = strtotime($tanggal);
    $hari  = date('j', $ts);
    $bln   = $bulan[(int)date('n', $ts)];
    $tahun = date('Y', $ts);
    $hasil = "$hari $bln $tahun";
    if ($tampilJam) $hasil .= ' ' . date('H:i', $ts);
    return $hasil;
}

/**
 * Buat slug dari teks (untuk URL ramah mesin pencari)
 * Contoh: "Semen Holcim 40kg" => "semen-holcim-40kg"
 */
function buatSlug(string $teks): string {
    $teks = mb_strtolower($teks, 'UTF-8');
    $teks = preg_replace('/[^a-z0-9\s-]/', '', $teks);
    $teks = preg_replace('/[\s-]+/', '-', trim($teks));
    return $teks;
}

/**
 * Redirect dengan pesan flash (toast notification)
 */
function redirectDenganPesan(string $url, string $tipe, string $pesan): void {
    $_SESSION['flash'] = ['tipe' => $tipe, 'pesan' => $pesan];
    header('Location: ' . $url);
    exit;
}

/**
 * Tampilkan pesan flash jika ada (panggil di header)
 */
function tampilkanFlash(): string {
    if (!isset($_SESSION['flash'])) return '';
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    $kelas = match($flash['tipe']) {
        'sukses'  => 'alert-success',
        'error'   => 'alert-danger',
        'warning' => 'alert-warning',
        default   => 'alert-info',
    };
    return sprintf(
        '<div class="alert %s alert-dismissible fade show flash-msg" role="alert">
            <i class="fas fa-%s me-2"></i>%s
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>',
        $kelas,
        $flash['tipe'] === 'sukses' ? 'check-circle' : 'exclamation-circle',
        bersihkan($flash['pesan'])
    );
}

// ---- Keranjang ----------------------------------------------------------

/**
 * Hitung jumlah item di keranjang pengguna yang login
 */
function jumlahKeranjang(): int {
    if (!cekLogin()) return 0;
    $db   = getDB();
    $stmt = $db->prepare('SELECT COALESCE(SUM(jumlah),0) FROM keranjang WHERE pengguna_id = ?');
    $stmt->execute([$_SESSION['pengguna_id']]);
    return (int)$stmt->fetchColumn();
}

// ---- Produk -------------------------------------------------------------

/**
 * Ambil semua kategori aktif
 */
function getKategori(): array {
    return getDB()
        ->query('SELECT * FROM kategori WHERE aktif = 1 ORDER BY urutan')
        ->fetchAll();
}

/**
 * Ambil produk unggulan untuk beranda
 */
function getProdukUnggulan(int $limit = 8): array {
    $stmt = getDB()->prepare(
        'SELECT p.*, k.nama AS kategori_nama 
         FROM produk p 
         JOIN kategori k ON k.id = p.kategori_id
         WHERE p.status = "aktif" AND p.ditampilkan = 1
         ORDER BY p.terjual DESC, p.created_at DESC
         LIMIT ?'
    );
    $stmt->bindValue(1, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

// ---- Ongkir -------------------------------------------------------------

/**
 * Hitung ongkos kirim berdasarkan jarak (km)
 * Logika: gratis jika <= ONGKIR_GRATIS_KM, minimal ONGKIR_MINIMUM
 */
function hitungOngkir(float $jarakKm): float {
    if ($jarakKm <= ONGKIR_GRATIS_KM) return 0;
    $ongkir = round($jarakKm * ONGKIR_PER_KM);
    return max($ongkir, ONGKIR_MINIMUM);
}

// ---- Badge Status -------------------------------------------------------

function badgeStatusPesanan(?string $status): string {
    $map = [
        'menunggu'   => ['warning',  'Menunggu'],
        'diproses'   => ['info',     'Diproses'],
        'dikirim'    => ['primary',  'Dikirim'],
        'selesai'    => ['success',  'Selesai'],
        'dibatalkan' => ['danger',   'Dibatalkan'],
    ];

    $status = $status ?? 'menunggu'; // default kalau NULL

    [$kelas, $teks] = $map[$status] ?? ['secondary', $status];

    return "<span class=\"badge bg-{$kelas}\">{$teks}</span>";
}

function badgeStatusBayar(?string $status): string {
    $map = [
        'pending' => ['warning', 'Menunggu Pembayaran'],
        'lunas'   => ['success', 'Lunas'],
        'gagal'   => ['danger',  'Gagal'],
        'refund'  => ['info',    'Refund'],
    ];
    $status = $status ?? 'pending';
    [$kelas, $teks] = $map[$status] ?? ['secondary', $status];
    return "<span class=\"badge bg-{$kelas}\">{$teks}</span>";
}

// ---- Upload File --------------------------------------------------------

/**
 * Upload gambar ke DATABASE (tabel media_files) menggunakan GD + kompresi.
 * Menggantikan move_uploaded_file() ke folder fisik.
 * Kompatibel dengan kode lama: menerima $_FILES element, mengembalikan path relatif.
 *
 * @param array  $file      Elemen $_FILES (mis. $_FILES['gambar_utama'])
 * @param string $subfolder 'produk' atau 'bukti'
 * @return string|false     Path relatif (mis. 'produk/img_xxx.jpg') atau false jika gagal
 */
function uploadGambar(array $file, string $subfolder = 'produk'): string|false
{
    $db = getDB();
    return uploadImageToDatabase($db, $file, $subfolder, 800, 75);
}
