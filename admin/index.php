<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdminLogin();
$db    = getDB();
$admin = $_SESSION['admin_nama'] ?? 'Admin';

// ---- Statistik ringkasan ----
$totalPesanan    = $db->query("SELECT COUNT(*) FROM pesanan WHERE DATE(created_at) = CURDATE()")->fetchColumn();
$pendapatanHari  = $db->query("SELECT COALESCE(SUM(total),0) FROM pesanan WHERE status_bayar='lunas' AND DATE(created_at)=CURDATE()")->fetchColumn();
$totalPelanggan  = $db->query("SELECT COUNT(*) FROM pengguna")->fetchColumn();
$produkHabis     = $db->query("SELECT COUNT(*) FROM produk WHERE status='habis' OR stok=0")->fetchColumn();
$menungguBayar   = $db->query("SELECT COUNT(*) FROM pesanan WHERE status_bayar='pending' AND metode_bayar='transfer'")->fetchColumn();
$pendapatanBulan = $db->query("SELECT COALESCE(SUM(total),0) FROM pesanan WHERE status_bayar='lunas' AND MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())")->fetchColumn();

// ---- Pesanan terbaru ----
$pesananTerbaru = $db->query(
    "SELECT p.*, COALESCE(pg.nama, p.nama_penerima) AS pembeli
     FROM pesanan p
     LEFT JOIN pengguna pg ON pg.id = p.pengguna_id
     ORDER BY p.created_at DESC LIMIT 8"
)->fetchAll();

// ---- Data grafik penjualan 7 hari ----
$grafik = $db->query(
    "SELECT DATE(created_at) AS tgl, COALESCE(SUM(total),0) AS omset
     FROM pesanan WHERE status_bayar='lunas'
     AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
     GROUP BY DATE(created_at) ORDER BY tgl"
)->fetchAll();

$grafikLabel = json_encode(array_column($grafik, 'tgl'));
$grafikData  = json_encode(array_column($grafik, 'omset'));

// ---- Produk stok rendah ----
$stokRendah = $db->query(
    "SELECT p.*, k.nama AS kategori FROM produk p JOIN kategori k ON k.id=p.kategori_id
     WHERE p.stok <= 10 ORDER BY p.stok ASC LIMIT 5"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — Admin <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <link rel="icon" href="data:,">
</head>
<body>

<!-- ====== SIDEBAR ====== -->
<?php include __DIR__ . '/includes/sidebar.php'; ?>

<!-- ====== MAIN CONTENT ====== -->
<div class="admin-content">

    <!-- Header -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-800 mb-0">Dashboard</h4>
            <p class="text-muted mb-0 small">Selamat datang kembali, <strong><?= bersihkan($admin) ?></strong></p>
        </div>
        <div class="text-muted small">
            <i class="fas fa-calendar me-1"></i><?= formatTanggal(date('Y-m-d')) ?>
        </div>
    </div>

    <!-- ====== STAT CARDS ====== -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="stat-card primary">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="stat-label">Pesanan Hari Ini</div>
                        <div class="stat-value"><?= $totalPesanan ?></div>
                    </div>
                    <div class="stat-icon"><i class="fas fa-shopping-bag"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card success">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="stat-label">Pendapatan Hari Ini</div>
                        <div class="stat-value" style="font-size:18px"><?= formatRupiah($pendapatanHari) ?></div>
                    </div>
                    <div class="stat-icon"><i class="fas fa-wallet"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card info">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="stat-label">Total Pelanggan</div>
                        <div class="stat-value"><?= $totalPelanggan ?></div>
                    </div>
                    <div class="stat-icon"><i class="fas fa-users"></i></div>
                </div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card warning">
                <div class="d-flex justify-content-between align-items-start">
                    <div>
                        <div class="stat-label">Pendapatan Bulan Ini</div>
                        <div class="stat-value" style="font-size:18px"><?= formatRupiah($pendapatanBulan) ?></div>
                    </div>
                    <div class="stat-icon"><i class="fas fa-chart-line"></i></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Alert stok habis & bayar pending -->
    <div class="row g-3 mb-4">
        <?php if ($produkHabis > 0): ?>
        <div class="col-md-6">
            <div class="alert alert-danger d-flex align-items-center gap-2 mb-0">
                <i class="fas fa-exclamation-triangle"></i>
                <div><strong><?= $produkHabis ?> produk</strong> stoknya habis.
                    <a href="produk.php?filter=habis" class="alert-link">Kelola stok →</a></div>
            </div>
        </div>
        <?php endif ?>
        <?php if ($menungguBayar > 0): ?>
        <div class="col-md-6">
            <div class="alert alert-warning d-flex align-items-center gap-2 mb-0">
                <i class="fas fa-clock"></i>
                <div><strong><?= $menungguBayar ?> pesanan</strong> menunggu verifikasi transfer.
                    <a href="pesanan.php?filter=transfer_pending" class="alert-link">Verifikasi →</a></div>
            </div>
        </div>
        <?php endif ?>
    </div>

    <div class="row g-4">
        <!-- ====== GRAFIK PENJUALAN ====== -->
        <div class="col-lg-8">
            <div class="bg-white rounded-lg shadow-sm p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-700 mb-0">Grafik Penjualan 7 Hari Terakhir</h6>
                    <a href="laporan.php" class="btn btn-sm btn-outline-warning">Laporan Lengkap</a>
                </div>
                <canvas id="grafikPenjualan" height="120"></canvas>
            </div>
        </div>

        <!-- ====== STOK RENDAH ====== -->
        <div class="col-lg-4">
            <div class="bg-white rounded-lg shadow-sm p-4 h-100">
                <h6 class="fw-700 mb-3"><i class="fas fa-exclamation-triangle text-warning me-2"></i>Stok Rendah</h6>
                <?php foreach ($stokRendah as $s): ?>
                    <div class="d-flex justify-content-between align-items-center py-2 border-bottom">
                        <div>
                            <div class="fw-600" style="font-size:13px"><?= bersihkan($s['nama']) ?></div>
                            <div class="text-muted" style="font-size:11px"><?= bersihkan($s['kategori']) ?></div>
                        </div>
                        <span class="badge <?= $s['stok'] == 0 ? 'bg-danger' : 'bg-warning text-dark' ?>">
                            <?= $s['stok'] ?> <?= $s['satuan'] ?>
                        </span>
                    </div>
                <?php endforeach ?>
                <a href="produk.php" class="btn btn-sm btn-warning w-100 mt-3">Kelola Stok</a>
            </div>
        </div>
    </div>

    <!-- ====== PESANAN TERBARU ====== -->
    <div class="admin-table mt-4">
        <div class="d-flex justify-content-between align-items-center p-3">
            <h6 class="fw-700 mb-0">Pesanan Terbaru</h6>
            <a href="pesanan.php" class="btn btn-sm btn-outline-warning">Lihat Semua</a>
        </div>
        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                    <tr>
                        <th>Kode</th><th>Pembeli</th><th>Total</th>
                        <th>Metode</th><th>Status Bayar</th><th>Status Pesanan</th><th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($pesananTerbaru as $row): ?>
                        <tr>
                            <td><code><?= bersihkan($row['kode_pesanan']) ?></code></td>
                            <td><?= bersihkan($row['pembeli']) ?></td>
                            <td class="fw-600 text-warning"><?= formatRupiah($row['total']) ?></td>
                            <td><span class="badge <?= $row['metode_bayar'] === 'midtrans' ? 'bg-info' : 'bg-secondary' ?>">
                                <?= $row['metode_bayar'] === 'midtrans' ? 'Midtrans' : 'Transfer' ?>
                            </span></td>
                            <td><?= badgeStatusBayar($row['status_bayar']) ?></td>
                            <td><?= badgeStatusPesanan($row['status_pesanan']) ?></td>
                            <td>
                                <a href="pesanan.php?detail=<?= $row['id'] ?>" class="btn btn-sm btn-outline-primary">
                                    <i class="fas fa-eye"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    </div>

</div><!-- end admin-content -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
new Chart(document.getElementById('grafikPenjualan'), {
    type: 'bar',
    data: {
        labels: <?= $grafikLabel ?>,
        datasets: [{
            label: 'Penjualan (Rp)',
            data: <?= $grafikData ?>,
            backgroundColor: 'rgba(245,158,11,0.7)',
            borderColor: '#f59e0b',
            borderWidth: 2,
            borderRadius: 6,
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: {display: false},
            tooltip: {
                callbacks: {
                    label: ctx => 'Rp ' + ctx.raw.toLocaleString('id-ID')
                }
            }
        },
        scales: {
            y: {
                ticks: {callback: v => 'Rp ' + (v/1000).toFixed(0) + 'k'},
                grid: {color: '#f0f4f8'}
            }
        }
    }
});
</script>
</body>
</html>
