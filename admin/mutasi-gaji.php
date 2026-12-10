<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireSuperadmin();
$db     = getDB();
$aksi   = $_GET['aksi'] ?? 'list';
$mutId  = (int)($_GET['id'] ?? 0);
$fKarId = (int)($_GET['karyawan_id'] ?? 0);
$sukses = $error = '';
$csrf   = generateCSRF();

// ---- Hapus Mutasi Gaji ----
if ($aksi === 'hapus' && $mutId) {
    $db->prepare('DELETE FROM mutasi_gaji WHERE id = ?')->execute([$mutId]);
    $sukses = 'Data mutasi gaji berhasil dihapus.';
    $aksi   = 'list';
}

// ---- Simpan Mutasi Gaji (Tambah / Edit) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_mutasi'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid. Silakan refresh halaman.';
    } else {
        $karyawanId = (int)($_POST['karyawan_id'] ?? 0);
        $periode    = trim($_POST['periode'] ?? ''); // YYYY-MM
        $gajiPokok  = (float)($_POST['gaji_pokok'] ?? 0);
        $tunjangan  = (float)($_POST['tunjangan'] ?? 0);
        $bonus      = (float)($_POST['bonus'] ?? 0);
        $potongan   = (float)($_POST['potongan'] ?? 0);
        $kasbon     = (float)($_POST['kasbon'] ?? 0);
        $catatan    = trim($_POST['catatan'] ?? '');

        // Validasi input
        if (!$karyawanId) {
            $error = 'Pilih karyawan terlebih dahulu.';
        } elseif (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode)) {
            $error = 'Format periode tidak valid. Gunakan format YYYY-MM (contoh: ' . date('Y-m') . ').';
        } else {
            // Hitung total bersih di sisi server
            $totalBersih = ($gajiPokok + $tunjangan + $bonus) - ($potongan + $kasbon);

            // Cek duplikasi karyawan + periode
            $cekSql = 'SELECT id FROM mutasi_gaji WHERE karyawan_id = ? AND periode = ?';
            $cekParam = [$karyawanId, $periode];
            if ($mutId) {
                $cekSql .= ' AND id != ?';
                $cekParam[] = $mutId;
            }
            $stmtCek = $db->prepare($cekSql);
            $stmtCek->execute($cekParam);

            if ($stmtCek->fetch()) {
                $error = "Mutasi gaji untuk karyawan terpilih pada periode $periode sudah pernah dibuat! Silakan edit data yang sudah ada jika ingin mengubah.";
            } else {
                if ($mutId) {
                    $upd = $db->prepare(
                        'UPDATE mutasi_gaji 
                         SET karyawan_id = ?, periode = ?, gaji_pokok = ?, tunjangan = ?, bonus = ?, potongan = ?, kasbon = ?, total_bersih = ?, catatan = ? 
                         WHERE id = ?'
                    );
                    $upd->execute([$karyawanId, $periode, $gajiPokok, $tunjangan, $bonus, $potongan, $kasbon, $totalBersih, $catatan, $mutId]);
                    $sukses = "Data mutasi gaji periode $periode berhasil diperbarui.";
                } else {
                    $ins = $db->prepare(
                        'INSERT INTO mutasi_gaji (karyawan_id, periode, gaji_pokok, tunjangan, bonus, potongan, kasbon, total_bersih, catatan) 
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $ins->execute([$karyawanId, $periode, $gajiPokok, $tunjangan, $bonus, $potongan, $kasbon, $totalBersih, $catatan]);
                    $sukses = "Data mutasi gaji periode $periode berhasil disimpan.";
                }
                $aksi = 'list';
            }
        }
    }
}

// ---- Data Edit Mutasi Gaji ----
$mutEdit = null;
if ($aksi === 'edit' && $mutId) {
    $s = $db->prepare('SELECT * FROM mutasi_gaji WHERE id = ?');
    $s->execute([$mutId]);
    $mutEdit = $s->fetch();
    if (!$mutEdit) $aksi = 'list';
}

// ---- Ambil Daftar Karyawan (untuk Form) ----
$karyawanAktif = $db->query('SELECT id, nama, nik, jabatan, gaji_pokok, status FROM karyawan ORDER BY status ASC, nama ASC')->fetchAll();

// Default periode untuk form tambah: bulan sekarang (YYYY-MM)
$defaultPeriode = date('Y-m');

// Pre-fill karyawan jika datang dari link ?karyawan_id=X
$prefillKaryawanId = $mutEdit['karyawan_id'] ?? $fKarId;
$prefillGajiPokok  = 0;
if ($prefillKaryawanId) {
    foreach ($karyawanAktif as $ka) {
        if ((int)$ka['id'] === (int)$prefillKaryawanId) {
            $prefillGajiPokok = (float)$ka['gaji_pokok'];
            break;
        }
    }
}

// ---- Filter & Daftar Mutasi ----
$fPeriode = trim($_GET['periode'] ?? '');
$sql = 'SELECT mg.*, k.nama AS karyawan_nama, k.nik, k.jabatan
        FROM mutasi_gaji mg
        JOIN karyawan k ON k.id = mg.karyawan_id
        WHERE 1=1';
$params = [];

if ($fKarId > 0) {
    $sql .= ' AND mg.karyawan_id = ?';
    $params[] = $fKarId;
}
if ($fPeriode !== '') {
    $sql .= ' AND mg.periode = ?';
    $params[] = $fPeriode;
}
$sql .= ' ORDER BY mg.periode DESC, k.nama ASC';

$stmt = $db->prepare($sql);
$stmt->execute($params);
$mutasiList = $stmt->fetchAll();

// Hitung total akumulasi
$totalGajiPokok  = 0;
$totalTunjangan  = 0;
$totalBonus      = 0;
$totalPotongan   = 0;
$totalKasbon     = 0;
$grandTotalGaji  = 0;

foreach ($mutasiList as $m) {
    $totalGajiPokok += (float)$m['gaji_pokok'];
    $totalTunjangan += (float)$m['tunjangan'];
    $totalBonus     += (float)$m['bonus'];
    $totalPotongan  += (float)$m['potongan'];
    $totalKasbon    += (float)$m['kasbon'];
    $grandTotalGaji += (float)$m['total_bersih'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mutasi Gaji Karyawan — Admin <?= APP_NAME ?></title>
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
            <h4 class="fw-800 mb-1"><i class="fas fa-money-bill-wave me-2 text-warning"></i>Mutasi Gaji Karyawan</h4>
            <span class="badge bg-danger-subtle text-danger border border-danger-subtle"><i class="fas fa-lock me-1"></i>Khusus Superadmin</span>
        </div>
        <?php if ($aksi === 'list'): ?>
        <div class="d-flex gap-2">
            <a href="laporan-gaji.php" class="btn btn-outline-primary">
                <i class="fas fa-file-invoice-dollar me-2"></i>Rekap & Slip Gaji
            </a>
            <a href="mutasi-gaji.php?aksi=tambah<?= $fKarId ? '&karyawan_id='.$fKarId : '' ?>" class="btn btn-warning">
                <i class="fas fa-plus me-2"></i>Input Mutasi Gaji
            </a>
        </div>
        <?php else: ?>
        <a href="mutasi-gaji.php" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-2"></i>Kembali ke Daftar
        </a>
        <?php endif; ?>
    </div>

    <?php if ($sukses): ?><div class="alert alert-success alert-dismissible fade show"><i class="fas fa-check-circle me-2"></i><?= bersihkan($sukses) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif ?>
    <?php if ($error):  ?><div class="alert alert-danger alert-dismissible fade show"><i class="fas fa-exclamation-circle me-2"></i><?= bersihkan($error)  ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif ?>

    <!-- ====== FORM INPUT / EDIT MUTASI GAJI ====== -->
    <?php if ($aksi === 'tambah' || $aksi === 'edit'): ?>
    <div class="bg-white rounded-lg shadow-sm p-4 mb-4">
        <h5 class="fw-700 mb-3"><?= $aksi === 'edit' ? 'Edit Mutasi Gaji (ID: ' . $mutId . ')' : 'Input Mutasi Gaji Baru' ?></h5>
        <form method="POST" id="formGaji">
            <input type="hidden" name="simpan_mutasi" value="1">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">

            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <label class="form-label fw-600">Pilih Karyawan *</label>
                    <select name="karyawan_id" id="karyawanSelect" class="form-select" required onchange="updateGajiDefault(this)">
                        <option value="">-- Pilih Karyawan --</option>
                        <?php foreach ($karyawanAktif as $ka): ?>
                            <?php $selected = ((int)($mutEdit['karyawan_id'] ?? $prefillKaryawanId) === (int)$ka['id']) ? 'selected' : ''; ?>
                            <option value="<?= $ka['id'] ?>" data-gaji="<?= (float)$ka['gaji_pokok'] ?>" <?= $selected ?>>
                                <?= bersihkan($ka['nama']) ?> (<?= bersihkan($ka['nik']) ?> - <?= bersihkan($ka['jabatan']) ?>) <?= $ka['status'] === 'nonaktif' ? '[Nonaktif]' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-600">Periode Gaji (Bulan - Tahun) *</label>
                    <input type="month" name="periode" class="form-control" required
                           value="<?= bersihkan($mutEdit['periode'] ?? $defaultPeriode) ?>">
                </div>
            </div>

            <div class="row g-3 mb-4">
                <div class="col-md-6">
                    <div class="card border-success-subtle bg-light">
                        <div class="card-header bg-success-subtle text-success fw-700">
                            <i class="fas fa-plus-circle me-1"></i>Komponen Penambah (Pendapatan)
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="form-label small fw-600">Gaji Pokok (Rp) *</label>
                                <input type="number" name="gaji_pokok" id="gajiPokok" class="form-control hitung-gaji" min="0" step="1000" required
                                       value="<?= (float)($mutEdit['gaji_pokok'] ?? $prefillGajiPokok) ?>">
                                <small class="text-muted">Terisi otomatis dari profil karyawan, dapat disesuaikan.</small>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-600">Tunjangan (Rp)</label>
                                <input type="number" name="tunjangan" id="tunjangan" class="form-control hitung-gaji" min="0" step="1000"
                                       value="<?= (float)($mutEdit['tunjangan'] ?? 0) ?>" placeholder="Makan / Transport / Kehadiran">
                            </div>
                            <div class="mb-0">
                                <label class="form-label small fw-600">Bonus / Lembur (Rp)</label>
                                <input type="number" name="bonus" id="bonus" class="form-control hitung-gaji" min="0" step="1000"
                                       value="<?= (float)($mutEdit['bonus'] ?? 0) ?>" placeholder="Insentif penjualan / lembur">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="card border-danger-subtle bg-light">
                        <div class="card-header bg-danger-subtle text-danger fw-700">
                            <i class="fas fa-minus-circle me-1"></i>Komponen Pengurang (Potongan)
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="form-label small fw-600">Potongan (Rp)</label>
                                <input type="number" name="potongan" id="potongan" class="form-control hitung-gaji" min="0" step="1000"
                                       value="<?= (float)($mutEdit['potongan'] ?? 0) ?>" placeholder="Keterlambatan / Izin / BPJS">
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-600">Kasbon / Angsuran Pinjaman (Rp)</label>
                                <input type="number" name="kasbon" id="kasbon" class="form-control hitung-gaji" min="0" step="1000"
                                       value="<?= (float)($mutEdit['kasbon'] ?? 0) ?>" placeholder="Cicilan kasbon toko">
                            </div>
                            <div class="mb-0">
                                <label class="form-label small fw-600">Catatan / Keterangan</label>
                                <input type="text" name="catatan" class="form-control"
                                       value="<?= bersihkan($mutEdit['catatan'] ?? '') ?>" placeholder="Misal: Termasuk bonus lembur akhir pekan">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Total Preview Box -->
            <div class="alert alert-primary d-flex justify-content-between align-items-center mb-4">
                <div>
                    <h6 class="fw-800 mb-0"><i class="fas fa-calculator me-2"></i>Total Gaji Bersih (Take Home Pay)</h6>
                    <small class="text-muted">Rumus: (Gaji Pokok + Tunjangan + Bonus) - (Potongan + Kasbon)</small>
                </div>
                <div class="fs-4 fw-800 text-primary" id="previewTotalBersih">Rp 0</div>
            </div>

            <div class="d-flex justify-content-end gap-2">
                <a href="mutasi-gaji.php" class="btn btn-outline-secondary">Batal</a>
                <button type="submit" class="btn btn-warning px-4">
                    <i class="fas fa-save me-1"></i>Simpan Mutasi Gaji
                </button>
            </div>
        </form>
    </div>

    <script>
    function updateGajiDefault(sel) {
        const opt = sel.options[sel.selectedIndex];
        if (opt && opt.dataset.gaji) {
            const currentGaji = parseFloat(document.getElementById('gajiPokok').value) || 0;
            if (currentGaji === 0) {
                document.getElementById('gajiPokok').value = opt.dataset.gaji;
            }
        }
        kalkulasiTotal();
    }

    function kalkulasiTotal() {
        const pokok     = parseFloat(document.getElementById('gajiPokok').value) || 0;
        const tunjangan = parseFloat(document.getElementById('tunjangan').value) || 0;
        const bonus     = parseFloat(document.getElementById('bonus').value) || 0;
        const potongan  = parseFloat(document.getElementById('potongan').value) || 0;
        const kasbon    = parseFloat(document.getElementById('kasbon').value) || 0;

        const total = (pokok + tunjangan + bonus) - (potongan + kasbon);
        document.getElementById('previewTotalBersih').innerText = 'Rp ' + total.toLocaleString('id-ID');
    }

    document.querySelectorAll('.hitung-gaji').forEach(input => {
        input.addEventListener('input', kalkulasiTotal);
    });

    // Jalankan kalkulasi saat halaman selesai dimuat
    document.addEventListener('DOMContentLoaded', kalkulasiTotal);
    </script>
    <?php endif; ?>

    <!-- ====== DAFTAR MUTASI GAJI ====== -->
    <?php if ($aksi === 'list'): ?>
    <!-- Ringkasan Statistik -->
    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="bg-white p-3 rounded-lg shadow-sm border-start border-4 border-primary">
                <div class="text-muted small">Total Catatan Mutasi</div>
                <div class="fs-4 fw-800"><?= count($mutasiList) ?> <span class="fs-6 fw-normal text-muted">transaksi</span></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="bg-white p-3 rounded-lg shadow-sm border-start border-4 border-success">
                <div class="text-muted small">Total Pendapatan Kotor</div>
                <div class="fs-5 fw-800 text-success"><?= formatRupiah($totalGajiPokok + $totalTunjangan + $totalBonus) ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="bg-white p-3 rounded-lg shadow-sm border-start border-4 border-danger">
                <div class="text-muted small">Total Potongan & Kasbon</div>
                <div class="fs-5 fw-800 text-danger"><?= formatRupiah($totalPotongan + $totalKasbon) ?></div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="bg-white p-3 rounded-lg shadow-sm border-start border-4 border-warning">
                <div class="text-muted small">Grand Total Bersih (THP)</div>
                <div class="fs-5 fw-800 text-primary"><?= formatRupiah($grandTotalGaji) ?></div>
            </div>
        </div>
    </div>

    <div class="bg-white rounded-lg shadow-sm p-4">
        <!-- Filter Bar -->
        <div class="row g-2 mb-3 align-items-center">
            <div class="col-md-9">
                <form method="GET" class="d-flex gap-2 flex-wrap">
                    <select name="karyawan_id" class="form-select form-select-sm" style="max-width: 220px;">
                        <option value="">Semua Karyawan</option>
                        <?php foreach ($karyawanAktif as $ka): ?>
                            <option value="<?= $ka['id'] ?>" <?= $fKarId === (int)$ka['id'] ? 'selected' : '' ?>>
                                <?= bersihkan($ka['nama']) ?> (<?= bersihkan($ka['nik']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="month" name="periode" class="form-control form-control-sm" style="max-width: 170px;" value="<?= bersihkan($fPeriode) ?>">
                    <button type="submit" class="btn btn-warning btn-sm px-3"><i class="fas fa-filter me-1"></i>Filter</button>
                    <?php if ($fKarId > 0 || $fPeriode !== ''): ?>
                        <a href="mutasi-gaji.php" class="btn btn-outline-secondary btn-sm">Reset</a>
                    <?php endif; ?>
                </form>
            </div>
            <div class="col-md-3 text-md-end text-muted small">
                <a href="laporan-gaji.php<?= ($fKarId || $fPeriode) ? '?karyawan_id='.$fKarId.'&periode='.$fPeriode : '' ?>" class="text-decoration-none">
                    <i class="fas fa-file-export me-1"></i>Buka Laporan & Slip Gaji
                </a>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th width="40">#</th>
                        <th>Karyawan</th>
                        <th>Periode</th>
                        <th class="text-end">Gaji Pokok</th>
                        <th class="text-end">Tunjangan</th>
                        <th class="text-end">Bonus</th>
                        <th class="text-end">Potongan</th>
                        <th class="text-end">Kasbon</th>
                        <th class="text-end">Total Bersih</th>
                        <th width="130" class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($mutasiList)): ?>
                        <tr><td colspan="10" class="text-center py-4 text-muted">Belum ada riwayat mutasi gaji yang sesuai kriteria.</td></tr>
                    <?php else: ?>
                        <?php foreach ($mutasiList as $i => $m): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td>
                                <div class="fw-700"><?= bersihkan($m['karyawan_nama']) ?></div>
                                <small class="text-muted"><?= bersihkan($m['jabatan']) ?> (<?= bersihkan($m['nik']) ?>)</small>
                            </td>
                            <td><span class="badge bg-light text-dark border font-monospace"><?= date('F Y', strtotime($m['periode'] . '-01')) ?></span></td>
                            <td class="text-end"><?= formatRupiah($m['gaji_pokok']) ?></td>
                            <td class="text-end text-success">+<?= formatRupiah($m['tunjangan']) ?></td>
                            <td class="text-end text-success">+<?= formatRupiah($m['bonus']) ?></td>
                            <td class="text-end text-danger">-<?= formatRupiah($m['potongan']) ?></td>
                            <td class="text-end text-danger">-<?= formatRupiah($m['kasbon']) ?></td>
                            <td class="text-end fw-800 text-primary"><?= formatRupiah($m['total_bersih']) ?></td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <a href="laporan-gaji.php?slip=1&karyawan_id=<?= $m['karyawan_id'] ?>&periode=<?= $m['periode'] ?>" 
                                       class="btn btn-outline-info" title="Cetak Slip Gaji" target="_blank">
                                        <i class="fas fa-print"></i>
                                    </a>
                                    <a href="mutasi-gaji.php?aksi=edit&id=<?= $m['id'] ?>" class="btn btn-outline-primary" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="mutasi-gaji.php?aksi=hapus&id=<?= $m['id'] ?>" class="btn btn-outline-danger" 
                                       onclick="return confirm('Hapus data mutasi gaji <?= htmlspecialchars(addslashes($m['karyawan_nama'])) ?> periode <?= $m['periode'] ?>?')" title="Hapus">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

