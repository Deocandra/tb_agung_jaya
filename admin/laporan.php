<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdminLogin();
$db = getDB();

// ---- Helper Validasi Format Tanggal (YYYY-MM-DD) ----
function validasiTanggal(?string $tgl): ?string {
    if (empty($tgl)) return null;
    $d = DateTime::createFromFormat('Y-m-d', $tgl);
    if ($d && $d->format('Y-m-d') === $tgl) {
        $errors = DateTime::getLastErrors();
        if ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) {
            return $tgl;
        }
    }
    return null;
}

// ---- Mode Laporan (harian, mingguan, bulanan) ----
$mode = trim($_GET['mode'] ?? 'harian');
if (!in_array($mode, ['harian', 'mingguan', 'bulanan'], true)) {
    $mode = 'harian';
}

// ---- Rentang Tanggal Bawaan per Mode ----
if ($mode === 'mingguan') {
    $defaultDari   = date('Y-m-d', strtotime('-8 weeks monday this week'));
    $defaultSampai = date('Y-m-d');
} elseif ($mode === 'bulanan') {
    $defaultDari   = date('Y-m-01', strtotime('-11 months'));
    $defaultSampai = date('Y-m-d');
} else {
    $defaultDari   = date('Y-m-01'); // awal bulan ini
    $defaultSampai = date('Y-m-d');    // hari ini
}

$dariRaw   = $_GET['dari'] ?? null;
$sampaiRaw = $_GET['sampai'] ?? null;

$dariValid   = validasiTanggal($dariRaw);
$sampaiValid = validasiTanggal($sampaiRaw);

$dari   = $dariValid   ?? $defaultDari;
$sampai = $sampaiValid ?? $defaultSampai;

// Jika tanggal sampai lebih kecil dari awal, tukar agar filter selalu valid
if ($dari > $sampai) {
    [$dari, $sampai] = [$sampai, $dari];
}

// Helper Nama Bulan Indonesia
$namaBulan = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$namaBulanSingkat = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

function formatTglSingkatIndo(string $tgl, array $bulanSingkat): string {
    $ts = strtotime($tgl);
    return date('d', $ts) . ' ' . $bulanSingkat[(int)date('n', $ts)] . ' ' . date('Y', $ts);
}

// ---- Query Data Laporan Sesuai Mode (Mematuhi ONLY_FULL_GROUP_BY) ----
$laporanData = [];
$dbMap       = [];

if ($mode === 'mingguan') {
    $stmtMingguan = $db->prepare(
        "SELECT DATE_SUB(DATE(p.created_at), INTERVAL WEEKDAY(p.created_at) DAY) AS tgl_awal,
                DATE_ADD(DATE_SUB(DATE(p.created_at), INTERVAL WEEKDAY(p.created_at) DAY), INTERVAL 6 DAY) AS tgl_akhir,
                YEARWEEK(p.created_at, 1)  AS yw,
                COUNT(p.id)                AS jml_pesanan,
                SUM(p.subtotal)            AS subtotal,
                SUM(p.ongkos_kirim)        AS ongkir,
                SUM(p.total)               AS total
         FROM pesanan p
         WHERE p.status_bayar = 'lunas'
           AND DATE(p.created_at) BETWEEN ? AND ?
         GROUP BY DATE_SUB(DATE(p.created_at), INTERVAL WEEKDAY(p.created_at) DAY),
                  DATE_ADD(DATE_SUB(DATE(p.created_at), INTERVAL WEEKDAY(p.created_at) DAY), INTERVAL 6 DAY),
                  YEARWEEK(p.created_at, 1)
         ORDER BY tgl_awal ASC"
    );
    $stmtMingguan->execute([$dari, $sampai]);
    $rawRows = $stmtMingguan->fetchAll();

    foreach ($rawRows as $r) {
        $awalKlem  = max($r['tgl_awal'], $dari);
        $akhirKlem = min($r['tgl_akhir'], $sampai);
        $lbl = formatTglSingkatIndo($awalKlem, $namaBulanSingkat) . ' – ' . formatTglSingkatIndo($akhirKlem, $namaBulanSingkat);
        $item = [
            'label_periode' => $lbl,
            'jml_pesanan'   => (int)$r['jml_pesanan'],
            'subtotal'      => (float)$r['subtotal'],
            'ongkir'        => (float)$r['ongkir'],
            'total'         => (float)$r['total'],
        ];
        $laporanData[] = $item;
        $dbMap[(string)$r['yw']] = $item;
    }

    // Bangun grafik mingguan: isi minggu tanpa transaksi dengan 0
    $currMonday = new DateTime(date('Y-m-d', strtotime('monday this week', strtotime($dari))));
    $endSunday  = new DateTime(date('Y-m-d', strtotime('sunday this week', strtotime($sampai))));
    $endSunday->modify('+1 day');

    $chartLabels = [];
    $chartData   = [];
    while ($currMonday < $endSunday) {
        $weekStart = clone $currMonday;
        $weekEnd   = (clone $currMonday)->modify('+6 days');
        $ywKey     = $weekStart->format('oW');

        $clampedStart = max($weekStart->format('Y-m-d'), $dari);
        $clampedEnd   = min($weekEnd->format('Y-m-d'), $sampai);
        $lbl = formatTglSingkatIndo($clampedStart, $namaBulanSingkat) . ' – ' . formatTglSingkatIndo($clampedEnd, $namaBulanSingkat);

        $chartLabels[] = $lbl;
        $chartData[]   = isset($dbMap[$ywKey]) ? $dbMap[$ywKey]['total'] : 0;

        $currMonday->modify('+7 days');
    }
} elseif ($mode === 'bulanan') {
    $stmtBulanan = $db->prepare(
        "SELECT YEAR(p.created_at)  AS thn,
                MONTH(p.created_at) AS bln,
                COUNT(p.id)         AS jml_pesanan,
                SUM(p.subtotal)     AS subtotal,
                SUM(p.ongkos_kirim) AS ongkir,
                SUM(p.total)        AS total
         FROM pesanan p
         WHERE p.status_bayar = 'lunas'
           AND DATE(p.created_at) BETWEEN ? AND ?
         GROUP BY YEAR(p.created_at), MONTH(p.created_at)
         ORDER BY thn ASC, bln ASC"
    );
    $stmtBulanan->execute([$dari, $sampai]);
    $rawRows = $stmtBulanan->fetchAll();

    foreach ($rawRows as $r) {
        $lbl = $namaBulan[(int)$r['bln']] . ' ' . $r['thn'];
        $mKey = sprintf('%04d-%02d', $r['thn'], $r['bln']);
        $item = [
            'label_periode' => $lbl,
            'jml_pesanan'   => (int)$r['jml_pesanan'],
            'subtotal'      => (float)$r['subtotal'],
            'ongkir'        => (float)$r['ongkir'],
            'total'         => (float)$r['total'],
        ];
        $laporanData[] = $item;
        $dbMap[$mKey] = $item;
    }

    // Bangun grafik bulanan: isi bulan tanpa transaksi dengan 0
    $startM = new DateTime(date('Y-m-01', strtotime($dari)));
    $endM   = new DateTime(date('Y-m-01', strtotime($sampai)));
    $endM->modify('+1 month');

    $chartLabels = [];
    $chartData   = [];
    $currM = clone $startM;
    while ($currM < $endM) {
        $mKey = $currM->format('Y-m');
        $chartLabels[] = $namaBulan[(int)$currM->format('n')] . ' ' . $currM->format('Y');
        $chartData[]   = isset($dbMap[$mKey]) ? $dbMap[$mKey]['total'] : 0;
        $currM->modify('+1 month');
    }
} else {
    // Mode Harian (default)
    $stmtHarian = $db->prepare(
        "SELECT DATE(p.created_at) AS tgl,
                COUNT(p.id)         AS jml_pesanan,
                SUM(p.subtotal)     AS subtotal,
                SUM(p.ongkos_kirim) AS ongkir,
                SUM(p.total)        AS total
         FROM pesanan p
         WHERE p.status_bayar = 'lunas'
           AND DATE(p.created_at) BETWEEN ? AND ?
         GROUP BY DATE(p.created_at)
         ORDER BY tgl ASC"
    );
    $stmtHarian->execute([$dari, $sampai]);
    $rawRows = $stmtHarian->fetchAll();

    foreach ($rawRows as $r) {
        $lbl = formatTanggal($r['tgl']);
        $item = [
            'label_periode' => $lbl,
            'jml_pesanan'   => (int)$r['jml_pesanan'],
            'subtotal'      => (float)$r['subtotal'],
            'ongkir'        => (float)$r['ongkir'],
            'total'         => (float)$r['total'],
        ];
        $laporanData[] = $item;
        $dbMap[$r['tgl']] = $item;
    }

    // Bangun grafik harian: isi hari tanpa transaksi dengan 0
    $startDt = new DateTime($dari);
    $endDt   = (new DateTime($sampai))->modify('+1 day');
    $interval = new DateInterval('P1D');
    $period   = new DatePeriod($startDt, $interval, $endDt);

    $chartLabels = [];
    $chartData   = [];
    foreach ($period as $dt) {
        $dKey = $dt->format('Y-m-d');
        $chartLabels[] = $dt->format('d') . ' ' . $namaBulanSingkat[(int)$dt->format('n')];
        $chartData[]   = isset($dbMap[$dKey]) ? $dbMap[$dKey]['total'] : 0;
    }
}

// ---- Produk Terlaris (Sesuai rentang tanggal terpilih, ONLY_FULL_GROUP_BY safe) ----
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

// ---- Ringkasan Total ----
$totalPendapatan = array_sum(array_column($laporanData, 'total'));
$totalPesanan    = array_sum(array_column($laporanData, 'jml_pesanan'));
$totalSubtotal   = array_sum(array_column($laporanData, 'subtotal'));
$totalOngkir     = array_sum(array_column($laporanData, 'ongkir'));

$jmlBaris = count($laporanData);
$rataRata = $jmlBaris > 0 ? $totalPendapatan / $jmlBaris : 0;

$labelRata = match($mode) {
    'mingguan' => 'Rata-rata per Minggu',
    'bulanan'  => 'Rata-rata per Bulan',
    default    => 'Rata-rata per Hari',
};

$labelTabel = match($mode) {
    'mingguan' => 'Rincian Mingguan',
    'bulanan'  => 'Rincian Bulanan',
    default    => 'Rincian Harian',
};

$labelKolomPeriode = match($mode) {
    'mingguan' => 'Periode Minggu (Senin – Minggu)',
    'bulanan'  => 'Bulan',
    default    => 'Tanggal',
};

// ---- Data Grafik JSON ----
$grafikLabel = json_encode($chartLabels);
$grafikData  = json_encode($chartData);

// ---- Ekspor CSV (Mengikuti Mode Aktif & Validasi Tanggal) ----
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $filename = 'laporan-penjualan-' . $mode . '-' . $dari . '-sd-' . $sampai . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF)); // BOM UTF-8 agar Excel membaca karakter khusus rapi

    $csvHeaderKolom = match($mode) {
        'mingguan' => 'Minggu / Periode',
        'bulanan'  => 'Bulan',
        default    => 'Tanggal',
    };

    fputcsv($out, [$csvHeaderKolom, 'Jumlah Pesanan', 'Subtotal', 'Ongkir', 'Total Pendapatan']);
    foreach ($laporanData as $r) {
        fputcsv($out, [$r['label_periode'], $r['jml_pesanan'], $r['subtotal'], $r['ongkir'], $r['total']]);
    }
    fputcsv($out, []);
    fputcsv($out, ['TOTAL', $totalPesanan, $totalSubtotal, $totalOngkir, $totalPendapatan]);
    fclose($out);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Penjualan — Admin <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <link rel="icon" href="data:,">
    <style>@media print { .no-print{display:none!important} .admin-sidebar{display:none!important} .admin-content{margin-left:0!important} }</style>
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<div class="admin-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="fw-800 mb-0"><i class="fas fa-chart-bar me-2 text-warning"></i>Laporan Penjualan</h4>
        <div class="d-flex gap-2 no-print">
            <a href="laporan-keuangan.php" class="btn btn-warning btn-sm fw-600">
                <i class="fas fa-file-invoice-dollar me-1"></i>Laporan Keuangan
            </a>
            <a href="laporan.php?mode=<?= urlencode($mode) ?>&dari=<?= urlencode($dari) ?>&sampai=<?= urlencode($sampai) ?>&export=csv"
               class="btn btn-success btn-sm">
                <i class="fas fa-file-csv me-1"></i>Export CSV
            </a>
            <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
                <i class="fas fa-print me-1"></i>Cetak
            </button>
        </div>
    </div>

    <!-- Pemilih Mode Laporan (Harian / Mingguan / Bulanan) -->
    <div class="d-flex gap-2 mb-3 no-print align-items-center flex-wrap">
        <span class="fw-700 text-muted me-1"><i class="fas fa-layer-group me-1"></i>Mode Tampilan:</span>
        <a href="laporan.php?mode=harian&dari=<?= urlencode($dari) ?>&sampai=<?= urlencode($sampai) ?>"
           class="btn btn-sm <?= $mode === 'harian' ? 'btn-warning fw-700' : 'btn-outline-secondary' ?>">
            <i class="fas fa-calendar-day me-1"></i>Harian
        </a>
        <a href="laporan.php?mode=mingguan&dari=<?= urlencode($dari) ?>&sampai=<?= urlencode($sampai) ?>"
           class="btn btn-sm <?= $mode === 'mingguan' ? 'btn-warning fw-700' : 'btn-outline-secondary' ?>">
            <i class="fas fa-calendar-week me-1"></i>Mingguan
        </a>
        <a href="laporan.php?mode=bulanan&dari=<?= urlencode($dari) ?>&sampai=<?= urlencode($sampai) ?>"
           class="btn btn-sm <?= $mode === 'bulanan' ? 'btn-warning fw-700' : 'btn-outline-secondary' ?>">
            <i class="fas fa-calendar-alt me-1"></i>Bulanan
        </a>
    </div>

    <!-- Filter rentang tanggal -->
    <form class="bg-white rounded-lg shadow-sm p-3 mb-4 no-print" method="GET">
        <input type="hidden" name="mode" value="<?= htmlspecialchars($mode) ?>">
        <div class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label fw-600">Dari Tanggal</label>
                <input type="date" name="dari" class="form-control" value="<?= htmlspecialchars($dari) ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label fw-600">Sampai Tanggal</label>
                <input type="date" name="sampai" class="form-control" value="<?= htmlspecialchars($sampai) ?>">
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
                <a href="laporan.php?mode=<?= urlencode($mode) ?>&dari=<?= $d ?>&sampai=<?= $s ?>"
                   class="btn btn-sm btn-outline-secondary"><?= $label ?></a>
            <?php endforeach ?>
        </div>
    </form>

    <!-- Ringkasan Statistik -->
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
                <div class="stat-value"><?= number_format($totalPesanan, 0, ',', '.') ?></div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card info">
                <div class="stat-label"><?= $labelRata ?></div>
                <div class="stat-value" style="font-size:20px"><?= formatRupiah($rataRata) ?></div>
            </div>
        </div>
    </div>

    <!-- Grafik Penjualan -->
    <div class="bg-white rounded-lg shadow-sm p-4 mb-4">
        <h6 class="fw-700 mb-3"><i class="fas fa-chart-line me-2 text-warning"></i>Grafik Penjualan (<?= ucfirst($mode) ?>)</h6>
        <canvas id="grafikLaporan" height="100"></canvas>
    </div>

    <div class="row g-4">
        <!-- Tabel Rincian Penjualan -->
        <div class="col-lg-7">
            <div class="admin-table">
                <div class="p-3 fw-700 border-bottom d-flex justify-content-between align-items-center">
                    <span><?= $labelTabel ?></span>
                    <span class="badge bg-light text-dark fw-normal"><?= count($laporanData) ?> data</span>
                </div>
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead>
                            <tr>
                                <th><?= $labelKolomPeriode ?></th>
                                <th class="text-end">Pesanan</th>
                                <th class="text-end">Subtotal</th>
                                <th class="text-end">Ongkir</th>
                                <th class="text-end">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($laporanData)): ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-4">
                                        <i class="fas fa-inbox me-2"></i>Tidak ada transaksi pada periode ini
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($laporanData as $r): ?>
                                    <tr>
                                        <td><?= htmlspecialchars($r['label_periode']) ?></td>
                                        <td class="text-end"><?= number_format($r['jml_pesanan'], 0, ',', '.') ?></td>
                                        <td class="text-end"><?= formatRupiah($r['subtotal']) ?></td>
                                        <td class="text-end"><?= formatRupiah($r['ongkir']) ?></td>
                                        <td class="text-end fw-700"><?= formatRupiah($r['total']) ?></td>
                                    </tr>
                                <?php endforeach ?>
                            <?php endif ?>
                        </tbody>
                        <tfoot class="fw-800">
                            <tr>
                                <td>TOTAL</td>
                                <td class="text-end"><?= number_format($totalPesanan, 0, ',', '.') ?></td>
                                <td class="text-end"><?= formatRupiah($totalSubtotal) ?></td>
                                <td class="text-end"><?= formatRupiah($totalOngkir) ?></td>
                                <td class="text-end text-warning"><?= formatRupiah($totalPendapatan) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        <!-- 10 Produk Terlaris -->
        <div class="col-lg-5">
            <div class="admin-table">
                <div class="p-3 fw-700 border-bottom">🏆 10 Produk Terlaris</div>
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Produk</th>
                                <th class="text-end">Terjual</th>
                                <th class="text-end">Omset</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($produkTerlaris)): ?>
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4">
                                        Tidak ada data produk
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($produkTerlaris as $i => $p): ?>
                                    <tr>
                                        <td class="fw-700 text-warning"><?= $i + 1 ?></td>
                                        <td style="font-size:12px"><?= bersihkan($p['nama_produk']) ?></td>
                                        <td class="text-end fw-600"><?= number_format($p['terjual'], 0, ',', '.') ?></td>
                                        <td class="text-end fw-600"><?= formatRupiah($p['omset']) ?></td>
                                    </tr>
                                <?php endforeach ?>
                            <?php endif ?>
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
            borderColor: '#f59e0b',
            backgroundColor: 'rgba(245,158,11,0.1)',
            borderWidth: 2.5,
            fill: true,
            tension: 0.35,
            pointRadius: 4,
        }]
    },
    options: {
        responsive: true,
        plugins: {
            legend: { display: false },
            tooltip: {
                callbacks: {
                    label: ctx => 'Rp ' + Number(ctx.raw).toLocaleString('id-ID')
                }
            }
        },
        scales: {
            y: {
                ticks: {
                    callback: v => 'Rp ' + (v / 1000).toFixed(0) + 'k'
                },
                grid: { color: '#f0f4f8' }
            }
        }
    }
});
</script>
</body>
</html>