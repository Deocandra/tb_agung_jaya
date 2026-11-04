<?php

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

requireLogin();
$db       = getDB();
$pengguna = getPengguna();

$stmt = $db->prepare(
    'SELECT k.*, p.nama, p.harga, p.stok, p.satuan, p.berat_kg, p.gambar_utama, p.slug
     FROM keranjang k JOIN produk p ON p.id = k.produk_id
     WHERE k.pengguna_id = ?'
);
$stmt->execute([$pengguna['id']]);
$items = $stmt->fetchAll();

if (empty($items)) {
    redirectDenganPesan(APP_URL . '/keranjang.php', 'warning', 'Keranjang Anda kosong.');
}

$subtotal   = array_sum(array_map(fn($i) => $i['jumlah'] * $i['harga'], $items));
$totalBerat = array_sum(array_map(fn($i) => $i['jumlah'] * $i['berat_kg'], $items));
$csrf       = generateCSRF();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        redirectDenganPesan(APP_URL . '/checkout.php', 'error', 'Token keamanan tidak valid.');
    }

    $nama        = trim($_POST['nama_penerima']   ?? '');
    $telepon     = trim($_POST['telepon_penerima'] ?? '');
    $alamat      = trim($_POST['alamat']           ?? '');  // name='alamat' di form
    $kota        = trim($_POST['kota']             ?? '');  // name='kota' di form
    $provinsi    = trim($_POST['provinsi']         ?? '');  // name='provinsi' di form
    $lat         = (float)($_POST['lat']           ?? 0);  // name='lat' di form
    $lng         = (float)($_POST['lng']           ?? 0);  // name='lng' di form
    $jarakKm     = (float)($_POST['jarak_km']      ?? 0);
    $ongkir      = (float)($_POST['ongkir']        ?? 0);  // name='ongkir' di form
    $metodeBayar = $_POST['metode_bayar']          ?? '';
    $catatan     = trim($_POST['catatan']          ?? '');

    $err = [];

    // ---- Validasi Regex (server-side) ----
    $errNama = validasiRegex($nama, REGEX_NAMA, 'Nama Penerima');
    if ($errNama) $err[] = $errNama;

    $errTelepon = validasiRegex($telepon, REGEX_TELEPON, 'Nomor Telepon');
    if ($errTelepon) $err[] = $errTelepon;

    $errAlamat = validasiRegex($alamat, REGEX_ALAMAT, 'Alamat Pengiriman');
    if ($errAlamat) $err[] = $errAlamat;

    $errKota = validasiRegex($kota, REGEX_KOTA, 'Kota');
    if ($errKota) $err[] = $errKota;

    if ($provinsi !== '' && !preg_match(REGEX_KOTA, $provinsi)) {
        $err[] = 'Provinsi hanya boleh berisi huruf dan spasi.';
    }

    if (!in_array($metodeBayar, ['midtrans','transfer'])) {
        $err[] = 'Pilih metode pembayaran.';
    }

    // Simpan nilai POST ke session agar tidak hilang setelah redirect
    if (!empty($err)) {
        $_SESSION['checkout_error'] = $err;
        $_SESSION['checkout_input'] = [
            'nama_penerima'   => $nama,
            'telepon_penerima'=> $telepon,
            'alamat'          => $alamat,
            'kota'            => $kota,
            'provinsi'        => $provinsi,
        ];
        header('Location: checkout.php'); exit;
    }


    try {
        $sp = $db->prepare('CALL sp_buat_pesanan(?,?,?,?,?,?,?,?,?,?,?,?,@kode,@pid,@status,@pesan)');
        $sp->execute([
            $pengguna['id'], $nama,     $telepon,  $alamat,
            $kota,           $provinsi, $lat,      $lng,
            $jarakKm,        $ongkir,   $metodeBayar, $catatan
        ]);
        $sp->closeCursor();
        $row = $db->query('SELECT @kode AS kode,@pid AS pid,@status AS status,@pesan AS pesan')->fetch();
    } catch (PDOException $e) {
        error_log('[Checkout SP Error] ' . $e->getMessage());
        redirectDenganPesan(APP_URL . '/checkout.php', 'error',
            'Terjadi kesalahan sistem saat memproses pesanan. Silakan coba lagi atau hubungi CS.');
    }

    if (!$row || $row['status'] !== 'OK') {
        $pesanError = $row['pesan'] ?? 'Terjadi kesalahan saat memproses pesanan.';
        redirectDenganPesan(APP_URL . '/checkout.php', 'error', $pesanError);
    }

    $pesananId = $row['pid']; $kodePesanan = $row['kode'];
    $total     = $subtotal + $ongkir;

    
   if ($metodeBayar === 'midtrans') {

    // VALIDASI DATA
    if ($total <= 0) {
        redirectDenganPesan(APP_URL.'/checkout.php','error','Total pembayaran tidak valid.');
    }

    if (!$kodePesanan) {
        redirectDenganPesan(APP_URL.'/checkout.php','error','Kode pesanan tidak valid.');
    }

    // SET ENDPOINT MIDTRANS
    $snapUrl = MIDTRANS_IS_PROD
        ? 'https://app.midtrans.com/snap/v1/transactions'
        : 'https://app.sandbox.midtrans.com/snap/v1/transactions';

    // AUTHORIZATION
    $serverKey = base64_encode(MIDTRANS_SERVER_KEY . ':');

    // PAYLOAD
    $payload = [
        'transaction_details' => [
            'order_id' => $kodePesanan,
            'gross_amount' => (int)$total
        ],
        'customer_details' => [
            'first_name' => $nama,
            'phone' => $telepon,
            'email' => $pengguna['email']
        ],
        'item_details' => array_map(function($i){
            return [
                'id' => $i['produk_id'],
                'price' => (int)$i['harga'],
                'quantity' => (int)$i['jumlah'],
                'name' => substr($i['nama'],0,50)
            ];
        }, $items),
        'callbacks' => [
            'finish' => APP_URL.'/pesanan.php?bayar=1'
        ]
    ];

    // tambahkan ongkir jika ada
    if ($ongkir > 0) {
        $payload['item_details'][] = [
            'id' => 'ONGKIR',
            'price' => (int)$ongkir,
            'quantity' => 1,
            'name' => 'Ongkos Kirim'
        ];
    }

    // CURL REQUEST
    $ch = curl_init($snapUrl);

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: Basic ' . $serverKey
        ],
        CURLOPT_POSTFIELDS => json_encode($payload)
    ]);

    $response = curl_exec($ch);

    // ERROR HANDLING
    if (curl_errno($ch)) {
        $curlErr = curl_error($ch);
        curl_close($ch);
        error_log('Midtrans CURL Error: ' . $curlErr);
        // Pesanan sudah terbuat — arahkan ke pembayaran, bukan balik ke checkout
        header('Location: ' . APP_URL . '/pembayaran.php?id=' . $pesananId);
        exit;
    }

    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $result = json_decode($response, true);

    // VALIDASI RESPONSE MIDTRANS
    if ($http_code !== 201) {
        error_log('Midtrans Error ' . $http_code . ': ' . $response);
        // Pesanan sudah terbuat — arahkan ke pembayaran, bukan balik ke checkout
        header('Location: ' . APP_URL . '/pembayaran.php?id=' . $pesananId);
        exit;
    }

    if (!isset($result['token'])) {
        error_log('Midtrans: token tidak ada dalam respons: ' . $response);
        // Pesanan sudah terbuat — arahkan ke pembayaran, bukan balik ke checkout
        header('Location: ' . APP_URL . '/pembayaran.php?id=' . $pesananId);
        exit;
    }

    // SIMPAN TOKEN
    $snapToken = $result['token'];

    $db->prepare('UPDATE pesanan SET midtrans_order_id=?, midtrans_token=? WHERE id=?')
       ->execute([$kodePesanan, $snapToken, $pesananId]);

    // REDIRECT KE PEMBAYARAN
    header('Location: ' . APP_URL . '/pembayaran.php?id=' . $pesananId);
    exit;
}

    // ---- TRANSFER MANUAL: redirect ke halaman pembayaran ----
    header('Location: ' . APP_URL . '/pembayaran.php?id=' . $pesananId);
    exit;
}

$checkoutErrors = $_SESSION['checkout_error'] ?? [];
$checkoutInput  = $_SESSION['checkout_input']  ?? [];
unset($_SESSION['checkout_error'], $_SESSION['checkout_input']);

// Helper: ambil nilai input (prioritas: POST tersimpan > data profil)
$val = fn(string $key, string $fallback = '') =>
    htmlspecialchars($checkoutInput[$key] ?? $fallback, ENT_QUOTES, 'UTF-8');
$pageTitle = 'Checkout';
require_once __DIR__ . '/includes/header.php';

?>

<!-- Leaflet CSS — dari cdnjs, gratis tanpa API key -->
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

/* Autocomplete dropdown Nominatim */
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

/* Kotak hasil ongkir */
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
#ongkir-result .jarak-info { font-size: 13px; opacity: .8; }
#ongkir-result .ongkir-nominal { font-size: 24px; font-weight: 800; }

/* Spinner loading saat hitung rute */
#rute-loading {
    display: none;
    font-size: 12px;
    color: var(--gray);
    align-items: center;
    gap: 6px;
    margin-top: 8px;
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
        <input type="hidden" name="lat"      id="hidLat"    value="">
        <input type="hidden" name="lng"      id="hidLng"    value="">
        <input type="hidden" name="jarak_km" id="hidJarak"  value="0">
        <input type="hidden" name="ongkir"   id="hidOngkir" value="0">

        <div class="row g-4">

            <!-- ====== KIRI: FORM ====== -->
            <div class="col-lg-7">

                <!-- Alamat Pengiriman -->
                <div class="checkout-section">
                    <h5><i class="fas fa-map-marker-alt me-2"></i>Alamat Pengiriman</h5>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Nama Penerima *</label>
                            <input type="text" name="nama_penerima" class="form-control" required
                                   value="<?= $val('nama_penerima', $pengguna['nama']) ?>"
                                   pattern="[a-zA-Z\s]+" title="Hanya huruf dan spasi"
                                   data-validate="nama" data-label="Nama Penerima">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Nomor Telepon *</label>
                            <input type="tel" name="telepon_penerima" class="form-control" required
                                   value="<?= $val('telepon_penerima', $pengguna['telepon'] ?? '') ?>"
                                   pattern="(08|628)[0-9]{8,13}" title="Diawali 08 atau 628, 10-15 digit"
                                   data-validate="telepon" data-label="Nomor Telepon">
                        </div>

                        <!-- Pencarian alamat dengan Nominatim autocomplete -->
                        <div class="col-12">
                            <div class="position-relative">
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0">
                                        <i class="fas fa-search text-warning"></i>
                                    </span>
                                    <input type="text" id="inputCari" class="form-control border-start-0"
                                           placeholder="Ketik nama jalan, kelurahan, kota..."
                                           autocomplete="off">
                                    <button type="button" class="btn btn-warning" id="btnCari">
                                        Cari
                                    </button>
                                </div>
                                <div class="ac-dropdown" id="acDropdown"></div>
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label">Alamat Lengkap *</label>
                            <input type="text" name="alamat" id="inpAlamat" class="form-control" required
                                   placeholder="Terisi otomatis saat Anda pilih lokasi di peta"
                                   value="<?= $val('alamat', $pengguna['alamat'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Kota *</label>
                            <input type="text" name="kota" id="inpKota" class="form-control" required
                                   value="<?= $val('kota', $pengguna['kota'] ?? '') ?>"
                                   data-validate="kota" data-label="Kota">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Provinsi</label>
                            <input type="text" name="provinsi" id="inpProvinsi" class="form-control"
                                   value="<?= $val('provinsi', $pengguna['provinsi'] ?? '') ?>"
                                   data-validate="kota" data-label="Provinsi" data-required="false">
                        </div>
                    </div>

                    <!-- ====== PETA LEAFLET + OPENSTREETMAP ====== -->
                    <div class="mt-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label mb-0 fw-600">
                                <i class="fas fa-map me-1 text-warning"></i>
                                Pilih Lokasi di Peta
                            </label>
                            <button type="button" class="btn btn-sm btn-outline-success"
                                    onclick="gunakanLokasiku()">
                                <i class="fas fa-location-arrow me-1"></i>Lokasi Saya
                            </button>
                        </div>
                        <div id="map-checkout"></div>
                        <div class="form-text">
                            <i class="fas fa-hand-pointer me-1 text-warning"></i>
                            Klik peta untuk menentukan titik pengiriman · Pin merah bisa digeser untuk presisi lebih baik
                        </div>

                        <!-- Loading rute -->
                        <div id="rute-loading">
                            <i class="fas fa-spinner fa-spin text-warning"></i>
                            Menghitung rute & ongkos kirim...
                        </div>

                        <!-- Hasil ongkir -->
                        <div id="ongkir-result" class="d-none">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <div>
                                    <div class="fw-600 mb-1">
                                        <i class="fas fa-route me-2"></i>Rute ke lokasi Anda
                                    </div>
                                    <div class="jarak-info">
                                        Jarak: <strong id="txt-jarak">–</strong>
                                        &nbsp;·&nbsp;
                                        Estimasi: <strong id="txt-durasi">–</strong>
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

                <!-- Metode Pembayaran -->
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
                                <div class="mt-2">
                                    <!-- <span class="badge bg-success">Midtrans</span>
                                    <span class="badge bg-info">Aman</span> -->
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

                <!-- Catatan -->
                <div class="checkout-section">
                    <h5><i class="fas fa-sticky-note me-2"></i>Catatan (Opsional)</h5>
                    <textarea name="catatan" class="form-control" rows="3"
                              placeholder="Catatan tambahan untuk kurir..."></textarea>
                </div>
            </div>

            <!-- ====== KANAN: RINGKASAN ====== -->
            <div class="col-lg-5">
                <div class="order-summary">
                    <h5 class="fw-700 mb-3">Ringkasan Pesanan</h5>
                    <?php foreach ($items as $i): ?>
                        <div class="d-flex justify-content-between align-items-start mb-2 small">
                            <div class="d-flex gap-2 align-items-center flex-grow-1">
                                <img src="<?= $i['gambar_utama'] ? UPLOAD_URL.$i['gambar_utama'] : 'https://via.placeholder.com/40' ?>"
                                     style="width:40px;height:40px;object-fit:cover;border-radius:6px">
                                <div>
                                    <div class="fw-600" style="font-size:12px"><?= bersihkan($i['nama']) ?></div>
                                    <div class="text-muted"><?= $i['jumlah'] ?> × <?= formatRupiah($i['harga']) ?></div>
                                </div>
                            </div>
                            <div class="fw-600 text-nowrap"><?= formatRupiah($i['jumlah'] * $i['harga']) ?></div>
                        </div>
                    <?php endforeach ?>
                    <hr>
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
                    <button type="submit" class="btn btn-warning w-100 py-2 mt-3 fw-700" id="btnCheckout">
                        <i class="fas fa-lock me-2"></i>Buat Pesanan
                    </button>
                    <p class="text-center text-muted mt-2" style="font-size:11px">
                        <i class="fas fa-shield-alt me-1"></i>Transaksi Anda dilindungi enkripsi SSL
                    </p>
                    <div class="alert alert-light border mt-3 p-2 small mb-0">
                        <i class="fas fa-box me-1"></i>Total berat: <?= number_format($totalBerat, 1) ?> kg
                    </div>
                </div>
            </div>

        </div>
    </form>
</div>

<!-- Leaflet JS — gratis, tanpa API key -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
<script>
'use strict';

// ---------- Konstanta dari PHP ----------
const TOKO_LAT         = <?= TOKO_LAT ?>;
const TOKO_LNG         = <?= TOKO_LNG ?>;
const ONGKIR_PER_KM    = <?= ONGKIR_PER_KM ?>;
const ONGKIR_MINIMUM   = <?= ONGKIR_MINIMUM ?>;
const ONGKIR_GRATIS_KM = <?= ONGKIR_GRATIS_KM ?>;
const SUBTOTAL         = <?= $subtotal ?>;
const TOKO_ALAMAT_STR  = <?= json_encode(TOKO_ALAMAT) ?>;

const fmtRp = n => 'Rp ' + Math.round(n).toLocaleString('id-ID');
const hitungOngkir = km => km <= ONGKIR_GRATIS_KM ? 0 : Math.max(Math.round(km * ONGKIR_PER_KM), ONGKIR_MINIMUM);

// ---------- Inisialisasi Peta Leaflet + OpenStreetMap ----------
const map = L.map('map-checkout', { center: [TOKO_LAT, TOKO_LNG], zoom: 13 });

L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '© <a href="https://openstreetmap.org/copyright">OpenStreetMap</a>',
    maxZoom: 19,
}).addTo(map);

// Marker toko — ikon kuning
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

// Marker tujuan — ikon merah, bisa digeser
const mkTujuan = L.divIcon({
    className: '',
    html: `<div style="width:30px;height:30px;background:#ef4444;border-radius:50% 50% 50% 0;
            transform:rotate(-45deg);border:3px solid white;box-shadow:0 2px 10px rgba(0,0,0,.3)"></div>`,
    iconSize: [30,30], iconAnchor: [15,30], popupAnchor: [0,-32],
});

let markerTujuan = null;
let garisRute    = null;

// ---------- Set titik tujuan ----------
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

    // Reverse geocode jika tidak ada alamat
    if (!alamatStr) alamatStr = await reverseGeocode(lat, lng);
    if (alamatStr)  {
        document.getElementById('inpAlamat').value = alamatStr;
    }

    map.fitBounds([[TOKO_LAT, TOKO_LNG],[lat, lng]], { padding:[50,50] });

    // Hitung rute
    document.getElementById('rute-loading').style.display = 'flex';
    await hitungRuteOSRM(lat, lng);
    document.getElementById('rute-loading').style.display = 'none';
}

// ---------- OSRM: Hitung rute nyata (gratis, tanpa key) ----------
async function hitungRuteOSRM(lat2, lng2) {
    try {
        const url = `https://router.project-osrm.org/route/v1/driving/` +
                    `${TOKO_LNG},${TOKO_LAT};${lng2},${lat2}` +
                    `?overview=full&geometries=geojson`;
        const res  = await fetch(url, { signal: AbortSignal.timeout(8000) });
        const data = await res.json();

        if (data.code !== 'Ok') throw new Error('OSRM: ' + data.code);

        const route   = data.routes[0];
        const km      = route.distance / 1000;
        const detik   = route.duration;
        const ongkir  = hitungOngkir(km);

        // Gambar garis rute di peta
        garisRute = L.geoJSON(route.geometry, {
            style: { color: ongkir === 0 ? '#22c55e' : '#f59e0b', weight: 4, opacity: .7 }
        }).addTo(map);

        const jam   = Math.floor(detik/3600);
        const menit = Math.floor((detik%3600)/60);
        const durStr = jam > 0 ? `${jam} jam ${menit} menit` : `${menit} menit`;

        tampilHasil(km, durStr, ongkir);

    } catch {
        // Fallback Haversine jika OSRM tidak bisa dijangkau
        fallbackHaversine(lat2, lng2);
    }
}

// ---------- Haversine fallback ----------
function fallbackHaversine(lat2, lng2) {
    const R = 6371, toRad = x => x * Math.PI/180;
    const dLat = toRad(lat2 - TOKO_LAT), dLng = toRad(lng2 - TOKO_LNG);
    const a = Math.sin(dLat/2)**2 +
              Math.cos(toRad(TOKO_LAT))*Math.cos(toRad(lat2))*Math.sin(dLng/2)**2;
    const km = R * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1-a));
    tampilHasil(km, '(estimasi)', hitungOngkir(km));
}

// ---------- Tampilkan hasil ongkir ----------
function tampilHasil(km, durStr, ongkir) {
    document.getElementById('hidJarak').value  = km.toFixed(2);
    document.getElementById('hidOngkir').value = Math.round(ongkir);

    const box = document.getElementById('ongkir-result');
    box.classList.remove('d-none', 'gratis');
    if (ongkir === 0) box.classList.add('gratis');

    document.getElementById('txt-jarak').textContent  = km.toFixed(1) + ' km';
    document.getElementById('txt-durasi').textContent = durStr;
    document.getElementById('txt-ongkir').textContent = ongkir === 0 ? 'GRATIS 🎉' : fmtRp(ongkir);
    document.getElementById('ongkir-summary').textContent = ongkir === 0 ? 'GRATIS 🎉' : fmtRp(ongkir);
    document.getElementById('total-summary').textContent  = fmtRp(SUBTOTAL + ongkir);
}

// ---------- Nominatim: Reverse Geocoding ----------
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

// ---------- Nominatim: Search Autocomplete ----------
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
        const url  = `https://nominatim.openstreetmap.org/search` +
                     `?q=${encodeURIComponent(q)}&format=json&addressdetails=1&limit=6&countrycodes=id&accept-language=id`;
        const res  = await fetch(url, { headers:{'Accept-Language':'id'} });
        const data = await res.json();

        dropdown.innerHTML = '';

        if (!data.length) {
            dropdown.innerHTML = `<div class="ac-item"><div class="ac-sub">Tidak ditemukan. Coba kata kunci lain.</div></div>`;
        } else {
            data.forEach(item => {
                const el   = document.createElement('div');
                el.className = 'ac-item';
                const bag  = item.display_name.split(',');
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

// ---------- Isi kota & provinsi ----------
function isiKotaProv(addr) {
    if (!addr) return;
    const kota = addr.city||addr.regency||addr.county||addr.town||addr.village||'';
    const prov = addr.state||addr.province||'';
    if (kota) document.getElementById('inpKota').value     = kota;
    if (prov) document.getElementById('inpProvinsi').value = prov;
}

// ---------- Klik peta ----------
map.on('click', e => setTujuan(e.latlng.lat, e.latlng.lng));

// ---------- Tombol "Lokasi Saya" ----------
function gunakanLokasiku() {
    if (!navigator.geolocation) {
        Swal.fire('Tidak Didukung', 'Browser Anda tidak mendukung fitur geolokasi.', 'warning');
        return;
    }
    Swal.fire({
        title: 'Mengambil Lokasi...',
        text: 'Mohon tunggu sebentar',
        allowOutsideClick: false,
        didOpen: () => Swal.showLoading(),
    });
    navigator.geolocation.getCurrentPosition(
        pos => {
            Swal.close();
            setTujuan(pos.coords.latitude, pos.coords.longitude);
        },
        err => {
            Swal.fire('Gagal', {
                1:'Izin lokasi ditolak.',
                2:'Lokasi tidak tersedia.',
                3:'Waktu habis.'
            }[err.code] || 'Gagal mendapatkan lokasi.', 'warning');
        },
        { timeout:10000, enableHighAccuracy:true }
    );
}

// ---------- Pilih metode bayar ----------
function pilihMetode(val, el) {
    document.querySelectorAll('.metode-bayar-item').forEach(e => e.classList.remove('selected'));
    el.classList.add('selected');
    document.getElementById(val).checked = true;
}

// ---------- Validasi sebelum submit ----------
document.getElementById('formCheckout').addEventListener('submit', function(e) {

    // Validasi alamat & kota wajib diisi sebelum submit
    const alamatVal = document.getElementById('inpAlamat').value.trim();
    const kotaVal   = document.getElementById('inpKota').value.trim();
    if (!alamatVal || !kotaVal) {
        e.preventDefault();
        Swal.fire({
            icon: 'warning',
            title: 'Alamat Belum Lengkap',
            text: 'Isi kolom Alamat Lengkap dan Kota terlebih dahulu.',
            confirmButtonColor: '#f59e0b',
        });
        return;
    }

    // Jika belum pilih lokasi di peta: set koordinat toko sebagai default
    // Ongkir akan dihitung 0 (bisa disesuaikan di backend)
    if (!document.getElementById('hidLat').value) {
        document.getElementById('hidLat').value   = TOKO_LAT;
        document.getElementById('hidLng').value   = TOKO_LNG;
        document.getElementById('hidJarak').value = '0';
        document.getElementById('hidOngkir').value = '0';
    }

    // Validasi metode pembayaran
    if (!document.querySelector('input[name="metode_bayar"]:checked')) {
        e.preventDefault();
        Swal.fire({
            icon: 'warning',
            title: 'Pilih Metode Pembayaran',
            confirmButtonColor: '#f59e0b',
        });
        return;
    }

    // Disable tombol agar tidak dobel submit
    const btn = document.getElementById('btnCheckout');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Memproses...';
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
