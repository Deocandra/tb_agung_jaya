<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$db      = getDB();
$isLogin = cekLogin();
$uid     = $isLogin ? (int)$_SESSION['pengguna_id'] : 0;
$csrf    = generateCSRF();
$lacakError = '';

// ---- Lacak Pesanan Tanpa Login (Kode Pesanan + Telepon) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['lacak_pesanan'])) {
    $kodeCari = strtoupper(trim($_POST['kode_pesanan'] ?? ''));
    $telpCari = preg_replace('/\D/', '', trim($_POST['telepon_penerima'] ?? ''));

    if ($kodeCari === '' || $telpCari === '') {
        $lacakError = 'Masukkan Kode Pesanan dan Nomor Telepon Penerima.';
    } else {
        $stCari = $db->prepare('SELECT id, guest_token, telepon_penerima FROM pesanan WHERE kode_pesanan = ? LIMIT 1');
        $stCari->execute([$kodeCari]);
        $found = $stCari->fetch();

        $telpDb = $found ? preg_replace('/\D/', '', (string)$found['telepon_penerima']) : '';
        if ($found && $telpDb !== '' && ($telpDb === $telpCari || str_ends_with($telpDb, $telpCari) || str_ends_with($telpCari, $telpDb))) {
            $tok = !empty($found['guest_token']) ? $found['guest_token'] : hash('sha256', (string)$found['id'] . DB_NAME);
            simpanAksesPesananGuest((int)$found['id'], $tok);
            redirectDenganPesan(APP_URL . '/pesanan.php?kode=' . urlencode($kodeCari), 'sukses', 'Pesanan ' . $kodeCari . ' ditemukan!');
        } else {
            $lacakError = 'Pesanan tidak ditemukan atau nomor telepon tidak cocok.';
        }
    }
}

// ---- Konfirmasi Pesanan Diterima (customer / tamu) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['konfirmasi_terima'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash'] = ['tipe'=>'error','pesan'=>'Token tidak valid, coba refresh.'];
    } else {
        $pesId = (int)$_POST['pesanan_id'];
        $cek = $db->prepare("SELECT * FROM pesanan WHERE id=? AND status_pesanan='dikirim'");
        $cek->execute([$pesId]);
        $pesKonfirm = $cek->fetch();

        if ($pesKonfirm && bolehAksesPesanan($pesKonfirm)) {
            $db->prepare("UPDATE pesanan SET status_pesanan='selesai', received_at=NOW(), completed_at=NOW(), tanggal_selesai=NOW() WHERE id=?")
               ->execute([$pesId]);

            if (!empty($pesKonfirm['pengguna_id'])) {
                $db->prepare('INSERT INTO notifikasi (pengguna_id, judul, isi, tipe, referensi, url) VALUES (?,?,?,?,?,?)')
                   ->execute([
                       $pesKonfirm['pengguna_id'],
                       'Pesanan Diterima ✅ — ' . $pesKonfirm['kode_pesanan'],
                       'Anda telah mengkonfirmasi penerimaan pesanan ' . $pesKonfirm['kode_pesanan'] . '. Terima kasih sudah berbelanja di TB Agung Jaya!',
                       'pesanan',
                       $pesKonfirm['kode_pesanan'],
                       APP_URL . '/pesanan.php'
                   ]);
            }

            $_SESSION['flash'] = ['tipe'=>'sukses','pesan'=>'Pesanan berhasil dikonfirmasi diterima. Terima kasih!'];
        } else {
            $_SESSION['flash'] = ['tipe'=>'error','pesan'=>'Pesanan tidak ditemukan atau sudah dikonfirmasi.'];
        }
    }
    header('Location: pesanan.php');
    exit;
}

// Filter status & query daftar pesanan
$filterStatus = $_GET['status'] ?? '';
$pesananList  = [];

if ($isLogin) {
    $cond = 'WHERE p.pengguna_id = ?';
    $prm  = [$uid];
    if ($filterStatus) { $cond .= ' AND p.status_pesanan = ?'; $prm[] = $filterStatus; }
    $stmt = $db->prepare("SELECT p.* FROM pesanan p $cond ORDER BY p.created_at DESC");
    $stmt->execute($prm);
    $pesananList = $stmt->fetchAll();
} else {
    $guestIds = array_keys($_SESSION['guest_orders'] ?? []);
    if (!empty($guestIds)) {
        $ph   = implode(',', array_fill(0, count($guestIds), '?'));
        $prm  = array_map('intval', $guestIds);
        $cond = "WHERE p.id IN ($ph)";
        if ($filterStatus) { $cond .= ' AND p.status_pesanan = ?'; $prm[] = $filterStatus; }
        $stmt = $db->prepare("SELECT p.* FROM pesanan p $cond ORDER BY p.created_at DESC");
        $stmt->execute($prm);
        $pesananList = $stmt->fetchAll();
    }
}

$pageTitle = 'Riwayat Pesanan';
require_once __DIR__ . '/includes/header.php';

// Tracking steps config
$trackSteps = [
    ['icon'=>'file-alt',    'label'=>'Pesanan Dibuat',    'status'=>'menunggu'],
    ['icon'=>'cog',         'label'=>'Diproses',          'status'=>'diproses'],
    ['icon'=>'truck',       'label'=>'Dikirim',           'status'=>'dikirim'],
    ['icon'=>'box-open',    'label'=>'Diterima Customer', 'status'=>'diterima'],
    ['icon'=>'check-circle','label'=>'Selesai',           'status'=>'selesai'],
];

// Map status ke step aktif
function getActiveStep(array $p): int {
    $status = $p['status_pesanan'] ?? 'menunggu';
    if ($status === 'selesai') return 4;
    if (!empty($p['received_at'])) return 4; // sudah diterima
    $map = ['menunggu'=>0,'diproses'=>1,'dikirim'=>2];
    return $map[$status] ?? 0;
}
?>

<div class="container py-4">
    <h2 class="section-title mb-1"><?= $isLogin ? 'Riwayat Pesanan' : 'Lacak &amp; Riwayat Pesanan' ?></h2>
    <p class="text-muted mb-4">Pantau status pesanan, estimasi pengiriman, dan bukti pembayaran Anda</p>

    <!-- Flash message -->
    <?= tampilkanFlash() ?>

    <?php if (!$isLogin): ?>
    <!-- Form Lacak Pesanan Tanpa Login -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <h6 class="fw-700 mb-2"><i class="fas fa-search-location text-warning me-2"></i>Lacak Pesanan Tanpa Login</h6>
            <p class="text-muted small mb-3">Masukkan <strong>Kode Pesanan</strong> dan <strong>Nomor Telepon Penerima</strong> yang digunakan saat checkout.</p>
            <?php if ($lacakError): ?>
                <div class="alert alert-danger py-2 small"><?= bersihkan($lacakError) ?></div>
            <?php endif ?>
            <form method="POST" class="row g-2 align-items-end">
                <input type="hidden" name="lacak_pesanan" value="1">
                <div class="col-md-5">
                    <label class="form-label small fw-600">Kode Pesanan</label>
                    <input type="text" name="kode_pesanan" class="form-control" placeholder="Contoh: INV-20261204-0001"
                           value="<?= bersihkan($_GET['kode'] ?? ($_POST['kode_pesanan'] ?? '')) ?>" required>
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-600">Nomor Telepon Penerima</label>
                    <input type="tel" name="telepon_penerima" class="form-control" placeholder="Contoh: 081234567890"
                           value="<?= bersihkan($_POST['telepon_penerima'] ?? '') ?>" required>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-warning w-100 fw-700">
                        <i class="fas fa-search me-1"></i>Lacak
                    </button>
                </div>
            </form>
        </div>
    </div>
    <?php endif ?>

    <!-- Filter tab status -->
    <div class="d-flex gap-2 flex-wrap mb-4">
        <?php
        $tabs = [
            '' => 'Semua', 'menunggu'=>'Menunggu', 'diproses'=>'Diproses',
            'dikirim'=>'Dikirim', 'selesai'=>'Selesai', 'dibatalkan'=>'Dibatalkan',
        ];
        foreach ($tabs as $val => $label):
        ?>
            <a href="pesanan.php?status=<?= $val ?>"
               class="btn btn-sm <?= $filterStatus===$val ? 'btn-warning' : 'btn-outline-secondary' ?>">
                <?= $label ?>
            </a>
        <?php endforeach ?>
    </div>

    <?php if (empty($pesananList)): ?>
        <div class="text-center py-5">
            <i class="fas fa-box-open" style="font-size:60px;color:#e2e8f0"></i>
            <h5 class="mt-3 text-muted">Belum ada pesanan</h5>
            <a href="katalog.php" class="btn btn-warning mt-2">Mulai Belanja</a>
        </div>
    <?php else: ?>
        <?php foreach ($pesananList as $p):
            $activeStep = getActiveStep($p);
            $isBatal    = ($p['status_pesanan'] ?? '') === 'dibatalkan';
            $isDikirim  = ($p['status_pesanan'] ?? '') === 'dikirim' && empty($p['received_at']);
            $isSelesai  = ($p['status_pesanan'] ?? '') === 'selesai';

            // Ambil item pesanan
            $iStmt = $db->prepare('SELECT * FROM detail_pesanan WHERE pesanan_id = ?');
            $iStmt->execute([$p['id']]);
            $dpItems = $iStmt->fetchAll();
            $totalQtyPes = array_sum(array_map(fn($d) => (int)$d['jumlah'], $dpItems));
            $estPes = $p['estimasi_kirim'] ?? '';
            $tokPes = !empty($p['guest_token']) ? '&token=' . urlencode($p['guest_token']) : '';

            // Cek refund
            $rfStmt = $db->prepare('SELECT * FROM refund WHERE pesanan_id = ?');
            $rfStmt->execute([$p['id']]);
            $refundInfo = $rfStmt->fetch();
        ?>
        <div class="pesanan-card" id="pesanan-<?= $p['id'] ?>">
            <!-- Header kartu -->
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                <div>
                    <span class="pesanan-kode"><?= bersihkan($p['kode_pesanan']) ?></span><br>
                    <span class="pesanan-tanggal">
                        <i class="fas fa-calendar-alt me-1"></i>
                        <?= formatTanggal($p['created_at'], true) ?>
                    </span>
                </div>
                <div class="text-end">
                    <?= badgeStatusBayar($p['status_bayar']) ?>
                    <?= badgeStatusPesanan($p['status_pesanan']) ?>
                </div>
            </div>

            <!-- ===== VISUAL TRACKING STEPPER ===== -->
            <?php if (!$isBatal): ?>
            <div class="track-stepper-user mb-3">
                <?php foreach ($trackSteps as $i => $ts):
                    // Tentukan state tiap step
                    $stepDone   = ($i < $activeStep);
                    $stepActive = ($i === $activeStep);
                    $stepCls    = $stepDone ? 'done' : ($stepActive ? 'active' : '');
                    // Khusus step 3 (diterima): active jika received_at tidak null
                    if ($i === 3) {
                        if (!empty($p['received_at'])) { $stepDone = true; $stepCls = 'done'; }
                        elseif ($isSelesai && empty($p['received_at'])) { $stepDone = true; $stepCls = 'done'; }
                    }
                    if ($i === 4 && $isSelesai) { $stepDone = true; $stepCls = 'done'; }
                ?>
                    <div class="track-user-step <?= $stepCls ?>">
                        <?php if ($i < count($trackSteps)-1): ?>
                            <div class="track-connector <?= $stepDone ? 'done' : ($stepActive ? 'partial' : '') ?>"></div>
                        <?php endif ?>
                        <div class="track-user-dot">
                            <i class="fas fa-<?= $stepDone || $stepActive ? $ts['icon'] : 'circle' ?>"></i>
                        </div>
                        <div class="track-user-label"><?= $ts['label'] ?></div>
                        <?php
                        // Tampilkan tanggal di step yang relevan
                        $tgl = null;
                        if ($i===0 && $p['created_at'])    $tgl = $p['created_at'];
                        if ($i===2 && !empty($p['tanggal_kirim'])) $tgl = $p['tanggal_kirim'];
                        if ($i===3 && !empty($p['received_at']))   $tgl = $p['received_at'];
                        if ($i===4 && !empty($p['completed_at']))  $tgl = $p['completed_at'];
                        if ($tgl): ?>
                            <div class="track-user-date"><?= date('d/m H:i', strtotime($tgl)) ?></div>
                        <?php endif ?>
                    </div>
                <?php endforeach ?>
            </div>

            <!-- Tombol Konfirmasi Terima (hanya jika dikirim) -->
            <?php if ($isDikirim): ?>
            <div class="alert alert-info d-flex align-items-center gap-3 py-2 mb-3" style="border-left:4px solid #3b82f6">
                <i class="fas fa-truck-loading fa-lg text-primary"></i>
                <div class="flex-grow-1">
                    <div class="fw-700">Pesanan Anda sedang dalam perjalanan!</div>
                    <div class="small text-muted">Klik tombol di bawah setelah barang Anda terima dengan baik.</div>
                </div>
                <button class="btn btn-success btn-sm fw-700 flex-shrink-0" onclick="konfirmasiTerima(<?= $p['id'] ?>, '<?= bersihkan($p['kode_pesanan']) ?>')">
                    <i class="fas fa-check-circle me-1"></i>Pesanan Diterima
                </button>
            </div>
            <?php endif ?>

            <?php elseif ($isBatal): ?>
            <!-- Dibatalkan -->
            <div class="alert alert-danger py-2 small mb-3">
                <i class="fas fa-ban me-2"></i><strong>Pesanan Dibatalkan</strong>
                <?php if (!empty($p['catatan_batal'])): ?>
                    — <?= bersihkan($p['catatan_batal']) ?>
                <?php endif ?>
            </div>
            <?php endif ?>

            <!-- Info Refund (jika ada) -->
            <?php if ($refundInfo): ?>
            <div class="rounded-3 p-3 mb-3" style="background:#fef9f0;border:1px solid #fbbf24">
                <div class="fw-700 mb-1 small"><i class="fas fa-undo-alt me-2 text-warning"></i>Informasi Refund</div>
                <div class="row g-1 small">
                    <div class="col-6 col-md-3">
                        <span class="text-muted">Nominal:</span>
                        <span class="fw-700 text-warning"><?= formatRupiah($refundInfo['refund_amount']) ?></span>
                    </div>
                    <div class="col-6 col-md-3">
                        <span class="text-muted">Metode:</span>
                        <span class="fw-600"><?= ucfirst($refundInfo['refund_method'] ?? 'Menunggu') ?></span>
                    </div>
                    <div class="col-6 col-md-3">
                        <span class="text-muted">Tanggal:</span>
                        <span class="fw-600"><?= $refundInfo['refund_date'] ? formatTanggal($refundInfo['refund_date']) : '-' ?></span>
                    </div>
                    <div class="col-6 col-md-3">
                        <?php
                        $rsCls = ['menunggu'=>'warning','diproses'=>'info','berhasil'=>'success','ditolak'=>'danger'];
                        $rs = $refundInfo['refund_status'];
                        $rsLabel = ['menunggu'=>'Menunggu Refund','diproses'=>'Sedang Diproses','berhasil'=>'Refund Berhasil ✅','ditolak'=>'Ditolak'];
                        ?>
                        <span class="badge bg-<?= $rsCls[$rs] ?? 'secondary' ?>"><?= $rsLabel[$rs] ?? $rs ?></span>
                    </div>
                    <?php if ($refundInfo['refund_notes']): ?>
                        <div class="col-12 text-muted">Catatan: <?= bersihkan($refundInfo['refund_notes']) ?></div>
                    <?php endif ?>
                </div>
            </div>
            <?php endif ?>

            <!-- Daftar item -->
            <div class="border-top pt-2 mb-2">
                <div class="d-flex flex-wrap justify-content-between align-items-center small text-muted mb-1">
                    <span>
                        <i class="fas fa-cubes text-warning me-1"></i>
                        <strong><?= count($dpItems) ?> jenis produk</strong> (<strong><?= $totalQtyPes ?> barang</strong>)
                        &nbsp;·&nbsp;
                        <i class="fas fa-<?= ($p['metode_pengiriman'] ?? 'kirim') === 'ambil' ? 'store' : 'truck' ?> me-1"></i>
                        <?= ($p['metode_pengiriman'] ?? 'kirim') === 'ambil' ? 'Ambil di Toko' : 'Diantar Armada' ?>
                    </span>
                    <span class="text-primary fw-600">
                        <i class="fas fa-clock me-1"></i><?= $estPes !== '' ? 'Estimasi: ' . bersihkan($estPes) : 'Estimasi menunggu konfirmasi admin' ?>
                    </span>
                </div>
                <?php foreach (array_slice($dpItems, 0, 2) as $di): ?>
                    <div class="d-flex justify-content-between small py-1">
                        <span><?= bersihkan($di['nama_produk']) ?> × <?= $di['jumlah'] ?></span>
                        <span class="fw-600"><?= formatRupiah($di['subtotal']) ?></span>
                    </div>
                <?php endforeach ?>
                <?php if (count($dpItems) > 2): ?>
                    <div class="text-muted small">+ <?= count($dpItems) - 2 ?> produk lainnya</div>
                <?php endif ?>
            </div>

            <!-- Footer kartu -->
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border-top pt-2">
                <div>
                    <span class="text-muted small">Total: </span>
                    <span class="fw-700 text-warning"><?= formatRupiah($p['total']) ?></span>
                    <span class="text-muted small ms-1">(ongkir <?= formatRupiah($p['ongkos_kirim']) ?>)</span>
                </div>
                <div class="d-flex gap-2">
                    <?php if ($p['status_bayar']==='pending' && $p['status_pesanan']!=='dibatalkan'): ?>
                        <a href="pembayaran.php?id=<?= $p['id'] . $tokPes ?>" class="btn btn-warning btn-sm">
                            <i class="fas fa-credit-card me-1"></i>Bayar
                        </a>
                    <?php endif ?>
                    <button class="btn btn-outline-secondary btn-sm" type="button"
                            data-bs-toggle="collapse" data-bs-target="#detail-<?= $p['id'] ?>">
                        <i class="fas fa-info-circle me-1"></i>Detail
                    </button>
                </div>
            </div>

            <!-- Collapse detail lengkap -->
            <div class="collapse mt-3" id="detail-<?= $p['id'] ?>">
                <div class="bg-light rounded p-3 small">
                    <div class="row g-2">
                        <div class="col-md-6">
                            <div class="fw-600 mb-1">Alamat Pengiriman</div>
                            <div><?= bersihkan($p['nama_penerima']) ?></div>
                            <div><?= bersihkan($p['telepon_penerima']) ?></div>
                            <div><?= bersihkan($p['alamat_pengiriman']) ?></div>
                            <div><?= bersihkan($p['kota_pengiriman']) ?><?= $p['provinsi_pengiriman'] ? ', '.bersihkan($p['provinsi_pengiriman']) : '' ?></div>
                        </div>
                        <div class="col-md-6">
                            <div class="fw-600 mb-1">Rincian Biaya</div>
                            <div class="d-flex justify-content-between"><span>Subtotal</span><span><?= formatRupiah($p['subtotal']) ?></span></div>
                            <div class="d-flex justify-content-between"><span>Ongkos Kirim</span><span><?= $p['ongkos_kirim'] > 0 ? formatRupiah($p['ongkos_kirim']) : 'GRATIS' ?></span></div>
                            <div class="d-flex justify-content-between fw-700 border-top pt-1 mt-1"><span>Total</span><span class="text-warning"><?= formatRupiah($p['total']) ?></span></div>
                            <div class="mt-1 text-muted">Metode: <?= $p['metode_bayar']==='midtrans' ? 'Bayar Online (Midtrans)' : 'Transfer Bank' ?></div>
                            <?php if (!empty($p['bukti_transfer'])): ?>
                                <div class="mt-1"><span class="text-muted">Bukti Pembayaran: </span><a href="<?= UPLOAD_URL . $p['bukti_transfer'] ?>" target="_blank" class="fw-600 text-warning"><i class="fas fa-receipt me-1"></i>Lihat Bukti</a></div>
                            <?php endif; ?>
                            <?php if ($isSelesai && !empty($p['completed_at'])): ?>
                                <div class="mt-1 text-success fw-600"><i class="fas fa-check-circle me-1"></i>Selesai: <?= formatTanggal($p['completed_at'], true) ?></div>
                            <?php endif ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach ?>
    <?php endif ?>
</div>

<!-- Modal Konfirmasi -->
<div class="modal fade" id="modalKonfirmasi" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-800"><i class="fas fa-check-circle text-success me-2"></i>Konfirmasi Penerimaan</h5>
            </div>
            <div class="modal-body text-center py-4">
                <div style="font-size:4rem">📦</div>
                <p class="mt-3 mb-1 fw-700">Apakah pesanan sudah Anda terima?</p>
                <p class="text-muted small" id="modalKodePes"></p>
                <div class="alert alert-warning small py-2 mt-3">
                    <i class="fas fa-exclamation-triangle me-1"></i>
                    Pastikan Anda sudah menerima dan memeriksa semua barang sebelum konfirmasi.
                </div>
            </div>
            <div class="modal-footer border-0 pt-0 justify-content-center gap-3">
                <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Belum</button>
                <form method="POST" id="formKonfirmasi">
                    <input type="hidden" name="konfirmasi_terima" value="1">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="pesanan_id" id="inputPesananId">
                    <button type="submit" class="btn btn-success fw-700 px-4">
                        <i class="fas fa-check me-2"></i>Ya, Sudah Diterima
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<style>
/* ===== TRACKING STEPPER USER ===== */
.track-stepper-user {
    display: flex;
    align-items: flex-start;
    position: relative;
    padding: 8px 0 4px;
    overflow-x: auto;
}
.track-user-step {
    flex: 1;
    min-width: 60px;
    display: flex;
    flex-direction: column;
    align-items: center;
    position: relative;
    z-index: 1;
}
.track-connector {
    position: absolute;
    top: 17px;
    left: calc(50% + 17px);
    width: calc(100% - 34px);
    height: 3px;
    background: #e2e8f0;
    z-index: 0;
}
.track-connector.done    { background: #22c55e; }
.track-connector.partial { background: linear-gradient(to right, #3b82f6, #e2e8f0); }

.track-user-dot {
    width: 36px; height: 36px;
    border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-size: .85rem;
    border: 3px solid #e2e8f0;
    background: #f8fafc;
    color: #94a3b8;
    transition: all .35s;
    z-index: 1;
}
.track-user-step.done   .track-user-dot { border-color:#22c55e; background:#22c55e; color:#fff; }
.track-user-step.active .track-user-dot { border-color:#3b82f6; background:#3b82f6; color:#fff; box-shadow:0 0 0 4px rgba(59,130,246,.2); }

.track-user-label {
    font-size: .68rem;
    text-align: center;
    margin-top: 5px;
    font-weight: 600;
    color: #cbd5e1;
    line-height: 1.2;
}
.track-user-step.done   .track-user-label { color: #22c55e; }
.track-user-step.active .track-user-label { color: #3b82f6; }

.track-user-date {
    font-size: .62rem;
    color: #94a3b8;
    text-align: center;
    margin-top: 2px;
}
</style>

<script>
function konfirmasiTerima(pesananId, kodePes) {
    document.getElementById('inputPesananId').value = pesananId;
    document.getElementById('modalKodePes').textContent = kodePes;
    new bootstrap.Modal(document.getElementById('modalKonfirmasi')).show();
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
