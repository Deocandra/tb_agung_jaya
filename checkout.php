<?php

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$db       = getDB();
$pengguna = getPengguna(); // null jika pesan sebagai tamu (tanpa login)
$isGuest  = !$pengguna;

$summary     = getKeranjangSummary($db);
$items       = $summary['items'];
$subtotal    = $summary['subtotal'];
$totalBerat  = $summary['total_berat'];
$totalJenis  = $summary['total_jenis'];
$totalBarang = $summary['total_barang'];

if (empty($items)) {
    redirectDenganPesan(APP_URL . '/keranjang.php', 'warning', 'Keranjang Anda kosong.');
}

$minOrderKirim = getMinOrderPengiriman();
$ongkirCfg     = getOngkirConfig();
$memenuhiMinKirim = ($subtotal >= $minOrderKirim);
$kurangMinKirim   = max(0, $minOrderKirim - $subtotal);

$csrf = generateCSRF();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        redirectDenganPesan(APP_URL . '/checkout.php', 'error', 'Token keamanan tidak valid.');
    }

    $metodePengiriman = ($_POST['metode_pengiriman'] ?? 'kirim') === 'ambil' ? 'ambil' : 'kirim';
    $nama             = trim($_POST['nama_penerima']    ?? '');
    $telepon          = trim($_POST['telepon_penerima'] ?? '');
    $emailPenerima    = trim($_POST['email_penerima']   ?? ($pengguna['email'] ?? ''));
    $alamat           = trim($_POST['alamat']           ?? '');
    $kota             = trim($_POST['kota']             ?? '');
    $provinsi         = trim($_POST['provinsi']         ?? '');
    $lat              = (float)($_POST['lat']           ?? TOKO_LAT);
    $lng              = (float)($_POST['lng']           ?? TOKO_LNG);
    $jarakKm          = $metodePengiriman === 'ambil' ? 0.0 : max(0.0, (float)($_POST['jarak_km'] ?? 0));
    $ongkir           = hitungOngkir($jarakKm, $metodePengiriman, $subtotal);
    $metodeBayar      = $_POST['metode_bayar']          ?? '';
    $catatan          = trim($_POST['catatan']          ?? '');

    $err = [];

    // ---- Validasi Input ----
    $errNama = validasiRegex($nama, REGEX_NAMA, 'Nama Penerima');
    if ($errNama) $err[] = $errNama;

    $errTelepon = validasiRegex($telepon, REGEX_TELEPON, 'Nomor Telepon');
    if ($errTelepon) $err[] = $errTelepon;

    if ($emailPenerima !== '' && !filter_var($emailPenerima, FILTER_VALIDATE_EMAIL)) {
        $err[] = 'Format email tidak valid.';
    }

    if ($metodePengiriman === 'kirim') {
        if ($alamat === '') {
            $err[] = 'Alamat Pengiriman wajib diisi.';
        } elseif (!preg_match('/^[a-zA-Z0-9\s.,\-\/()]+$/', $alamat)) {
            $err[] = 'Alamat Pengiriman mengandung karakter yang tidak diizinkan.';
        }

        $errKota = validasiRegex($kota, REGEX_KOTA, 'Kota');
        if ($errKota) $err[] = $errKota;

        if ($provinsi !== '' && !preg_match(REGEX_KOTA, $provinsi)) {
            $err[] = 'Provinsi hanya boleh berisi huruf dan spasi.';
        }
    } else {
        $alamat   = 'Ambil di Toko — ' . TOKO_ALAMAT;
        $kota     = $kota !== '' ? $kota : 'Bangkalan';
        $provinsi = $provinsi !== '' ? $provinsi : 'Jawa Timur';
        $lat      = TOKO_LAT;
        $lng      = TOKO_LNG;
        $jarakKm  = 0.0;
        $ongkir   = 0.0;
    }

    if (!in_array($metodeBayar, ['midtrans', 'transfer'], true)) {
        $err[] = 'Pilih metode pembayaran.';
    }

    if (!empty($err)) {
        $_SESSION['checkout_error'] = $err;
        $_SESSION['checkout_input'] = [
            'metode_pengiriman' => $metodePengiriman,
            'nama_penerima'     => $nama,
            'telepon_penerima'  => $telepon,
            'email_penerima'    => $emailPenerima,
            'alamat'            => $alamat,
            'kota'              => $kota,
            'provinsi'          => $provinsi,
            'catatan'           => $catatan,
        ];
        header('Location: checkout.php');
        exit;
    }

    $guestToken   = $isGuest ? bin2hex(random_bytes(16)) : null;

    // ---- Simpan pesanan secara atomik via PDO Transaction ----
    try {
        $db->beginTransaction();

        $ids = array_map(fn($i) => (int)$i['produk_id'], $items);
        $ph  = implode(',', array_fill(0, count($ids), '?'));
        $stmtLock = $db->prepare(
            "SELECT id, nama, harga, stok, berat_kg, status
             FROM produk
             WHERE id IN ($ph)
             FOR UPDATE"
        );
        $stmtLock->execute($ids);
        $produkDb = [];
        foreach ($stmtLock->fetchAll() as $pRow) {
            $produkDb[(int)$pRow['id']] = $pRow;
        }

        $verifiedItems = [];
        $subtotalDb    = 0.0;
        $beratDb       = 0.0;
        foreach ($items as $it) {
            $pid = (int)$it['produk_id'];
            $qty = (int)$it['jumlah'];
            $p   = $produkDb[$pid] ?? null;
            if (!$p || $p['status'] !== 'aktif' || (int)$p['stok'] < $qty) {
                throw new RuntimeException('Stok produk "' . ($it['nama'] ?? 'Produk') . '" tidak mencukupi atau tidak aktif.');
            }
            $hrg = (float)$p['harga'];
            $sub = $hrg * $qty;
            $subtotalDb += $sub;
            $beratDb    += ((float)$p['berat_kg']) * $qty;
            $verifiedItems[] = [
                'produk_id' => $pid,
                'nama'      => $p['nama'],
                'harga'     => $hrg,
                'jumlah'    => $qty,
                'subtotal'  => $sub,
            ];
        }

        $ongkir      = hitungOngkir($jarakKm, $metodePengiriman, $subtotalDb);
        $total       = $subtotalDb + $ongkir;

        // Kode pesanan unik: INV-YYYYMMDD-NNNN
        $prefix = 'INV-' . date('Ymd') . '-';
        $stmtMax = $db->prepare("SELECT IFNULL(MAX(CAST(SUBSTRING_INDEX(kode_pesanan, '-', -1) AS UNSIGNED)), 0) + 1 FROM pesanan WHERE kode_pesanan LIKE ?");
        $stmtMax->execute([$prefix . '%']);
        $nextSeq = (int)$stmtMax->fetchColumn();
        $kodePesanan = $prefix . str_pad((string)$nextSeq, 4, '0', STR_PAD_LEFT);

        $punyaKolomGuest = tabelPunyaKolom($db, 'pesanan', 'is_guest');
        $penggunaIdInsert = $pengguna ? (int)$pengguna['id'] : null;

        if ($punyaKolomGuest) {
            $stmtIns = $db->prepare(
                "INSERT INTO pesanan (
                    kode_pesanan, pengguna_id, is_guest, guest_token,
                    nama_penerima, telepon_penerima, email_penerima,
                    alamat_pengiriman, metode_pengiriman, kota_pengiriman, provinsi_pengiriman,
                    lat_tujuan, lng_tujuan, jarak_km, ongkos_kirim, estimasi_kirim,
                    subtotal, total, metode_bayar, catatan, status_pesanan
                 ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'menunggu')"
            );
            $stmtIns->execute([
                $kodePesanan,
                $penggunaIdInsert,
                $isGuest ? 1 : 0,
                $guestToken,
                $nama,
                $telepon,
                $emailPenerima !== '' ? $emailPenerima : null,
                $alamat,
                $metodePengiriman,
                $kota,
                $provinsi,
                $lat,
                $lng,
                $jarakKm,
                $ongkir,
                null,
                $subtotalDb,
                $total,
                $metodeBayar,
                $catatan,
            ]);
        } else {
            // Fallback kompatibilitas jika migrasi SQL belum dijalankan
            if ($penggunaIdInsert === null) {
                $cekGuest = $db->query("SELECT id FROM pengguna WHERE email = 'tamu@tbagungjaya.local' LIMIT 1")->fetchColumn();
                if ($cekGuest) {
                    $penggunaIdInsert = (int)$cekGuest;
                } else {
                    $db->prepare(
                        "INSERT INTO pengguna (nama, email, telepon, password, aktif) VALUES (?, 'tamu@tbagungjaya.local', '08000000000', ?, 0)"
                    )->execute(['Pelanggan Tamu', password_hash(bin2hex(random_bytes(16)), PASSWORD_BCRYPT)]);
                    $penggunaIdInsert = (int)$db->lastInsertId();
                }
            }
            $catatanSimpan = trim($catatan . ($metodePengiriman === 'ambil' ? ' [Ambil di Toko]' : ''));
            $stmtIns = $db->prepare(
                "INSERT INTO pesanan (
                    kode_pesanan, pengguna_id, nama_penerima, telepon_penerima,
                    alamat_pengiriman, kota_pengiriman, provinsi_pengiriman,
                    lat_tujuan, lng_tujuan, jarak_km, ongkos_kirim,
                    subtotal, total, metode_bayar, catatan, status_pesanan
                 ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'menunggu')"
            );
            $stmtIns->execute([
                $kodePesanan, $penggunaIdInsert, $nama, $telepon,
                $alamat, $kota, $provinsi,
                $lat, $lng, $jarakKm, $ongkir,
                $subtotalDb, $total, $metodeBayar, $catatanSimpan,
            ]);
        }

        $pesananId = (int)$db->lastInsertId();

        // Insert detail_pesanan (trigger trg_kurangi_stok otomatis mengurangi stok & log_stok)
        $stmtDet = $db->prepare(
            'INSERT INTO detail_pesanan (pesanan_id, produk_id, nama_produk, harga, jumlah, subtotal)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        foreach ($verifiedItems as $vi) {
            $stmtDet->execute([
                $pesananId, $vi['produk_id'], $vi['nama'], $vi['harga'], $vi['jumlah'], $vi['subtotal']
            ]);
        }

        // Kosongkan keranjang
        if ($pengguna) {
            $db->prepare('DELETE FROM keranjang WHERE pengguna_id = ?')->execute([$pengguna['id']]);
        } else {
            unset($_SESSION['guest_cart']);
            simpanAksesPesananGuest($pesananId, (string)$guestToken);
        }

        $db->commit();
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('[Checkout Error] ' . $e->getMessage());
        $msg = $e instanceof RuntimeException
            ? $e->getMessage()
            : 'Terjadi kesalahan sistem saat memproses pesanan. Silakan coba lagi atau hubungi CS.';
        redirectDenganPesan(APP_URL . '/checkout.php', 'error', $msg);
    }

    $items    = $verifiedItems;
    $subtotal = $subtotalDb;
    $redirectBayar = APP_URL . '/pembayaran.php?id=' . $pesananId . ($guestToken ? '&token=' . urlencode($guestToken) : '');

    if ($metodeBayar === 'midtrans') {
        if ($total <= 0 || !$kodePesanan) {
            header('Location: ' . $redirectBayar);
            exit;
        }

        $snapUrl   = MIDTRANS_IS_PROD
            ? 'https://app.midtrans.com/snap/v1/transactions'
            : 'https://app.sandbox.midtrans.com/snap/v1/transactions';
        $serverKey = base64_encode(MIDTRANS_SERVER_KEY . ':');

        $payload = [
            'transaction_details' => [
                'order_id'     => $kodePesanan,
                'gross_amount' => (int)$total,
            ],
            'customer_details' => [
                'first_name' => $nama,
                'phone'      => $telepon,
                'email'      => $emailPenerima !== '' ? $emailPenerima : 'tamu@tbagungjaya.com',
            ],
            'item_details' => array_map(function ($i) {
                return [
                    'id'       => $i['produk_id'],
                    'price'    => (int)$i['harga'],
                    'quantity' => (int)$i['jumlah'],
                    'name'     => substr($i['nama'], 0, 50),
                ];
            }, $items),
            'callbacks' => [
                'finish' => APP_URL . '/pesanan.php?bayar=1&kode=' . urlencode($kodePesanan),
            ],
        ];

        if ($ongkir > 0) {
            $payload['item_details'][] = [
                'id'       => 'ONGKIR',
                'price'    => (int)$ongkir,
                'quantity' => 1,
                'name'     => 'Ongkos Kirim',
            ];
        }

        $ch = curl_init($snapUrl);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Accept: application/json',
                'Authorization: Basic ' . $serverKey,
            ],
            CURLOPT_POSTFIELDS => json_encode($payload),
        ]);

        $response = curl_exec($ch);
        if (curl_errno($ch)) {
            error_log('Midtrans CURL Error: ' . curl_error($ch));
            curl_close($ch);
            header('Location: ' . $redirectBayar);
            exit;
        }

        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $result = json_decode($response, true);

        if ($http_code === 201 && isset($result['token'])) {
            $db->prepare('UPDATE pesanan SET midtrans_order_id=?, midtrans_token=? WHERE id=?')
               ->execute([$kodePesanan, $result['token'], $pesananId]);
        } else {
            error_log('Midtrans Error ' . $http_code . ': ' . $response);
        }

        header('Location: ' . $redirectBayar);
        exit;
    }

    header('Location: ' . $redirectBayar);
    exit;
}

$checkoutErrors = $_SESSION['checkout_error'] ?? [];
$checkoutInput  = $_SESSION['checkout_input'] ?? [];
unset($_SESSION['checkout_error'], $_SESSION['checkout_input']);

$val = fn(string $key, string $fallback = '') =>
    htmlspecialchars((string)($checkoutInput[$key] ?? $fallback), ENT_QUOTES, 'UTF-8');

$metodeDefault = $checkoutInput['metode_pengiriman'] ?? ($memenuhiMinKirim ? 'kirim' : 'ambil');
$pageTitle = 'Checkout';
require_once __DIR__ . '/includes/header.php';
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">
<style>
.leaflet-pane        { z-index: 400 !important; }
.leaflet-top,
.leaflet-bottom      { z-index: 401 !important; }
.leaflet-popup-pane  { z-index: 402 !important; }

#map-checkout {
    height: 320px;
    border-radius: var(--radius);
    border: 2px solid var(--border);
    overflow: hidden;
    margin-top: 10px;
    background: #e8f4f8;
}

.ac-dropdown {
    position: absolute;
    width: 100%; top: 100%; left: 0;
    background: white;
    border: 1px solid var(--border);
    border-top: none;
    border-radius: 0 0 var(--radius) var(--radius);
    box-shadow: 0 8px 24px rgba(0,0,0,.1);
    max-height: 240px;
    overflow-y: auto;
    z-index: 9999;
    display: none;
}
.ac-item {
    padding: 10px 14px;
    cursor: pointer;
    font-size: 13px;
    border-bottom: 1px solid var(--gray-light);
    display: flex;
    align-items: flex-start;
    gap: 10px;
    transition: background .15s;
}
.ac-item:last-child  { border-bottom: none; }
.ac-item:hover       { background: #fef3c7; }
.ac-item .ac-icon    { color: var(--primary); margin-top: 2px; flex-shrink: 0; font-size: 12px; }
.ac-item .ac-main    { font-weight: 600; color: var(--secondary); font-size: 13px; }
.ac-item .ac-sub     { color: var(--gray); font-size: 11px; margin-top: 2px; }

#ongkir-result {
    background: linear-gradient(135deg, #1e293b, #0f172a);
    border-radius: var(--radius);
    padding: 16px 18px;
    margin-top: 12px;
    color: white;
    transition: background .4s;
}
#ongkir-result.gratis {
    background: linear-gradient(135deg, #065f46, #047857);
}
#ongkir-result .jarak-info { font-size: 13px; opacity: .85; }
#ongkir-result .ongkir-nominal { font-size: 24px; font-weight: 800; }

#rute-loading {
    display: none;
    font-size: 12px;
    color: var(--gray);
    align-items: center;
    gap: 6px;
    margin-top: 8px;
}

.opsi-pengiriman-card {
    border: 2px solid var(--border);
    border-radius: var(--radius);
    padding: 14px;
    cursor: pointer;
    transition: all .2s;
    height: 100%;
    background: #fff;
}
.opsi-pengiriman-card:hover { border-color: #f59e0b; }
.opsi-pengiriman-card.selected {
    border-color: #f59e0b;
    background: #fffbeb;
    box-shadow: 0 4px 14px rgba(245,158,11,.15);
}
</style>

<div class="container py-4">
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= APP_URL ?>">Beranda</a></li>
            <li class="breadcrumb-item"><a href="keranjang.php">Keranjang</a></li>
            <li class="breadcrumb-item active">Checkout</li>
        </ol>
    </nav>

    <?php if ($isGuest): ?>
        <div class="alert alert-success d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
            <div>
                <i class="fas fa-bolt me-2"></i>
                <strong>Checkout Cepat Tanpa Login!</strong> Anda tidak perlu membuat akun untuk memesan. Simpan kode pesanan setelah transaksi untuk melacak pengiriman.
            </div>
            <a href="auth/login.php" class="btn btn-sm btn-outline-success fw-600">Sudah Punya Akun? Masuk</a>
        </div>
    <?php endif ?>

    <?php if (!empty($checkoutErrors)): ?>
        <div class="alert alert-danger">
            <ul class="mb-0">
                <?php foreach ($checkoutErrors as $e): ?><li><?= bersihkan($e) ?></li><?php endforeach ?>
            </ul>
        </div>
    <?php endif ?>

    <form method="POST" id="formCheckout" data-validate-form>
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="lat"      id="hidLat"    value="<?= TOKO_LAT ?>">
        <input type="hidden" name="lng"      id="hidLng"    value="<?= TOKO_LNG ?>">
        <input type="hidden" name="jarak_km" id="hidJarak"  value="0">
        <input type="hidden" name="ongkir"   id="hidOngkir" value="0">

        <div class="row g-4">

            <!-- ====== KIRI: FORM ====== -->
            <div class="col-lg-7">

                <!-- 1. Metode Penerimaan & SOP Minimal Order -->
                <div class="checkout-section">
                    <h5><i class="fas fa-shipping-fast me-2"></i>Pilih Metode Penerimaan</h5>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="opsi-pengiriman-card <?= $metodeDefault === 'kirim' ? 'selected' : '' ?>"
                                 id="card-kirim" onclick="pilihPengiriman('kirim')">
                                <input type="radio" name="metode_pengiriman" value="kirim" id="radioKirim" class="d-none"
                                       <?= $metodeDefault === 'kirim' ? 'checked' : '' ?>>
                                <div class="d-flex align-items-start gap-2">
                                    <i class="fas fa-truck fa-lg text-warning mt-1"></i>
                                    <div>
                                        <div class="fw-700">Diantar Armada Toko</div>
                                        <div class="small text-muted">
                                            <?php if ($memenuhiMinKirim): ?>
                                                Gratis ongkir untuk pesanan mulai <?= formatRupiah($minOrderKirim) ?>
                                            <?php else: ?>
                                                Ongkir dihitung berdasarkan jarak; gratis mulai <?= formatRupiah($minOrderKirim) ?>
                                            <?php endif ?>
                                        </div>
                                        <div class="mt-2">
                                            <?php if ($memenuhiMinKirim): ?>
                                                <span class="badge bg-success">Gratis Ongkir ✓</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark">Ongkir dibayar sesuai jarak</span>
                                            <?php endif ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="opsi-pengiriman-card <?= $metodeDefault === 'ambil' ? 'selected' : '' ?>"
                                 id="card-ambil" onclick="pilihPengiriman('ambil')">
                                <input type="radio" name="metode_pengiriman" value="ambil" id="radioAmbil" class="d-none"
                                       <?= $metodeDefault === 'ambil' ? 'checked' : '' ?>>
                                <div class="d-flex align-items-start gap-2">
                                    <i class="fas fa-store fa-lg text-success mt-1"></i>
                                    <div>
                                        <div class="fw-700">Ambil Sendiri di Toko</div>
                                        <div class="small text-muted">Ambil langsung di <?= TOKO_ALAMAT ?></div>
                                        <div class="mt-2">
                                            <span class="badge bg-success">Tanpa Minimal Order · Ongkir Rp 0</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php if (!$memenuhiMinKirim): ?>
                        <div class="alert alert-info small mt-3 mb-0">
                            <i class="fas fa-info-circle me-1"></i>
                            Layanan antar tetap tersedia dan ongkir dihitung berdasarkan jarak.
                            Tambah belanja <strong><?= formatRupiah($kurangMinKirim) ?></strong> agar ongkir gratis, atau pilih <strong>Ambil Sendiri di Toko</strong>.
                        </div>
                    <?php else: ?>
                        <div class="alert alert-success small mt-3 mb-0">
                            <i class="fas fa-check-circle me-1"></i>
                            Subtotal memenuhi ambang gratis ongkir <?= formatRupiah($minOrderKirim) ?> untuk layanan antar.
                        </div>
                    <?php endif ?>
                </div>

                <!-- 2. Data Penerima -->
                <div class="checkout-section">
                    <h5><i class="fas fa-user me-2"></i>Data Penerima <?= $isGuest ? '(Tanpa Akun)' : '' ?></h5>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Nama Penerima *</label>
                            <input type="text" name="nama_penerima" class="form-control" required
                                   value="<?= $val('nama_penerima', $pengguna['nama'] ?? '') ?>"
                                   pattern="[a-zA-Z\s]+" title="Hanya huruf dan spasi"
                                   data-validate="nama" data-label="Nama Penerima">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Nomor Telepon / WhatsApp *</label>
                            <input type="tel" name="telepon_penerima" class="form-control" required
                                   value="<?= $val('telepon_penerima', $pengguna['telepon'] ?? '') ?>"
                                   pattern="(08|628)[0-9]{8,13}" title="Diawali 08 atau 628, 10-15 digit"
                                   data-validate="telepon" data-label="Nomor Telepon">
                            <div class="form-text">Digunakan untuk konfirmasi kurir &amp; melacak pesanan.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Email <span class="text-muted small">(Opsional — untuk bukti pembayaran)</span></label>
                            <input type="email" name="email_penerima" class="form-control"
                                   placeholder="email@contoh.com (boleh dikosongkan)"
                                   value="<?= $val('email_penerima', $pengguna['email'] ?? '') ?>">
                        </div>
                    </div>
                </div>

                <!-- 3. Alamat & Peta Pengiriman (muncul saat metode = kirim) -->
                <div class="checkout-section" id="blok-alamat-kirim">
                    <h5><i class="fas fa-map-marker-alt me-2"></i>Alamat &amp; Titik Pengiriman</h5>

                    <div class="row g-3">
                        <div class="col-12">
                            <div class="position-relative">
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0">
                                        <i class="fas fa-search text-warning"></i>
                                    </span>
                                    <input type="text" id="inputCari" class="form-control border-start-0"
                                           placeholder="Ketik nama jalan, kelurahan, kota..."
                                           autocomplete="off">
                                    <button type="button" class="btn btn-warning" id="btnCari">Cari</button>
                                </div>
                                <div class="ac-dropdown" id="acDropdown"></div>
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Alamat Lengkap *</label>
                            <input type="text" name="alamat" id="inpAlamat" class="form-control"
                                   placeholder="Terisi otomatis saat Anda pilih lokasi di peta"
                                   value="<?= $val('alamat', $pengguna['alamat'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Kota / Kabupaten *</label>
                            <input type="text" name="kota" id="inpKota" class="form-control"
                                   value="<?= $val('kota', $pengguna['kota'] ?? '') ?>"
                                   data-validate="kota" data-label="Kota" data-required="false">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Provinsi</label>
                            <input type="text" name="provinsi" id="inpProvinsi" class="form-control"
                                   value="<?= $val('provinsi', $pengguna['provinsi'] ?? '') ?>"
                                   data-validate="kota" data-label="Provinsi" data-required="false">
                        </div>
                    </div>

                    <!-- PETA LEAFLET + OPENSTREETMAP -->
                    <div class="mt-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label mb-0 fw-600">
                                <i class="fas fa-map me-1 text-warning"></i>
                                Pilih Lokasi di Peta
                            </label>
                            <button type="button" class="btn btn-sm btn-outline-success" onclick="gunakanLokasiku()">
                                <i class="fas fa-location-arrow me-1"></i>Lokasi Saya
                            </button>
                        </div>
                        <div id="map-checkout"></div>
                        <div class="form-text">
                            <i class="fas fa-hand-pointer me-1 text-warning"></i>
                            Klik peta untuk menentukan titik pengiriman · Pin merah bisa digeser untuk presisi lebih baik
                        </div>

                        <div id="rute-loading">
                            <i class="fas fa-spinner fa-spin text-warning"></i>
                            Menghitung rute &amp; ongkos kirim...
                        </div>

                        <div id="ongkir-result" class="d-none">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <div>
                                    <div class="fw-600 mb-1">
                                        <i class="fas fa-route me-2"></i>Rute ke lokasi Anda
                                    </div>
                                    <div class="jarak-info">
                                        Jarak: <strong id="txt-jarak">–</strong>
                                        &nbsp;·&nbsp;
                                        Waktu tempuh: <strong id="txt-durasi">–</strong>
                                    </div>
                                </div>
                                <div class="text-end">
                                    <div style="font-size:11px;opacity:.7">Ongkos Kirim</div>
                                    <div class="ongkir-nominal" id="txt-ongkir">–</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Info Lokasi Toko (muncul saat metode = ambil) -->
                <div class="checkout-section d-none" id="blok-ambil-toko">
                    <h5><i class="fas fa-store me-2"></i>Lokasi Pengambilan Barang</h5>
                    <div class="alert alert-light border mb-0">
                        <div class="fw-700"><?= APP_NAME ?></div>
                        <div class="small text-muted mt-1"><i class="fas fa-map-marker-alt text-warning me-1"></i><?= TOKO_ALAMAT ?></div>
                        <div class="small text-muted"><i class="fas fa-clock text-warning me-1"></i>Jam Operasional: Senin–Sabtu, 07.00–17.00 WIB</div>
                        <div class="small text-success fw-600 mt-2"><i class="fas fa-check-circle me-1"></i>Tunjukkan Kode Pesanan kepada petugas kasir/gudang saat mengambil barang.</div>
                    </div>
                </div>

                <!-- 4. Metode Pembayaran -->
                <div class="checkout-section">
                    <h5><i class="fas fa-credit-card me-2"></i>Metode Pembayaran</h5>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="metode-bayar-item" onclick="pilihMetode('midtrans', this)">
                                <input type="radio" name="metode_bayar" value="midtrans" id="midtrans" class="d-none">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="metode-icon"><i class="fas fa-mobile-alt"></i></div>
                                    <div>
                                        <div class="fw-700">Bayar Online</div>
                                        <div class="text-muted small">GoPay, OVO, QRIS, VA, CC</div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="metode-bayar-item" onclick="pilihMetode('transfer', this)">
                                <input type="radio" name="metode_bayar" value="transfer" id="transfer" class="d-none">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="metode-icon"><i class="fas fa-university"></i></div>
                                    <div>
                                        <div class="fw-700">Transfer Bank</div>
                                        <div class="text-muted small">BCA · Mandiri · BNI · BRI</div>
                                    </div>
                                </div>
                                <div class="mt-2 small text-muted">
                                    Rek. <?= TRANSFER_BANK ?> · <?= TRANSFER_NO_REK ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 5. Catatan -->
                <div class="checkout-section">
                    <h5><i class="fas fa-sticky-note me-2"></i>Catatan (Opsional)</h5>
                    <textarea name="catatan" class="form-control" rows="3"
                              placeholder="Contoh: Kirim pagi, patokan dekat masjid, dll..."><?= $val('catatan') ?></textarea>
                </div>
            </div>

            <!-- ====== KANAN: RINGKASAN ====== -->
            <div class="col-lg-5">
                <div class="order-summary">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="fw-700 mb-0">Ringkasan Pesanan</h5>
                        <span class="badge bg-warning text-dark">
                            <?= $totalJenis ?> jenis · <?= $totalBarang ?> barang
                        </span>
                    </div>

                    <?php foreach ($items as $i): ?>
                        <div class="d-flex justify-content-between align-items-start mb-2 small">
                            <div class="d-flex gap-2 align-items-center flex-grow-1">
                                <img src="<?= $i['gambar_utama'] ? UPLOAD_URL . $i['gambar_utama'] : 'https://via.placeholder.com/40' ?>"
                                     style="width:40px;height:40px;object-fit:cover;border-radius:6px">
                                <div>
                                    <div class="fw-600" style="font-size:12px"><?= bersihkan($i['nama']) ?></div>
                                    <div class="text-muted"><?= $i['jumlah'] ?> <?= bersihkan($i['satuan']) ?> × <?= formatRupiah($i['harga']) ?></div>
                                </div>
                            </div>
                            <div class="fw-600 text-nowrap"><?= formatRupiah($i['jumlah'] * $i['harga']) ?></div>
                        </div>
                    <?php endforeach ?>
                    <hr>
                    <div class="summary-row"><span>Jumlah Total Barang</span><span class="fw-600"><?= $totalBarang ?> unit (<?= $totalJenis ?> produk)</span></div>
                    <div class="summary-row"><span>Total Berat Muatan</span><span><?= number_format($totalBerat, 1) ?> kg</span></div>
                    <div class="summary-row"><span>Subtotal</span><span><?= formatRupiah($subtotal) ?></span></div>
                    <div class="summary-row">
                        <span>Ongkos Kirim</span>
                        <span id="ongkir-summary"><span class="text-muted small">Pilih lokasi</span></span>
                    </div>
                    <hr class="divider">
                    <div class="summary-row total">
                        <span>Total Pembayaran</span>
                        <span id="total-summary"><?= formatRupiah($subtotal) ?></span>
                    </div>

                    <!-- Estimasi Pengiriman Ditentukan Admin -->
                    <div class="alert alert-info border-0 mt-3 mb-3 p-3 small" style="background:#eff6ff">
                        <div class="fw-700 text-primary mb-1">
                            <i class="fas fa-clock me-1"></i>Estimasi Pengiriman / Pengambilan
                        </div>
                        <div class="text-dark">Waktu akan diinformasikan admin setelah pesanan dikonfirmasi.</div>
                    </div>

                    <button type="submit" class="btn btn-warning w-100 py-2 fw-700" id="btnCheckout">
                        <i class="fas fa-lock me-2"></i>Buat Pesanan Sekarang
                    </button>
                    <p class="text-center text-muted mt-2 mb-0" style="font-size:11px">
                        <i class="fas fa-shield-alt me-1"></i>Transaksi Anda aman · Bisa langsung pesan tanpa login
                    </p>
                </div>
            </div>

        </div>
    </form>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
<script>
'use strict';

const TOKO_LAT         = <?= TOKO_LAT ?>;
const TOKO_LNG         = <?= TOKO_LNG ?>;
const ONGKIR_PER_KM    = <?= (float)$ongkirCfg['per_km'] ?>;
const ONGKIR_MINIMUM   = <?= (float)$ongkirCfg['minimum'] ?>;
const MIN_ORDER_KIRIM  = <?= (float)$minOrderKirim ?>;
const SUBTOTAL         = <?= (float)$subtotal ?>;
const TOKO_ALAMAT_STR  = <?= json_encode(TOKO_ALAMAT) ?>;

let metodePengirimanAktif = <?= json_encode($metodeDefault) ?>;
let ongkirTerakhir        = 0;
let jarakTerakhir         = 0;

const fmtRp = n => 'Rp ' + Math.round(n).toLocaleString('id-ID');
const hitungOngkirJs = km => SUBTOTAL >= MIN_ORDER_KIRIM ? 0 : Math.max(Math.round(km * ONGKIR_PER_KM), ONGKIR_MINIMUM);

function pilihPengiriman(metode) {
    metodePengirimanAktif = metode;
    document.getElementById('radioKirim').checked = (metode === 'kirim');
    document.getElementById('radioAmbil').checked = (metode === 'ambil');
    document.getElementById('card-kirim').classList.toggle('selected', metode === 'kirim');
    document.getElementById('card-ambil').classList.toggle('selected', metode === 'ambil');

    const blokAlamat = document.getElementById('blok-alamat-kirim');
    const blokAmbil  = document.getElementById('blok-ambil-toko');

    if (metode === 'ambil') {
        blokAlamat.classList.add('d-none');
        blokAmbil.classList.remove('d-none');
        document.getElementById('hidOngkir').value = '0';
        document.getElementById('hidJarak').value  = '0';
        document.getElementById('ongkir-summary').innerHTML = '<span class="badge bg-success">GRATIS (Ambil di Toko)</span>';
        document.getElementById('total-summary').textContent = fmtRp(SUBTOTAL);
    } else {
        blokAlamat.classList.remove('d-none');
        blokAmbil.classList.add('d-none');
        setTimeout(() => map.invalidateSize(), 150);
        ongkirTerakhir = hitungOngkirJs(jarakTerakhir);
        document.getElementById('hidOngkir').value = Math.round(ongkirTerakhir);
        document.getElementById('hidJarak').value  = jarakTerakhir.toFixed(2);
        if (jarakTerakhir > 0) {
            document.getElementById('ongkir-summary').textContent = ongkirTerakhir === 0 ? 'GRATIS 🎉' : fmtRp(ongkirTerakhir);
            document.getElementById('total-summary').textContent  = fmtRp(SUBTOTAL + ongkirTerakhir);
        } else {
            document.getElementById('ongkir-summary').textContent = ongkirTerakhir === 0 ? 'GRATIS 🎉' : fmtRp(ongkirTerakhir);
            document.getElementById('total-summary').textContent  = fmtRp(SUBTOTAL + ongkirTerakhir);
        }
    }
}

// ---------- Inisialisasi Peta Leaflet + OpenStreetMap ----------
const map = L.map('map-checkout', { center: [TOKO_LAT, TOKO_LNG], zoom: 13 });
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '© <a href="https://openstreetmap.org/copyright">OpenStreetMap</a>',
    maxZoom: 19,
}).addTo(map);

const mkToko = L.divIcon({
    className: '',
    html: `<div style="width:34px;height:34px;background:#f59e0b;border-radius:50% 50% 50% 0;
            transform:rotate(-45deg);border:3px solid white;box-shadow:0 2px 10px rgba(0,0,0,.3)">
            <div style="position:absolute;width:12px;height:12px;background:white;border-radius:50%;
            top:50%;left:50%;transform:translate(-50%,-50%)"></div></div>`,
    iconSize: [34,34], iconAnchor: [17,34], popupAnchor: [0,-36],
});
L.marker([TOKO_LAT, TOKO_LNG], { icon: mkToko })
 .addTo(map)
 .bindPopup(`<b>🏪 TB Agung Jaya</b><br><small>${TOKO_ALAMAT_STR}</small>`);

const mkTujuan = L.divIcon({
    className: '',
    html: `<div style="width:30px;height:30px;background:#ef4444;border-radius:50% 50% 50% 0;
            transform:rotate(-45deg);border:3px solid white;box-shadow:0 2px 10px rgba(0,0,0,.3)"></div>`,
    iconSize: [30,30], iconAnchor: [15,30], popupAnchor: [0,-32],
});

let markerTujuan = null;
let garisRute    = null;

async function setTujuan(lat, lng, alamatStr = null) {
    if (markerTujuan) map.removeLayer(markerTujuan);
    if (garisRute)    map.removeLayer(garisRute);

    markerTujuan = L.marker([lat, lng], { icon: mkTujuan, draggable: true })
        .addTo(map)
        .bindPopup('📍 <b>Lokasi Pengiriman</b><br><small>Geser untuk presisi lebih baik</small>');

    markerTujuan.on('dragend', e => {
        const p = e.target.getLatLng();
        setTujuan(p.lat, p.lng);
    });

    document.getElementById('hidLat').value = lat.toFixed(7);
    document.getElementById('hidLng').value = lng.toFixed(7);

    if (!alamatStr) alamatStr = await reverseGeocode(lat, lng);
    if (alamatStr)  document.getElementById('inpAlamat').value = alamatStr;

    map.fitBounds([[TOKO_LAT, TOKO_LNG],[lat, lng]], { padding:[50,50] });

    document.getElementById('rute-loading').style.display = 'flex';
    await hitungRuteOSRM(lat, lng);
    document.getElementById('rute-loading').style.display = 'none';
}

async function hitungRuteOSRM(lat2, lng2) {
    try {
        const url = `https://router.project-osrm.org/route/v1/driving/` +
                    `${TOKO_LNG},${TOKO_LAT};${lng2},${lat2}?overview=full&geometries=geojson`;
        const res  = await fetch(url, { signal: AbortSignal.timeout(8000) });
        const data = await res.json();
        if (data.code !== 'Ok') throw new Error('OSRM: ' + data.code);

        const route  = data.routes[0];
        const km     = route.distance / 1000;
        const detik  = route.duration;
        const ongkir = hitungOngkirJs(km);

        garisRute = L.geoJSON(route.geometry, {
            style: { color: ongkir === 0 ? '#22c55e' : '#f59e0b', weight: 4, opacity: .7 }
        }).addTo(map);

        const jam   = Math.floor(detik/3600);
        const menit = Math.floor((detik%3600)/60);
        const durStr = jam > 0 ? `${jam} jam ${menit} menit` : `${menit} menit`;

        tampilHasil(km, durStr, ongkir);
    } catch {
        fallbackHaversine(lat2, lng2);
    }
}

function fallbackHaversine(lat2, lng2) {
    const R = 6371, toRad = x => x * Math.PI/180;
    const dLat = toRad(lat2 - TOKO_LAT), dLng = toRad(lng2 - TOKO_LNG);
    const a = Math.sin(dLat/2)**2 +
              Math.cos(toRad(TOKO_LAT))*Math.cos(toRad(lat2))*Math.sin(dLng/2)**2;
    const km = R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
    tampilHasil(km, '(estimasi)', hitungOngkirJs(km));
}

function tampilHasil(km, durStr, ongkir) {
    jarakTerakhir  = km;
    ongkirTerakhir = ongkir;
    document.getElementById('hidJarak').value  = km.toFixed(2);
    document.getElementById('hidOngkir').value = Math.round(ongkir);

    const box = document.getElementById('ongkir-result');
    box.classList.remove('d-none', 'gratis');
    if (ongkir === 0) box.classList.add('gratis');

    document.getElementById('txt-jarak').textContent  = km.toFixed(1) + ' km';
    document.getElementById('txt-durasi').textContent = durStr;
    document.getElementById('txt-ongkir').textContent = ongkir === 0 ? 'GRATIS 🎉' : fmtRp(ongkir);

    if (metodePengirimanAktif === 'kirim') {
        document.getElementById('ongkir-summary').textContent = ongkir === 0 ? 'GRATIS 🎉' : fmtRp(ongkir);
        document.getElementById('total-summary').textContent  = fmtRp(SUBTOTAL + ongkir);
    }
}

async function reverseGeocode(lat, lng) {
    try {
        const r = await fetch(
            `https://nominatim.openstreetmap.org/reverse?lat=${lat}&lon=${lng}&format=json&accept-language=id`,
            { headers:{'Accept-Language':'id'} }
        );
        const d = await r.json();
        if (d.address) isiKotaProv(d.address);
        return d.display_name || null;
    } catch { return null; }
}

let acTimer = null;
const inputCari = document.getElementById('inputCari');
const dropdown  = document.getElementById('acDropdown');

inputCari.addEventListener('input', function() {
    clearTimeout(acTimer);
    if (this.value.trim().length < 3) { dropdown.style.display='none'; return; }
    acTimer = setTimeout(() => cariAlamat(), 500);
});
inputCari.addEventListener('keydown', e => {
    if (e.key === 'Enter') { e.preventDefault(); cariAlamat(); }
    if (e.key === 'Escape') dropdown.style.display = 'none';
});
document.getElementById('btnCari').addEventListener('click', cariAlamat);
document.addEventListener('click', e => {
    if (!inputCari.contains(e.target)) dropdown.style.display = 'none';
});

async function cariAlamat() {
    const q = inputCari.value.trim();
    if (q.length < 3) return;
    const btn = document.getElementById('btnCari');
    btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i>';
    btn.disabled  = true;

    try {
        const url  = `https://nominatim.openstreetmap.org/search?q=${encodeURIComponent(q)}&format=json&addressdetails=1&limit=6&countrycodes=id&accept-language=id`;
        const res  = await fetch(url, { headers:{'Accept-Language':'id'} });
        const data = await res.json();
        dropdown.innerHTML = '';

        if (!data.length) {
            dropdown.innerHTML = `<div class="ac-item"><div class="ac-sub">Tidak ditemukan. Coba kata kunci lain.</div></div>`;
        } else {
            data.forEach(item => {
                const el  = document.createElement('div');
                el.className = 'ac-item';
                const bag = item.display_name.split(',');
                el.innerHTML = `
                    <i class="fas fa-map-marker-alt ac-icon"></i>
                    <div>
                        <div class="ac-main">${bag.slice(0,2).join(',')}</div>
                        <div class="ac-sub">${bag.slice(2,4).join(',')}</div>
                    </div>`;
                el.addEventListener('click', () => {
                    inputCari.value = '';
                    dropdown.style.display = 'none';
                    isiKotaProv(item.address);
                    setTujuan(parseFloat(item.lat), parseFloat(item.lon), item.display_name);
                });
                dropdown.appendChild(el);
            });
        }
        dropdown.style.display = 'block';
    } catch {
        Swal.fire('Error', 'Gagal mencari alamat. Periksa koneksi internet.', 'error');
    } finally {
        btn.innerHTML = 'Cari';
        btn.disabled  = false;
    }
}

function isiKotaProv(addr) {
    if (!addr) return;
    const kota = addr.city||addr.regency||addr.county||addr.town||addr.village||'';
    const prov = addr.state||addr.province||'';
    if (kota) document.getElementById('inpKota').value     = kota;
    if (prov) document.getElementById('inpProvinsi').value = prov;
}

map.on('click', e => setTujuan(e.latlng.lat, e.latlng.lng));

function gunakanLokasiku() {
    if (!navigator.geolocation) {
        Swal.fire('Tidak Didukung', 'Browser Anda tidak mendukung fitur geolokasi.', 'warning');
        return;
    }
    Swal.fire({ title: 'Mengambil Lokasi...', text: 'Mohon tunggu sebentar', allowOutsideClick: false, didOpen: () => Swal.showLoading() });
    navigator.geolocation.getCurrentPosition(
        pos => { Swal.close(); setTujuan(pos.coords.latitude, pos.coords.longitude); },
        err => {
            Swal.fire('Gagal', { 1:'Izin lokasi ditolak.', 2:'Lokasi tidak tersedia.', 3:'Waktu habis.' }[err.code] || 'Gagal mendapatkan lokasi.', 'warning');
        },
        { timeout:10000, enableHighAccuracy:true }
    );
}

function pilihMetode(val, el) {
    document.querySelectorAll('.metode-bayar-item').forEach(e => e.classList.remove('selected'));
    el.classList.add('selected');
    document.getElementById(val).checked = true;
}

// Init tampilan sesuai pilihan default
pilihPengiriman(metodePengirimanAktif);

document.getElementById('formCheckout').addEventListener('submit', function(e) {
    if (metodePengirimanAktif === 'kirim') {
        const alamatVal = document.getElementById('inpAlamat').value.trim();
        const kotaVal   = document.getElementById('inpKota').value.trim();
        if (!alamatVal || !kotaVal) {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Alamat Belum Lengkap',
                text: 'Isi kolom Alamat Lengkap dan Kota/Kabupaten terlebih dahulu (atau klik titik di peta).',
                confirmButtonColor: '#f59e0b',
            });
            return;
        }
    }

    if (!document.querySelector('input[name="metode_bayar"]:checked')) {
        e.preventDefault();
        Swal.fire({
            icon: 'warning',
            title: 'Pilih Metode Pembayaran',
            confirmButtonColor: '#f59e0b',
        });
        return;
    }

    const btn = document.getElementById('btnCheckout');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Memproses...';
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
