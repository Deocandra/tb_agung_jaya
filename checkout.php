<?php

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$db       = getDB();
$pengguna = getPengguna();

$summary     = getKeranjangSummary($db);
$items       = $summary['items'];
$subtotal    = $summary['subtotal'];
$totalBerat  = $summary['total_berat'];
$totalJenis  = $summary['total_jenis'];
$totalBarang = $summary['total_barang'];

// ---- Proteksi Server-Side Wajib Login Sebelum Bayar (Tugas 4) ----
if (!$pengguna) {
    $_SESSION['redirect_after_login'] = APP_URL . '/checkout.php';
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        redirectDenganPesan(APP_URL . '/auth/login.php?next=checkout.php', 'error', 'Silakan login atau daftar terlebih dahulu sebelum melanjutkan pembayaran.');
    }
    $pageTitle = 'Login untuk Melanjutkan Pembayaran';
    require_once __DIR__ . '/includes/header.php';
    ?>
    <div class="container py-5" style="max-width:580px">
        <div class="card border-0 shadow-sm text-center p-4 p-md-5" style="border-radius:16px">
            <div class="mb-3">
                <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-warning-subtle text-warning" style="width:72px;height:72px;font-size:30px">
                    <i class="fas fa-lock"></i>
                </span>
            </div>
            <h4 class="fw-800 mb-2">Login Diperlukan Sebelum Pembayaran</h4>
            <p class="text-muted small mb-4">
                Untuk keamanan transaksi, pelacakan status pengiriman, dan garansi pesanan, silakan masuk ke akun Anda atau buat akun baru terlebih dahulu.
                <?php if ($totalBarang > 0): ?>
                    <br><strong>Isi keranjang Anda (<?= $totalJenis ?> jenis · <?= $totalBarang ?> barang) tetap tersimpan otomatis.</strong>
                <?php endif ?>
            </p>
            <div class="d-grid gap-2 d-sm-flex justify-content-sm-center">
                <a href="<?= APP_URL ?>/auth/login.php?next=checkout.php" class="btn btn-warning fw-700 px-4 py-2">
                    <i class="fas fa-sign-in-alt me-2"></i>Login Sekarang
                </a>
                <a href="<?= APP_URL ?>/auth/register.php?next=checkout.php" class="btn btn-outline-dark fw-600 px-4 py-2">
                    <i class="fas fa-user-plus me-2"></i>Daftar Akun
                </a>
            </div>
            <div class="mt-3">
                <a href="<?= APP_URL ?>/keranjang.php" class="btn btn-link btn-sm text-muted text-decoration-none">
                    <i class="fas fa-arrow-left me-1"></i>Kembali ke Keranjang
                </a>
            </div>
        </div>
    </div>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

if (empty($items)) {
    redirectDenganPesan(APP_URL . '/keranjang.php', 'warning', 'Keranjang Anda kosong.');
}

$minOrderKirim    = getMinOrderPengiriman();
$tier2Ongkir      = getTier2Ongkir();
$ongkirCfg        = getOngkirConfig();
$memenuhiMinKirim = ($subtotal >= $minOrderKirim);
$kurangTier1      = max(0, $minOrderKirim - $subtotal);
$kurangTier2      = max(0, ($tier2Ongkir + 1) - $subtotal);

$csrf = generateCSRF();
$daftarBankAktif = getDaftarRekeningBank($db, true);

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
    if ($metodePengiriman === 'kirim' && $jarakKm <= 0 && (abs($lat - TOKO_LAT) > 0.0001 || abs($lng - TOKO_LNG) > 0.0001)) {
        $jarakKm = round(hitungJarakHaversineKm(TOKO_LAT, TOKO_LNG, $lat, $lng), 2);
    }
    $metodeBayar      = $_POST['metode_bayar']          ?? '';
    $rekeningBankId   = (int)($_POST['rekening_bank_id'] ?? 0);
    $bankDipilih      = null;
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
        $kota     = $kota !== '' ? $kota : 'Ngawi';
        $provinsi = $provinsi !== '' ? $provinsi : 'Jawa Timur';
        $lat      = TOKO_LAT;
        $lng      = TOKO_LNG;
        $jarakKm  = 0.0;
    }

    if (!in_array($metodeBayar, ['midtrans', 'transfer'], true)) {
        $err[] = 'Pilih metode pembayaran.';
    } elseif ($metodeBayar === 'transfer') {
        $bankDipilih = $rekeningBankId > 0 ? getRekeningBankById($db, $rekeningBankId, true) : null;
        if (!$bankDipilih) {
            $err[] = 'Pilih rekening bank tujuan transfer yang tersedia.';
        }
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
            'metode_bayar'      => $metodeBayar,
            'rekening_bank_id'  => $rekeningBankId,
            'catatan'           => $catatan,
        ];
        header('Location: checkout.php');
        exit;
    }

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

        // Hitung ulang ongkir di sisi server (tidak pernah percaya nilai dari browser)
        $ongkir      = hitungOngkir($jarakKm, $metodePengiriman, $subtotalDb);
        $total       = $subtotalDb + $ongkir;

        // Kode pesanan unik: INV-YYYYMMDD-NNNN
        $prefix = 'INV-' . date('Ymd') . '-';
        $stmtMax = $db->prepare("SELECT IFNULL(MAX(CAST(SUBSTRING_INDEX(kode_pesanan, '-', -1) AS UNSIGNED)), 0) + 1 FROM pesanan WHERE kode_pesanan LIKE ?");
        $stmtMax->execute([$prefix . '%']);
        $nextSeq = (int)$stmtMax->fetchColumn();
        $kodePesanan = $prefix . str_pad((string)$nextSeq, 4, '0', STR_PAD_LEFT);

        $penggunaIdInsert = (int)$pengguna['id'];
        $punyaKolomMetode = tabelPunyaKolom($db, 'pesanan', 'metode_pengiriman');
        $punyaKolomEmail  = tabelPunyaKolom($db, 'pesanan', 'email_penerima');
        $punyaKolomBank   = tabelPunyaKolom($db, 'pesanan', 'rekening_bank_id');

        $saveBankId   = ($metodeBayar === 'transfer' && $bankDipilih) ? (int)$bankDipilih['id'] : null;
        $saveBankNama = ($metodeBayar === 'transfer' && $bankDipilih) ? $bankDipilih['nama_bank'] : null;
        $saveBankNorek= ($metodeBayar === 'transfer' && $bankDipilih) ? $bankDipilih['nomor_rekening'] : null;
        $saveBankAn   = ($metodeBayar === 'transfer' && $bankDipilih) ? $bankDipilih['atas_nama'] : null;

        if ($punyaKolomMetode && $punyaKolomEmail && $punyaKolomBank) {
            $stmtIns = $db->prepare(
                "INSERT INTO pesanan (
                    kode_pesanan, pengguna_id,
                    nama_penerima, telepon_penerima, email_penerima,
                    alamat_pengiriman, metode_pengiriman, kota_pengiriman, provinsi_pengiriman,
                    lat_tujuan, lng_tujuan, jarak_km, ongkos_kirim, estimasi_kirim,
                    subtotal, total, metode_bayar, rekening_bank_id, bank_tujuan, rekening_tujuan, atas_nama_tujuan,
                    catatan, status_pesanan
                 ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'menunggu')"
            );
            $stmtIns->execute([
                $kodePesanan,
                $penggunaIdInsert,
                $nama,
                $telepon,
                $emailPenerima !== '' ? $emailPenerima : ($pengguna['email'] ?? null),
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
                $saveBankId,
                $saveBankNama,
                $saveBankNorek,
                $saveBankAn,
                $catatan,
            ]);
        } elseif ($punyaKolomMetode && $punyaKolomEmail) {
            $stmtIns = $db->prepare(
                "INSERT INTO pesanan (
                    kode_pesanan, pengguna_id,
                    nama_penerima, telepon_penerima, email_penerima,
                    alamat_pengiriman, metode_pengiriman, kota_pengiriman, provinsi_pengiriman,
                    lat_tujuan, lng_tujuan, jarak_km, ongkos_kirim, estimasi_kirim,
                    subtotal, total, metode_bayar, catatan, status_pesanan
                 ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,'menunggu')"
            );
            $stmtIns->execute([
                $kodePesanan,
                $penggunaIdInsert,
                $nama,
                $telepon,
                $emailPenerima !== '' ? $emailPenerima : ($pengguna['email'] ?? null),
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

        // Kosongkan keranjang user
        $db->prepare('DELETE FROM keranjang WHERE pengguna_id = ?')->execute([$pengguna['id']]);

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

    $items         = $verifiedItems;
    $subtotal      = $subtotalDb;
    $redirectBayar = APP_URL . '/pembayaran.php?id=' . $pesananId;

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
                'email'      => $emailPenerima !== '' ? $emailPenerima : ($pengguna['email'] ?? ''),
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

$metodeDefault      = $checkoutInput['metode_pengiriman'] ?? 'kirim';
$metodeBayarDefault = $checkoutInput['metode_bayar'] ?? '';
$bankDefaultId      = (int)($checkoutInput['rekening_bank_id'] ?? 0);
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

                <!-- 1. Metode Penerimaan & Aturan Ongkir -->
                <div class="checkout-section">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="mb-0"><i class="fas fa-shipping-fast me-2"></i>Metode Penerimaan</h5>
                        <button type="button" class="btn btn-sm btn-outline-warning text-dark fw-600"
                                data-bs-toggle="modal" data-bs-target="#modalInfoOngkir">
                            <i class="fas fa-info-circle me-1"></i>Rincian Aturan Ongkir
                        </button>
                    </div>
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
                                            <?php if ($subtotal > $tier2Ongkir): ?>
                                                Gratis ongkir s.d. 40 km (&gt; 40 km diskon 50%)
                                            <?php elseif ($memenuhiMinKirim): ?>
                                                Gratis ongkir s.d. 20 km (&gt; 20 km diskon 50%)
                                            <?php else: ?>
                                                Tarif normal <?= formatRupiah($ongkirCfg['per_km']) ?>/km (min. <?= formatRupiah($ongkirCfg['minimum']) ?>)
                                            <?php endif ?>
                                        </div>
                                        <div class="mt-2">
                                            <?php if ($subtotal > $tier2Ongkir): ?>
                                                <span class="badge bg-success">Gratis Ongkir s.d. 40 km ✓</span>
                                            <?php elseif ($memenuhiMinKirim): ?>
                                                <span class="badge bg-success">Gratis Ongkir s.d. 20 km ✓</span>
                                            <?php else: ?>
                                                <span class="badge bg-warning text-dark">Tarif Normal Sesuai Jarak</span>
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
                                        <div class="small text-muted">Ambil langsung di <?= bersihkan(TOKO_ALAMAT) ?></div>
                                        <div class="mt-2">
                                            <span class="badge bg-success">Ongkir Rp 0</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php if ($subtotal > $tier2Ongkir): ?>
                        <div class="alert alert-success small mt-3 mb-0">
                            <i class="fas fa-check-circle me-1"></i>
                            Total belanja di atas <?= formatRupiah($tier2Ongkir) ?>: <strong>gratis ongkir s.d. 40 km</strong> (jarak &gt; 40 km dikenakan 50% tarif normal untuk kelebihan jarak).
                        </div>
                    <?php elseif ($memenuhiMinKirim): ?>
                        <div class="alert alert-info small mt-3 mb-0">
                            <i class="fas fa-check-circle me-1"></i>
                            Anda mendapat <strong>gratis ongkir s.d. 20 km</strong>! Tambah belanja <strong><?= formatRupiah($kurangTier2) ?></strong> lagi untuk gratis ongkir s.d. 40 km.
                        </div>
                    <?php else: ?>
                        <div class="alert alert-info small mt-3 mb-0">
                            <i class="fas fa-info-circle me-1"></i>
                            Total belanja di bawah <?= formatRupiah($minOrderKirim) ?> dikenakan tarif normal sesuai jarak. Tambah belanja <strong><?= formatRupiah($kurangTier1) ?></strong> untuk gratis ongkir s.d. 20 km, atau pilih <strong>Ambil Sendiri di Toko</strong>.
                        </div>
                    <?php endif ?>
                </div>

                <!-- 2. Data Penerima -->
                <div class="checkout-section">
                    <h5><i class="fas fa-user me-2"></i>Data Penerima</h5>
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
                            <label class="form-label">
                                Email Konfirmasi <span class="text-muted small">(Untuk notifikasi pesanan otomatis)</span>
                            </label>
                            <input type="email" name="email_penerima" class="form-control"
                                   placeholder="email@contoh.com"
                                   value="<?= $val('email_penerima', $pengguna['email'] ?? '') ?>">
                            <div class="form-text">Pesan konfirmasi pesanan &amp; estimasi pengiriman dikirim otomatis ke email ini.</div>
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
                        <div class="small text-muted mt-1"><i class="fas fa-map-marker-alt text-warning me-1"></i><?= bersihkan(TOKO_ALAMAT) ?> (Plus Code: <?= bersihkan(TOKO_PLUS_CODE) ?>)</div>
                        <div class="small text-muted"><i class="fas fa-clock text-warning me-1"></i>Jam Operasional: <?= bersihkan(TOKO_JAM_BUKA) ?></div>
                        <div class="small text-success fw-600 mt-2"><i class="fas fa-check-circle me-1"></i>Tunjukkan Kode Pesanan kepada petugas kasir/gudang saat mengambil barang.</div>
                    </div>
                </div>

                <!-- 4. Metode Pembayaran -->
                <div class="checkout-section">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h5 class="mb-0"><i class="fas fa-credit-card me-2"></i>Metode Pembayaran</h5>
                        <span class="badge bg-info text-dark">Non-Tunai</span>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="metode-bayar-item <?= $metodeBayarDefault === 'midtrans' ? 'selected' : '' ?>" onclick="pilihMetode('midtrans', this)">
                                <input type="radio" name="metode_bayar" value="midtrans" id="midtrans" class="d-none" <?= $metodeBayarDefault === 'midtrans' ? 'checked' : '' ?>>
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
                            <div class="metode-bayar-item <?= $metodeBayarDefault === 'transfer' ? 'selected' : '' ?>" onclick="pilihMetode('transfer', this)">
                                <input type="radio" name="metode_bayar" value="transfer" id="transfer" class="d-none" <?= $metodeBayarDefault === 'transfer' ? 'checked' : '' ?>>
                                <div class="d-flex align-items-center gap-3">
                                    <div class="metode-icon"><i class="fas fa-university"></i></div>
                                    <div>
                                        <div class="fw-700">Transfer Bank</div>
                                        <div class="text-muted small">
                                            <?php if (!empty($daftarBankAktif)): ?>
                                                <?= bersihkan(implode(' · ', array_unique(array_column($daftarBankAktif, 'nama_bank')))) ?>
                                            <?php else: ?>
                                                Belum ada rekening aktif
                                            <?php endif ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="mt-2 small text-muted">
                                    <?= !empty($daftarBankAktif) ? 'Pilih bank tujuan transfer di bawah' : 'Sementara tidak tersedia' ?>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Sub-pilihan Rekening Bank Transfer (Muncul saat Transfer Bank dipilih) -->
                    <div id="boxPilihBankTransfer" class="mt-3 pt-3 border-top <?= $metodeBayarDefault === 'transfer' ? '' : 'd-none' ?>">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span class="fw-700 small text-dark"><i class="fas fa-landmark me-1 text-warning"></i>Pilih Rekening Bank Tujuan Transfer</span>
                            <span class="badge bg-warning text-dark">Wajib Dipilih</span>
                        </div>
                        <?php if (empty($daftarBankAktif)): ?>
                            <div class="alert alert-warning small mb-0">
                                <i class="fas fa-exclamation-triangle me-1"></i>
                                Belum ada rekening bank aktif yang tersedia saat ini. Silakan pilih <strong>Bayar Online</strong> atau hubungi admin toko.
                            </div>
                        <?php else: ?>
                            <div class="row g-2" id="daftarBankCards">
                                <?php foreach ($daftarBankAktif as $bk):
                                    $isBankSelected = ($bankDefaultId === (int)$bk['id']);
                                ?>
                                <div class="col-md-6">
                                    <div class="bank-opsi-card border rounded-3 p-3 h-100 <?= $isBankSelected ? 'border-warning bg-warning-subtle' : 'bg-light' ?>"
                                         style="cursor:pointer;transition:.2s"
                                         onclick="pilihBankTransfer(this)"
                                         data-bank-id="<?= (int)$bk['id'] ?>"
                                         data-bank-nama="<?= bersihkan($bk['nama_bank']) ?>"
                                         data-bank-norek="<?= bersihkan($bk['nomor_rekening']) ?>"
                                         data-bank-an="<?= bersihkan($bk['atas_nama']) ?>">
                                        <div class="d-flex align-items-center justify-content-between gap-2">
                                            <label class="d-flex align-items-center gap-2 mb-0 fw-700 text-dark" style="cursor:pointer">
                                                <input type="radio"
                                                       name="rekening_bank_id"
                                                       value="<?= (int)$bk['id'] ?>"
                                                       class="form-check-input js-bank-radio mt-0"
                                                       <?= $isBankSelected ? 'checked' : '' ?>>
                                                <span><?= bersihkan($bk['nama_bank']) ?></span>
                                            </label>
                                            <span class="badge bg-white text-dark border font-monospace"><?= bersihkan($bk['nomor_rekening']) ?></span>
                                        </div>
                                        <div class="small text-muted mt-1">a.n. <?= bersihkan($bk['atas_nama'] ?: APP_NAME) ?></div>
                                    </div>
                                </div>
                                <?php endforeach ?>
                            </div>

                            <!-- Detail Rekening Terpilih & Total Bayar + Tombol Salin -->
                            <div id="detailBankTerpilih" class="mt-3 p-3 rounded-3 border border-warning bg-light d-none">
                                <div class="row g-2 align-items-center">
                                    <div class="col-sm-7">
                                        <div class="small text-muted">Rekening Tujuan Transfer</div>
                                        <div class="fw-800 text-dark fs-6" id="prevBankNama">-</div>
                                        <div class="d-flex align-items-center gap-2 mt-1 flex-wrap">
                                            <span class="font-monospace fw-800 fs-5 text-dark" id="prevBankNorek">-</span>
                                            <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" onclick="salinRekeningCheckout()">
                                                <i class="fas fa-copy me-1"></i>Salin
                                            </button>
                                        </div>
                                        <div class="small text-muted mt-1">Atas Nama: <strong class="text-dark" id="prevBankAn">-</strong></div>
                                    </div>
                                    <div class="col-sm-5 text-sm-end border-top pt-2 pt-sm-0 border-sm-0">
                                        <div class="small text-muted">Total yang Harus Dibayar</div>
                                        <div class="fw-800 fs-5 text-warning" id="total-bank-summary"><?= formatRupiah($subtotal) ?></div>
                                        <div class="small text-muted">(termasuk ongkir saat ini)</div>
                                    </div>
                                </div>
                            </div>
                        <?php endif ?>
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
                                <img src="<?= urlGambar($i['gambar_utama']) ?>"
                                     alt="<?= bersihkan($i['nama']) ?>"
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
                        <i class="fas fa-shield-alt me-1"></i>Transaksi Anda aman &amp; terenkripsi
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
const TIER1_ONGKIR     = <?= (float)$ongkirCfg['tier1'] ?>;
const TIER2_ONGKIR     = <?= (float)$ongkirCfg['tier2'] ?>;
const SUBTOTAL         = <?= (float)$subtotal ?>;
const TOKO_ALAMAT_STR  = <?= json_encode(TOKO_ALAMAT) ?>;

let metodePengirimanAktif = <?= json_encode($metodeDefault) ?>;
let ongkirTerakhir        = 0;
let jarakTerakhir         = 0;

const fmtRp = n => 'Rp ' + Math.round(n).toLocaleString('id-ID');
const tarifNormalJs = km => Math.max(Math.round(Math.max(0, km) * ONGKIR_PER_KM), ONGKIR_MINIMUM);
const hitungOngkirJs = km => {
    const d = Math.max(0, km);
    if (SUBTOTAL < TIER1_ONGKIR) return tarifNormalJs(d);
    if (SUBTOTAL <= TIER2_ONGKIR) return d <= 20 ? 0 : Math.round(0.5 * tarifNormalJs(d - 20));
    return d <= 40 ? 0 : Math.round(0.5 * tarifNormalJs(d - 40));
};

function pilihPengiriman(metode) {
    metodePengirimanAktif = metode;

    const radioKirim = document.getElementById('radioKirim');
    const radioAmbil = document.getElementById('radioAmbil');
    const cardKirim  = document.getElementById('card-kirim');
    const cardAmbil  = document.getElementById('card-ambil');
    if (radioKirim) radioKirim.checked = (metode === 'kirim');
    if (radioAmbil) radioAmbil.checked = (metode === 'ambil');
    if (cardKirim)  cardKirim.classList.toggle('selected', metode === 'kirim');
    if (cardAmbil)  cardAmbil.classList.toggle('selected', metode === 'ambil');

    const blokAlamat = document.getElementById('blok-alamat-kirim');
    const blokAmbil  = document.getElementById('blok-ambil-toko');

    if (metode === 'ambil' && blokAmbil) {
        blokAlamat.classList.add('d-none');
        blokAmbil.classList.remove('d-none');
        document.getElementById('hidOngkir').value = '0';
        document.getElementById('hidJarak').value  = '0';
        document.getElementById('ongkir-summary').innerHTML = '<span class="badge bg-success">GRATIS (Ambil di Toko)</span>';
        document.getElementById('total-summary').textContent = fmtRp(SUBTOTAL);
        updateTotalBankPreview(0);
    } else {
        blokAlamat.classList.remove('d-none');
        if (blokAmbil) blokAmbil.classList.add('d-none');
        setTimeout(() => map.invalidateSize(), 150);
        if (jarakTerakhir > 0) {
            ongkirTerakhir = hitungOngkirJs(jarakTerakhir);
            document.getElementById('hidOngkir').value = Math.round(ongkirTerakhir);
            document.getElementById('hidJarak').value  = jarakTerakhir.toFixed(2);
            document.getElementById('ongkir-summary').textContent = ongkirTerakhir === 0 ? 'GRATIS 🎉' : fmtRp(ongkirTerakhir);
            document.getElementById('total-summary').textContent  = fmtRp(SUBTOTAL + ongkirTerakhir);
            updateTotalBankPreview(ongkirTerakhir);
        } else {
            document.getElementById('hidOngkir').value = '0';
            document.getElementById('ongkir-summary').innerHTML = '<span class="text-muted small">Pilih lokasi</span>';
            document.getElementById('total-summary').textContent = fmtRp(SUBTOTAL);
            updateTotalBankPreview(0);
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
 .bindPopup(`<b>🏪 TB. Agung Jaya</b><br><small>${TOKO_ALAMAT_STR}</small>`);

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
        updateTotalBankPreview(ongkir);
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

function updateTotalBankPreview(ongkirNom) {
    const elBankTotal = document.getElementById('total-bank-summary');
    if (elBankTotal) {
        const nom = Number.isFinite(Number(ongkirNom)) ? Number(ongkirNom) : 0;
        elBankTotal.textContent = fmtRp(SUBTOTAL + nom);
    }
}

function pilihBankTransfer(cardEl) {
    if (!cardEl) return;
    document.querySelectorAll('.bank-opsi-card').forEach(c => {
        c.classList.remove('border-warning', 'bg-warning-subtle');
        c.classList.add('bg-light');
    });
    cardEl.classList.remove('bg-light');
    cardEl.classList.add('border-warning', 'bg-warning-subtle');

    const radio = cardEl.querySelector('.js-bank-radio');
    if (radio) radio.checked = true;

    const det = document.getElementById('detailBankTerpilih');
    if (det) {
        document.getElementById('prevBankNama').textContent  = cardEl.dataset.bankNama || '-';
        document.getElementById('prevBankNorek').textContent = cardEl.dataset.bankNorek || '-';
        document.getElementById('prevBankAn').textContent    = cardEl.dataset.bankAn || '-';
        const curOngkir = metodePengirimanAktif === 'kirim' ? Number(document.getElementById('hidOngkir').value || 0) : 0;
        updateTotalBankPreview(curOngkir);
        det.classList.remove('d-none');
    }
}

function salinRekeningCheckout() {
    const el = document.getElementById('prevBankNorek');
    const norek = (el ? el.textContent : '').trim();
    if (!norek || norek === '-') return;
    const notifOk = () => Swal.fire({icon:'success', title:'Disalin!', text:'Nomor rekening ' + norek + ' berhasil disalin.', timer:1500, showConfirmButton:false});
    if (navigator.clipboard && navigator.clipboard.writeText) {
        navigator.clipboard.writeText(norek).then(notifOk).catch(() => fallbackCopyEl(el, notifOk));
    } else {
        fallbackCopyEl(el, notifOk);
    }
}

function fallbackCopyEl(el, onDone) {
    if (!el) return;
    const range = document.createRange();
    range.selectNodeContents(el);
    const sel = window.getSelection();
    sel.removeAllRanges();
    sel.addRange(range);
    try { document.execCommand('copy'); } catch (e) {}
    sel.removeAllRanges();
    if (typeof onDone === 'function') onDone();
}

function pilihMetode(val, el) {
    document.querySelectorAll('.metode-bayar-item').forEach(e => e.classList.remove('selected'));
    el.classList.add('selected');
    document.getElementById(val).checked = true;

    const boxBank = document.getElementById('boxPilihBankTransfer');
    if (boxBank) {
        boxBank.classList.toggle('d-none', val !== 'transfer');
    }
}

// Init jika ada bank terpilih dari input sebelumnya
const checkedBankInit = document.querySelector('.js-bank-radio:checked');
if (checkedBankInit) {
    pilihBankTransfer(checkedBankInit.closest('.bank-opsi-card'));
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

    const metodeChecked = document.querySelector('input[name="metode_bayar"]:checked');
    if (!metodeChecked) {
        e.preventDefault();
        Swal.fire({
            icon: 'warning',
            title: 'Pilih Metode Pembayaran',
            confirmButtonColor: '#f59e0b',
        });
        return;
    }

    if (metodeChecked.value === 'transfer') {
        const bankChecked = document.querySelector('input[name="rekening_bank_id"]:checked');
        if (!bankChecked) {
            e.preventDefault();
            const boxBank = document.getElementById('boxPilihBankTransfer');
            if (boxBank) {
                boxBank.classList.remove('d-none');
                boxBank.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
            Swal.fire({
                icon: 'warning',
                title: 'Pilih Rekening Bank',
                text: 'Silakan pilih bank tujuan transfer terlebih dahulu sebelum membuat pesanan.',
                confirmButtonColor: '#f59e0b',
            });
            return;
        }
    }

    const btn = document.getElementById('btnCheckout');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Memproses...';
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
