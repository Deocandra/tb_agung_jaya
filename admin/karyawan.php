<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireSuperadmin();
$db     = getDB();
$aksi   = $_GET['aksi'] ?? 'list';
$karId  = (int)($_GET['id'] ?? 0);
$sukses = $error = '';
$csrf   = generateCSRF();

// ---- Hapus Karyawan (Safe Delete) ----
if ($aksi === 'hapus' && $karId) {
    // Cek apakah tabel mutasi_gaji sudah ada dan karyawan memiliki riwayat
    $hasMutasi = false;
    try {
        $cek = $db->prepare('SELECT COUNT(*) FROM mutasi_gaji WHERE karyawan_id = ?');
        $cek->execute([$karId]);
        $hasMutasi = ($cek->fetchColumn() > 0);
    } catch (PDOException $e) {
        $hasMutasi = false;
    }

    if ($hasMutasi) {
        // Jangan di-hard delete, nonaktifkan saja
        $db->prepare('UPDATE karyawan SET status = "nonaktif" WHERE id = ?')->execute([$karId]);
        $sukses = 'Karyawan memiliki riwayat mutasi gaji. Status karyawan berhasil diubah menjadi Nonaktif (data riwayat tetap aman).';
    } else {
        $db->prepare('DELETE FROM karyawan WHERE id = ?')->execute([$karId]);
        $sukses = 'Data karyawan berhasil dihapus permanen.';
    }
    $aksi = 'list';
}

// ---- Simpan Karyawan (Tambah / Edit) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_karyawan'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid. Silakan refresh halaman.';
    } else {
        $nama         = trim($_POST['nama'] ?? '');
        $nik          = trim($_POST['nik'] ?? '');
        $jabatan      = trim($_POST['jabatan'] ?? '');
        $tanggalMasuk = trim($_POST['tanggal_masuk'] ?? '');
        $gajiPokok    = (float)($_POST['gaji_pokok'] ?? 0);
        $status       = in_array($_POST['status'] ?? '', ['aktif', 'nonaktif']) ? $_POST['status'] : 'aktif';

        if (empty($nama) || empty($nik) || empty($jabatan) || empty($tanggalMasuk)) {
            $error = 'Nama, NIK, Jabatan, dan Tanggal Masuk wajib diisi.';
        } else {
            // Cek duplikasi NIK
            $cekNik = $db->prepare('SELECT id FROM karyawan WHERE nik = ? AND id != ?');
            $cekNik->execute([$nik, $karId]);
            if ($cekNik->fetch()) {
                $error = 'NIK "' . bersihkan($nik) . '" sudah terdaftar pada karyawan lain.';
            } else {
                if ($karId) {
                    $stmt = $db->prepare('UPDATE karyawan SET nama = ?, nik = ?, jabatan = ?, tanggal_masuk = ?, gaji_pokok = ?, status = ? WHERE id = ?');
                    $stmt->execute([$nama, $nik, $jabatan, $tanggalMasuk, $gajiPokok, $status, $karId]);
                    $sukses = 'Data karyawan berhasil diperbarui.';
                } else {
                    $stmt = $db->prepare('INSERT INTO karyawan (nama, nik, jabatan, tanggal_masuk, gaji_pokok, status) VALUES (?, ?, ?, ?, ?, ?)');
                    $stmt->execute([$nama, $nik, $jabatan, $tanggalMasuk, $gajiPokok, $status]);
                    $sukses = 'Karyawan baru berhasil ditambahkan.';
                }
                $aksi = 'list';
            }
        }
    }
}

// ---- Data Karyawan untuk Edit ----
$karEdit = null;
if (($aksi === 'edit') && $karId) {
    $s = $db->prepare('SELECT * FROM karyawan WHERE id = ?');
    $s->execute([$karId]);
    $karEdit = $s->fetch();
    if (!$karEdit) $aksi = 'list';
}

// ---- Pencarian & Filter ----
$q = trim($_GET['q'] ?? '');
$fStatus = trim($_GET['status'] ?? '');

$sql = 'SELECT k.*, 
        (SELECT COUNT(*) FROM mutasi_gaji mg WHERE mg.karyawan_id = k.id) AS jml_mutasi
        FROM karyawan k WHERE 1=1';
$params = [];

if ($q !== '') {
    $sql .= ' AND (k.nama LIKE ? OR k.nik LIKE ? OR k.jabatan LIKE ?)';
    $params[] = "%$q%";
    $params[] = "%$q%";
    $params[] = "%$q%";
}
if ($fStatus !== '' && in_array($fStatus, ['aktif', 'nonaktif'])) {
    $sql .= ' AND k.status = ?';
    $params[] = $fStatus;
}
$sql .= ' ORDER BY k.status ASC, k.nama ASC';

$stmt = $db->prepare($sql);
$stmt->execute($params);
$karyawanList = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Data Karyawan — Admin <?= APP_NAME ?></title>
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
            <h4 class="fw-800 mb-1"><i class="fas fa-id-card me-2 text-warning"></i>Manajemen Karyawan</h4>
            <span class="badge bg-danger-subtle text-danger border border-danger-subtle"><i class="fas fa-lock me-1"></i>Khusus Superadmin</span>
        </div>
        <?php if ($aksi === 'list'): ?>
        <a href="karyawan.php?aksi=tambah" class="btn btn-warning">
            <i class="fas fa-user-plus me-2"></i>Tambah Karyawan
        </a>
        <?php else: ?>
        <a href="karyawan.php" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-2"></i>Kembali ke Daftar
        </a>
        <?php endif; ?>
    </div>

    <?php if ($sukses): ?><div class="alert alert-success alert-dismissible fade show"><i class="fas fa-check-circle me-2"></i><?= bersihkan($sukses) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif ?>
    <?php if ($error):  ?><div class="alert alert-danger alert-dismissible fade show"><i class="fas fa-exclamation-circle me-2"></i><?= bersihkan($error)  ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif ?>

    <!-- ====== FORM TAMBAH / EDIT ====== -->
    <?php if ($aksi === 'tambah' || $aksi === 'edit'): ?>
    <div class="bg-white rounded-lg shadow-sm p-4 mb-4">
        <h5 class="fw-700 mb-3"><?= $aksi === 'edit' ? 'Edit Karyawan: ' . bersihkan($karEdit['nama'] ?? '') : 'Tambah Karyawan Baru' ?></h5>
        <form method="POST">
            <input type="hidden" name="simpan_karyawan" value="1">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label fw-600">Nama Lengkap *</label>
                    <input type="text" name="nama" class="form-control" required
                           value="<?= bersihkan($karEdit['nama'] ?? '') ?>" placeholder="Nama sesuai KTP">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-600">NIK (Nomor Induk Karyawan) *</label>
                    <input type="text" name="nik" class="form-control" required
                           value="<?= bersihkan($karEdit['nik'] ?? '') ?>" placeholder="Contoh: KRY-001 / 3526xxxx">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-600">Jabatan *</label>
                    <input type="text" name="jabatan" class="form-control" required
                           value="<?= bersihkan($karEdit['jabatan'] ?? '') ?>" placeholder="Kasir / Supir / Helper / Admin">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-600">Tanggal Masuk *</label>
                    <input type="date" name="tanggal_masuk" class="form-control" required
                           value="<?= bersihkan($karEdit['tanggal_masuk'] ?? date('Y-m-d')) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-600">Gaji Pokok Default (Rp)</label>
                    <input type="number" name="gaji_pokok" class="form-control" min="0" step="1000"
                           value="<?= (float)($karEdit['gaji_pokok'] ?? 0) ?>" placeholder="0">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-600">Status Kepegawaian</label>
                    <select name="status" class="form-select">
                        <option value="aktif" <?= (!isset($karEdit) || $karEdit['status'] === 'aktif') ? 'selected' : '' ?>>Aktif</option>
                        <option value="nonaktif" <?= (isset($karEdit) && $karEdit['status'] === 'nonaktif') ? 'selected' : '' ?>>Nonaktif</option>
                    </select>
                </div>
                <div class="col-12 mt-4">
                    <button type="submit" class="btn btn-warning px-4 me-2">
                        <i class="fas fa-save me-1"></i>Simpan Karyawan
                    </button>
                    <a href="karyawan.php" class="btn btn-outline-secondary">Batal</a>
                </div>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <!-- ====== DAFTAR KARYAWAN ====== -->
    <?php if ($aksi === 'list'): ?>
    <div class="bg-white rounded-lg shadow-sm p-4">
        <!-- Pencarian & Filter -->
        <div class="row g-2 mb-3 align-items-center">
            <div class="col-md-8">
                <form method="GET" class="d-flex gap-2 flex-wrap">
                    <input type="text" name="q" class="form-control form-control-sm" style="max-width: 260px;" placeholder="Cari nama, NIK, jabatan..." value="<?= bersihkan($q) ?>">
                    <select name="status" class="form-select form-select-sm" style="max-width: 140px;">
                        <option value="">Semua Status</option>
                        <option value="aktif" <?= $fStatus === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                        <option value="nonaktif" <?= $fStatus === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                    </select>
                    <button type="submit" class="btn btn-warning btn-sm px-3"><i class="fas fa-filter me-1"></i>Filter</button>
                    <?php if ($q !== '' || $fStatus !== ''): ?>
                        <a href="karyawan.php" class="btn btn-outline-secondary btn-sm">Reset</a>
                    <?php endif; ?>
                </form>
            </div>
            <div class="col-md-4 text-md-end text-muted small">
                Total: <?= count($karyawanList) ?> karyawan
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th width="40">#</th>
                        <th>Nama & NIK</th>
                        <th>Jabatan</th>
                        <th>Tgl Masuk</th>
                        <th>Gaji Pokok Default</th>
                        <th class="text-center">Riwayat Gaji</th>
                        <th class="text-center">Status</th>
                        <th width="140" class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($karyawanList)): ?>
                        <tr><td colspan="8" class="text-center py-4 text-muted">Belum ada data karyawan.</td></tr>
                    <?php else: ?>
                        <?php foreach ($karyawanList as $i => $k): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td>
                                <div class="fw-700"><?= bersihkan($k['nama']) ?></div>
                                <small class="text-muted font-monospace"><i class="fas fa-id-badge fa-xs me-1"></i><?= bersihkan($k['nik']) ?></small>
                            </td>
                            <td><span class="badge bg-light text-dark border"><?= bersihkan($k['jabatan']) ?></span></td>
                            <td class="small"><?= date('d M Y', strtotime($k['tanggal_masuk'])) ?></td>
                            <td class="fw-600 text-success"><?= formatRupiah($k['gaji_pokok']) ?></td>
                            <td class="text-center">
                                <a href="mutasi-gaji.php?karyawan_id=<?= $k['id'] ?>" class="badge bg-info text-dark text-decoration-none" title="Lihat Mutasi Gaji">
                                    <i class="fas fa-file-invoice-dollar me-1"></i><?= (int)$k['jml_mutasi'] ?>x
                                </a>
                            </td>
                            <td class="text-center">
                                <?php if ($k['status'] === 'aktif'): ?>
                                    <span class="badge bg-success">Aktif</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <a href="mutasi-gaji.php?karyawan_id=<?= $k['id'] ?>&aksi=tambah" class="btn btn-outline-success" title="Input Gaji">
                                        <i class="fas fa-plus"></i>
                                    </a>
                                    <a href="karyawan.php?aksi=edit&id=<?= $k['id'] ?>" class="btn btn-outline-primary" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="karyawan.php?aksi=hapus&id=<?= $k['id'] ?>" class="btn btn-outline-danger" 
                                       onclick="return confirm('<?= $k['jml_mutasi'] > 0 ? "Karyawan ini memiliki riwayat mutasi gaji. Status akan diubah menjadi NONAKTIF. Lanjutkan?" : "Yakin ingin menghapus karyawan " . htmlspecialchars(addslashes($k['nama'])) . "?" ?>')" 
                                       title="Hapus / Nonaktifkan">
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

