<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdminLogin();
$db = getDB();

// Filter
$dari   = trim($_GET['dari'] ?? date('Y-m-01')); // Default awal bulan ini
$sampai = trim($_GET['sampai'] ?? date('Y-m-d')); // Default hari ini
$katId  = (int)($_GET['kategori_id'] ?? 0);
$q      = trim($_GET['q'] ?? '');

$dariAwal    = $dari . ' 00:00:00';
$sampaiAkhir = $sampai . ' 23:59:59';

// Ambil Kategori untuk dropdown filter
$kategoriList = $db->query('SELECT id, nama FROM kategori ORDER BY urutan ASC, nama ASC')->fetchAll();

// Query Mutasi Stok
$sql = 'SELECT 
            p.id, p.nama, p.sku, p.satuan, p.stok AS stok_sekarang,
            k.nama AS kategori_nama,
            -- Mutasi selama periode [dari, sampai]
            COALESCE(SUM(CASE WHEN ls.tipe = "masuk" AND ls.created_at BETWEEN ? AND ? THEN ls.jumlah ELSE 0 END), 0) AS masuk_periode,
            COALESCE(SUM(CASE WHEN ls.tipe = "keluar" AND ls.created_at BETWEEN ? AND ? THEN ls.jumlah ELSE 0 END), 0) AS keluar_periode,
            COALESCE(SUM(CASE WHEN ls.tipe = "koreksi" AND ls.created_at BETWEEN ? AND ? THEN (ls.stok_sesudah - ls.stok_sebelum) ELSE 0 END), 0) AS koreksi_periode,
            -- Mutasi setelah tanggal sampai (untuk hitung mundur stok_akhir periode)
            COALESCE(SUM(CASE WHEN ls.tipe = "masuk" AND ls.created_at > ? THEN ls.jumlah ELSE 0 END), 0) AS masuk_setelah,
            COALESCE(SUM(CASE WHEN ls.tipe = "keluar" AND ls.created_at > ? THEN ls.jumlah ELSE 0 END), 0) AS keluar_setelah,
            COALESCE(SUM(CASE WHEN ls.tipe = "koreksi" AND ls.created_at > ? THEN (ls.stok_sesudah - ls.stok_sebelum) ELSE 0 END), 0) AS koreksi_setelah
        FROM produk p
        JOIN kategori k ON k.id = p.kategori_id
        LEFT JOIN log_stok ls ON ls.produk_id = p.id
        WHERE 1=1';
$params = [$dariAwal, $sampaiAkhir, $dariAwal, $sampaiAkhir, $dariAwal, $sampaiAkhir, $sampaiAkhir, $sampaiAkhir, $sampaiAkhir];

if ($katId > 0) {
    $sql .= ' AND p.kategori_id = ?';
    $params[] = $katId;
}
if ($q !== '') {
    $sql .= ' AND (p.nama LIKE ? OR p.sku LIKE ?)';
    $params[] = "%$q%";
    $params[] = "%$q%";
}
$sql .= ' GROUP BY p.id ORDER BY k.nama ASC, p.nama ASC';

$stmt = $db->prepare($sql);
$stmt->execute($params);
$rawList = $stmt->fetchAll();

// Olah perhitungan stok awal & stok akhir
$laporanStok = [];
$totStokAwal  = 0;
$totMasuk     = 0;
$totKeluar    = 0;
$totKoreksi   = 0;
$totStokAkhir = 0;

foreach ($rawList as $row) {
    $stokSekarang = (int)$row['stok_sekarang'];
    $masukPeriode = (int)$row['masuk_periode'];
    $keluarPeriode = (int)$row['keluar_periode'];
    $koreksiPeriode = (int)$row['koreksi_periode'];

    $masukSetelah = (int)$row['masuk_setelah'];
    $keluarSetelah = (int)$row['keluar_setelah'];
    $koreksiSetelah = (int)$row['koreksi_setelah'];

    // Hitung mundur stok akhir pada akhir periode $sampai
    $stokAkhir = $stokSekarang - $masukSetelah + $keluarSetelah - $koreksiSetelah;
    // Hitung mundur stok awal pada awal periode $dari
    $stokAwal  = $stokAkhir - $masukPeriode + $keluarPeriode - $koreksiPeriode;

    $laporanStok[] = [
        'id'            => $row['id'],
        'nama'          => $row['nama'],
        'sku'           => $row['sku'],
        'satuan'        => $row['satuan'],
        'kategori_nama' => $row['kategori_nama'],
        'stok_awal'     => $stokAwal,
        'masuk'         => $masukPeriode,
        'keluar'        => $keluarPeriode,
        'koreksi'       => $koreksiPeriode,
        'stok_akhir'    => $stokAkhir,
        'stok_sekarang' => $stokSekarang,
    ];

    $totStokAwal  += $stokAwal;
    $totMasuk     += $masukPeriode;
    $totKeluar    += $keluarPeriode;
    $totKoreksi   += $koreksiPeriode;
    $totStokAkhir += $stokAkhir;
}

// ---- EKSPOR CSV ----
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $filename = 'laporan-mutasi-stok-' . $dari . '-sd-' . $sampai . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $filename);
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // BOM UTF-8

    fputcsv($out, ['No', 'SKU', 'Nama Material', 'Kategori', 'Satuan', 'Stok Awal', 'Masuk', 'Keluar', 'Koreksi/Penyesuaian', 'Stok Akhir Periode', 'Stok Saat Ini']);

    $no = 1;
    foreach ($laporanStok as $ls) {
        fputcsv($out, [
            $no++,
            $ls['sku'],
            $ls['nama'],
            $ls['kategori_nama'],
            $ls['satuan'],
            $ls['stok_awal'],
            $ls['masuk'],
            $ls['keluar'],
            $ls['koreksi'],
            $ls['stok_akhir'],
            $ls['stok_sekarang'],
        ]);
    }
    fclose($out);
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Mutasi Stok — Admin <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <link rel="icon" href="data:,">
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<div class="admin-content">

    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h4 class="fw-800 mb-0"><i class="fas fa-boxes me-2 text-warning"></i>Laporan Mutasi Stok Material</h4>
            <small class="text-muted">Rekap pergerakan stok awal, masuk, keluar, dan stok akhir per periode</small>
        </div>
        <div>
            <?php
                $csvParams = http_build_query([
                    'export'      => 'csv',
                    'dari'        => $dari,
                    'sampai'      => $sampai,
                    'kategori_id' => $katId,
                    'q'           => $q,
                ]);
            ?>
            <a href="laporan-stok.php?<?= $csvParams ?>" class="btn btn-success">
                <i class="fas fa-file-csv me-2"></i>Ekspor CSV
            </a>
        </div>
    </div>

    <!-- Ringkasan Statistik -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="bg-white p-3 rounded-lg shadow-sm border-start border-4 border-info">
                <div class="text-muted small">Total Material</div>
                <div class="fs-4 fw-800"><?= count($laporanStok) ?> <span class="fs-6 fw-normal text-muted">item</span></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="bg-white p-3 rounded-lg shadow-sm border-start border-4 border-success">
                <div class="text-muted small">Total Barang Masuk</div>
                <div class="fs-4 fw-800 text-success">+<?= number_format($totMasuk, 0, ',', '.') ?> <span class="fs-6 fw-normal text-muted">unit</span></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="bg-white p-3 rounded-lg shadow-sm border-start border-4 border-danger">
                <div class="text-muted small">Total Barang Keluar</div>
                <div class="fs-4 fw-800 text-danger">-<?= number_format($totKeluar, 0, ',', '.') ?> <span class="fs-6 fw-normal text-muted">unit</span></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="bg-white p-3 rounded-lg shadow-sm border-start border-4 border-primary">
                <div class="text-muted small">Net Penyesuaian / Koreksi</div>
                <div class="fs-4 fw-800 text-primary"><?= ($totKoreksi >= 0 ? '+' : '') . number_format($totKoreksi, 0, ',', '.') ?> <span class="fs-6 fw-normal text-muted">unit</span></div>
            </div>
        </div>
    </div>

    <!-- Filter Card -->
    <div class="bg-white rounded-lg shadow-sm p-4 mb-4">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-600 mb-1">Cari Material / SKU</label>
                <input type="text" name="q" class="form-control form-control-sm" placeholder="Nama semen, cat, bata..." value="<?= bersihkan($q) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-600 mb-1">Kategori</label>
                <select name="kategori_id" class="form-select form-select-sm">
                    <option value="">Semua Kategori</option>
                    <?php foreach ($kategoriList as $k): ?>
                        <option value="<?= $k['id'] ?>" <?= $katId === (int)$k['id'] ? 'selected' : '' ?>><?= bersihkan($k['nama']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-600 mb-1">Dari Tanggal</label>
                <input type="date" name="dari" class="form-control form-control-sm" value="<?= bersihkan($dari) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-600 mb-1">Sampai Tanggal</label>
                <input type="date" name="sampai" class="form-control form-control-sm" value="<?= bersihkan($sampai) ?>">
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-warning btn-sm flex-grow-1"><i class="fas fa-filter me-1"></i>Filter</button>
                <a href="laporan-stok.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>

    <!-- Tabel Rekap Mutasi Stok -->
    <div class="bg-white rounded-lg shadow-sm p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-700 mb-0">Rincian Pergerakan Stok: <span class="text-primary"><?= date('d M Y', strtotime($dari)) ?> s/d <?= date('d M Y', strtotime($sampai)) ?></span></h5>
            <small class="text-muted">Total <?= count($laporanStok) ?> produk terdata</small>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th width="40">#</th>
                        <th>Material</th>
                        <th>Kategori</th>
                        <th>Satuan</th>
                        <th class="text-end">Stok Awal</th>
                        <th class="text-end text-success">Masuk</th>
                        <th class="text-end text-danger">Keluar</th>
                        <th class="text-end text-primary">Koreksi</th>
                        <th class="text-end fw-700">Stok Akhir</th>
                        <th class="text-end">Stok Saat Ini</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($laporanStok)): ?>
                        <tr><td colspan="10" class="text-center py-4 text-muted">Tidak ada data stok produk sesuai kriteria filter.</td></tr>
                    <?php else: ?>
                        <?php foreach ($laporanStok as $i => $item): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td>
                                <div class="fw-700"><?= bersihkan($item['nama']) ?></div>
                                <small class="text-muted font-monospace"><?= bersihkan($item['sku']) ?></small>
                            </td>
                            <td><span class="badge bg-light text-dark border"><?= bersihkan($item['kategori_nama']) ?></span></td>
                            <td><?= bersihkan($item['satuan']) ?></td>
                            <td class="text-end fw-600"><?= number_format($item['stok_awal'], 0, ',', '.') ?></td>
                            <td class="text-end text-success fw-600"><?= $item['masuk'] > 0 ? '+' . number_format($item['masuk'], 0, ',', '.') : '-' ?></td>
                            <td class="text-end text-danger fw-600"><?= $item['keluar'] > 0 ? '-' . number_format($item['keluar'], 0, ',', '.') : '-' ?></td>
                            <td class="text-end text-primary fw-600"><?= $item['koreksi'] != 0 ? ($item['koreksi'] > 0 ? '+' : '') . number_format($item['koreksi'], 0, ',', '.') : '0' ?></td>
                            <td class="text-end fw-800 <?= $item['stok_akhir'] <= 5 ? 'text-danger' : 'text-dark' ?>">
                                <?= number_format($item['stok_akhir'], 0, ',', '.') ?>
                                <?php if ($item['stok_akhir'] <= 0): ?>
                                    <span class="badge bg-danger ms-1">Habis</span>
                                <?php elseif ($item['stok_akhir'] <= 5): ?>
                                    <span class="badge bg-warning text-dark ms-1">Menipis</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-muted small"><?= number_format($item['stok_sekarang'], 0, ',', '.') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr class="table-light fw-700">
                        <td colspan="4" class="text-end">TOTAL KESELURUHAN UNIT:</td>
                        <td class="text-end"><?= number_format($totStokAwal, 0, ',', '.') ?></td>
                        <td class="text-end text-success">+<?= number_format($totMasuk, 0, ',', '.') ?></td>
                        <td class="text-end text-danger">-<?= number_format($totKeluar, 0, ',', '.') ?></td>
                        <td class="text-end text-primary"><?= ($totKoreksi >= 0 ? '+' : '') . number_format($totKoreksi, 0, ',', '.') ?></td>
                        <td class="text-end fs-6 fw-800"><?= number_format($totStokAkhir, 0, ',', '.') ?></td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

