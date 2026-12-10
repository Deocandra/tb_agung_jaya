<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdminLogin();
$db = getDB();

$search    = trim($_GET['q'] ?? '');
$detailId  = (int)($_GET['detail'] ?? 0);
$cond      = 'WHERE 1';
$prms      = [];

if ($search) {
    $cond .= ' AND (pg.nama LIKE ? OR pg.email LIKE ? OR pg.telepon LIKE ?)';
    $like  = "%$search%";
    $prms  = [$like, $like, $like];
}

// Ambil pelanggan dengan agregat pesanan
$stmt = $db->prepare(
    "SELECT pg.*,
            COUNT(p.id)             AS total_pesanan,
            COALESCE(SUM(p.total),0) AS total_belanja,
            MAX(p.created_at)       AS pesanan_terakhir
     FROM pengguna pg
     LEFT JOIN pesanan p ON p.pengguna_id = pg.id AND p.status_bayar = 'lunas'
     $cond
     GROUP BY pg.id
     ORDER BY total_belanja DESC
     LIMIT 100"
);
$stmt->execute($prms);
$pelangganList = $stmt->fetchAll();

// Detail pelanggan
$pelanggan = null;
$riwayat   = [];
if ($detailId) {
    $s = $db->prepare('SELECT * FROM pengguna WHERE id = ?');
    $s->execute([$detailId]);
    $pelanggan = $s->fetch();

    if ($pelanggan) {
        $r = $db->prepare(
            'SELECT * FROM pesanan WHERE pengguna_id = ? ORDER BY created_at DESC LIMIT 20'
        );
        $r->execute([$detailId]);
        $riwayat = $r->fetchAll();
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pelanggan — Admin <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<div class="admin-content">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="fw-800 mb-0">
            <i class="fas fa-users me-2 text-warning"></i>Manajemen Pelanggan
        </h4>
        <span class="badge bg-warning text-dark fs-6"><?= count($pelangganList) ?> pelanggan</span>
    </div>

    <!-- ====== DETAIL PELANGGAN ====== -->
    <?php if ($pelanggan): ?>
    <div class="bg-white rounded-lg shadow-sm p-4 mb-4">
        <div class="d-flex justify-content-between align-items-start mb-3">
            <div class="d-flex align-items-center gap-3">
                <div style="width:56px;height:56px;background:var(--primary);border-radius:50%;display:flex;align-items:center;justify-content:center;color:white;font-size:22px;font-weight:800">
                    <?= strtoupper(mb_substr($pelanggan['nama'], 0, 1)) ?>
                </div>
                <div>
                    <h5 class="fw-800 mb-0"><?= bersihkan($pelanggan['nama']) ?></h5>
                    <div class="text-muted small"><?= bersihkan($pelanggan['email']) ?></div>
                    <div class="text-muted small"><i class="fab fa-whatsapp me-1"></i><?= bersihkan($pelanggan['telepon'] ?? '–') ?></div>
                </div>
            </div>
            <a href="pelanggan.php" class="btn btn-outline-secondary btn-sm">← Kembali</a>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="p-3 bg-warning bg-opacity-10 rounded text-center">
                    <div class="text-muted small">Total Pesanan</div>
                    <div class="fw-800 h4 mb-0">
                        <?php
                        $stJml = $db->prepare('SELECT COUNT(*) FROM pesanan WHERE pengguna_id = ?');
                        $stJml->execute([$pelanggan['id']]);
                        echo (int)$stJml->fetchColumn();
                        ?>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-3 bg-success bg-opacity-10 rounded text-center">
                    <div class="text-muted small">Total Belanja</div>
                    <div class="fw-800 h5 mb-0">
                        <?php
                        $stBelanja = $db->prepare("SELECT COALESCE(SUM(total),0) FROM pesanan WHERE pengguna_id = ? AND status_bayar='lunas'");
                        $stBelanja->execute([$pelanggan['id']]);
                        echo formatRupiah($stBelanja->fetchColumn());
                        ?>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="p-3 bg-info bg-opacity-10 rounded text-center">
                    <div class="text-muted small">Bergabung Sejak</div>
                    <div class="fw-800"><?= formatTanggal($pelanggan['created_at']) ?></div>
                </div>
            </div>
        </div>

        <!-- Alamat -->
        <?php if ($pelanggan['alamat']): ?>
        <div class="mb-4">
            <h6 class="fw-700 mb-2">Alamat</h6>
            <p class="text-muted small mb-0">
                <?= bersihkan($pelanggan['alamat']) ?>,
                <?= bersihkan($pelanggan['kota'] ?? '') ?>,
                <?= bersihkan($pelanggan['provinsi'] ?? '') ?>
            </p>
        </div>
        <?php endif ?>

        <!-- Riwayat pesanan -->
        <h6 class="fw-700 mb-3">Riwayat Pesanan</h6>
        <?php if (empty($riwayat)): ?>
            <p class="text-muted small">Belum ada pesanan.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead class="table-light">
                        <tr><th>Kode</th><th>Tanggal</th><th>Total</th><th>Status Bayar</th><th>Status Pesanan</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($riwayat as $p): ?>
                            <tr>
                                <td><code style="font-size:11px"><?= bersihkan($p['kode_pesanan']) ?></code></td>
                                <td class="small"><?= formatTanggal($p['created_at']) ?></td>
                                <td class="fw-600"><?= formatRupiah($p['total']) ?></td>
                                <td><?= badgeStatusBayar($p['status_bayar']) ?></td>
                                <td><?= badgeStatusPesanan($p['status_pesanan']) ?></td>
                                <td><a href="pesanan.php?detail=<?= $p['id'] ?>" class="btn btn-xs btn-outline-primary" style="font-size:11px;padding:2px 6px">Detail</a></td>
                            </tr>
                        <?php endforeach ?>
                    </tbody>
                </table>
            </div>
        <?php endif ?>

        <!-- Tombol CS WhatsApp -->
        <?php if ($pelanggan['telepon']): ?>
        <div class="mt-3">
            <a href="https://wa.me/62<?= ltrim(preg_replace('/^0/','',$pelanggan['telepon']),'0') ?>?text=Halo+<?= urlencode($pelanggan['nama']) ?>%2C+kami+dari+TB+Agung+Jaya+ingin+menghubungi+Anda."
               target="_blank" class="btn btn-success">
                <i class="fab fa-whatsapp me-2"></i>Chat via WhatsApp
            </a>
        </div>
        <?php endif ?>
    </div>
    <?php endif ?>

    <!-- ====== DAFTAR PELANGGAN ====== -->
    <div class="admin-table">
        <div class="p-3 d-flex gap-2 border-bottom">
            <form class="d-flex gap-2" method="GET">
                <input type="text" name="q" class="form-control form-control-sm"
                       placeholder="Cari nama / email / telepon..."
                       value="<?= bersihkan($search) ?>">
                <button class="btn btn-sm btn-warning"><i class="fas fa-search"></i></button>
                <?php if ($search): ?>
                    <a href="pelanggan.php" class="btn btn-sm btn-outline-secondary">Reset</a>
                <?php endif ?>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                    <tr>
                        <th>Nama</th><th>Email</th><th>Telepon</th>
                        <th class="text-center">Pesanan</th><th class="text-end">Total Belanja</th>
                        <th>Bergabung</th><th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pelangganList as $pg): ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div style="width:32px;height:32px;background:var(--primary);border-radius:50%;display:flex;align-items:center;justify-content:center;color:white;font-weight:700;font-size:13px;flex-shrink:0">
                                        <?= strtoupper(mb_substr($pg['nama'],0,1)) ?>
                                    </div>
                                    <span class="fw-600" style="font-size:13px"><?= bersihkan($pg['nama']) ?></span>
                                </div>
                            </td>
                            <td class="small text-muted"><?= bersihkan($pg['email']) ?></td>
                            <td class="small"><?= bersihkan($pg['telepon'] ?? '–') ?></td>
                            <td class="text-center">
                                <span class="badge bg-light text-dark"><?= $pg['total_pesanan'] ?></span>
                            </td>
                            <td class="text-end fw-600">
                                <?= $pg['total_belanja'] > 0 ? formatRupiah($pg['total_belanja']) : '<span class="text-muted small">–</span>' ?>
                            </td>
                            <td class="small text-muted"><?= formatTanggal($pg['created_at']) ?></td>
                            <td>
                                <a href="pelanggan.php?detail=<?= $pg['id'] ?>" class="btn btn-sm btn-outline-primary">
                                    <i class="fas fa-eye"></i>
                                </a>
                                <?php if ($pg['telepon']): ?>
                                    <a href="https://wa.me/62<?= ltrim(preg_replace('/^0/','',$pg['telepon']),'0') ?>"
                                       target="_blank" class="btn btn-sm btn-outline-success ms-1">
                                        <i class="fab fa-whatsapp"></i>
                                    </a>
                                <?php endif ?>
                            </td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
