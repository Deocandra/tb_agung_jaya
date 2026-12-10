<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdminLogin();
$db     = getDB();
$csrf   = generateCSRF();
$sukses = $error = '';

function validasiTglKeuangan(?string $tgl): ?string {
    if (empty($tgl)) return null;
    $d = DateTime::createFromFormat('Y-m-d', $tgl);
    if ($d && $d->format('Y-m-d') === $tgl) {
        $e = DateTime::getLastErrors();
        if ($e === false || ($e['warning_count'] === 0 && $e['error_count'] === 0)) {
            return $tgl;
        }
    }
    return null;
}

$dari   = validasiTglKeuangan($_GET['dari'] ?? null)   ?? date('Y-m-01');
$sampai = validasiTglKeuangan($_GET['sampai'] ?? null) ?? date('Y-m-d');
if ($dari > $sampai) {
    [$dari, $sampai] = [$sampai, $dari];
}

// Cek ketersediaan tabel opsional
$hasOpsTable    = false;
$hasGajiTable   = false;
$hasRefundTable = false;
try { $hasOpsTable    = (bool)$db->query("SHOW TABLES LIKE 'pengeluaran_operasional'")->fetchColumn(); } catch (Throwable $e) {}
try { $hasGajiTable   = (bool)$db->query("SHOW TABLES LIKE 'mutasi_gaji'")->fetchColumn(); } catch (Throwable $e) {}
try { $hasRefundTable = (bool)$db->query("SHOW TABLES LIKE 'refund'")->fetchColumn(); } catch (Throwable $e) {}

// ---- Tambah / Hapus Pengeluaran Operasional ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_ops'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid.';
    } elseif (!$hasOpsTable) {
        $error = 'Tabel pengeluaran_operasional belum tersedia. Jalankan database/migration_revisi.sql terlebih dahulu.';
    } else {
        $tglOps  = validasiTglKeuangan($_POST['tanggal'] ?? null) ?? date('Y-m-d');
        $katOps  = trim($_POST['kategori'] ?? 'Operasional Lainnya');
        $ketOps  = trim($_POST['keterangan'] ?? '');
        $nomOps  = (float)($_POST['nominal'] ?? 0);

        if ($ketOps === '' || $nomOps <= 0) {
            $error = 'Keterangan dan nominal pengeluaran (> 0) wajib diisi.';
        } else {
            $db->prepare(
                'INSERT INTO pengeluaran_operasional (tanggal, kategori, keterangan, nominal, admin_id) VALUES (?,?,?,?,?)'
            )->execute([$tglOps, $katOps, $ketOps, $nomOps, $_SESSION['admin_id'] ?? null]);
            $sukses = 'Pengeluaran operasional berhasil dicatat.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['hapus_ops'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid.';
    } elseif ($hasOpsTable) {
        $idHapus = (int)($_POST['ops_id'] ?? 0);
        if ($idHapus > 0) {
            $db->prepare('DELETE FROM pengeluaran_operasional WHERE id = ?')->execute([$idHapus]);
            $sukses = 'Catatan pengeluaran operasional dihapus.';
        }
    }
}

// ====================================================================
// 1. PEMASUKAN (Pesanan Lunas)
// ====================================================================
$stMasuk = $db->prepare(
    "SELECT COALESCE(SUM(subtotal),0) AS penjualan_produk,
            COALESCE(SUM(ongkos_kirim),0) AS pendapatan_ongkir,
            COALESCE(SUM(total),0) AS total_masuk,
            COUNT(*) AS jml_transaksi
     FROM pesanan
     WHERE status_bayar = 'lunas' AND DATE(created_at) BETWEEN ? AND ?"
);
$stMasuk->execute([$dari, $sampai]);
$masukRow = $stMasuk->fetch();

$penjualanProduk  = (float)$masukRow['penjualan_produk'];
$pendapatanOngkir = (float)$masukRow['pendapatan_ongkir'];
$totalKasMasuk    = (float)$masukRow['total_masuk'];
$jmlPesananLunas  = (int)$masukRow['jml_transaksi'];

// Hitung HPP (Harga Pokok Penjualan) dari detail_pesanan x produk.harga_beli
$stHpp = $db->prepare(
    "SELECT COALESCE(SUM(dp.jumlah * COALESCE(pr.harga_beli, 0)), 0) AS total_hpp,
            SUM(CASE WHEN COALESCE(pr.harga_beli, 0) <= 0 THEN 1 ELSE 0 END) AS item_tanpa_hpp
     FROM detail_pesanan dp
     JOIN pesanan p ON p.id = dp.pesanan_id
     LEFT JOIN produk pr ON pr.id = dp.produk_id
     WHERE p.status_bayar = 'lunas' AND DATE(p.created_at) BETWEEN ? AND ?"
);
$stHpp->execute([$dari, $sampai]);
$hppRow       = $stHpp->fetch();
$totalHpp     = (float)($hppRow['total_hpp'] ?? 0);
$itemTanpaHpp = (int)($hppRow['item_tanpa_hpp'] ?? 0);
$labaKotor    = $penjualanProduk - $totalHpp;

// ====================================================================
// 2. PENGELUARAN (PO Pembelian + Gaji + Refund + Operasional)
// ====================================================================
// A. Pembelian Stok (PO diterima)
$stBeli = $db->prepare(
    "SELECT COALESCE(SUM(total),0) AS total_beli, COUNT(*) AS jml_po
     FROM pembelian
     WHERE status = 'diterima'
       AND COALESCE(tanggal_terima, DATE(created_at)) BETWEEN ? AND ?"
);
$stBeli->execute([$dari, $sampai]);
$beliRow    = $stBeli->fetch();
$totalBeliPO = (float)$beliRow['total_beli'];

// B. Penggajian Karyawan (mutasi_gaji berdasar bulan periode dalam rentang)
$totalGaji = 0.0;
if ($hasGajiTable) {
    $periodeDari   = substr($dari, 0, 7);
    $periodeSampai = substr($sampai, 0, 7);
    $stGaji = $db->prepare(
        "SELECT COALESCE(SUM(total_bersih),0) FROM mutasi_gaji WHERE periode BETWEEN ? AND ?"
    );
    $stGaji->execute([$periodeDari, $periodeSampai]);
    $totalGaji = (float)$stGaji->fetchColumn();
}

// C. Refund Berhasil
$totalRefund = 0.0;
if ($hasRefundTable) {
    $stRef = $db->prepare(
        "SELECT COALESCE(SUM(refund_amount),0)
         FROM refund
         WHERE refund_status = 'berhasil'
           AND DATE(COALESCE(refund_date, updated_at)) BETWEEN ? AND ?"
    );
    $stRef->execute([$dari, $sampai]);
    $totalRefund = (float)$stRef->fetchColumn();
}

// D. Pengeluaran Operasional Lainnya
$totalOps = 0.0;
$opsList  = [];
if ($hasOpsTable) {
    $stOps = $db->prepare(
        "SELECT o.*, a.nama AS admin_nama
         FROM pengeluaran_operasional o
         LEFT JOIN admin a ON a.id = o.admin_id
         WHERE o.tanggal BETWEEN ? AND ?
         ORDER BY o.tanggal DESC, o.id DESC"
    );
    $stOps->execute([$dari, $sampai]);
    $opsList  = $stOps->fetchAll();
    $totalOps = array_sum(array_map(fn($r) => (float)$r['nominal'], $opsList));
}

$totalKasKeluar = $totalBeliPO + $totalGaji + $totalRefund + $totalOps;
$arusKasBersih  = $totalKasMasuk - $totalKasKeluar;
$labaBersih     = ($penjualanProduk + $pendapatanOngkir) - $totalHpp - $totalGaji - $totalOps;

// ====================================================================
// 3. BUKU BESAR MUTASI KEUANGAN & DATA GRAFIK
// ====================================================================
$mutasi = [];

// Mutasi Kas Masuk (Pesanan Lunas)
$stMutMasuk = $db->prepare(
    "SELECT DATE(created_at) AS tgl, kode_pesanan AS ref,
            CONCAT('Penjualan ', COALESCE(nama_penerima,'')) AS ket,
            total AS nominal
     FROM pesanan
     WHERE status_bayar = 'lunas' AND DATE(created_at) BETWEEN ? AND ?"
);
$stMutMasuk->execute([$dari, $sampai]);
foreach ($stMutMasuk->fetchAll() as $r) {
    $mutasi[] = [
        'tanggal'  => $r['tgl'],
        'jenis'    => 'masuk',
        'kategori' => 'Penjualan',
        'ref'      => $r['ref'],
        'ket'      => $r['ket'],
        'nominal'  => (float)$r['nominal'],
    ];
}

// Mutasi Kas Keluar: PO Diterima
$stMutPo = $db->prepare(
    "SELECT COALESCE(p.tanggal_terima, DATE(p.created_at)) AS tgl, p.kode_po AS ref,
            CONCAT('Pembelian Stok — ', COALESCE(s.nama, 'Supplier')) AS ket,
            p.total AS nominal
     FROM pembelian p
     LEFT JOIN supplier s ON s.id = p.supplier_id
     WHERE p.status = 'diterima' AND COALESCE(p.tanggal_terima, DATE(p.created_at)) BETWEEN ? AND ?"
);
$stMutPo->execute([$dari, $sampai]);
foreach ($stMutPo->fetchAll() as $r) {
    $mutasi[] = [
        'tanggal'  => $r['tgl'],
        'jenis'    => 'keluar',
        'kategori' => 'Belanja Stok (PO)',
        'ref'      => $r['ref'],
        'ket'      => $r['ket'],
        'nominal'  => (float)$r['nominal'],
    ];
}

// Mutasi Kas Keluar: Gaji
if ($hasGajiTable) {
    $stMutGaji = $db->prepare(
        "SELECT DATE(mg.created_at) AS tgl, CONCAT('GAJI-', mg.periode) AS ref,
                CONCAT('Gaji ', k.nama, ' (', mg.periode, ')') AS ket,
                mg.total_bersih AS nominal
         FROM mutasi_gaji mg
         JOIN karyawan k ON k.id = mg.karyawan_id
         WHERE mg.periode BETWEEN ? AND ?"
    );
    $stMutGaji->execute([substr($dari, 0, 7), substr($sampai, 0, 7)]);
    foreach ($stMutGaji->fetchAll() as $r) {
        $mutasi[] = [
            'tanggal'  => $r['tgl'],
            'jenis'    => 'keluar',
            'kategori' => 'Penggajian',
            'ref'      => $r['ref'],
            'ket'      => $r['ket'],
            'nominal'  => (float)$r['nominal'],
        ];
    }
}

// Mutasi Kas Keluar: Refund
if ($hasRefundTable) {
    $stMutRef = $db->prepare(
        "SELECT DATE(COALESCE(refund_date, updated_at)) AS tgl, kode_pesanan AS ref,
                CONCAT('Refund Pesanan ', kode_pesanan) AS ket,
                refund_amount AS nominal
         FROM refund
         WHERE refund_status = 'berhasil'
           AND DATE(COALESCE(refund_date, updated_at)) BETWEEN ? AND ?"
    );
    $stMutRef->execute([$dari, $sampai]);
    foreach ($stMutRef->fetchAll() as $r) {
        $mutasi[] = [
            'tanggal'  => $r['tgl'],
            'jenis'    => 'keluar',
            'kategori' => 'Refund Pelanggan',
            'ref'      => $r['ref'],
            'ket'      => $r['ket'],
            'nominal'  => (float)$r['nominal'],
        ];
    }
}

// Mutasi Kas Keluar: Operasional
foreach ($opsList as $r) {
    $mutasi[] = [
        'tanggal'  => $r['tanggal'],
        'jenis'    => 'keluar',
        'kategori' => $r['kategori'],
        'ref'      => 'OPS-' . str_pad((string)$r['id'], 4, '0', STR_PAD_LEFT),
        'ket'      => $r['keterangan'],
        'nominal'  => (float)$r['nominal'],
    ];
}

// Urutkan mutasi terbaru dulu
usort($mutasi, fn($a, $b) => strcmp($b['tanggal'], $a['tanggal']));

// Agregasi grafik per bulan/hari
$grafikMap = [];
foreach ($mutasi as $m) {
    $tglKey = $m['tanggal'];
    if (!isset($grafikMap[$tglKey])) {
        $grafikMap[$tglKey] = ['masuk' => 0.0, 'keluar' => 0.0];
    }
    $grafikMap[$tglKey][$m['jenis']] += $m['nominal'];
}
ksort($grafikMap);

$chartLabels = array_map(fn($d) => date('d/m', strtotime($d)), array_keys($grafikMap));
$chartMasuk  = array_map(fn($v) => $v['masuk'], array_values($grafikMap));
$chartKeluar = array_map(fn($v) => $v['keluar'], array_values($grafikMap));

// ---- Export CSV ----
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $filename = 'laporan-keuangan-' . $dari . '-sd-' . $sampai . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

    fputcsv($out, ['LAPORAN KEUANGAN TB AGUNG JAYA', $dari . ' s/d ' . $sampai]);
    fputcsv($out, ['Ringkasan', 'Nominal']);
    fputcsv($out, ['Total Kas Masuk (Penjualan + Ongkir)', $totalKasMasuk]);
    fputcsv($out, ['HPP (Harga Pokok Penjualan)', $totalHpp]);
    fputcsv($out, ['Laba Kotor', $labaKotor]);
    fputcsv($out, ['Belanja Stok (PO Diterima)', $totalBeliPO]);
    fputcsv($out, ['Penggajian Karyawan', $totalGaji]);
    fputcsv($out, ['Refund Pelanggan', $totalRefund]);
    fputcsv($out, ['Pengeluaran Operasional Lainnya', $totalOps]);
    fputcsv($out, ['Total Kas Keluar', $totalKasKeluar]);
    fputcsv($out, ['Arus Kas Bersih', $arusKasBersih]);
    fputcsv($out, ['Estimasi Laba Bersih', $labaBersih]);
    fputcsv($out, []);
    fputcsv($out, ['Tanggal', 'Jenis', 'Kategori', 'Referensi', 'Keterangan', 'Nominal']);
    foreach ($mutasi as $m) {
        fputcsv($out, [$m['tanggal'], strtoupper($m['jenis']), $m['kategori'], $m['ref'], $m['ket'], $m['nominal']]);
    }
    fclose($out);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Keuangan — Admin <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <style>@media print { .no-print{display:none!important} .admin-sidebar{display:none!important} .admin-content{margin-left:0!important} }</style>
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<div class="admin-content">

    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h4 class="fw-800 mb-0"><i class="fas fa-file-invoice-dollar me-2 text-warning"></i>Laporan Keuangan</h4>
            <p class="text-muted small mb-0">Rekap Arus Kas (Pemasukan vs Pengeluaran) &amp; Laba Rugi Periode <?= formatTanggal($dari) ?> – <?= formatTanggal($sampai) ?></p>
        </div>
        <div class="d-flex gap-2 no-print">
            <a href="laporan-keuangan.php?dari=<?= urlencode($dari) ?>&sampai=<?= urlencode($sampai) ?>&export=csv" class="btn btn-success btn-sm">
                <i class="fas fa-file-csv me-1"></i>Export CSV
            </a>
            <button class="btn btn-outline-secondary btn-sm" onclick="window.print()">
                <i class="fas fa-print me-1"></i>Cetak
            </button>
        </div>
    </div>

    <?php if ($sukses): ?><div class="alert alert-success no-print"><?= bersihkan($sukses) ?></div><?php endif ?>
    <?php if ($error):  ?><div class="alert alert-danger no-print"><?= bersihkan($error)  ?></div><?php endif ?>

    <!-- Filter Periode -->
    <form class="bg-white rounded-lg shadow-sm p-3 mb-4 no-print" method="GET">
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
                <button class="btn btn-warning w-100 fw-700"><i class="fas fa-filter me-2"></i>Terapkan Periode</button>
            </div>
        </div>
        <div class="d-flex gap-2 mt-2 flex-wrap">
            <?php
            $shortcuts = [
                'Hari Ini'   => [date('Y-m-d'), date('Y-m-d')],
                'Bulan Ini'  => [date('Y-m-01'), date('Y-m-d')],
                'Bulan Lalu' => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last month'))],
                '3 Bulan'    => [date('Y-m-d', strtotime('-3 months')), date('Y-m-d')],
                'Tahun Ini'  => [date('Y-01-01'), date('Y-m-d')],
            ];
            foreach ($shortcuts as $lbl => [$d, $s]): ?>
                <a href="laporan-keuangan.php?dari=<?= $d ?>&sampai=<?= $s ?>" class="btn btn-sm btn-outline-secondary"><?= $lbl ?></a>
            <?php endforeach ?>
        </div>
    </form>

    <!-- KPI Cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-3">
            <div class="stat-card success">
                <div class="stat-label">Total Kas Masuk</div>
                <div class="stat-value" style="font-size:18px"><?= formatRupiah($totalKasMasuk) ?></div>
                <div class="text-muted small"><?= $jmlPesananLunas ?> pesanan lunas</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card primary">
                <div class="stat-label">Total Kas Keluar</div>
                <div class="stat-value" style="font-size:18px;color:#dc2626"><?= formatRupiah($totalKasKeluar) ?></div>
                <div class="text-muted small">PO + Gaji + Refund + Ops</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card info">
                <div class="stat-label">Arus Kas Bersih</div>
                <div class="stat-value" style="font-size:18px;color:<?= $arusKasBersih >= 0 ? '#16a34a' : '#dc2626' ?>">
                    <?= formatRupiah($arusKasBersih) ?>
                </div>
                <div class="text-muted small">Kas Masuk − Kas Keluar</div>
            </div>
        </div>
        <div class="col-6 col-lg-3">
            <div class="stat-card warning">
                <div class="stat-label">Estimasi Laba Bersih</div>
                <div class="stat-value" style="font-size:18px;color:<?= $labaBersih >= 0 ? '#16a34a' : '#dc2626' ?>">
                    <?= formatRupiah($labaBersih) ?>
                </div>
                <div class="text-muted small">Pendapatan − HPP − Beban</div>
            </div>
        </div>
    </div>

    <?php if ($itemTanpaHpp > 0): ?>
        <div class="alert alert-warning small no-print">
            <i class="fas fa-info-circle me-1"></i>
            Terdapat <strong><?= $itemTanpaHpp ?></strong> item penjualan yang produknya belum memiliki <strong>Harga Beli / HPP</strong> (nilai 0). Lengkapi Harga Beli pada menu <a href="produk.php" class="fw-700">Manajemen Produk</a> agar perhitungan Laba Kotor &amp; Laba Bersih lebih akurat.
        </div>
    <?php endif ?>

    <div class="row g-4 mb-4">
        <!-- Ringkasan Laba Rugi -->
        <div class="col-lg-6">
            <div class="admin-table h-100">
                <div class="p-3 fw-700 border-bottom"><i class="fas fa-balance-scale me-2 text-warning"></i>Laporan Laba Rugi (Ringkas)</div>
                <table class="table mb-0 small">
                    <tbody>
                        <tr><td>Pendapatan Penjualan Produk</td><td class="text-end fw-600"><?= formatRupiah($penjualanProduk) ?></td></tr>
                        <tr><td>Pendapatan Ongkos Kirim</td><td class="text-end fw-600"><?= formatRupiah($pendapatanOngkir) ?></td></tr>
                        <tr class="table-light"><td class="fw-700">Total Pendapatan Usaha</td><td class="text-end fw-700"><?= formatRupiah($totalKasMasuk) ?></td></tr>
                        <tr><td class="text-danger">(-) Harga Pokok Penjualan (HPP)</td><td class="text-end text-danger">- <?= formatRupiah($totalHpp) ?></td></tr>
                        <tr class="table-light"><td class="fw-700">Laba Kotor</td><td class="text-end fw-700"><?= formatRupiah($penjualanProduk + $pendapatanOngkir - $totalHpp) ?></td></tr>
                        <tr><td class="text-danger">(-) Beban Gaji Karyawan</td><td class="text-end text-danger">- <?= formatRupiah($totalGaji) ?></td></tr>
                        <tr><td class="text-danger">(-) Beban Operasional Lainnya</td><td class="text-end text-danger">- <?= formatRupiah($totalOps) ?></td></tr>
                        <tr class="table-warning"><td class="fw-800">Laba / Rugi Bersih</td><td class="text-end fw-800"><?= formatRupiah($labaBersih) ?></td></tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Ringkasan Arus Kas -->
        <div class="col-lg-6">
            <div class="admin-table h-100">
                <div class="p-3 fw-700 border-bottom"><i class="fas fa-exchange-alt me-2 text-warning"></i>Laporan Arus Kas (Cash Flow)</div>
                <table class="table mb-0 small">
                    <tbody>
                        <tr><td>(+) Kas Masuk dari Penjualan Lunas</td><td class="text-end fw-600 text-success">+ <?= formatRupiah($totalKasMasuk) ?></td></tr>
                        <tr><td>(-) Belanja Pengadaan Stok (PO Diterima)</td><td class="text-end text-danger">- <?= formatRupiah($totalBeliPO) ?></td></tr>
                        <tr><td>(-) Pembayaran Gaji Karyawan</td><td class="text-end text-danger">- <?= formatRupiah($totalGaji) ?></td></tr>
                        <tr><td>(-) Pengembalian Dana (Refund Berhasil)</td><td class="text-end text-danger">- <?= formatRupiah($totalRefund) ?></td></tr>
                        <tr><td>(-) Pengeluaran Operasional Lainnya</td><td class="text-end text-danger">- <?= formatRupiah($totalOps) ?></td></tr>
                        <tr class="table-light"><td class="fw-700">Total Kas Keluar</td><td class="text-end fw-700 text-danger">- <?= formatRupiah($totalKasKeluar) ?></td></tr>
                        <tr class="table-info"><td class="fw-800">Arus Kas Bersih (Net Cash Flow)</td><td class="text-end fw-800"><?= formatRupiah($arusKasBersih) ?></td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Grafik Pemasukan vs Pengeluaran -->
    <div class="bg-white rounded-lg shadow-sm p-4 mb-4">
        <h6 class="fw-700 mb-3"><i class="fas fa-chart-bar me-2 text-warning"></i>Grafik Kas Masuk vs Kas Keluar</h6>
        <canvas id="grafikKeuangan" height="90"></canvas>
    </div>

    <div class="row g-4 mb-4">
        <!-- Input Pengeluaran Operasional -->
        <div class="col-lg-5 no-print">
            <div class="bg-white rounded-lg shadow-sm p-4 h-100">
                <h6 class="fw-700 mb-3"><i class="fas fa-plus-circle me-2 text-warning"></i>Catat Pengeluaran Operasional</h6>
                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="tambah_ops" value="1">
                    <div class="mb-2">
                        <label class="form-label small fw-600">Tanggal</label>
                        <input type="date" name="tanggal" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-600">Kategori Biaya</label>
                        <select name="kategori" class="form-select form-select-sm">
                            <option value="BBM Armada">BBM Armada Pengiriman</option>
                            <option value="Bongkar Muat">Upah Bongkar Muat</option>
                            <option value="Listrik & Air">Listrik, Air &amp; Internet</option>
                            <option value="Perawatan Armada">Servis &amp; Perawatan Armada</option>
                            <option value="ATK & Gudang">Perlengkapan Toko &amp; Gudang</option>
                            <option value="Operasional Lainnya">Operasional Lainnya</option>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-600">Keterangan</label>
                        <input type="text" name="keterangan" class="form-control form-control-sm" placeholder="Contoh: Solar pikap pengiriman Ngawi" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-600">Nominal (Rp)</label>
                        <input type="number" name="nominal" class="form-control form-control-sm" min="1" required>
                    </div>
                    <button type="submit" class="btn btn-warning btn-sm w-100 fw-700" <?= !$hasOpsTable ? 'disabled' : '' ?>>
                        <i class="fas fa-save me-1"></i>Simpan Pengeluaran
                    </button>
                </form>

                <?php if (!empty($opsList)): ?>
                    <hr>
                    <div class="fw-700 small mb-2">Pengeluaran Operasional Periode Ini</div>
                    <div style="max-height:200px;overflow-y:auto">
                        <?php foreach ($opsList as $op): ?>
                            <div class="d-flex justify-content-between align-items-center py-1 border-bottom small">
                                <div>
                                    <div class="fw-600"><?= bersihkan($op['kategori']) ?></div>
                                    <div class="text-muted" style="font-size:11px"><?= date('d/m/Y', strtotime($op['tanggal'])) ?> · <?= bersihkan($op['keterangan']) ?></div>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="text-danger fw-600"><?= formatRupiah($op['nominal']) ?></span>
                                    <form method="POST" onsubmit="return confirm('Hapus catatan pengeluaran ini?')">
                                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                        <input type="hidden" name="hapus_ops" value="1">
                                        <input type="hidden" name="ops_id" value="<?= $op['id'] ?>">
                                        <button type="submit" class="btn btn-xs btn-outline-danger py-0 px-1"><i class="fas fa-times"></i></button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach ?>
                    </div>
                <?php endif ?>
            </div>
        </div>

        <!-- Buku Besar Mutasi Keuangan -->
        <div class="col-lg-7">
            <div class="admin-table">
                <div class="p-3 fw-700 border-bottom d-flex justify-content-between align-items-center">
                    <span><i class="fas fa-book me-2 text-warning"></i>Buku Besar Mutasi Keuangan</span>
                    <span class="badge bg-light text-dark"><?= count($mutasi) ?> transaksi</span>
                </div>
                <div class="table-responsive" style="max-height:460px;overflow-y:auto">
                    <table class="table table-hover mb-0 small">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th>Kategori</th>
                                <th>Referensi &amp; Keterangan</th>
                                <th class="text-end">Nominal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($mutasi)): ?>
                                <tr><td colspan="4" class="text-center text-muted py-4">Belum ada mutasi keuangan pada periode ini.</td></tr>
                            <?php else: ?>
                                <?php foreach ($mutasi as $m): ?>
                                    <tr>
                                        <td><?= date('d/m/Y', strtotime($m['tanggal'])) ?></td>
                                        <td>
                                            <span class="badge <?= $m['jenis'] === 'masuk' ? 'bg-success' : 'bg-danger' ?>">
                                                <?= bersihkan($m['kategori']) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <code style="font-size:11px"><?= bersihkan($m['ref']) ?></code>
                                            <div class="text-muted"><?= bersihkan($m['ket']) ?></div>
                                        </td>
                                        <td class="text-end fw-700 <?= $m['jenis'] === 'masuk' ? 'text-success' : 'text-danger' ?>">
                                            <?= $m['jenis'] === 'masuk' ? '+' : '-' ?> <?= formatRupiah($m['nominal']) ?>
                                        </td>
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
new Chart(document.getElementById('grafikKeuangan'), {
    type: 'bar',
    data: {
        labels: <?= json_encode($chartLabels) ?>,
        datasets: [
            {
                label: 'Kas Masuk (Rp)',
                data: <?= json_encode($chartMasuk) ?>,
                backgroundColor: 'rgba(34,197,94,0.75)',
                borderColor: '#16a34a',
                borderWidth: 1,
                borderRadius: 4,
            },
            {
                label: 'Kas Keluar (Rp)',
                data: <?= json_encode($chartKeluar) ?>,
                backgroundColor: 'rgba(239,68,68,0.75)',
                borderColor: '#dc2626',
                borderWidth: 1,
                borderRadius: 4,
            }
        ]
    },
    options: {
        responsive: true,
        plugins: {
            tooltip: {
                callbacks: {
                    label: ctx => ctx.dataset.label + ': Rp ' + Number(ctx.raw).toLocaleString('id-ID')
                }
            }
        },
        scales: {
            y: {
                ticks: { callback: v => 'Rp ' + (v / 1000).toFixed(0) + 'k' },
                grid: { color: '#f0f4f8' }
            }
        }
    }
});
</script>
</body>
</html>
