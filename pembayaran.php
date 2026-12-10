<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/image_db_helper.php';

$db = getDB();

$pesananId = (int)($_GET['id'] ?? 0);

// ---- Proteksi Server-Side: Wajib Login Sebelum Akses Pembayaran (Tugas 4) ----
if (!cekLogin()) {
    $currentUrl = $_SERVER['REQUEST_URI'] ?? (APP_URL . '/pembayaran.php' . ($pesananId ? '?id=' . $pesananId : ''));
    $_SESSION['redirect_after_login'] = sanitizeRedirectUrl($currentUrl, APP_URL . '/pesanan.php');
    $nextParam = urlencode($_SESSION['redirect_after_login']);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        redirectDenganPesan(
            APP_URL . '/auth/login.php?next=' . $nextParam,
            'error',
            'Silakan login atau daftar terlebih dahulu sebelum melakukan pembayaran.'
        );
    }

    $pageTitle = 'Login Diperlukan untuk Pembayaran';
    require_once __DIR__ . '/includes/header.php';
    ?>
    <div class="container py-5" style="max-width:580px">
        <div class="card border-0 shadow-sm text-center p-4 p-md-5" style="border-radius:16px">
            <div class="mb-3">
                <span class="d-inline-flex align-items-center justify-content-center rounded-circle bg-warning-subtle text-warning" style="width:72px;height:72px;font-size:30px">
                    <i class="fas fa-lock"></i>
                </span>
            </div>
            <h4 class="fw-800 mb-2">Login Diperlukan untuk Mengakses Pembayaran</h4>
            <p class="text-muted small mb-4">
                Halaman pembayaran hanya dapat diakses oleh pelanggan yang sudah login.
                Setelah masuk atau mendaftar, Anda akan langsung diarahkan kembali ke halaman ini.
            </p>
            <div class="d-grid gap-2 d-sm-flex justify-content-sm-center">
                <a href="<?= APP_URL ?>/auth/login.php?next=<?= $nextParam ?>" class="btn btn-warning fw-700 px-4 py-2">
                    <i class="fas fa-sign-in-alt me-2"></i>Login
                </a>
                <a href="<?= APP_URL ?>/auth/register.php?next=<?= $nextParam ?>" class="btn btn-outline-dark fw-600 px-4 py-2">
                    <i class="fas fa-user-plus me-2"></i>Daftar
                </a>
            </div>
        </div>
    </div>
    <?php
    require_once __DIR__ . '/includes/footer.php';
    exit;
}

$uid  = (int)$_SESSION['pengguna_id'];
$csrf = generateCSRF();

$stmt = $db->prepare(
    'SELECT p.*, pg.nama AS pengguna_nama
     FROM pesanan p
     JOIN pengguna pg ON pg.id = p.pengguna_id
     WHERE p.id = ? AND p.pengguna_id = ?'
);
$stmt->execute([$pesananId, $uid]);
$pesanan = $stmt->fetch();
if (!$pesanan) {
    redirectDenganPesan(APP_URL . '/pesanan.php', 'warning', 'Pesanan tidak ditemukan atau bukan milik akun Anda.');
}

// Ambil detail item
$stmtDetail = $db->prepare('SELECT * FROM detail_pesanan WHERE pesanan_id = ?');
$stmtDetail->execute([$pesananId]);
$details = $stmtDetail->fetchAll();
$totalQtyBarang = array_sum(array_map(fn($d) => (int)$d['jumlah'], $details));

// ---- Handle upload bukti transfer (Database Blob + Kompresi) ----
$fileBukti = $_FILES['bukti_transfer'] ?? $_FILES['bukti'] ?? null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $fileBukti && !empty($fileBukti['name'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        redirectDenganPesan(APP_URL . '/pembayaran.php?id=' . $pesananId, 'error', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
    }
    $path = uploadImageToDatabase($db, $fileBukti, 'bukti', 800, 75);
    if ($path) {
        $db->prepare('UPDATE pesanan SET bukti_transfer = ?, tanggal_bayar = NOW(), status_bayar = "pending" WHERE id = ? AND pengguna_id = ?')
           ->execute([$path, $pesananId, $uid]);
        redirectDenganPesan(
            APP_URL . '/pesanan.php?kode=' . urlencode($pesanan['kode_pesanan']) . '&bayar_konfirmasi=1',
            'sukses',
            'Bukti pembayaran berhasil diunggah. Mohon tunggu sekitar 5 menit untuk konfirmasi dari toko beserta estimasi waktu pengiriman barang.'
        );
    } else {
        redirectDenganPesan(APP_URL . '/pembayaran.php?id=' . $pesananId, 'error', 'Upload gagal. Pastikan file gambar (JPG/PNG/WEBP) valid.');
    }
}

$statusJamToko = tokoSedangBuka();

$emailKonfInfo = $_SESSION['email_konfirmasi_info'] ?? null;
unset($_SESSION['email_konfirmasi_info']);

$pageTitle = 'Pembayaran — ' . $pesanan['kode_pesanan'];
require_once __DIR__ . '/includes/header.php';
?>

<div class="container py-4" style="max-width:680px">
    <h3 class="section-title mb-1">Pembayaran</h3>
    <p class="text-muted mb-3">Kode Pesanan: <strong class="text-warning"><?= $pesanan['kode_pesanan'] ?></strong></p>

    <?php if ($emailKonfInfo && ($emailKonfInfo['kode'] ?? '') === $pesanan['kode_pesanan']): ?>
        <?php $mailOk = !empty($emailKonfInfo['status']['terkirim']); ?>
        <div class="alert alert-<?= $mailOk ? 'success' : 'info' ?> small d-flex align-items-start gap-2 mb-3">
            <i class="fas fa-envelope mt-1"></i>
            <div>
                <?php if ($mailOk): ?>
                    <strong>Pesan konfirmasi pesanan otomatis terkirim</strong> ke
                    <strong><?= bersihkan($emailKonfInfo['email']) ?></strong>.
                <?php else: ?>
                    <strong>Pesan konfirmasi pesanan diproses</strong> untuk
                    <strong><?= bersihkan($emailKonfInfo['email']) ?></strong>
                    (<?= bersihkan($emailKonfInfo['status']['pesan'] ?? 'tercatat di log sistem') ?>).
                <?php endif ?>
            </div>
        </div>
    <?php endif ?>

    <!-- Ringkasan -->
    <div class="checkout-section mb-3">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-700 mb-0"><i class="fas fa-receipt me-2"></i>Ringkasan Pesanan</h5>
            <span class="badge bg-warning text-dark"><?= count($details) ?> jenis · <?= $totalQtyBarang ?> barang</span>
        </div>
        <?php foreach ($details as $d): ?>
            <div class="d-flex justify-content-between py-1 small border-bottom">
                <span><?= bersihkan($d['nama_produk']) ?> × <?= $d['jumlah'] ?></span>
                <span class="fw-600"><?= formatRupiah($d['subtotal']) ?></span>
            </div>
        <?php endforeach ?>
        <div class="d-flex justify-content-between py-1 small">
            <span>
                <?php if (($pesanan['metode_pengiriman'] ?? 'kirim') === 'ambil'): ?>
                    Ambil Sendiri di Toko
                <?php else: ?>
                    Ongkos Kirim (<?= number_format($pesanan['jarak_km'],1) ?> km)
                <?php endif ?>
            </span>
            <span><?= $pesanan['ongkos_kirim'] > 0 ? formatRupiah($pesanan['ongkos_kirim']) : 'GRATIS' ?></span>
        </div>
        <div class="d-flex justify-content-between py-2 border-top mt-1">
            <span class="fw-700">Total Pembayaran</span>
            <span class="fw-800 text-warning h5 mb-0"><?= formatRupiah($pesanan['total']) ?></span>
        </div>
        <div class="alert alert-info small py-2 px-3 mt-2 mb-0">
            <i class="fas fa-clock me-1"></i>
            <strong>Estimasi:</strong>
            <?= !empty($pesanan['estimasi_kirim']) ? bersihkan($pesanan['estimasi_kirim']) : 'akan diinformasikan admin setelah pesanan dikonfirmasi.' ?>
        </div>
    </div>

    <?php if ($pesanan['status_bayar'] === 'lunas'): ?>
        <div class="alert alert-success d-flex align-items-center gap-2">
            <i class="fas fa-check-circle fa-2x"></i>
            <div><strong>Pembayaran Lunas!</strong><br>Terima kasih, pesanan Anda sedang diproses.</div>
        </div>
        <a href="pesanan.php" class="btn btn-warning w-100">Lihat Status Pesanan</a>

    <?php elseif ($pesanan['metode_bayar'] === 'midtrans' && $pesanan['midtrans_token']): ?>
        <!-- ---- MIDTRANS SNAP ---- -->
        <div class="checkout-section text-center">
            <h5 class="fw-700 mb-2"><i class="fas fa-mobile-alt me-2 text-warning"></i>Bayar via Midtrans</h5>
            <p class="text-muted small mb-3">Klik tombol di bawah untuk menyelesaikan pembayaran dengan GoPay, OVO, QRIS, Virtual Account, atau Kartu Kredit.</p>
            <button id="payBtn" class="btn btn-warning btn-lg px-5 fw-700">
                <i class="fas fa-lock me-2"></i>Bayar Sekarang — <?= formatRupiah($pesanan['total']) ?>
            </button>
        </div>
        <script src="<?= MIDTRANS_SNAP_URL ?>" data-client-key="<?= MIDTRANS_CLIENT_KEY ?>"></script>
        <script>
        document.getElementById('payBtn').addEventListener('click', function() {
            snap.pay('<?= $pesanan['midtrans_token'] ?>', {
                onSuccess: function(result) {
                    // Notifikasi akan datang via webhook (api/midtrans.php)
                    window.location = '<?= APP_URL ?>/pesanan.php?bayar=1';
                },
                onPending: function(result) {
                    window.location = '<?= APP_URL ?>/pesanan.php';
                },
                onError: function(result) {
                    alert('Pembayaran gagal: ' + result.status_message);
                },
            });
        });
        </script>

    <?php elseif ($pesanan['metode_bayar'] === 'midtrans' && !$pesanan['midtrans_token']): ?>
        <!-- ---- BAYAR ONLINE (Simulasi: GoPay, OVO, Dana, QRIS, VA) ---- -->
        <?php
            // Generate nomor VA unik berdasarkan ID pesanan
            $vaBase  = str_pad($pesananId, 8, '0', STR_PAD_LEFT);
            $vaBca   = '8277' . $vaBase;
            $vaMandiri = '8981' . $vaBase;
            $vaBni   = '9888' . $vaBase;
            $vaBri   = '26215' . $vaBase;
            $noGopay = '0812' . $vaBase;
            $noOvo   = '0821' . $vaBase;
            $noDana  = '0856' . $vaBase;
        ?>

        <?php if ($pesanan['bukti_transfer']): ?>
            <div class="alert alert-success">
                <div class="d-flex align-items-start gap-2">
                    <i class="fas fa-check-circle fa-lg mt-1"></i>
                    <div>
                        <strong>Bukti Pembayaran Terkirim!</strong><br>
                        Mohon tunggu sekitar <strong>5 menit</strong> untuk konfirmasi dari toko beserta estimasi waktu pengiriman barang.
                        <?php if (!$statusJamToko['buka']): ?>
                            <div class="mt-2 p-2 rounded bg-warning-subtle text-dark small border border-warning">
                                <i class="fas fa-clock me-1"></i><?= bersihkan($statusJamToko['pesan_tutup']) ?>
                            </div>
                        <?php endif ?>
                    </div>
                </div>
            </div>
            <div class="text-center mb-3">
                <a href="<?= urlGambar($pesanan['bukti_transfer']) ?>" target="_blank" class="btn btn-outline-secondary btn-sm">
                    <i class="fas fa-eye me-1"></i>Lihat Bukti Pembayaran
                </a>
            </div>
        <?php else: ?>

        <div class="checkout-section mb-3">
            <h5 class="fw-700 mb-3"><i class="fas fa-mobile-alt me-2 text-warning"></i>Pilih Metode Pembayaran Online</h5>
            <p class="text-muted small mb-3">Selesaikan pembayaran sebesar <strong class="text-warning"><?= formatRupiah($pesanan['total']) ?></strong> melalui salah satu metode berikut, lalu upload bukti pembayaran.</p>

            <!-- Tab Pilihan Metode -->
            <ul class="nav nav-pills mb-3 flex-wrap gap-1" id="metodeTabs" role="tablist">
                <li class="nav-item" role="presentation">
                    <button class="nav-link active px-3 py-2 fw-600" id="tab-gopay" data-bs-toggle="pill" data-bs-target="#panel-gopay" type="button" role="tab" style="font-size:.82rem">
                        <img src="https://upload.wikimedia.org/wikipedia/commons/thumb/8/86/Gopay_logo.svg/100px-Gopay_logo.svg.png" height="18" onerror="this.style.display='none'" style="vertical-align:middle;margin-right:5px">GoPay
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link px-3 py-2 fw-600" id="tab-ovo" data-bs-toggle="pill" data-bs-target="#panel-ovo" type="button" role="tab" style="font-size:.82rem">
                        <img src="https://upload.wikimedia.org/wikipedia/commons/thumb/e/eb/Logo_ovo_purple.svg/100px-Logo_ovo_purple.svg.png" height="16" onerror="this.style.display='none'" style="vertical-align:middle;margin-right:5px">OVO
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link px-3 py-2 fw-600" id="tab-dana" data-bs-toggle="pill" data-bs-target="#panel-dana" type="button" role="tab" style="font-size:.82rem">
                        <img src="https://upload.wikimedia.org/wikipedia/commons/thumb/7/72/Logo_dana_blue.svg/100px-Logo_dana_blue.svg.png" height="16" onerror="this.style.display='none'" style="vertical-align:middle;margin-right:5px">DANA
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link px-3 py-2 fw-600" id="tab-qris" data-bs-toggle="pill" data-bs-target="#panel-qris" type="button" role="tab" style="font-size:.82rem">
                        <i class="fas fa-qrcode me-1"></i>QRIS
                    </button>
                </li>
                <li class="nav-item" role="presentation">
                    <button class="nav-link px-3 py-2 fw-600" id="tab-va" data-bs-toggle="pill" data-bs-target="#panel-va" type="button" role="tab" style="font-size:.82rem">
                        <i class="fas fa-university me-1"></i>Virtual Account
                    </button>
                </li>
            </ul>

            <div class="tab-content border rounded p-3 mb-3" id="metodeTabContent">

                <!-- GoPay -->
                <div class="tab-pane fade show active" id="panel-gopay" role="tabpanel">
                    <div class="text-center py-2">
                        <div class="mb-2"><span class="badge bg-success px-3 py-2 fs-6">GoPay</span></div>
                        <p class="text-muted small mb-2">Kirim ke nomor GoPay berikut:</p>
                        <div class="bg-light rounded p-3 d-inline-block">
                            <div class="fw-800 fs-4 text-dark" id="noGopay"><?= $noGopay ?></div>
                            <div class="text-muted small">a.n. TB Agung Jaya</div>
                        </div>
                        <div class="mt-2">
                            <button class="btn btn-sm btn-outline-secondary" onclick="salinTeks('<?= $noGopay ?>','noGopay')">
                                <i class="fas fa-copy me-1"></i>Salin Nomor
                            </button>
                        </div>
                        <div class="alert alert-warning small mt-3 text-start">
                            <i class="fas fa-info-circle me-1"></i>
                            Buka aplikasi Gojek → Transfer → Masukkan nomor → Nominal <strong><?= formatRupiah($pesanan['total']) ?></strong> → Kirim
                        </div>
                    </div>
                </div>

                <!-- OVO -->
                <div class="tab-pane fade" id="panel-ovo" role="tabpanel">
                    <div class="text-center py-2">
                        <div class="mb-2"><span class="badge px-3 py-2 fs-6" style="background:#4c3494">OVO</span></div>
                        <p class="text-muted small mb-2">Kirim ke nomor OVO berikut:</p>
                        <div class="bg-light rounded p-3 d-inline-block">
                            <div class="fw-800 fs-4 text-dark" id="noOvo"><?= $noOvo ?></div>
                            <div class="text-muted small">a.n. TB Agung Jaya</div>
                        </div>
                        <div class="mt-2">
                            <button class="btn btn-sm btn-outline-secondary" onclick="salinTeks('<?= $noOvo ?>','noOvo')">
                                <i class="fas fa-copy me-1"></i>Salin Nomor
                            </button>
                        </div>
                        <div class="alert alert-warning small mt-3 text-start">
                            <i class="fas fa-info-circle me-1"></i>
                            Buka aplikasi OVO → Transfer → Ke Sesama OVO → Masukkan nomor → Nominal <strong><?= formatRupiah($pesanan['total']) ?></strong> → Bayar
                        </div>
                    </div>
                </div>

                <!-- DANA -->
                <div class="tab-pane fade" id="panel-dana" role="tabpanel">
                    <div class="text-center py-2">
                        <div class="mb-2"><span class="badge px-3 py-2 fs-6" style="background:#118EEA">DANA</span></div>
                        <p class="text-muted small mb-2">Kirim ke nomor DANA berikut:</p>
                        <div class="bg-light rounded p-3 d-inline-block">
                            <div class="fw-800 fs-4 text-dark" id="noDana"><?= $noDana ?></div>
                            <div class="text-muted small">a.n. TB Agung Jaya</div>
                        </div>
                        <div class="mt-2">
                            <button class="btn btn-sm btn-outline-secondary" onclick="salinTeks('<?= $noDana ?>','noDana')">
                                <i class="fas fa-copy me-1"></i>Salin Nomor
                            </button>
                        </div>
                        <div class="alert alert-warning small mt-3 text-start">
                            <i class="fas fa-info-circle me-1"></i>
                            Buka aplikasi DANA → Kirim Uang → Masukkan nomor → Nominal <strong><?= formatRupiah($pesanan['total']) ?></strong> → Kirim
                        </div>
                    </div>
                </div>

                <!-- QRIS -->
                <div class="tab-pane fade" id="panel-qris" role="tabpanel">
                    <div class="text-center py-2">
                        <div class="mb-2"><span class="badge bg-danger px-3 py-2 fs-6">QRIS</span></div>
                        <p class="text-muted small mb-2">Scan QR Code dengan aplikasi e-wallet atau m-banking Anda:</p>
                        <!-- QR Code placeholder dengan SVG sederhana -->
                        <div class="bg-light rounded p-3 d-inline-block mb-2">
                            <svg width="160" height="160" viewBox="0 0 160 160" xmlns="http://www.w3.org/2000/svg">
                                <!-- Border luar -->
                                <rect width="160" height="160" fill="white" rx="8"/>
                                <!-- Pojok kiri atas -->
                                <rect x="10" y="10" width="50" height="50" fill="none" stroke="#000" stroke-width="4" rx="4"/>
                                <rect x="20" y="20" width="30" height="30" fill="#000" rx="2"/>
                                <!-- Pojok kanan atas -->
                                <rect x="100" y="10" width="50" height="50" fill="none" stroke="#000" stroke-width="4" rx="4"/>
                                <rect x="110" y="20" width="30" height="30" fill="#000" rx="2"/>
                                <!-- Pojok kiri bawah -->
                                <rect x="10" y="100" width="50" height="50" fill="none" stroke="#000" stroke-width="4" rx="4"/>
                                <rect x="20" y="110" width="30" height="30" fill="#000" rx="2"/>
                                <!-- Data QR (pola titik-titik simulasi) -->
                                <?php
                                // Generate pola QR simulasi berdasarkan pesananId
                                srand($pesananId * 7);
                                for($qr=0;$qr<60;$qr++){
                                    $qx = rand(0,9)*5+67; $qy = rand(0,9)*5+15;
                                    if(($qx<90||$qy>70) && !($qx>100&&$qy<60)){
                                        echo '<rect x="'.$qx.'" y="'.$qy.'" width="4" height="4" fill="#000"/>';
                                    }
                                }
                                for($qr=0;$qr<40;$qr++){
                                    $qx = rand(0,9)*5+12; $qy = rand(0,9)*5+70;
                                    if($qx>60){
                                        echo '<rect x="'.$qx.'" y="'.$qy.'" width="4" height="4" fill="#000"/>';
                                    }
                                }
                                ?>
                                <!-- Label QRIS -->
                                <text x="80" y="152" text-anchor="middle" font-size="9" font-family="Arial" fill="#888">QRIS • TB Agung Jaya</text>
                            </svg>
                        </div>
                        <div class="text-muted small mb-2">
                            Nominal: <strong class="text-warning"><?= formatRupiah($pesanan['total']) ?></strong>
                        </div>
                        <div class="alert alert-warning small text-start">
                            <i class="fas fa-info-circle me-1"></i>
                            Scan QR dengan GoPay, OVO, DANA, ShopeePay, m-BCA, m-Mandiri, dan aplikasi lain yang mendukung QRIS
                        </div>
                    </div>
                </div>

                <!-- Virtual Account -->
                <div class="tab-pane fade" id="panel-va" role="tabpanel">
                    <div class="py-2">
                        <p class="text-muted small mb-3 text-center">Pilih bank Virtual Account Anda:</p>

                        <?php foreach([
                            ['BCA',     $vaBca,     'bg-primary'],
                            ['Mandiri', $vaMandiri, 'bg-warning text-dark'],
                            ['BNI',     $vaBni,     'bg-danger'],
                            ['BRI',     $vaBri,     'bg-primary'],
                        ] as $idx => [$bank, $noVa, $warna]): ?>
                        <div class="border rounded p-2 mb-2 d-flex justify-content-between align-items-center">
                            <div>
                                <span class="badge <?= $warna ?> px-2 py-1 me-2" style="font-size:.7rem"><?= $bank ?></span>
                                <span class="fw-700 font-monospace" id="va<?= $idx ?>"><?= $noVa ?></span>
                            </div>
                            <button class="btn btn-sm btn-outline-secondary py-1 px-2" onclick="salinTeks('<?= $noVa ?>','va<?= $idx ?>')">
                                <i class="fas fa-copy"></i>
                            </button>
                        </div>
                        <?php endforeach ?>

                        <div class="alert alert-warning small mt-2">
                            <i class="fas fa-info-circle me-1"></i>
                            Transfer tepat <strong><?= formatRupiah($pesanan['total']) ?></strong> sebelum pesanan kedaluwarsa.
                            Bisa via ATM, m-banking, atau internet banking.
                        </div>
                    </div>
                </div>

            </div><!-- /tab-content -->
        </div><!-- /checkout-section -->

        <!-- Upload Bukti Pembayaran -->
        <div class="checkout-section">
            <h6 class="fw-700 mb-1"><i class="fas fa-upload me-2 text-warning"></i>Upload Bukti Pembayaran</h6>
            <p class="text-muted small mb-3">Setelah transfer, upload screenshot/foto bukti pembayaran untuk verifikasi admin.</p>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <div class="mb-3">
                    <input type="file" name="bukti_transfer" class="form-control" accept="image/*" required>
                    <div class="form-text">Format JPG/PNG/WEBP, kompresi otomatis ke database.</div>
                </div>
                <button type="submit" class="btn btn-warning w-100 fw-700">
                    <i class="fas fa-paper-plane me-2"></i>Kirim Bukti Pembayaran
                </button>
            </form>
        </div>

        <?php endif // bukti_transfer ?>

    <?php else:
        $bankTujuanNama  = trim((string)($pesanan['bank_tujuan'] ?? '')) ?: TRANSFER_BANK;
        $bankTujuanNorek = trim((string)($pesanan['rekening_tujuan'] ?? '')) ?: TRANSFER_NO_REK;
        $bankTujuanAn    = trim((string)($pesanan['atas_nama_tujuan'] ?? '')) ?: TRANSFER_ATASNAMA;
    ?>
        <!-- ---- TRANSFER MANUAL ---- -->
        <div class="checkout-section">
            <h5 class="fw-700 mb-3"><i class="fas fa-university me-2 text-warning"></i>Transfer Bank Manual</h5>

            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle me-2"></i>
                Selesaikan transfer dalam <strong>1×24 jam</strong> agar pesanan tidak dibatalkan otomatis.
            </div>

            <!-- Rekening tujuan -->
            <div class="bg-light rounded p-3 mb-3">
                <div class="row g-2 text-center">
                    <div class="col-4">
                        <div class="text-muted small">Bank</div>
                        <div class="fw-700 fs-5"><?= bersihkan($bankTujuanNama) ?></div>
                    </div>
                    <div class="col-4">
                        <div class="text-muted small">No. Rekening</div>
                        <div class="fw-700 fs-5 font-monospace" id="noRek"><?= bersihkan($bankTujuanNorek) ?></div>
                    </div>
                    <div class="col-4">
                        <div class="text-muted small">Atas Nama</div>
                        <div class="fw-700"><?= bersihkan($bankTujuanAn) ?></div>
                    </div>
                </div>
                <div class="text-center mt-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="salinTeks(<?= json_encode($bankTujuanNorek) ?>,'noRek')">
                        <i class="fas fa-copy me-1"></i>Salin No. Rekening
                    </button>
                </div>
            </div>

            <div class="alert alert-info small">
                <i class="fas fa-info-circle me-2"></i>
                Total yang harus dibayar: <strong><?= formatRupiah($pesanan['total']) ?></strong> (transfer sesuai total agar verifikasi lebih cepat)
            </div>

            <!-- Upload bukti -->
            <h6 class="fw-700 mt-3">Upload Bukti Transfer</h6>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <div class="mb-3">
                    <input type="file" name="bukti_transfer" class="form-control" accept="image/*" required>
                    <div class="form-text">Format JPG/PNG/WEBP, kompresi otomatis ke database.</div>
                </div>
                <button type="submit" class="btn btn-warning w-100 fw-700">
                    <i class="fas fa-upload me-2"></i>Kirim Bukti Transfer
                </button>
            </form>

            <?php if ($pesanan['bukti_transfer']): ?>
                <div class="mt-3 alert alert-success">
                    <i class="fas fa-check me-2"></i><strong>Bukti transfer sudah diunggah.</strong>
                    Mohon tunggu sekitar <strong>5 menit</strong> untuk konfirmasi dari toko beserta estimasi waktu pengiriman barang.
                    <?php if (!$statusJamToko['buka']): ?>
                        <div class="mt-2 p-2 rounded bg-warning-subtle text-dark small border border-warning">
                            <i class="fas fa-clock me-1"></i><?= bersihkan($statusJamToko['pesan_tutup']) ?>
                        </div>
                    <?php endif ?>
                    <br><a href="<?= urlGambar($pesanan['bukti_transfer']) ?>" target="_blank">Lihat bukti</a>
                </div>
            <?php endif ?>
        </div>
    <?php endif ?>

    <div class="text-center mt-3">
        <a href="pesanan.php" class="btn btn-outline-secondary">
            <i class="fas fa-list me-2"></i>Lihat Semua Pesanan
        </a>
    </div>
</div>

<script>
function salinTeks(teks, elId) {
    navigator.clipboard.writeText(teks).then(() => {
        Swal.fire({icon:'success', title:'Disalin!', text: teks + ' berhasil disalin.', timer:1500, showConfirmButton:false});
    }).catch(() => {
        // Fallback untuk browser yang tidak mendukung clipboard API
        var el = document.getElementById(elId);
        if (el) {
            var range = document.createRange();
            range.selectNode(el);
            window.getSelection().removeAllRanges();
            window.getSelection().addRange(range);
            document.execCommand('copy');
            window.getSelection().removeAllRanges();
            Swal.fire({icon:'success', title:'Disalin!', text: teks + ' berhasil disalin.', timer:1500, showConfirmButton:false});
        }
    });
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
