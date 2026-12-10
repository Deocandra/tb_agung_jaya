<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdminLogin();
$db   = getDB();
$csrf = generateCSRF();
$sukses = $error = '';

// ---- Proses update refund ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['proses_refund'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid.';
    } else {
        $refundId     = (int)$_POST['refund_id'];
        $refundMethod = $_POST['refund_method']  ?? 'transfer';
        $refundNotes  = trim($_POST['refund_notes'] ?? '');
        $refundStatus = $_POST['refund_status']   ?? 'berhasil';

        $sr = $db->prepare('SELECT r.*, p.pengguna_id FROM refund r JOIN pesanan p ON p.id = r.pesanan_id WHERE r.id = ?');
        $sr->execute([$refundId]);
        $rd = $sr->fetch();

        if ($rd) {
            $db->prepare('UPDATE refund SET refund_status=?, refund_method=?, refund_notes=?, refund_date=NOW(), updated_at=NOW() WHERE id=?')
               ->execute([$refundStatus, $refundMethod, $refundNotes, $refundId]);

            if ($refundStatus === 'berhasil') {
                $db->prepare("UPDATE pesanan SET status_bayar='refund' WHERE id=?")
                   ->execute([$rd['pesanan_id']]);

                // Notifikasi customer
                $db->prepare('INSERT INTO notifikasi (pengguna_id, judul, isi, tipe, referensi, url) VALUES (?,?,?,?,?,?)')
                   ->execute([
                       $rd['pengguna_id'],
                       'Refund Berhasil — ' . $rd['kode_pesanan'],
                       'Dana sebesar ' . formatRupiah($rd['refund_amount']) . ' telah berhasil dikembalikan melalui ' . $refundMethod . '. Terima kasih atas pengertian Anda.',
                       'refund',
                       $rd['kode_pesanan'],
                       APP_URL . '/pesanan.php'
                   ]);
            }
            $sukses = 'Refund berhasil diperbarui.';
        } else {
            $error = 'Data refund tidak ditemukan.';
        }
    }
}

// ---- Ambil data ----
$filter = $_GET['filter'] ?? '';
$cond = 'WHERE 1';
$prms = [];
if ($filter) { $cond .= ' AND r.refund_status = ?'; $prms[] = $filter; }

$refundList = $db->prepare(
    "SELECT r.*, p.kode_pesanan, p.total AS total_pesanan, COALESCE(pg.nama, p.nama_penerima) AS pembeli, COALESCE(pg.email, '-') AS email, COALESCE(pg.telepon, p.telepon_penerima) AS telepon
     FROM refund r
     JOIN pesanan p ON p.id = r.pesanan_id
     LEFT JOIN pengguna pg ON pg.id = r.pengguna_id
     $cond
     ORDER BY r.created_at DESC LIMIT 100"
);
$refundList->execute($prms);
$refundList = $refundList->fetchAll();

// Stat cards
$stats = $db->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN refund_status='menunggu'  THEN 1 ELSE 0 END) AS menunggu,
        SUM(CASE WHEN refund_status='diproses'  THEN 1 ELSE 0 END) AS diproses,
        SUM(CASE WHEN refund_status='berhasil'  THEN 1 ELSE 0 END) AS berhasil,
        SUM(CASE WHEN refund_status='berhasil'  THEN refund_amount ELSE 0 END) AS total_berhasil
    FROM refund
")->fetch();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Refund — Admin <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <style>
        .stat-mini { background:#fff; border-radius:12px; padding:18px 20px; box-shadow:0 2px 10px rgba(0,0,0,.06); }
        .stat-mini .label { font-size:.72rem; font-weight:700; text-transform:uppercase; letter-spacing:.8px; color:#94a3b8; }
        .stat-mini .value { font-size:1.8rem; font-weight:800; line-height:1; }
        .refund-row { transition:background .2s; }
        .refund-row:hover { background:#fef9f0!important; }
        .badge-menunggu { background:#fef9c3; color:#a16207; }
        .badge-diproses { background:#dbeafe; color:#1d4ed8; }
        .badge-berhasil { background:#dcfce7; color:#15803d; }
        .badge-ditolak  { background:#fee2e2; color:#b91c1c; }
    </style>
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<div class="admin-content">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="fw-800 mb-0"><i class="fas fa-undo-alt me-2 text-warning"></i>Manajemen Refund</h4>
        <a href="pesanan.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i>Kembali ke Pesanan</a>
    </div>

    <?php if ($sukses): ?><div class="alert alert-success alert-dismissible fade show"><i class="fas fa-check-circle me-2"></i><?= bersihkan($sukses) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif ?>
    <?php if ($error):  ?><div class="alert alert-danger  alert-dismissible fade show"><i class="fas fa-exclamation-circle me-2"></i><?= bersihkan($error) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif ?>

    <!-- Stat cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="stat-mini">
                <div class="label">Total Refund</div>
                <div class="value text-dark"><?= $stats['total'] ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-mini">
                <div class="label">Menunggu</div>
                <div class="value text-warning"><?= $stats['menunggu'] ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-mini">
                <div class="label">Berhasil</div>
                <div class="value text-success"><?= $stats['berhasil'] ?></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="stat-mini">
                <div class="label">Total Dikembalikan</div>
                <div class="value" style="font-size:1.1rem;color:#f59e0b"><?= formatRupiah($stats['total_berhasil'] ?? 0) ?></div>
            </div>
        </div>
    </div>

    <!-- Filter -->
    <div class="d-flex gap-2 mb-3 flex-wrap">
        <a href="refund.php" class="btn btn-sm <?= !$filter ? 'btn-warning' : 'btn-outline-secondary' ?>">Semua</a>
        <a href="refund.php?filter=menunggu" class="btn btn-sm <?= $filter==='menunggu' ? 'btn-warning' : 'btn-outline-warning' ?>">
            Menunggu <?php if ($stats['menunggu'] > 0): ?><span class="badge bg-danger ms-1"><?= $stats['menunggu'] ?></span><?php endif ?>
        </a>
        <a href="refund.php?filter=diproses"  class="btn btn-sm <?= $filter==='diproses'  ? 'btn-info'    : 'btn-outline-secondary' ?>">Diproses</a>
        <a href="refund.php?filter=berhasil"  class="btn btn-sm <?= $filter==='berhasil'  ? 'btn-success' : 'btn-outline-secondary' ?>">Berhasil</a>
        <a href="refund.php?filter=ditolak"   class="btn btn-sm <?= $filter==='ditolak'   ? 'btn-danger'  : 'btn-outline-secondary' ?>">Ditolak</a>
    </div>

    <!-- Tabel Refund -->
    <div class="admin-table">
        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                    <tr>
                        <th>Kode Pesanan</th>
                        <th>Customer</th>
                        <th>Nominal Refund</th>
                        <th>Metode</th>
                        <th>Status</th>
                        <th>Tanggal Pengajuan</th>
                        <th>Tanggal Proses</th>
                        <th>Catatan</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($refundList)): ?>
                        <tr><td colspan="9" class="text-center text-muted py-5">
                            <i class="fas fa-check-circle fa-2x text-success mb-2 d-block"></i>
                            Tidak ada data refund
                        </td></tr>
                    <?php endif ?>
                    <?php foreach ($refundList as $rf): ?>
                        <tr class="refund-row">
                            <td>
                                <a href="pesanan.php?detail=<?= $rf['pesanan_id'] ?>" class="fw-700 text-decoration-none">
                                    <code style="font-size:11px"><?= bersihkan($rf['kode_pesanan']) ?></code>
                                </a>
                            </td>
                            <td>
                                <div class="fw-600"><?= bersihkan($rf['pembeli']) ?></div>
                                <div class="text-muted small"><?= bersihkan($rf['email']) ?></div>
                            </td>
                            <td class="fw-700 text-warning"><?= formatRupiah($rf['refund_amount']) ?></td>
                            <td>
                                <?php if ($rf['refund_method']): ?>
                                    <span class="badge bg-light text-dark border"><?= ucfirst($rf['refund_method']) ?></span>
                                <?php else: ?>
                                    <span class="text-muted small">—</span>
                                <?php endif ?>
                            </td>
                            <td>
                                <?php
                                $rsCls   = ['menunggu'=>'badge-menunggu','diproses'=>'badge-diproses','berhasil'=>'badge-berhasil','ditolak'=>'badge-ditolak'];
                                $rsLabel = ['menunggu'=>'⏳ Menunggu','diproses'=>'🔄 Diproses','berhasil'=>'✅ Berhasil','ditolak'=>'❌ Ditolak'];
                                $rs = $rf['refund_status'];
                                ?>
                                <span class="badge <?= $rsCls[$rs] ?? 'bg-secondary' ?>"><?= $rsLabel[$rs] ?? $rs ?></span>
                            </td>
                            <td class="text-muted small"><?= formatTanggal($rf['created_at'], true) ?></td>
                            <td class="text-muted small"><?= $rf['refund_date'] ? formatTanggal($rf['refund_date'], true) : '—' ?></td>
                            <td class="small"><?= $rf['refund_notes'] ? bersihkan($rf['refund_notes']) : '—' ?></td>
                            <td>
                                <?php if (in_array($rs, ['menunggu','diproses'])): ?>
                                    <button class="btn btn-sm btn-warning" onclick="bukaModal(<?= htmlspecialchars(json_encode($rf), ENT_QUOTES) ?>)">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                <?php else: ?>
                                    <span class="text-muted small">Selesai</span>
                                <?php endif ?>
                            </td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Proses Refund -->
<div class="modal fade" id="modalRefund" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h6 class="modal-title fw-800"><i class="fas fa-undo-alt me-2 text-warning"></i>Proses Refund</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <div class="modal-body">
                    <input type="hidden" name="proses_refund" value="1">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="refund_id" id="mRefundId">

                    <div class="mb-3">
                        <label class="form-label fw-700">Pesanan</label>
                        <div id="mKodePes" class="fw-600 text-warning"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-700">Nominal Refund</label>
                        <div id="mNominal" class="fw-700 fs-5 text-warning"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-700">Metode Pengembalian Dana</label>
                        <select name="refund_method" class="form-select">
                            <option value="transfer">Transfer Bank</option>
                            <option value="tunai">Tunai / Cash</option>
                            <option value="midtrans">Reversal Midtrans</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-700">Status</label>
                        <select name="refund_status" class="form-select">
                            <option value="diproses">Sedang Diproses</option>
                            <option value="berhasil">Refund Berhasil ✅</option>
                            <option value="ditolak">Ditolak ❌</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-700">Catatan Admin</label>
                        <textarea name="refund_notes" class="form-control" rows="2" placeholder="Contoh: Sudah ditransfer ke BCA 0812xxx a.n. Budi" id="mNotes"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-warning fw-700"><i class="fas fa-save me-2"></i>Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function bukaModal(data) {
    document.getElementById('mRefundId').value  = data.id;
    document.getElementById('mKodePes').textContent = data.kode_pesanan;
    document.getElementById('mNominal').textContent = 'Rp ' + Number(data.refund_amount).toLocaleString('id-ID');
    document.getElementById('mNotes').value     = data.refund_notes || '';
    new bootstrap.Modal(document.getElementById('modalRefund')).show();
}
</script>
</body>
</html>
