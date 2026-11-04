<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdminLogin();
$db = getDB();

// ---- Parameter rentang tanggal ----
$dari   = !empty($_GET['dari'])   ? trim($_GET['dari'])   : date('Y-m-01');          // awal bulan ini
$sampai = !empty($_GET['sampai']) ? trim($_GET['sampai']) : date('Y-m-d');            // hari ini

// ---- Laporan harian ----
$stmtHarian = $db->prepare(
    "SELECT DATE(p.created_at) AS tgl,
            COUNT(p.id)                AS jml_pesanan,
            SUM(p.subtotal)            AS subtotal,
            SUM(p.ongkos_kirim)        AS ongkir,
            SUM(p.total)               AS total
     FROM pesanan p
     WHERE status_bayar = 'lunas'
       AND DATE(p.created_at) BETWEEN ? AND ?
     GROUP BY DATE(p.created_at)
     ORDER BY tgl"
);
$stmtHarian->execute([$dari, $sampai]);
$harian = $stmtHarian->fetchAll();

// ---- Produk terlaris ----
$stmtProduk = $db->prepare(
    "SELECT dp.nama_produk, SUM(dp.jumlah) AS terjual, SUM(dp.subtotal) AS omset
     FROM detail_pesanan dp
     JOIN pesanan p ON p.id = dp.pesanan_id
     WHERE p.status_bayar = 'lunas'
       AND DATE(p.created_at) BETWEEN ? AND ?
     GROUP BY dp.produk_id, dp.nama_produk
     ORDER BY terjual DESC LIMIT 10"
);
$stmtProduk->execute([$dari, $sampai]);
$produkTerlaris = $stmtProduk->fetchAll();

// ---- Ringkasan ----
$totalPendapatan = array_sum(array_column($harian, 'total'));
$totalPesanan    = array_sum(array_column($harian, 'jml_pesanan'));
$rataHari        = $totalPesanan > 0 ? $totalPendapatan / count($harian) : 0;

// ---- Data grafik ----
$grafikLabel = json_encode(array_column($harian, 'tgl'));
$grafikData  = json_encode(array_column($harian, 'total'));

// ---- Ekspor CSV ----
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=laporan-' . $dari . '-sd-' . $sampai . '.csv');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF)); // BOM UTF-8 agar Excel bisa baca
    fputcsv($out, ['Tanggal', 'Jumlah Pesanan', 'Subtotal', 'Ongkir', 'Total Pendapatan']);
    foreach ($harian as $r) {
        fputcsv($out, [$r['tgl'], $r['jml_pesanan'], $r['subtotal'], $r['ongkir'], $r['total']]);
    }
    fputcsv($out, []);
    fputcsv($out, ['TOTAL', $totalPesanan, array_sum(array_column($harian,'subtotal')), array_sum(array_column($harian,'ongkir')), $totalPendapatan]);
    fclose($out);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan — Admin <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
    <style>@media print { .no-print{display:none!important} .admin-sidebar{display:none!important} .admin-content{margin-left:0!important} }</style>
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<div class="admin-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="fw-800 mb-0"><i class="fas fa-chart-bar me-2 text-warning"></i>Laporan Penjualan</h4>
        <div class="d-flex gap-2 no-print">
            <a href="laporan.php?dari=<?= $dari ?>&sampai=<?= $sampai ?>&export=csv"
               class="btn btn-success btn-sm">
                <i class="fas fa-file-csv me-1"></i>Export CSV
            </a>
            <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
                <i class="fas fa-print me-1"></i>Cetak
            </button>
        </div>
    </div>

    <!-- Filter tanggal -->
    <form class="bg-white rounded-lg shadow-sm p-3 mb-4 no-print" method="GET">
        <div class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label fw-600">Dari Tanggal</label>
                <input type="date" name="dari" class="form-control" value="<?= $dari ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label fw-600">Sampai Tanggal</label>
                <input type="date" name="sampai" class="form-control" value="<?= $sampai ?>">
            </div>
            <div class="col-md-4">
                <button class="btn btn-warning w-100 fw-700">
                    <i class="fas fa-search me-2"></i>Tampilkan Laporan
                </button>
            </div>
        </div>
        <!-- Shortcut periode -->
        <div class="d-flex gap-2 mt-2 flex-wrap">
            <?php
            $shortcuts = [
                'Hari Ini'     => [date('Y-m-d'), date('Y-m-d')],
                'Minggu Ini'   => [date('Y-m-d', strtotime('monday this week')), date('Y-m-d')],
                'Bulan Ini'    => [date('Y-m-01'), date('Y-m-d')],
                'Bulan Lalu'   => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last month'))],
                '3 Bulan'      => [date('Y-m-d', strtotime('-3 months')), date('Y-m-d')],
            ];
            foreach ($shortcuts as $label => [$d, $s]): ?>
                <a href="laporan.php?dari=<?= $d ?>&sampai=<?= $s ?>"
                   class="btn btn-sm btn-outline-secondary"><?= $label ?></a>
            <?php endforeach ?>
        </div>
    </form>

    <!-- Ringkasan -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="stat-card primary">
                <div class="stat-label">Total Pendapatan</div>
                <div class="stat-value" style="font-size:20px"><?= formatRupiah($totalPendapatan) ?></div>
                <div class="text-muted small"><?= formatTanggal($dari) ?> – <?= formatTanggal($sampai) ?></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card success">
                <div class="stat-label">Total Pesanan Lunas</div>
                <div class="stat-value"><?= $totalPesanan ?></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card info">
                <div class="stat-label">Rata-rata per Hari</div>
                <div class="stat-value" style="font-size:20px"><?= formatRupiah($rataHari) ?></div>
            </div>
        </div>
    </div>

    <!-- Grafik -->
    <div class="bg-white rounded-lg shadow-sm p-4 mb-4">
        <h6 class="fw-700 mb-3">Grafik Penjualan</h6>
        <canvas id="grafikLaporan" height="100"></canvas>
    </div>

    <div class="row g-4">
        <!-- Tabel harian -->
        <div class="col-lg-7">
            <div class="admin-table">
                <div class="p-3 fw-700 border-bottom">Rincian Harian</div>
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead><tr><th>Tanggal</th><th class="text-end">Pesanan</th><th class="text-end">Subtotal</th><th class="text-end">Ongkir</th><th class="text-end">Total</th></tr></thead>
                        <tbody>
                            <?php foreach ($harian as $r): ?>
                                <tr>
                                    <td><?= formatTanggal($r['tgl']) ?></td>
                                    <td class="text-end"><?= $r['jml_pesanan'] ?></td>
                                    <td class="text-end"><?= formatRupiah($r['subtotal']) ?></td>
                                    <td class="text-end"><?= formatRupiah($r['ongkir']) ?></td>
                                    <td class="text-end fw-700"><?= formatRupiah($r['total']) ?></td>
                                </tr>
                            <?php endforeach ?>
                        </tbody>
                        <tfoot class="fw-800">
                            <tr>
                                <td>TOTAL</td>
                                <td class="text-end"><?= $totalPesanan ?></td>
                                <td class="text-end"><?= formatRupiah(array_sum(array_column($harian,'subtotal'))) ?></td>
                                <td class="text-end"><?= formatRupiah(array_sum(array_column($harian,'ongkir'))) ?></td>
                                <td class="text-end text-warning"><?= formatRupiah($totalPendapatan) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        <!-- Produk terlaris -->
        <div class="col-lg-5">
            <div class="admin-table">
                <div class="p-3 fw-700 border-bottom">🏆 Produk Terlaris</div>
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead><tr><th>#</th><th>Produk</th><th class="text-end">Terjual</th><th class="text-end">Omset</th></tr></thead>
                        <tbody>
                            <?php foreach ($produkTerlaris as $i => $p): ?>
                                <tr>
                                    <td class="fw-700 text-warning"><?= $i+1 ?></td>
                                    <td style="font-size:12px"><?= bersihkan($p['nama_produk']) ?></td>
                                    <td class="text-end fw-600"><?= $p['terjual'] ?></td>
                                    <td class="text-end fw-600"><?= formatRupiah($p['omset']) ?></td>
                                </tr>
                            <?php endforeach ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
new Chart(document.getElementById('grafikLaporan'), {
    type: 'line',
    data: {
        labels: <?= $grafikLabel ?>,
        datasets: [{
            label: 'Pendapatan (Rp)',
            data: <?= $grafikData ?>,
            borderColor: '#f59e0b', backgroundColor: 'rgba(245,158,11,0.1)',
            borderWidth: 2.5, fill: true, tension: 0.35, pointRadius: 4,
        }]
    },
    options: {
        responsive: true,
        plugins: { legend: {display:false}, tooltip: { callbacks: { label: ctx => 'Rp ' + ctx.raw.toLocaleString('id-ID') }}},
        scales: { y: { ticks: { callback: v => 'Rp ' + (v/1000).toFixed(0)+'k' }, grid:{color:'#f0f4f8'} }}
    }
});
</script>
</body>
</html>
