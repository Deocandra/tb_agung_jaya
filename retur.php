<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

requireLogin('/auth/login.php?next=' . urlencode($_SERVER['REQUEST_URI'] ?? 'retur.php'));

$db       = getDB();
$uid      = (int)$_SESSION['pengguna_id'];
$csrf     = generateCSRF();
$sukses   = '';
$error    = '';

$selectedPesananId = (int)($_GET['pesanan_id'] ?? $_POST['pesanan_id'] ?? 0);

// Ambil daftar pesanan milik pelanggan yang memenuhi syarat retur (dikirim / selesai)
$stOrders = $db->prepare(
    "SELECT id, kode_pesanan, total, status_pesanan, created_at
     FROM pesanan
     WHERE pengguna_id = ? AND status_pesanan IN ('dikirim', 'selesai')
     ORDER BY created_at DESC"
);
$stOrders->execute([$uid]);
$eligibleOrders = $stOrders->fetchAll();

// Handle submit pengajuan pengembalian barang
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajukan_retur'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    } else {
        $pesId      = (int)($_POST['pesanan_id'] ?? 0);
        $tipeSolusi = ($_POST['tipe_solusi'] ?? 'tukar_barang') === 'refund' ? 'refund' : 'tukar_barang';
        $kondisi    = $_POST['kondisi'] ?? 'rusak';
        $alasan     = trim((string)($_POST['alasan'] ?? ''));
        $itemQtys   = $_POST['qty_retur'] ?? [];
        $setujuBawa = isset($_POST['setuju_bawa_ke_toko']);

        if (!in_array($kondisi, ['rusak', 'salah_kirim', 'tidak_sesuai', 'lainnya'], true)) {
            $kondisi = 'rusak';
        }

        // Validasi kepemilikan pesanan
        $stPes = $db->prepare("SELECT * FROM pesanan WHERE id = ? AND pengguna_id = ? AND status_pesanan IN ('dikirim','selesai') LIMIT 1");
        $stPes->execute([$pesId, $uid]);
        $pesTarget = $stPes->fetch();

        if (!$setujuBawa) {
            $error = 'Anda wajib menyetujui syarat pengembalian bahwa barang dibawa langsung ke TB. Agung Jaya.';
        } elseif (!$pesTarget) {
            $error = 'Pesanan tidak valid atau belum memenuhi syarat pengembalian.';
        } elseif ($alasan === '') {
            $error = 'Alasan pengembalian wajib diisi.';
        } else {
            $stDet = $db->prepare('SELECT produk_id, nama_produk, jumlah FROM detail_pesanan WHERE pesanan_id = ?');
            $stDet->execute([$pesId]);
            $detRows = $stDet->fetchAll();

            $returItems = [];
            foreach ($detRows as $dr) {
                $pid = (int)$dr['produk_id'];
                $qtyReq = (int)($itemQtys[$pid] ?? 0);
                if ($qtyReq > 0) {
                    $qtyReq = min($qtyReq, (int)$dr['jumlah']);
                    $returItems[] = [
                        'produk_id'   => $pid,
                        'nama_produk' => $dr['nama_produk'],
                        'jumlah'      => $qtyReq,
                    ];
                }
            }

            if (empty($returItems)) {
                $error = 'Pilih minimal 1 barang dan jumlah yang akan dikembalikan.';
            } else {
                $fotoPath = null;
                if (!empty($_FILES['foto_bukti']['name'])) {
                    $fotoPath = uploadGambar($_FILES['foto_bukti'], 'retur');
                    if ($fotoPath === false) {
                        $error = 'Gagal mengunggah foto bukti. Pastikan format JPG/PNG/WEBP valid.';
                    }
                }

                if ($error === '') {
                    try {
                        $db->beginTransaction();
                        $prefix = 'RET-' . date('Ymd') . '-';
                        $stMax  = $db->prepare("SELECT IFNULL(MAX(CAST(SUBSTRING_INDEX(kode_retur, '-', -1) AS UNSIGNED)), 0) + 1 FROM retur WHERE kode_retur LIKE ?");
                        $stMax->execute([$prefix . '%']);
                        $kodeRetur = $prefix . str_pad((string)((int)$stMax->fetchColumn()), 4, '0', STR_PAD_LEFT);

                        $hasBawaCol = tabelPunyaKolom($db, 'retur', 'barang_diterima_toko');
                        if ($hasBawaCol) {
                            $insRet = $db->prepare(
                                "INSERT INTO retur (kode_retur, pesanan_id, pengguna_id, alasan, foto_bukti, tipe_solusi, status, barang_diterima_toko)
                                 VALUES (?, ?, ?, ?, ?, ?, 'diajukan', 0)"
                            );
                        } else {
                            $insRet = $db->prepare(
                                "INSERT INTO retur (kode_retur, pesanan_id, pengguna_id, alasan, foto_bukti, tipe_solusi, status)
                                 VALUES (?, ?, ?, ?, ?, ?, 'diajukan')"
                            );
                        }
                        $insRet->execute([$kodeRetur, $pesId, $uid, $alasan, $fotoPath, $tipeSolusi]);
                        $returId = (int)$db->lastInsertId();

                        $insDet = $db->prepare(
                            'INSERT INTO detail_retur (retur_id, produk_id, nama_produk, jumlah, kondisi) VALUES (?, ?, ?, ?, ?)'
                        );
                        foreach ($returItems as $ri) {
                            $insDet->execute([$returId, $ri['produk_id'], $ri['nama_produk'], $ri['jumlah'], $kondisi]);
                        }

                        $db->commit();
                        redirectDenganPesan(
                            APP_URL . '/retur.php',
                            'sukses',
                            'Pengajuan pengembalian (' . $kodeRetur . ') berhasil dikirim. Silakan bawa barang langsung ke TB. Agung Jaya untuk verifikasi.'
                        );
                    } catch (Throwable $e) {
                        if ($db->inTransaction()) $db->rollBack();
                        error_log('[Retur Error] ' . $e->getMessage());
                        $error = 'Terjadi kesalahan saat menyimpan pengajuan pengembalian.';
                    }
                }
            }
        }
    }
}

// Ambil riwayat pengajuan retur milik pengguna
$stMyRetur = $db->prepare(
    'SELECT r.*, p.kode_pesanan
     FROM retur r
     JOIN pesanan p ON p.id = r.pesanan_id
     WHERE r.pengguna_id = ?
     ORDER BY r.created_at DESC'
);
$stMyRetur->execute([$uid]);
$myReturs = $stMyRetur->fetchAll();

// Jika memilih pesanan tertentu, muat itemnya
$selectedItems = [];
if ($selectedPesananId > 0) {
    $stVerify = $db->prepare("SELECT id FROM pesanan WHERE id = ? AND pengguna_id = ? AND status_pesanan IN ('dikirim','selesai')");
    $stVerify->execute([$selectedPesananId, $uid]);
    if ($stVerify->fetch()) {
        $stItems = $db->prepare('SELECT produk_id, nama_produk, jumlah FROM detail_pesanan WHERE pesanan_id = ?');
        $stItems->execute([$selectedPesananId]);
        $selectedItems = $stItems->fetchAll();
    }
}

$pageTitle = 'Pengembalian Barang';
require_once __DIR__ . '/includes/header.php';
?>

<div class="container py-4" style="max-width:960px">
    <h2 class="section-title mb-1">Pengembalian Barang (Retur)</h2>
    <p class="text-muted mb-4">Ajukan pengembalian barang atau penukaran material yang rusak/tidak sesuai</p>

    <?php if ($sukses): ?><div class="alert alert-success"><?= bersihkan($sukses) ?></div><?php endif ?>
    <?php if ($error): ?><div class="alert alert-danger"><?= bersihkan($error) ?></div><?php endif ?>

    <!-- SYARAT WAJIB PENGEMBALIAN BARANG (Tugas 9) -->
    <div class="alert alert-warning border-0 shadow-sm mb-4" style="border-left:5px solid #d97706 !important">
        <div class="d-flex align-items-start gap-3">
            <i class="fas fa-store fa-2x text-warning mt-1"></i>
            <div>
                <h6 class="fw-800 text-dark mb-1">Syarat Wajib Pengembalian Barang</h6>
                <p class="mb-2 small text-dark">
                    <strong>Pengajuan pengembalian barang hanya diterima jika barang dibawa langsung ke toko.</strong>
                    Tim kami akan memeriksa kondisi barang secara langsung di toko sebelum pengajuan dapat disetujui.
                </p>
                <div class="small text-dark">
                    <div><i class="fas fa-map-marker-alt text-danger me-1"></i><strong>Alamat Toko:</strong> <?= bersihkan(TOKO_ALAMAT) ?> (Plus Code: <strong><?= bersihkan(TOKO_PLUS_CODE) ?></strong>)</div>
                    <div><i class="fas fa-clock text-primary me-1"></i><strong>Jam Buka Toko:</strong> <?= bersihkan(TOKO_JAM_BUKA) ?></div>
                    <div><i class="fab fa-whatsapp text-success me-1"></i><strong>Kontak / WhatsApp:</strong> <a href="https://wa.me/<?= WA_NUMBER ?>" target="_blank" class="text-dark fw-600"><?= bersihkan(APP_PHONE) ?></a></div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-4">
        <!-- Form Pengajuan -->
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <h5 class="fw-700 mb-3"><i class="fas fa-file-signature text-warning me-2"></i>Form Pengajuan Pengembalian</h5>

                    <?php if (empty($eligibleOrders)): ?>
                        <div class="text-muted small py-3">
                            Belum ada pesanan berstatus <strong>Dikirim</strong> atau <strong>Selesai</strong> yang dapat diajukan pengembalian.
                        </div>
                    <?php else: ?>
                        <form method="GET" class="mb-3">
                            <label class="form-label fw-600 small">1. Pilih Pesanan</label>
                            <select name="pesanan_id" class="form-select" onchange="this.form.submit()">
                                <option value="">-- Pilih Kode Pesanan --</option>
                                <?php foreach ($eligibleOrders as $eo): ?>
                                    <option value="<?= $eo['id'] ?>" <?= $selectedPesananId === (int)$eo['id'] ? 'selected' : '' ?>>
                                        <?= bersihkan($eo['kode_pesanan']) ?> (<?= formatTanggal($eo['created_at']) ?> — <?= formatRupiah((float)$eo['total']) ?>)
                                    </option>
                                <?php endforeach ?>
                            </select>
                        </form>

                        <?php if ($selectedPesananId > 0 && !empty($selectedItems)): ?>
                            <form method="POST" enctype="multipart/form-data">
                                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                <input type="hidden" name="ajukan_retur" value="1">
                                <input type="hidden" name="pesanan_id" value="<?= $selectedPesananId ?>">

                                <div class="mb-3">
                                    <label class="form-label fw-600 small">2. Jumlah Barang yang Dikembalikan</label>
                                    <div class="border rounded p-2 bg-light d-grid gap-2">
                                        <?php foreach ($selectedItems as $si): ?>
                                            <div class="d-flex justify-content-between align-items-center gap-2 small">
                                                <div>
                                                    <div class="fw-600"><?= bersihkan($si['nama_produk']) ?></div>
                                                    <div class="text-muted">Dibeli: <?= (int)$si['jumlah'] ?></div>
                                                </div>
                                                <input type="number"
                                                       name="qty_retur[<?= (int)$si['produk_id'] ?>]"
                                                       class="form-control form-control-sm"
                                                       style="width:85px"
                                                       min="0"
                                                       max="<?= (int)$si['jumlah'] ?>"
                                                       value="0">
                                            </div>
                                        <?php endforeach ?>
                                    </div>
                                </div>

                                <div class="row g-2 mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label fw-600 small">Kondisi Barang</label>
                                        <select name="kondisi" class="form-select form-select-sm" required>
                                            <option value="rusak">Barang Rusak / Cacat</option>
                                            <option value="salah_kirim">Salah Kirim Barang</option>
                                            <option value="tidak_sesuai">Tidak Sesuai Pesanan</option>
                                            <option value="lainnya">Lainnya</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label fw-600 small">Solusi yang Diajukan</label>
                                        <select name="tipe_solusi" class="form-select form-select-sm" required>
                                            <option value="tukar_barang">Tukar Barang Baru</option>
                                            <option value="refund">Pengembalian Dana (Refund)</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-600 small">Alasan / Keterangan *</label>
                                    <textarea name="alasan" class="form-control" rows="3" required
                                              placeholder="Jelaskan kerusakan atau ketidaksesuaian barang..."></textarea>
                                </div>

                                <div class="mb-3">
                                    <label class="form-label fw-600 small">Foto Bukti (Opsional)</label>
                                    <input type="file" name="foto_bukti" class="form-control form-control-sm" accept="image/*">
                                </div>

                                <div class="form-check mb-3">
                                    <input type="checkbox" class="form-check-input" id="cekBawa" name="setuju_bawa_ke_toko" value="1" required>
                                    <label class="form-check-label small fw-600" for="cekBawa">
                                        Saya memahami pengajuan hanya diterima jika barang dibawa langsung ke TB. Agung Jaya pada jam buka toko.
                                    </label>
                                </div>

                                <button type="submit" class="btn btn-warning w-100 fw-700">
                                    <i class="fas fa-paper-plane me-2"></i>Kirim Pengajuan Pengembalian
                                </button>
                            </form>
                        <?php elseif ($selectedPesananId > 0): ?>
                            <div class="alert alert-warning small">Item pesanan tidak ditemukan.</div>
                        <?php endif ?>
                    <?php endif ?>
                </div>
            </div>
        </div>

        <!-- Riwayat Pengajuan -->
        <div class="col-lg-6">
            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">
                    <h5 class="fw-700 mb-3"><i class="fas fa-history text-warning me-2"></i>Riwayat Pengajuan Anda</h5>
                    <?php if (empty($myReturs)): ?>
                        <p class="text-muted small mb-0">Belum ada riwayat pengajuan pengembalian barang.</p>
                    <?php else: ?>
                        <div class="d-grid gap-3">
                            <?php foreach ($myReturs as $rt):
                                $badgeMap = [
                                    'diajukan'  => 'bg-warning text-dark',
                                    'diproses'  => 'bg-info text-dark',
                                    'disetujui' => 'bg-success',
                                    'ditolak'   => 'bg-danger',
                                    'selesai'   => 'bg-dark',
                                ];
                            ?>
                                <div class="border rounded p-3 small">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <strong><?= bersihkan($rt['kode_retur']) ?></strong>
                                        <span class="badge <?= $badgeMap[$rt['status']] ?? 'bg-secondary' ?>">
                                            <?= ucfirst(bersihkan($rt['status'])) ?>
                                        </span>
                                    </div>
                                    <div class="text-muted mb-1">Pesanan: <code><?= bersihkan($rt['kode_pesanan']) ?></code> &bull; <?= formatTanggal($rt['created_at'], true) ?></div>
                                    <div class="mb-1"><strong>Solusi:</strong> <?= $rt['tipe_solusi'] === 'refund' ? 'Pengembalian Dana' : 'Tukar Barang' ?></div>
                                    <div class="mb-1">
                                        <strong>Status Barang di Toko:</strong>
                                        <?php if (!empty($rt['barang_diterima_toko'])): ?>
                                            <span class="text-success fw-600">Sudah diterima di toko</span>
                                        <?php else: ?>
                                            <span class="text-warning fw-600">Belum diterima — bawa barang langsung ke toko</span>
                                        <?php endif ?>
                                    </div>
                                    <div class="text-muted">Alasan: <?= bersihkan($rt['alasan']) ?></div>
                                    <?php if (!empty($rt['catatan_admin'])): ?>
                                        <div class="mt-1 p-2 bg-light rounded"><strong>Catatan Toko:</strong> <?= bersihkan($rt['catatan_admin']) ?></div>
                                    <?php endif ?>
                                </div>
                            <?php endforeach ?>
                        </div>
                    <?php endif ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
