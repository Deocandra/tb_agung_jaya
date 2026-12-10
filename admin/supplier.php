<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdminLogin();
$db     = getDB();
$aksi   = $_GET['aksi'] ?? 'list';
$supId  = (int)($_GET['id'] ?? 0);
$sukses = $error = '';
$csrf   = generateCSRF();

// ---- Hapus Supplier ----
if ($aksi === 'hapus' && $supId) {
    // Cek relasi ke produk_supplier dan pembelian
    $cekPs = $db->prepare('SELECT COUNT(*) FROM produk_supplier WHERE supplier_id = ?');
    $cekPs->execute([$supId]);
    $jmlPs = (int)$cekPs->fetchColumn();

    $cekPo = $db->prepare('SELECT COUNT(*) FROM pembelian WHERE supplier_id = ?');
    $cekPo->execute([$supId]);
    $jmlPo = (int)$cekPo->fetchColumn();

    if ($jmlPs > 0 || $jmlPo > 0) {
        $error = "Supplier tidak dapat dihapus karena masih terhubung dengan $jmlPs produk dan $jmlPo transaksi pembelian.";
    } else {
        $db->prepare('DELETE FROM supplier WHERE id = ?')->execute([$supId]);
        $sukses = 'Data supplier berhasil dihapus.';
    }
    $aksi = 'list';
}

// ---- Lepas Produk dari Supplier ----
if ($aksi === 'lepas_produk' && $supId) {
    $psId = (int)($_GET['ps_id'] ?? 0);
    if ($psId) {
        $db->prepare('DELETE FROM produk_supplier WHERE id = ? AND supplier_id = ?')->execute([$psId, $supId]);
        $sukses = 'Produk berhasil dilepas dari supplier ini.';
    }
    $aksi = 'produk';
}

// ---- Tambah Tautan Produk ke Supplier ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_produk_supplier'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid. Silakan refresh halaman.';
    } else {
        $produkId  = (int)($_POST['produk_id'] ?? 0);
        $hargaBeli = (float)($_POST['harga_beli'] ?? 0);
        $ket       = trim($_POST['keterangan'] ?? '');

        if (!$produkId) {
            $error = 'Pilih produk yang akan ditautkan.';
        } else {
            // Cek apakah produk sudah ditautkan ke supplier ini
            $cek = $db->prepare('SELECT id FROM produk_supplier WHERE produk_id = ? AND supplier_id = ?');
            $cek->execute([$produkId, $supId]);
            if ($cek->fetch()) {
                $error = 'Produk ini sudah ditautkan ke supplier.';
            } else {
                $ins = $db->prepare('INSERT INTO produk_supplier (produk_id, supplier_id, harga_beli, keterangan) VALUES (?, ?, ?, ?)');
                $ins->execute([$produkId, $supId, $hargaBeli, $ket]);
                $sukses = 'Produk berhasil ditautkan ke supplier.';
            }
        }
    }
    $aksi = 'produk';
}

// ---- Simpan Supplier (Tambah / Edit) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_supplier'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid. Silakan refresh halaman.';
    } else {
        $nama        = trim($_POST['nama'] ?? '');
        $kontakNama  = trim($_POST['kontak_nama'] ?? '');
        $telepon     = trim($_POST['telepon'] ?? '');
        $email       = trim($_POST['email'] ?? '');
        $alamat      = trim($_POST['alamat'] ?? '');
        $kota        = trim($_POST['kota'] ?? '');
        $keterangan  = trim($_POST['keterangan'] ?? '');
        $aktif       = isset($_POST['aktif']) ? 1 : 0;

        if (empty($nama)) {
            $error = 'Nama supplier wajib diisi.';
        } else {
            if ($supId) {
                $stmt = $db->prepare('UPDATE supplier SET nama = ?, kontak_nama = ?, telepon = ?, email = ?, alamat = ?, kota = ?, keterangan = ?, aktif = ? WHERE id = ?');
                $stmt->execute([$nama, $kontakNama, $telepon, $email, $alamat, $kota, $keterangan, $aktif, $supId]);
                $sukses = 'Data supplier berhasil diperbarui.';
            } else {
                $stmt = $db->prepare('INSERT INTO supplier (nama, kontak_nama, telepon, email, alamat, kota, keterangan, aktif) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
                $stmt->execute([$nama, $kontakNama, $telepon, $email, $alamat, $kota, $keterangan, $aktif]);
                $sukses = 'Supplier baru berhasil ditambahkan.';
            }
            $aksi = 'list';
        }
    }
}

// ---- Data Supplier untuk Edit atau Tautan Produk ----
$supEdit = null;
if (($aksi === 'edit' || $aksi === 'produk') && $supId) {
    $s = $db->prepare('SELECT * FROM supplier WHERE id = ?');
    $s->execute([$supId]);
    $supEdit = $s->fetch();
    if (!$supEdit) $aksi = 'list';
}

// ---- Daftar Produk Tertaut (jika aksi === produk) ----
$linkedProducts = [];
$availableProducts = [];
if ($aksi === 'produk' && $supEdit) {
    $sp = $db->prepare(
        'SELECT ps.id AS ps_id, ps.harga_beli, ps.keterangan AS ps_keterangan, p.id AS produk_id, p.nama, p.sku, p.satuan, p.stok, p.harga
         FROM produk_supplier ps
         JOIN produk p ON p.id = ps.produk_id
         WHERE ps.supplier_id = ?
         ORDER BY p.nama ASC'
    );
    $sp->execute([$supId]);
    $linkedProducts = $sp->fetchAll();

    // Produk yang belum ditautkan ke supplier ini
    $ap = $db->prepare(
        'SELECT id, nama, sku, harga FROM produk 
         WHERE status = "aktif" AND id NOT IN (SELECT produk_id FROM produk_supplier WHERE supplier_id = ?)
         ORDER BY nama ASC'
    );
    $ap->execute([$supId]);
    $availableProducts = $ap->fetchAll();
}

// ---- Pencarian & Daftar Supplier ----
$q = trim($_GET['q'] ?? '');
if ($q !== '') {
    $stmt = $db->prepare(
        'SELECT s.*, 
                COUNT(DISTINCT ps.produk_id) AS jml_produk,
                COUNT(DISTINCT p.id) AS jml_po
         FROM supplier s
         LEFT JOIN produk_supplier ps ON ps.supplier_id = s.id
         LEFT JOIN pembelian p ON p.supplier_id = s.id
         WHERE s.nama LIKE ? OR s.kontak_nama LIKE ? OR s.kota LIKE ?
         GROUP BY s.id
         ORDER BY s.nama ASC'
    );
    $param = "%$q%";
    $stmt->execute([$param, $param, $param]);
    $supplierList = $stmt->fetchAll();
} else {
    $supplierList = $db->query(
        'SELECT s.*, 
                COUNT(DISTINCT ps.produk_id) AS jml_produk,
                COUNT(DISTINCT p.id) AS jml_po
         FROM supplier s
         LEFT JOIN produk_supplier ps ON ps.supplier_id = s.id
         LEFT JOIN pembelian p ON p.supplier_id = s.id
         GROUP BY s.id
         ORDER BY s.nama ASC'
    )->fetchAll();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Supplier — Admin <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<div class="admin-content">

    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <h4 class="fw-800 mb-0"><i class="fas fa-truck-loading me-2 text-warning"></i>Manajemen Supplier</h4>
        <?php if ($aksi === 'list'): ?>
        <a href="supplier.php?aksi=tambah" class="btn btn-warning">
            <i class="fas fa-plus me-2"></i>Tambah Supplier
        </a>
        <?php else: ?>
        <a href="supplier.php" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-2"></i>Kembali ke Daftar
        </a>
        <?php endif; ?>
    </div>

    <?php if ($sukses): ?><div class="alert alert-success alert-dismissible fade show"><i class="fas fa-check-circle me-2"></i><?= bersihkan($sukses) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif ?>
    <?php if ($error):  ?><div class="alert alert-danger alert-dismissible fade show"><i class="fas fa-exclamation-circle me-2"></i><?= bersihkan($error)  ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif ?>

    <!-- ====== FORM TAMBAH / EDIT ====== -->
    <?php if ($aksi === 'tambah' || $aksi === 'edit'): ?>
    <div class="bg-white rounded-lg shadow-sm p-4 mb-4">
        <h5 class="fw-700 mb-3"><?= $aksi === 'edit' ? 'Edit Supplier: ' . bersihkan($supEdit['nama'] ?? '') : 'Tambah Supplier Baru' ?></h5>
        <form method="POST">
            <input type="hidden" name="simpan_supplier" value="1">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label fw-600">Nama Supplier / PT / CV *</label>
                    <input type="text" name="nama" class="form-control" required
                           value="<?= bersihkan($supEdit['nama'] ?? '') ?>" placeholder="Contoh: PT Semen Gresik">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-600">Nama Kontak (PIC)</label>
                    <input type="text" name="kontak_nama" class="form-control"
                           value="<?= bersihkan($supEdit['kontak_nama'] ?? '') ?>" placeholder="Nama penanggung jawab">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-600">Nomor Telepon</label>
                    <input type="text" name="telepon" class="form-control"
                           value="<?= bersihkan($supEdit['telepon'] ?? '') ?>" placeholder="08xxxxxxxxxx / 031-xxxxxxx">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-600">Email</label>
                    <input type="email" name="email" class="form-control"
                           value="<?= bersihkan($supEdit['email'] ?? '') ?>" placeholder="supplier@domain.com">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-600">Kota</label>
                    <input type="text" name="kota" class="form-control"
                           value="<?= bersihkan($supEdit['kota'] ?? '') ?>" placeholder="Kota / Kabupaten">
                </div>
                <div class="col-12">
                    <label class="form-label fw-600">Alamat Lengkap</label>
                    <textarea name="alamat" class="form-control" rows="2" placeholder="Alamat kantor / gudang supplier"><?= bersihkan($supEdit['alamat'] ?? '') ?></textarea>
                </div>
                <div class="col-12">
                    <label class="form-label fw-600">Keterangan / Catatan</label>
                    <textarea name="keterangan" class="form-control" rows="2" placeholder="Term pembayaran, catatan pengiriman, dll."><?= bersihkan($supEdit['keterangan'] ?? '') ?></textarea>
                </div>
                <div class="col-12">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="aktif" id="aktifSwitch"
                               <?= (!isset($supEdit) || !empty($supEdit['aktif'])) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-600" for="aktifSwitch">Supplier Aktif</label>
                    </div>
                </div>
                <div class="col-12 mt-4">
                    <button type="submit" class="btn btn-warning px-4 me-2">
                        <i class="fas fa-save me-1"></i>Simpan Supplier
                    </button>
                    <a href="supplier.php" class="btn btn-outline-secondary">Batal</a>
                </div>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <!-- ====== KELOLA PRODUK SUPPLIER ====== -->
    <?php if ($aksi === 'produk' && $supEdit): ?>
    <div class="bg-white rounded-lg shadow-sm p-4 mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h5 class="fw-700 mb-1">Katalog Produk yang Disuplai: <span class="text-primary"><?= bersihkan($supEdit['nama']) ?></span></h5>
                <p class="text-muted small mb-0"><i class="fas fa-map-marker-alt me-1"></i><?= bersihkan($supEdit['kota'] ?? '-') ?> | <i class="fas fa-phone me-1"></i><?= bersihkan($supEdit['telepon'] ?? '-') ?></p>
            </div>
            <a href="supplier.php" class="btn btn-sm btn-outline-secondary"><i class="fas fa-arrow-left me-1"></i>Kembali</a>
        </div>

        <!-- Form Tambah Produk ke Supplier -->
        <div class="card bg-light border-0 mb-4">
            <div class="card-body">
                <h6 class="fw-700 mb-3"><i class="fas fa-plus-circle me-2 text-warning"></i>Tautkan Produk ke Supplier Ini</h6>
                <?php if (empty($availableProducts)): ?>
                    <p class="text-muted mb-0 small">Semua produk aktif sudah ditautkan ke supplier ini atau belum ada produk terdaftar.</p>
                <?php else: ?>
                    <form method="POST" class="row g-2 align-items-end">
                        <input type="hidden" name="tambah_produk_supplier" value="1">
                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                        <div class="col-md-5">
                            <label class="form-label small fw-600">Pilih Produk</label>
                            <select name="produk_id" class="form-select form-select-sm" required>
                                <option value="">-- Pilih Produk --</option>
                                <?php foreach ($availableProducts as $ap): ?>
                                    <option value="<?= $ap['id'] ?>"><?= bersihkan($ap['nama']) ?> (SKU: <?= bersihkan($ap['sku']) ?> - Jual: <?= formatRupiah($ap['harga']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-600">Harga Beli Supplier (Rp)</label>
                            <input type="number" name="harga_beli" class="form-control form-select-sm" min="0" step="100" placeholder="0" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-600">Keterangan / Kode Barang Supplier</label>
                            <input type="text" name="keterangan" class="form-control form-select-sm" placeholder="Opsional">
                        </div>
                        <div class="col-md-1">
                            <button type="submit" class="btn btn-warning btn-sm w-100"><i class="fas fa-plus"></i></button>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>

        <!-- Tabel Produk Tertaut -->
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th width="50">#</th>
                        <th>Produk</th>
                        <th>SKU</th>
                        <th>Stok Saat Ini</th>
                        <th>Harga Beli Supplier</th>
                        <th>Keterangan</th>
                        <th width="90" class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($linkedProducts)): ?>
                        <tr><td colspan="7" class="text-center py-4 text-muted">Belum ada produk yang ditautkan ke supplier ini.</td></tr>
                    <?php else: ?>
                        <?php foreach ($linkedProducts as $i => $lp): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td class="fw-600"><?= bersihkan($lp['nama']) ?></td>
                            <td><code><?= bersihkan($lp['sku']) ?></code></td>
                            <td><?= $lp['stok'] ?> <?= bersihkan($lp['satuan']) ?></td>
                            <td class="fw-600 text-success"><?= formatRupiah($lp['harga_beli']) ?></td>
                            <td class="text-muted small"><?= bersihkan($lp['ps_keterangan'] ?? '-') ?></td>
                            <td class="text-center">
                                <a href="supplier.php?aksi=lepas_produk&id=<?= $supId ?>&ps_id=<?= $lp['ps_id'] ?>" 
                                   class="btn btn-sm btn-outline-danger" 
                                   onclick="return confirm('Lepas produk ini dari supplier?')" 
                                   title="Lepas Tautan">
                                    <i class="fas fa-unlink"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- ====== DAFTAR SUPPLIER ====== -->
    <?php if ($aksi === 'list'): ?>
    <div class="bg-white rounded-lg shadow-sm p-4">
        <!-- Pencarian -->
        <div class="row g-2 mb-3 align-items-center">
            <div class="col-md-6">
                <form method="GET" class="d-flex gap-2">
                    <input type="text" name="q" class="form-control form-control-sm" placeholder="Cari nama, kontak, atau kota..." value="<?= bersihkan($q) ?>">
                    <button type="submit" class="btn btn-warning btn-sm px-3"><i class="fas fa-search me-1"></i>Cari</button>
                    <?php if ($q !== ''): ?>
                        <a href="supplier.php" class="btn btn-outline-secondary btn-sm">Reset</a>
                    <?php endif; ?>
                </form>
            </div>
            <div class="col-md-6 text-md-end text-muted small">
                Total: <?= count($supplierList) ?> supplier terdaftar
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th width="40">#</th>
                        <th>Nama Supplier</th>
                        <th>Kontak PIC</th>
                        <th>Telepon & Email</th>
                        <th>Kota</th>
                        <th class="text-center">Produk</th>
                        <th class="text-center">PO</th>
                        <th class="text-center">Status</th>
                        <th width="150" class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($supplierList)): ?>
                        <tr><td colspan="9" class="text-center py-4 text-muted">Belum ada data supplier.</td></tr>
                    <?php else: ?>
                        <?php foreach ($supplierList as $i => $s): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td>
                                <div class="fw-700"><?= bersihkan($s['nama']) ?></div>
                                <?php if ($s['alamat']): ?>
                                    <small class="text-muted d-block text-truncate" style="max-width: 220px;"><?= bersihkan($s['alamat']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= bersihkan($s['kontak_nama'] ?? '-') ?></td>
                            <td>
                                <div><i class="fas fa-phone fa-xs text-muted me-1"></i><?= bersihkan($s['telepon'] ?? '-') ?></div>
                                <?php if ($s['email']): ?>
                                    <small class="text-muted"><i class="fas fa-envelope fa-xs text-muted me-1"></i><?= bersihkan($s['email']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge bg-light text-dark border"><?= bersihkan($s['kota'] ?? '-') ?></span></td>
                            <td class="text-center">
                                <a href="supplier.php?aksi=produk&id=<?= $s['id'] ?>" class="badge bg-info text-dark text-decoration-none" title="Kelola Produk">
                                    <i class="fas fa-boxes me-1"></i><?= $s['jml_produk'] ?>
                                </a>
                            </td>
                            <td class="text-center">
                                <span class="badge bg-secondary"><?= $s['jml_po'] ?></span>
                            </td>
                            <td class="text-center">
                                <?php if ($s['aktif']): ?>
                                    <span class="badge bg-success">Aktif</span>
                                <?php else: ?>
                                    <span class="badge bg-danger">Nonaktif</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <div class="btn-group btn-group-sm">
                                    <a href="supplier.php?aksi=produk&id=<?= $s['id'] ?>" class="btn btn-outline-info" title="Tautkan Produk">
                                        <i class="fas fa-link"></i>
                                    </a>
                                    <a href="supplier.php?aksi=edit&id=<?= $s['id'] ?>" class="btn btn-outline-primary" title="Edit Supplier">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <a href="supplier.php?aksi=hapus&id=<?= $s['id'] ?>" class="btn btn-outline-danger" 
                                       onclick="return confirm('Yakin ingin menghapus supplier <?= htmlspecialchars(addslashes($s['nama'])) ?>?')" title="Hapus">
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

