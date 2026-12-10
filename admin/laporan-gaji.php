<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireSuperadmin();
$db = getDB();

// Mode Slip Gaji Cetak
$isSlip       = isset($_GET['slip']) && $_GET['slip'] === '1';
$slipKarId    = (int)($_GET['karyawan_id'] ?? 0);
$slipPeriode  = trim($_GET['periode'] ?? '');

// Filter Laporan Rekap
$fKaryawanId  = (int)($_GET['karyawan_id'] ?? 0);
$fPeriodeDari = trim($_GET['dari'] ?? date('Y-01')); // Default dari awal tahun
$fPeriodeSamp = trim($_GET['sampai'] ?? date('Y-m')); // Default sampai bulan ini

// ---- MODE SLIP GAJI ----
if ($isSlip) {
    if (!$slipKarId || empty($slipPeriode)) {
        redirectDenganPesan(APP_URL . '/admin/laporan-gaji.php', 'error', 'Parameter slip gaji tidak lengkap.');
    }

    $stmtSlip = $db->prepare(
        'SELECT mg.*, k.nama AS karyawan_nama, k.nik, k.jabatan, k.tanggal_masuk
         FROM mutasi_gaji mg
         JOIN karyawan k ON k.id = mg.karyawan_id
         WHERE mg.karyawan_id = ? AND mg.periode = ?'
    );
    $stmtSlip->execute([$slipKarId, $slipPeriode]);
    $slip = $stmtSlip->fetch();

    if (!$slip) {
        redirectDenganPesan(APP_URL . '/admin/laporan-gaji.php', 'error', 'Data slip gaji untuk karyawan dan periode tersebut tidak ditemukan.');
    }

    $namaBulan = date('F Y', strtotime($slip['periode'] . '-01'));
    $blnIndo = [
        'January'=>'Januari','February'=>'Februari','March'=>'Maret','April'=>'April','May'=>'Mei','June'=>'Juni',
        'July'=>'Juli','August'=>'Agustus','September'=>'September','October'=>'Oktober','November'=>'November','December'=>'Desember'
    ];
    $periodeIndo = strtr($namaBulan, $blnIndo);
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Slip Gaji - <?= bersihkan($slip['karyawan_nama']) ?> (<?= $periodeIndo ?>)</title>
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
        <style>
            body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f1f5f9; padding: 20px; color: #1e293b; }
            .slip-card { max-width: 750px; margin: 0 auto; background: #fff; padding: 30px; border-radius: 8px; box-shadow: 0 4px 15px rgba(0,0,0,0.06); }
            .kop-border { border-bottom: 2px solid #0f172a; padding-bottom: 12px; margin-bottom: 20px; }
            .table-komponen td { padding: 6px 12px; vertical-align: middle; }
            .bg-thp { background-color: #f8fafc; border: 2px dashed #cbd5e1; border-radius: 6px; padding: 12px 18px; }
            @media print {
                body { background: #fff !important; padding: 0 !important; }
                .slip-card { box-shadow: none !important; border: none !important; width: 100% !important; max-width: 100% !important; padding: 10px !important; }
                .no-print { display: none !important; }
            }
        </style>
    </head>
    <body>
        <div class="slip-card">
            <div class="d-flex justify-content-between align-items-center mb-3 no-print">
                <a href="laporan-gaji.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i>Kembali ke Laporan</a>
                <button type="button" class="btn btn-sm btn-primary" onclick="window.print()"><i class="fas fa-print me-1"></i>Cetak Slip Gaji</button>
            </div>

            <!-- KOP TOKO -->
            <div class="kop-border d-flex justify-content-between align-items-center">
                <div>
                    <h4 class="fw-800 text-warning mb-0" style="color: #d97706 !important;"><?= APP_NAME ?></h4>
                    <div class="small text-muted">TB Agung Jaya — Bahan Bangunan & Alat Konstruksi</div>
                    <div class="small text-muted">Telp: <?= APP_PHONE ?> | Ngrambe, Ngawi, Jawa Timur</div>
                </div>
                <div class="text-end">
                    <h5 class="fw-800 mb-0">SLIP GAJI KARYAWAN</h5>
                    <div class="fw-700 text-primary">Periode: <?= $periodeIndo ?></div>
                </div>
            </div>

            <!-- INFO KARYAWAN -->
            <div class="row g-2 mb-4 small">
                <div class="col-6">
                    <table class="table-borderless">
                        <tr><td width="100" class="text-muted">Nama Karyawan</td><td>: <strong><?= bersihkan($slip['karyawan_nama']) ?></strong></td></tr>
                        <tr><td class="text-muted">NIK</td><td>: <?= bersihkan($slip['nik']) ?></td></tr>
                    </table>
                </div>
                <div class="col-6">
                    <table class="table-borderless">
                        <tr><td width="100" class="text-muted">Jabatan</td><td>: <span class="badge bg-light text-dark border"><?= bersihkan($slip['jabatan']) ?></span></td></tr>
                        <tr><td class="text-muted">Tanggal Cetak</td><td>: <?= date('d M Y') ?></td></tr>
                    </table>
                </div>
            </div>

            <!-- RINCIAN KOMPONEN GAJI -->
            <div class="row g-3 mb-4">
                <div class="col-6">
                    <div class="border rounded p-2 h-100">
                        <div class="fw-700 text-success border-bottom pb-1 mb-2 small"><i class="fas fa-plus-circle me-1"></i>PENERIMAAN (PENDAPATAN)</div>
                        <table class="w-100 small table-komponen">
                            <tr><td>Gaji Pokok</td><td class="text-end fw-600"><?= formatRupiah($slip['gaji_pokok']) ?></td></tr>
                            <tr><td>Tunjangan</td><td class="text-end fw-600"><?= formatRupiah($slip['tunjangan']) ?></td></tr>
                            <tr><td>Bonus / Lembur</td><td class="text-end fw-600"><?= formatRupiah($slip['bonus']) ?></td></tr>
                            <tr class="border-top">
                                <td class="fw-700 text-muted pt-2">Total Penerimaan:</td>
                                <td class="text-end fw-700 text-success pt-2"><?= formatRupiah($slip['gaji_pokok'] + $slip['tunjangan'] + $slip['bonus']) ?></td>
                            </tr>
                        </table>
                    </div>
                </div>
                <div class="col-6">
                    <div class="border rounded p-2 h-100">
                        <div class="fw-700 text-danger border-bottom pb-1 mb-2 small"><i class="fas fa-minus-circle me-1"></i>POTONGAN</div>
                        <table class="w-100 small table-komponen">
                            <tr><td>Potongan / Terlambat</td><td class="text-end fw-600"><?= formatRupiah($slip['potongan']) ?></td></tr>
                            <tr><td>Kasbon / Cicilan Pinjaman</td><td class="text-end fw-600"><?= formatRupiah($slip['kasbon']) ?></td></tr>
                            <tr><td>&nbsp;</td><td>&nbsp;</td></tr>
                            <tr class="border-top">
                                <td class="fw-700 text-muted pt-2">Total Potongan:</td>
                                <td class="text-end fw-700 text-danger pt-2"><?= formatRupiah($slip['potongan'] + $slip['kasbon']) ?></td>
                            </tr>
                        </table>
                    </div>
                </div>
            </div>

            <!-- TOTAL TAKE HOME PAY -->
            <div class="bg-thp d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h6 class="fw-800 mb-0">TOTAL GAJI BERSIH (TAKE HOME PAY)</h6>
                    <small class="text-muted">Ditransfer / Dibayarkan secara tunai</small>
                </div>
                <div class="fs-4 fw-800 text-primary">
                    <?= formatRupiah($slip['total_bersih']) ?>
                </div>
            </div>

            <?php if (!empty($slip['catatan'])): ?>
            <div class="small text-muted mb-4 p-2 bg-light rounded">
                <strong>Catatan:</strong> <?= bersihkan($slip['catatan']) ?>
            </div>
            <?php endif; ?>

            <!-- TANDA TANGAN -->
            <div class="row mt-5 pt-3 text-center small">
                <div class="col-6">
                    <div>Penerima,</div>
                    <div style="height: 60px;"></div>
                    <div class="fw-700 text-decoration-underline">( <?= bersihkan($slip['karyawan_nama']) ?> )</div>
                    <div class="text-muted">Karyawan</div>
                </div>
                <div class="col-6">
                    <div>TB Agung Jaya,</div>
                    <div style="height: 60px;"></div>
                    <div class="fw-700 text-decoration-underline">( Pimpinan / HRD )</div>
                    <div class="text-muted">Admin Penggajian</div>
                </div>
            </div>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// ---- QUERY REKAP MUTASI GAJI ----
$sql = 'SELECT mg.*, k.nama AS karyawan_nama, k.nik, k.jabatan
        FROM mutasi_gaji mg
        JOIN karyawan k ON k.id = mg.karyawan_id
        WHERE 1=1';
$params = [];

if ($fKaryawanId > 0) {
    $sql .= ' AND mg.karyawan_id = ?';
    $params[] = $fKaryawanId;
}
if (!empty($fPeriodeDari)) {
    $sql .= ' AND mg.periode >= ?';
    $params[] = $fPeriodeDari;
}
if (!empty($fPeriodeSamp)) {
    $sql .= ' AND mg.periode <= ?';
    $params[] = $fPeriodeSamp;
}
$sql .= ' ORDER BY mg.periode DESC, k.nama ASC';

$stmt = $db->prepare($sql);
$stmt->execute($params);
$rekapGaji = $stmt->fetchAll();

// ---- EKSPOR CSV ----
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    $filename = 'laporan-gaji-' . ($fPeriodeDari ?: 'all') . '-sd-' . ($fPeriodeSamp ?: 'all') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename=' . $filename);
    $out = fopen('php://output', 'w');
    fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // BOM UTF-8

    // Header Kolom
    fputcsv($out, ['No', 'Periode', 'NIK', 'Nama Karyawan', 'Jabatan', 'Gaji Pokok', 'Tunjangan', 'Bonus/Lembur', 'Potongan', 'Kasbon', 'Total Bersih', 'Catatan']);

    $no = 1;
    foreach ($rekapGaji as $r) {
        fputcsv($out, [
            $no++,
            $r['periode'],
            $r['nik'],
            $r['karyawan_nama'],
            $r['jabatan'],
            $r['gaji_pokok'],
            $r['tunjangan'],
            $r['bonus'],
            $r['potongan'],
            $r['kasbon'],
            $r['total_bersih'],
            $r['catatan'] ?? ''
        ]);
    }
    fclose($out);
    exit;
}

// Ambil list karyawan untuk dropdown filter
$daftarKaryawan = $db->query('SELECT id, nama, nik FROM karyawan ORDER BY nama ASC')->fetchAll();

// Hitung total akumulasi rekap
$sumPokok    = 0;
$sumTunj     = 0;
$sumBonus    = 0;
$sumPotongan = 0;
$sumKasbon   = 0;
$sumBersih   = 0;

foreach ($rekapGaji as $rg) {
    $sumPokok    += (float)$rg['gaji_pokok'];
    $sumTunj     += (float)$rg['tunjangan'];
    $sumBonus    += (float)$rg['bonus'];
    $sumPotongan += (float)$rg['potongan'];
    $sumKasbon   += (float)$rg['kasbon'];
    $sumBersih   += (float)$rg['total_bersih'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Gaji & Slip Gaji — Admin <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<div class="admin-content">

    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h4 class="fw-800 mb-1"><i class="fas fa-file-invoice-dollar me-2 text-warning"></i>Laporan Penggajian & Slip Gaji</h4>
            <span class="badge bg-danger-subtle text-danger border border-danger-subtle"><i class="fas fa-lock me-1"></i>Khusus Superadmin</span>
        </div>
        <div class="d-flex gap-2">
            <a href="mutasi-gaji.php" class="btn btn-outline-secondary">
                <i class="fas fa-arrow-left me-1"></i>Kelola Mutasi Gaji
            </a>
            <?php
                $csvParams = http_build_query([
                    'export'      => 'csv',
                    'karyawan_id' => $fKaryawanId,
                    'dari'        => $fPeriodeDari,
                    'sampai'      => $fPeriodeSamp,
                ]);
            ?>
            <a href="laporan-gaji.php?<?= $csvParams ?>" class="btn btn-success">
                <i class="fas fa-file-csv me-2"></i>Ekspor CSV
            </a>
        </div>
    </div>

    <!-- Ringkasan Statistik -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="bg-white p-3 rounded-lg shadow-sm border-start border-4 border-primary">
                <div class="text-muted small">Total Catatan Slip</div>
                <div class="fs-4 fw-800"><?= count($rekapGaji) ?> <span class="fs-6 fw-normal text-muted">transaksi</span></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="bg-white p-3 rounded-lg shadow-sm border-start border-4 border-success">
                <div class="text-muted small">Total Pendapatan Kotor</div>
                <div class="fs-5 fw-800 text-success"><?= formatRupiah($sumPokok + $sumTunj + $sumBonus) ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="bg-white p-3 rounded-lg shadow-sm border-start border-4 border-danger">
                <div class="text-muted small">Total Potongan & Kasbon</div>
                <div class="fs-5 fw-800 text-danger"><?= formatRupiah($sumPotongan + $sumKasbon) ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="bg-white p-3 rounded-lg shadow-sm border-start border-4 border-warning">
                <div class="text-muted small">Total Pengeluaran Gaji Bersih</div>
                <div class="fs-5 fw-800 text-primary"><?= formatRupiah($sumBersih) ?></div>
            </div>
        </div>
    </div>

    <!-- Card Laporan Rekap -->
    <div class="bg-white rounded-lg shadow-sm p-4">
        <!-- Filter Bar -->
        <div class="row g-2 mb-4 align-items-center">
            <div class="col-12">
                <form method="GET" class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label small fw-600 mb-1">Pilih Karyawan</label>
                        <select name="karyawan_id" class="form-select form-select-sm">
                            <option value="">Semua Karyawan</option>
                            <?php foreach ($daftarKaryawan as $dk): ?>
                                <option value="<?= $dk['id'] ?>" <?= $fKaryawanId === (int)$dk['id'] ? 'selected' : '' ?>>
                                    <?= bersihkan($dk['nama']) ?> (<?= bersihkan($dk['nik']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-600 mb-1">Periode Dari (Bulan)</label>
                        <input type="month" name="dari" class="form-control form-control-sm" value="<?= bersihkan($fPeriodeDari) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-600 mb-1">Periode Sampai (Bulan)</label>
                        <input type="month" name="sampai" class="form-control form-control-sm" value="<?= bersihkan($fPeriodeSamp) ?>">
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-warning btn-sm flex-grow-1"><i class="fas fa-filter me-1"></i>Filter Laporan</button>
                        <a href="laporan-gaji.php" class="btn btn-outline-secondary btn-sm">Reset</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th width="40">#</th>
                        <th>Periode</th>
                        <th>Karyawan</th>
                        <th>Jabatan</th>
                        <th class="text-end">Gaji Pokok</th>
                        <th class="text-end">Tunjangan</th>
                        <th class="text-end">Bonus</th>
                        <th class="text-end">Potongan</th>
                        <th class="text-end">Kasbon</th>
                        <th class="text-end">Total Bersih</th>
                        <th width="100" class="text-center">Slip Gaji</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rekapGaji)): ?>
                        <tr><td colspan="11" class="text-center py-4 text-muted">Tidak ada data penggajian pada periode terpilih.</td></tr>
                    <?php else: ?>
                        <?php foreach ($rekapGaji as $i => $rg): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td><span class="badge bg-light text-dark border font-monospace"><?= date('F Y', strtotime($rg['periode'] . '-01')) ?></span></td>
                            <td>
                                <div class="fw-700"><?= bersihkan($rg['karyawan_nama']) ?></div>
                                <small class="text-muted"><?= bersihkan($rg['nik']) ?></small>
                            </td>
                            <td><span class="badge bg-light text-dark border"><?= bersihkan($rg['jabatan']) ?></span></td>
                            <td class="text-end"><?= formatRupiah($rg['gaji_pokok']) ?></td>
                            <td class="text-end text-success">+<?= formatRupiah($rg['tunjangan']) ?></td>
                            <td class="text-end text-success">+<?= formatRupiah($rg['bonus']) ?></td>
                            <td class="text-end text-danger">-<?= formatRupiah($rg['potongan']) ?></td>
                            <td class="text-end text-danger">-<?= formatRupiah($rg['kasbon']) ?></td>
                            <td class="text-end fw-800 text-primary"><?= formatRupiah($rg['total_bersih']) ?></td>
                            <td class="text-center">
                                <a href="laporan-gaji.php?slip=1&karyawan_id=<?= $rg['karyawan_id'] ?>&periode=<?= $rg['periode'] ?>" 
                                   class="btn btn-sm btn-outline-info" target="_blank" title="Buka / Cetak Slip Gaji">
                                    <i class="fas fa-print me-1"></i>Slip
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr class="table-light fw-700">
                        <td colspan="4" class="text-end">TOTAL KESELURUHAN:</td>
                        <td class="text-end"><?= formatRupiah($sumPokok) ?></td>
                        <td class="text-end text-success">+<?= formatRupiah($sumTunj) ?></td>
                        <td class="text-end text-success">+<?= formatRupiah($sumBonus) ?></td>
                        <td class="text-end text-danger">-<?= formatRupiah($sumPotongan) ?></td>
                        <td class="text-end text-danger">-<?= formatRupiah($sumKasbon) ?></td>
                        <td class="text-end fs-6 fw-800 text-primary"><?= formatRupiah($sumBersih) ?></td>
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

