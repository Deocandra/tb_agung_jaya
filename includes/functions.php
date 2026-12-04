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

// ---- Keranjang & Pengaturan SOP -----------------------------------------

/**
 * Ambil seluruh pengaturan dari tabel `pengaturan` (di-cache per request)
 */
function getPengaturanAll(): array {
    static $cache = null;
    if ($cache !== null) return $cache;
    $cache = [];
    try {
        $rows = getDB()->query('SELECT kunci, nilai FROM pengaturan')->fetchAll();
        foreach ($rows as $r) {
            $cache[$r['kunci']] = $r['nilai'];
        }
    } catch (Throwable $e) {
        $cache = [];
    }
    return $cache;
}

/**
 * Ambil satu nilai pengaturan dengan nilai default yang aman
 */
function getPengaturan(string $kunci, mixed $default = null): mixed {
    $all = getPengaturanAll();
    if (!array_key_exists($kunci, $all) || $all[$kunci] === null || $all[$kunci] === '') {
        return $default;
    }
    return $all[$kunci];
}

/**
 * Ambang subtotal untuk mendapatkan gratis ongkir layanan antar.
 */
function getMinOrderPengiriman(): float {
    $val = (float)getPengaturan('gratis_ongkir_minimum', 300000);
    return $val > 0 ? $val : 300000;
}

/**
 * Konfigurasi ongkos kirim dinamis (fallback ke konstanta config/db.php)
 */
function getOngkirConfig(): array {
    return [
        'per_km'    => (float)getPengaturan('ongkir_per_km', ONGKIR_PER_KM),
        'minimum'   => (float)getPengaturan('ongkir_minimum', ONGKIR_MINIMUM),
        'gratis_km' => (float)getPengaturan('ongkir_gratis_km', ONGKIR_GRATIS_KM),
        'cutoff'    => (string)getPengaturan('jam_cutoff_kirim', '14:00'),
    ];
}

/**
 * Cek apakah kolom tertentu sudah ada di tabel (untuk kompatibilitas migrasi)
 */
function tabelPunyaKolom(PDO $db, string $tabel, string $kolom): bool {
    static $cache = [];
    $key = $tabel . '.' . $kolom;
    if (array_key_exists($key, $cache)) return $cache[$key];
    try {
        $stmt = $db->prepare("SHOW COLUMNS FROM `{$tabel}` LIKE ?");
        $stmt->execute([$kolom]);
        $cache[$key] = (bool)$stmt->fetch();
    } catch (Throwable $e) {
        $cache[$key] = false;
    }
    return $cache[$key];
}

/**
 * Ambil isi keranjang tamu dari session [produk_id => jumlah]
 */
function getGuestCart(): array {
    if (!isset($_SESSION['guest_cart']) || !is_array($_SESSION['guest_cart'])) {
        return [];
    }
    $clean = [];
    foreach ($_SESSION['guest_cart'] as $pid => $qty) {
        $pid = (int)$pid;
        $qty = (int)$qty;
        if ($pid > 0 && $qty > 0) {
            $clean[$pid] = $qty;
        }
    }
    return $clean;
}

/**
 * Ambil ringkasan keranjang lengkap (mendukung user login maupun tamu tanpa login)
 */
function getKeranjangSummary(?PDO $db = null): array {
    $db = $db ?? getDB();
    $items = [];
    $qtyMap = [];
    $subtotal = 0.0;
    $totalBerat = 0.0;
    $totalBarang = 0;

    if (cekLogin()) {
        $stmt = $db->prepare(
            'SELECT k.produk_id, k.jumlah, k.created_at,
                    p.nama, p.harga, p.stok, p.satuan, p.berat_kg, p.gambar_utama, p.status, p.slug
             FROM keranjang k
             JOIN produk p ON p.id = k.produk_id
             WHERE k.pengguna_id = ?
             ORDER BY k.created_at DESC'
        );
        $stmt->execute([$_SESSION['pengguna_id']]);
        $items = $stmt->fetchAll();
    } else {
        $guestCart = getGuestCart();
        if (!empty($guestCart)) {
            $ids = array_keys($guestCart);
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $db->prepare(
                "SELECT id AS produk_id, nama, harga, stok, satuan, berat_kg, gambar_utama, status, slug
                 FROM produk
                 WHERE id IN ($placeholders) AND status != 'nonaktif'"
            );
            $stmt->execute($ids);
            $rowsById = [];
            foreach ($stmt->fetchAll() as $r) {
                $rowsById[(int)$r['produk_id']] = $r;
            }
            // Pertahankan urutan terbaru (reverse keys)
            foreach (array_reverse($ids, true) as $pid) {
                if (isset($rowsById[$pid])) {
                    $row = $rowsById[$pid];
                    $qty = min((int)$guestCart[$pid], max(1, (int)$row['stok']));
                    $row['jumlah'] = $qty;
                    $items[] = $row;
                }
            }
        }
    }

    foreach ($items as $it) {
        $pid = (int)$it['produk_id'];
        $qty = (int)$it['jumlah'];
        $qtyMap[$pid] = $qty;
        $totalBarang += $qty;
        $subtotal    += $qty * (float)$it['harga'];
        $totalBerat  += $qty * (float)($it['berat_kg'] ?? 0);
    }

    return [
        'items'        => $items,
        'qty_map'      => $qtyMap,
        'total_jenis'  => count($items),
        'total_barang' => $totalBarang,
        'subtotal'     => $subtotal,
        'total_berat'  => $totalBerat,
    ];
}

/**
 * Gabungkan keranjang tamu (session) ke keranjang akun setelah login/daftar
 */
function sinkronkanKeranjangGuestKeDB(PDO $db, int $userId): void {
    $guestCart = getGuestCart();
    if (empty($guestCart)) return;

    foreach ($guestCart as $produkId => $qty) {
        $stmtP = $db->prepare('SELECT stok, status FROM produk WHERE id = ? AND status = "aktif"');
        $stmtP->execute([$produkId]);
        $prod = $stmtP->fetch();
        if (!$prod || (int)$prod['stok'] <= 0) continue;

        $cek = $db->prepare('SELECT jumlah FROM keranjang WHERE pengguna_id = ? AND produk_id = ?');
        $cek->execute([$userId, $produkId]);
        $existing = (int)($cek->fetchColumn() ?: 0);

        $target = min((int)$prod['stok'], $existing + $qty);
        if ($target <= 0) continue;

        if ($existing > 0) {
            $db->prepare('UPDATE keranjang SET jumlah = ? WHERE pengguna_id = ? AND produk_id = ?')
               ->execute([$target, $userId, $produkId]);
        } else {
            $db->prepare('INSERT INTO keranjang (pengguna_id, produk_id, jumlah) VALUES (?, ?, ?)')
               ->execute([$userId, $produkId, $target]);
        }
    }
    unset($_SESSION['guest_cart']);
}

/**
 * Simpan akses pesanan tamu di session browser saat ini
 */
function simpanAksesPesananGuest(int $pesananId, string $token): void {
    if (!isset($_SESSION['guest_orders']) || !is_array($_SESSION['guest_orders'])) {
        $_SESSION['guest_orders'] = [];
    }
    $_SESSION['guest_orders'][$pesananId] = $token;
}

/**
 * Cek apakah user saat ini berhak mengakses detail/pembayaran pesanan tertentu
 */
function bolehAksesPesanan(array $pesanan, ?string $tokenInput = null): bool {
    if (cekLogin() && !empty($pesanan['pengguna_id']) && (int)$pesanan['pengguna_id'] === (int)$_SESSION['pengguna_id']) {
        return true;
    }
    $pid = (int)$pesanan['id'];
    $tokenDb = (string)($pesanan['guest_token'] ?? '');
    if ($tokenInput !== null && $tokenInput !== '' && $tokenDb !== '' && hash_equals($tokenDb, $tokenInput)) {
        simpanAksesPesananGuest($pid, $tokenDb);
        return true;
    }
    if (!empty($_SESSION['guest_orders'][$pid])) {
        if ($tokenDb === '' || hash_equals($tokenDb, (string)$_SESSION['guest_orders'][$pid])) {
            return true;
        }
    }
    return false;
}

/**
 * Hitung jumlah total barang (unit/qty) di keranjang (login maupun tamu)
 */
function jumlahKeranjang(): int {
    $summary = getKeranjangSummary();
    return (int)$summary['total_barang'];
}

/**
 * Render kontrol tambah/kurang/ketik jumlah produk pada kartu produk
 * (Saat qty = 0 tampil tombol Tambah; saat qty > 0 tampil stepper [- | qty | +])
 */
function renderKartuAksiKeranjang(array $produk, int $qtyInCart = 0): string {
    $pid  = (int)$produk['id'];
    $stok = (int)$produk['stok'];
    if (($produk['status'] ?? '') === 'habis' || $stok <= 0) {
        return '<button class="btn btn-secondary btn-add" disabled>Stok Habis</button>';
    }

    $showAdd     = $qtyInCart <= 0 ? 'block' : 'none';
    $showStepper = $qtyInCart > 0 ? 'flex' : 'none';
    $valInput    = max(1, $qtyInCart);

    return sprintf(
        '<div class="card-cart-action mt-2" id="card-cart-action-%1$d" data-produk-id="%1$d" data-stok="%2$d">
            <button type="button" class="btn btn-warning btn-add" id="btn-add-%1$d"
                    style="display:%3$s"
                    onclick="tambahKeranjang(%1$d, this)">
                <i class="fas fa-cart-plus me-1"></i> Tambah
            </button>
            <div class="card-qty-stepper" id="card-stepper-%1$d" style="display:%4$s">
                <button type="button" class="stepper-btn stepper-minus" title="Kurangi jumlah"
                        onclick="ubahQtyKartu(%1$d, -1)">&minus;</button>
                <input type="number" class="stepper-input" id="card-qty-%1$d"
                       value="%5$d" min="0" max="%2$d" data-last-qty="%6$d"
                       aria-label="Jumlah pesanan"
                       onkeydown="if(event.key===\'Enter\'){event.preventDefault();this.blur();}"
                       onchange="setQtyKartu(%1$d, this.value, this)">
                <button type="button" class="stepper-btn stepper-plus" title="Tambah jumlah"
                        onclick="ubahQtyKartu(%1$d, 1)">+</button>
            </div>
        </div>',
        $pid,
        $stok,
        $showAdd,
        $showStepper,
        $valInput,
        $qtyInCart
    );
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

// ---- Ongkir & Estimasi Pengiriman ---------------------------------------

/**
 * Ongkir gratis jika ambang subtotal terpenuhi; selain itu dihitung berdasarkan jarak.
 */
function hitungOngkir(float $jarakKm, string $metode = 'kirim', float $subtotal = 0): float {
    if ($metode === 'ambil' || $subtotal >= getMinOrderPengiriman()) return 0;
    $cfg = getOngkirConfig();
    $ongkir = round($jarakKm * $cfg['per_km']);
    return max($ongkir, $cfg['minimum']);
}

/**
 * Hitung estimasi waktu tunggu pemesanan & pengiriman sesuai SOP toko
 */
function hitungEstimasiPengiriman(float $jarakKm = 0, string $metode = 'kirim', float $totalBeratKg = 0): array {
    $cfg    = getOngkirConfig();
    $cutoff = $cfg['cutoff'] ?: '14:00';
    $jamSkr = date('H:i');
    $hari   = (int)date('N'); // 1=Senin ... 7=Minggu
    $lewatCutoff = ($hari === 7 || $jamSkr >= $cutoff || $jamSkr < '07:00');

    if ($metode === 'ambil') {
        $ringkas = (string)getPengaturan('estimasi_siap_ambil', '1 - 2 jam setelah pembayaran terverifikasi');
        $detail  = $hari === 7
            ? 'Toko tutup hari Minggu. Barang dapat diambil pada hari Senin mulai pukul 07.00 WIB.'
            : 'Ambil langsung di toko (' . TOKO_ALAMAT . ') pada jam operasional Senin–Sabtu 07.00–17.00 WIB.';
        return [
            'ringkas'         => $ringkas,
            'detail'          => $detail,
            'cutoff_jam'      => $cutoff,
            'is_after_cutoff' => $lewatCutoff,
        ];
    }

    if ($jarakKm <= $cfg['gratis_km']) {
        $ringkas = (string)getPengaturan('estimasi_kirim_dekat', '2 - 4 jam (Same-Day jika lunas < 14.00 WIB)');
    } elseif ($jarakKm <= 15) {
        $ringkas = (string)getPengaturan('estimasi_kirim_sedang', '3 - 6 jam (Same-Day / maksimal H+1)');
    } else {
        $ringkas = (string)getPengaturan('estimasi_kirim_jauh', '1 - 2 hari kerja (penjadwalan armada)');
    }

    $catatanWaktu = $lewatCutoff
        ? "Karena pesanan dibuat di luar jam batas pengiriman ({$cutoff} WIB) atau hari Minggu, pengiriman dijadwalkan pada hari kerja berikutnya pukul 08.00–12.00 WIB."
        : "Pembayaran terverifikasi sebelum pukul {$cutoff} WIB akan diproses & dikirim di hari yang sama (jam operasional 07.00–17.00 WIB).";

    if ($totalBeratKg >= 500) {
        $catatanWaktu .= ' Muatan berat (≥ 500 kg) membutuhkan tambahan waktu muat ±1 jam.';
    }

    return [
        'ringkas'         => $ringkas,
        'detail'          => $catatanWaktu,
        'cutoff_jam'      => $cutoff,
        'is_after_cutoff' => $lewatCutoff,
    ];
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
