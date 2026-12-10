<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdminLogin();
$db     = getDB();
$csrf   = generateCSRF();
$sukses = '';
$error  = '';

// ---- 1. Tandai Barang Sudah Diterima di Toko (Wajib Sebelum Setujui) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tandai_diterima_toko'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid.';
    } else {
        $returId = (int)($_POST['retur_id'] ?? 0);
        $st = $db->prepare('SELECT * FROM retur WHERE id = ? LIMIT 1');
        $st->execute([$returId]);
        $row = $st->fetch();

        if (!$row) {
            $error = 'Data pengajuan pengembalian tidak ditemukan.';
        } else {
            $newStatus = $row['status'] === 'diajukan' ? 'diproses' : $row['status'];
            $db->prepare(
                'UPDATE retur SET barang_diterima_toko = 1, tanggal_diterima_toko = NOW(), diterima_oleh = ?, status = ? WHERE id = ?'
            )->execute([$_SESSION['admin_id'] ?? null, $newStatus, $returId]);

            $db->prepare('INSERT INTO notifikasi (pengguna_id, judul, isi, tipe, referensi, url) VALUES (?,?,?,?,?,?)')
               ->execute([
                   $row['pengguna_id'],
                   'Barang Retur Diterima di Toko — ' . $row['kode_retur'],
                   'Barang pengembalian untuk pengajuan ' . $row['kode_retur'] . ' telah diterima di toko dan sedang diperiksa oleh tim kami.',
                   'pesanan',
                   $row['kode_retur'],
                   APP_URL . '/retur.php',
               ]);

            $sukses = 'Barang retur ' . bersihkan($row['kode_retur']) . ' ditandai sudah diterima di toko.';
        }
    }
}

// ---- 2. Proses Status Pengembalian Barang (Validasi Ketat Server-Side) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['proses_retur'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid.';
    } else {
        $returId     = (int)($_POST['retur_id'] ?? 0);
        $statusBaru  = trim((string)($_POST['status'] ?? ''));
        $catatanAdm  = trim((string)($_POST['catatan_admin'] ?? ''));
        $allowedStat = ['diajukan', 'diproses', 'disetujui', 'ditolak', 'selesai'];

        $st = $db->prepare('SELECT r.*, p.kode_pesanan, p.total FROM retur r JOIN pesanan p ON p.id = r.pesanan_id WHERE r.id = ? LIMIT 1');
        $st->execute([$returId]);
        $row = $st->fetch();

        if (!$row || !in_array($statusBaru, $allowedStat, true)) {
            $error = 'Data pengajuan atau status tidak valid.';
        } elseif (in_array($statusBaru, ['disetujui', 'selesai'], true) && (int)($row['barang_diterima_toko'] ?? 0) !== 1) {
            // VALIDASI SERVER: Tidak boleh disetujui sebelum barang ditandai diterima di toko
            $error = 'Pengajuan pengembalian tidak dapat disetujui/diselesaikan sebelum admin menandai "Barang sudah diterima di toko".';
        } else {
            $db->prepare('UPDATE retur SET status = ?, catatan_admin = ?, admin_id = ? WHERE id = ?')
               ->execute([$statusBaru, $catatanAdm !== '' ? $catatanAdm : null, $_SESSION['admin_id'] ?? null, $returId]);

            // Jika disetujui dengan solusi refund dan belum ada record refund, buat otomatis
            if ($statusBaru === 'disetujui' && $row['tipe_solusi'] === 'refund') {
                $cekRf = $db->prepare('SELECT id FROM refund WHERE pesanan_id = ?');
                $cekRf->execute([$row['pesanan_id']]);
                if (!$cekRf->fetch()) {
                    $db->prepare('INSERT INTO refund (pesanan_id, pengguna_id, kode_pesanan, refund_amount, refund_status, refund_notes) VALUES (?,?,?,?,?,?)')
                       ->execute([
                           $row['pesanan_id'],
                           $row['pengguna_id'],
                           $row['kode_pesanan'],
                           $row['total'],
                           'menunggu',
                           'Dari retur ' . $row['kode_retur'],
                       ]);
                }
            }

            $db->prepare('INSERT INTO notifikasi (pengguna_id, judul, isi, tipe, referensi, url) VALUES (?,?,?,?,?,?)')
               ->execute([
                   $row['pengguna_id'],
                   'Status Retur ' . ucfirst($statusBaru) . ' — ' . $row['kode_retur'],
                   'Pengajuan pengembalian ' . $row['kode_retur'] . ' kini berstatus: ' . ucfirst($statusBaru) . ($catatanAdm ? '. Catatan: ' . $catatanAdm : ''),
                   'pesanan',
                   $row['kode_retur'],
                   APP_URL . '/retur.php',
               ]);

            $sukses = 'Status pengajuan retur ' . bersihkan($row['kode_retur']) . ' berhasil diperbarui.';
        }
    }
}

// ---- Filter & Query ----
$filter = trim((string)($_GET['filter'] ?? ''));
$cond   = 'WHERE 1';
$params = [];
if ($filter !== '' && in_array($filter, ['diajukan', 'diproses', 'disetujui', 'ditolak', 'selesai'], true)) {
    $cond .= ' AND r.status = ?';
    $params[] = $filter;
}

$stmtList = $db->prepare(
    "SELECT r.*, p.kode_pesanan, pg.nama AS pembeli, pg.telepon
     FROM retur r
     JOIN pesanan p ON p.id = r.pesanan_id
     LEFT JOIN pengguna pg ON pg.id = r.pengguna_id
     $cond
     ORDER BY r.created_at DESC
     LIMIT 100"
);
$stmtList->execute($params);
$returList = $stmtList->fetchAll();

// Ambil detail barang per retur
$detailMap = [];
if (!empty($returList)) {
    $rIds = array_map(fn($r) => (int)$r['id'], $returList);
    $ph   = implode(',', array_fill(0, count($rIds), '?'));
    $stDet = $db->prepare("SELECT * FROM detail_retur WHERE retur_id IN ($ph)");
    $stDet->execute($rIds);
    foreach ($stDet->fetchAll() as $d) {
        $detailMap[(int)$d['retur_id']][] = $d;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengembalian Barang — Admin <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<div class="admin-content">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-800 mb-0"><i class="fas fa-exchange-alt me-2 text-warning"></i>Pengembalian Barang (Retur)</h4>
            <p class="text-muted small mb-0">Verifikasi penerimaan fisik barang di toko sebelum menyetujui pengajuan</p>
        </div>
    </div>

    <?php if ($sukses): ?><div class="alert alert-success alert-dismissible fade show"><i class="fas fa-check-circle me-2"></i><?= bersihkan($sukses) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif ?>
    <?php if ($error):  ?><div class="alert alert-danger  alert-dismissible fade show"><i class="fas fa-exclamation-circle me-2"></i><?= bersihkan($error)  ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif ?>

    <div class="d-flex gap-2 mb-3 flex-wrap">
        <a href="retur.php" class="btn btn-sm <?= $filter === '' ? 'btn-warning' : 'btn-outline-secondary' ?>">Semua</a>
        <a href="retur.php?filter=diajukan" class="btn btn-sm <?= $filter === 'diajukan' ? 'btn-warning' : 'btn-outline-secondary' ?>">Diajukan</a>
        <a href="retur.php?filter=diproses" class="btn btn-sm <?= $filter === 'diproses' ? 'btn-warning' : 'btn-outline-secondary' ?>">Diproses</a>
        <a href="retur.php?filter=disetujui" class="btn btn-sm <?= $filter === 'disetujui' ? 'btn-success' : 'btn-outline-secondary' ?>">Disetujui</a>
        <a href="retur.php?filter=ditolak" class="btn btn-sm <?= $filter === 'ditolak' ? 'btn-danger' : 'btn-outline-secondary' ?>">Ditolak</a>
        <a href="retur.php?filter=selesai" class="btn btn-sm <?= $filter === 'selesai' ? 'btn-dark' : 'btn-outline-secondary' ?>">Selesai</a>
    </div>

    <div class="admin-table">
        <div class="table-responsive">
            <table class="table mb-0 align-middle">
                <thead>
                    <tr>
                        <th>Kode Retur &amp; Pesanan</th>
                        <th>Pelanggan</th>
                        <th>Item &amp; Alasan</th>
                        <th>Barang di Toko</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($returList)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-5">Belum ada pengajuan pengembalian barang.</td></tr>
                    <?php endif ?>
                    <?php foreach ($returList as $rt):
                        $itemsRet = $detailMap[(int)$rt['id']] ?? [];
                        $sudahDiterima = ((int)($rt['barang_diterima_toko'] ?? 0) === 1);
                        $badgeMap = [
                            'diajukan'  => 'bg-warning text-dark',
                            'diproses'  => 'bg-info text-dark',
                            'disetujui' => 'bg-success',
                            'ditolak'   => 'bg-danger',
                            'selesai'   => 'bg-dark',
                        ];
                    ?>
                        <tr>
                            <td>
                                <div class="fw-700"><?= bersihkan($rt['kode_retur']) ?></div>
                                <a href="pesanan.php?detail=<?= (int)$rt['pesanan_id'] ?>" class="small text-decoration-none">
                                    <code><?= bersihkan($rt['kode_pesanan']) ?></code>
                                </a>
                                <div class="text-muted" style="font-size:11px"><?= formatTanggal($rt['created_at'], true) ?></div>
                            </td>
                            <td>
                                <div class="fw-600"><?= bersihkan($rt['pembeli'] ?? '-') ?></div>
                                <div class="text-muted small"><?= bersihkan($rt['telepon'] ?? '-') ?></div>
                                <span class="badge bg-light text-dark border mt-1">
                                    <?= $rt['tipe_solusi'] === 'refund' ? 'Refund Dana' : 'Tukar Barang' ?>
                                </span>
                            </td>
                            <td style="max-width:260px">
                                <?php foreach ($itemsRet as $ir): ?>
                                    <div class="small fw-600">&bull; <?= bersihkan($ir['nama_produk']) ?> (<?= (int)$ir['jumlah'] ?>) <span class="text-muted">[<?= bersihkan($ir['kondisi']) ?>]</span></div>
                                <?php endforeach ?>
                                <div class="small text-muted mt-1"><?= bersihkan($rt['alasan']) ?></div>
                                <?php if (!empty($rt['foto_bukti'])): ?>
                                    <a href="<?= urlGambar($rt['foto_bukti']) ?>" target="_blank" class="small text-warning fw-600 d-inline-block mt-1">
                                        <i class="fas fa-image me-1"></i>Lihat Foto Bukti
                                    </a>
                                <?php endif ?>
                            </td>
                            <td>
                                <?php if ($sudahDiterima): ?>
                                    <span class="badge bg-success"><i class="fas fa-check-circle me-1"></i>Barang sudah diterima di toko</span>
                                    <?php if (!empty($rt['tanggal_diterima_toko'])): ?>
                                        <div class="text-muted mt-1" style="font-size:11px"><?= formatTanggal($rt['tanggal_diterima_toko'], true) ?></div>
                                    <?php endif ?>
                                <?php else: ?>
                                    <span class="badge bg-warning text-dark mb-1">Belum diterima di toko</span>
                                    <form method="POST" class="mt-1">
                                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                        <input type="hidden" name="tandai_diterima_toko" value="1">
                                        <input type="hidden" name="retur_id" value="<?= (int)$rt['id'] ?>">
                                        <button type="submit" class="btn btn-outline-success btn-sm"
                                                onclick="return confirm('Tandai bahwa barang retur ini sudah diterima fisik di toko?')">
                                            <i class="fas fa-box-open me-1"></i>Barang Sudah Diterima di Toko
                                        </button>
                                    </form>
                                <?php endif ?>
                            </td>
                            <td>
                                <span class="badge <?= $badgeMap[$rt['status']] ?? 'bg-secondary' ?>">
                                    <?= ucfirst(bersihkan($rt['status'])) ?>
                                </span>
                                <?php if (!empty($rt['catatan_admin'])): ?>
                                    <div class="text-muted small mt-1"><?= bersihkan($rt['catatan_admin']) ?></div>
                                <?php endif ?>
                            </td>
                            <td>
                                <button type="button" class="btn btn-sm btn-warning fw-600"
                                        onclick='bukaModalRetur(<?= htmlspecialchars(json_encode([
                                            "id" => (int)$rt["id"],
                                            "kode_retur" => $rt["kode_retur"],
                                            "status" => $rt["status"],
                                            "catatan_admin" => $rt["catatan_admin"] ?? "",
                                            "barang_diterima_toko" => $sudahDiterima ? 1 : 0,
                                        ]), ENT_QUOTES) ?>)'>
                                    <i class="fas fa-edit me-1"></i>Proses
                                </button>
                            </td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Proses Retur -->
<div class="modal fade" id="modalRetur" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h6 class="modal-title fw-800"><i class="fas fa-exchange-alt me-2 text-warning"></i>Proses Pengajuan Retur</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="proses_retur" value="1">
                    <input type="hidden" name="retur_id" id="rReturId">

                    <div class="mb-3">
                        <label class="form-label fw-700 small">Kode Retur</label>
                        <div id="rKodeRetur" class="fw-700 text-warning"></div>
                    </div>

                    <div id="rAlertBelumTerima" class="alert alert-warning small py-2 d-none">
                        <i class="fas fa-exclamation-triangle me-1"></i>
                        Barang belum ditandai <strong>sudah diterima di toko</strong>. Anda belum dapat menyetujui atau menyelesaikan pengajuan ini.
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-700 small">Status Pengajuan</label>
                        <select name="status" id="rStatus" class="form-select">
                            <option value="diajukan">Diajukan</option>
                            <option value="diproses">Diproses</option>
                            <option value="disetujui">Disetujui (Wajib barang diterima di toko)</option>
                            <option value="ditolak">Ditolak</option>
                            <option value="selesai">Selesai (Wajib barang diterima di toko)</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-700 small">Catatan Admin</label>
                        <textarea name="catatan_admin" id="rCatatan" class="form-control" rows="2"
                                  placeholder="Catatan pemeriksaan fisik di toko..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-warning fw-700"><i class="fas fa-save me-1"></i>Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function bukaModalRetur(data) {
    document.getElementById('rReturId').value = data.id;
    document.getElementById('rKodeRetur').textContent = data.kode_retur;
    document.getElementById('rCatatan').value = data.catatan_admin || '';

    const sel = document.getElementById('rStatus');
    sel.value = data.status;

    const diterima = Number(data.barang_diterima_toko) === 1;
    document.getElementById('rAlertBelumTerima').classList.toggle('d-none', diterima);
    Array.from(sel.options).forEach(opt => {
        if (opt.value === 'disetujui' || opt.value === 'selesai') {
            opt.disabled = !diterima;
        }
    });

    new bootstrap.Modal(document.getElementById('modalRetur')).show();
}
</script>
</body>
</html>
