<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdminLogin();
$db     = getDB();
$aksi   = $_GET['aksi'] ?? 'list';
$poId   = (int)($_GET['id'] ?? 0);
$sukses = $error = '';
$csrf   = generateCSRF();

// ---- Update Status PO ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid. Silakan refresh halaman.';
    } else {
        $idStatus  = (int)($_POST['po_id'] ?? 0);
        $newStatus = trim($_POST['status'] ?? '');
        $allowed   = ['draft', 'dipesan', 'diterima', 'dibatalkan'];

        if ($idStatus && in_array($newStatus, $allowed, true)) {
            // Ambil status saat ini
            $sCek = $db->prepare('SELECT status, kode_po FROM pembelian WHERE id = ?');
            $sCek->execute([$idStatus]);
            $currPo = $sCek->fetch();

            if (!$currPo) {
                $error = 'Data pembelian (PO) tidak ditemukan.';
            } elseif ($currPo['status'] === 'diterima') {
                $error = 'PO yang sudah berstatus "diterima" tidak dapat diubah kembali karena stok sudah masuk.';
            } else {
                if ($newStatus === 'diterima') {
                    // Update ke 'diterima'. Trigger trg_stok_masuk_pembelian akan otomatis
                    // menambah stok produk dan mencatat ke log_stok.
                    $upd = $db->prepare('UPDATE pembelian SET status = "diterima", tanggal_terima = CURDATE() WHERE id = ?');
                    $upd->execute([$idStatus]);
                    $sukses = 'PO ' . bersihkan($currPo['kode_po']) . ' berhasil diterima. Stok produk otomatis bertambah dan tercatat di Log Stok!';
                } else {
                    $upd = $db->prepare('UPDATE pembelian SET status = ? WHERE id = ?');
                    $upd->execute([$newStatus, $idStatus]);
                    $sukses = 'Status PO berhasil diperbarui menjadi: ' . ucfirst($newStatus);
                }
            }
        }
    }
    if ($poId) {
        $aksi = 'detail';
    } else {
        $aksi = 'list';
    }
}

// ---- Hapus PO ----
if ($aksi === 'hapus' && $poId) {
    $sCek = $db->prepare('SELECT status, kode_po FROM pembelian WHERE id = ?');
    $sCek->execute([$poId]);
    $poHapus = $sCek->fetch();

    if (!$poHapus) {
        $error = 'PO tidak ditemukan.';
    } elseif ($poHapus['status'] === 'diterima') {
        $error = 'PO berstatus "diterima" tidak boleh dihapus karena stok telah disesuaikan.';
    } else {
        try {
            $db->beginTransaction();
            $db->prepare('DELETE FROM detail_pembelian WHERE pembelian_id = ?')->execute([$poId]);
            $db->prepare('DELETE FROM pembelian WHERE id = ?')->execute([$poId]);
            $db->commit();
            $sukses = 'PO ' . bersihkan($poHapus['kode_po']) . ' berhasil dihapus.';
        } catch (Exception $e) {
            $db->rollBack();
            $error = 'Gagal menghapus PO: ' . $e->getMessage();
        }
    }
    $aksi = 'list';
}

// ---- Simpan PO Baru ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_po'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid. Silakan refresh halaman.';
    } else {
        $supplierId   = (int)($_POST['supplier_id'] ?? 0);
        $tanggalPesan = trim($_POST['tanggal_pesan'] ?? date('Y-m-d'));
        $catatan      = trim($_POST['catatan'] ?? '');
        $items        = $_POST['items'] ?? [];

        if (!$supplierId) {
            $error = 'Pilih supplier terlebih dahulu.';
        } elseif (empty($items) || !is_array($items)) {
            $error = 'Masukkan minimal satu item produk.';
        } else {
            // Validasi & hitung total
            $validItems = [];
            $totalPO    = 0;
            foreach ($items as $item) {
                $pid   = (int)($item['produk_id'] ?? 0);
                $qty   = (int)($item['jumlah'] ?? 0);
                $harga = (float)($item['harga_beli'] ?? 0);

                if ($pid > 0 && $qty > 0 && $harga >= 0) {
                    $subtotal = $qty * $harga;
                    $totalPO += $subtotal;
                    $validItems[] = [
                        'produk_id'  => $pid,
                        'jumlah'     => $qty,
                        'harga_beli' => $harga,
                        'subtotal'   => $subtotal,
                    ];
                }
            }

            if (empty($validItems)) {
                $error = 'Item produk tidak valid. Pastikan memilih produk dan mengisi jumlah > 0.';
            } else {
                try {
                    $db->beginTransaction();

                    // Generate kode PO: PO-YYYYMMDD-XXXX
                    $tglStr = date('Ymd', strtotime($tanggalPesan));
                    $sCount = $db->prepare('SELECT COUNT(*) FROM pembelian WHERE DATE(created_at) = CURDATE()');
                    $sCount->execute();
                    $urutan = ((int)$sCount->fetchColumn()) + 1;
                    $kodePo = sprintf('PO-%s-%04d', $tglStr, $urutan);

                    // Insert pembelian (status awal: draft)
                    $insPo = $db->prepare(
                        'INSERT INTO pembelian (kode_po, supplier_id, admin_id, total, status, catatan, tanggal_pesan) 
                         VALUES (?, ?, ?, ?, "draft", ?, ?)'
                    );
                    $adminId = $_SESSION['admin_id'] ?? 1;
                    $insPo->execute([$kodePo, $supplierId, $adminId, $totalPO, $catatan, $tanggalPesan]);
                    $newPoId = (int)$db->lastInsertId();

                    // Insert detail_pembelian
                    $insDet = $db->prepare(
                        'INSERT INTO detail_pembelian (pembelian_id, produk_id, jumlah, harga_beli, subtotal) 
                         VALUES (?, ?, ?, ?, ?)'
                    );
                    foreach ($validItems as $it) {
                        $insDet->execute([$newPoId, $it['produk_id'], $it['jumlah'], $it['harga_beli'], $it['subtotal']]);
                    }

                    $db->commit();
                    $sukses = 'PO ' . $kodePo . ' berhasil dibuat dengan status Draft.';
                    $poId = $newPoId;
                    $aksi = 'detail';
                } catch (Exception $e) {
                    $db->rollBack();
                    $error = 'Gagal menyimpan PO: ' . $e->getMessage();
                }
            }
        }
    }
}

// ---- Data Detail PO ----
$poDetail = null;
$poItems  = [];
if ($aksi === 'detail' && $poId) {
    $s = $db->prepare(
        'SELECT p.*, s.nama AS supplier_nama, s.kontak_nama, s.telepon AS supplier_telepon, s.alamat AS supplier_alamat, s.kota AS supplier_kota, a.nama AS admin_nama
         FROM pembelian p
         LEFT JOIN supplier s ON s.id = p.supplier_id
         LEFT JOIN admin a ON a.id = p.admin_id
         WHERE p.id = ?'
    );
    $s->execute([$poId]);
    $poDetail = $s->fetch();

    if ($poDetail) {
        $si = $db->prepare(
            'SELECT dp.*, pr.nama AS produk_nama, pr.sku, pr.satuan, pr.stok AS stok_saat_ini
             FROM detail_pembelian dp
             JOIN produk pr ON pr.id = dp.produk_id
             WHERE dp.pembelian_id = ?
             ORDER BY dp.id ASC'
        );
        $si->execute([$poId]);
        $poItems = $si->fetchAll();
    } else {
        $aksi = 'list';
    }
}

// ---- Form Tambah: Ambil Supplier Aktif & Produk Aktif ----
$suppliersAktif = [];
$produkAktif    = [];
if ($aksi === 'tambah') {
    $suppliersAktif = $db->query('SELECT id, nama, kontak_nama, kota FROM supplier WHERE aktif = 1 ORDER BY nama ASC')->fetchAll();
    $produkAktif    = $db->query('SELECT id, nama, sku, satuan, stok, harga FROM produk WHERE status = "aktif" ORDER BY nama ASC')->fetchAll();
}

// ---- Filter & Daftar PO ----
$fStatus = trim($_GET['status'] ?? '');
$fSup    = (int)($_GET['supplier_id'] ?? 0);
$q       = trim($_GET['q'] ?? '');

$sql = 'SELECT p.*, s.nama AS supplier_nama, a.nama AS admin_nama,
        (SELECT COUNT(*) FROM detail_pembelian dp WHERE dp.pembelian_id = p.id) AS total_item
        FROM pembelian p
        LEFT JOIN supplier s ON s.id = p.supplier_id
        LEFT JOIN admin a ON a.id = p.admin_id
        WHERE 1=1';
$params = [];

if ($fStatus !== '' && in_array($fStatus, ['draft','dipesan','diterima','dibatalkan'])) {
    $sql .= ' AND p.status = ?';
    $params[] = $fStatus;
}
if ($fSup > 0) {
    $sql .= ' AND p.supplier_id = ?';
    $params[] = $fSup;
}
if ($q !== '') {
    $sql .= ' AND (p.kode_po LIKE ? OR s.nama LIKE ?)';
    $params[] = "%$q%";
    $params[] = "%$q%";
}
$sql .= ' ORDER BY p.id DESC';

$stmt = $db->prepare($sql);
$stmt->execute($params);
$poList = $stmt->fetchAll();

// List supplier untuk filter
$filterSuppliers = $db->query('SELECT id, nama FROM supplier ORDER BY nama ASC')->fetchAll();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barang Masuk (PO) — Admin <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <style>
        @media print {
            .no-print, nav, .admin-sidebar, .sidebar, .btn, form { display: none !important; }
            .admin-content { margin-left: 0 !important; padding: 0 !important; width: 100% !important; }
            body { font-size: 12pt; background: #fff !important; color: #000 !important; }
            .card, .bg-white { border: none !important; box-shadow: none !important; }
        }
    </style>
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<div class="admin-content">

    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2 no-print">
        <div>
            <h4 class="fw-800 mb-0"><i class="fas fa-arrow-circle-down me-2 text-warning"></i>Barang Masuk & Purchase Order (PO)</h4>
            <small class="text-muted">Pengadaan material dari supplier dan penambahan stok gudang otomatis</small>
        </div>
        <?php if ($aksi === 'list'): ?>
        <a href="barang-masuk.php?aksi=tambah" class="btn btn-warning">
            <i class="fas fa-plus me-2"></i>Buat PO Baru
        </a>
        <?php else: ?>
        <a href="barang-masuk.php" class="btn btn-outline-secondary">
            <i class="fas fa-arrow-left me-2"></i>Kembali ke Daftar PO
        </a>
        <?php endif; ?>
    </div>

    <?php if ($sukses): ?><div class="alert alert-success alert-dismissible fade show no-print"><i class="fas fa-check-circle me-2"></i><?= bersihkan($sukses) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif ?>
    <?php if ($error):  ?><div class="alert alert-danger alert-dismissible fade show no-print"><i class="fas fa-exclamation-circle me-2"></i><?= bersihkan($error)  ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif ?>

    <!-- ====== DETAIL / INVOICE PO ====== -->
    <?php if ($aksi === 'detail' && $poDetail): ?>
    <div class="bg-white rounded-lg shadow-sm p-4 mb-4">
        <!-- Header PO Print -->
        <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-4">
            <div>
                <h4 class="fw-800 text-warning mb-1"><?= APP_NAME ?></h4>
                <p class="text-muted small mb-0">Toko Bahan Bangunan & Alat Konstruksi<br>Telepon: <?= APP_PHONE ?> | Email: tb.agungjaya@gmail.com</p>
            </div>
            <div class="text-end">
                <h4 class="fw-800 mb-1">PURCHASE ORDER</h4>
                <div class="font-monospace fw-700 text-primary fs-5"><?= bersihkan($poDetail['kode_po']) ?></div>
                <div class="small text-muted">Tanggal: <?= date('d M Y', strtotime($poDetail['tanggal_pesan'])) ?></div>
                <?php
                    $badgeCls = match($poDetail['status']) {
                        'draft'      => 'bg-secondary',
                        'dipesan'    => 'bg-warning text-dark',
                        'diterima'   => 'bg-success',
                        'dibatalkan' => 'bg-danger',
                        default      => 'bg-info text-dark',
                    };
                ?>
                <span class="badge <?= $badgeCls ?> mt-1 fs-6"><?= strtoupper($poDetail['status']) ?></span>
            </div>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card bg-light border-0 h-100">
                    <div class="card-body">
                        <h6 class="fw-700 text-muted small text-uppercase mb-2"><i class="fas fa-truck me-1"></i>Supplier</h6>
                        <div class="fw-700 fs-6"><?= bersihkan($poDetail['supplier_nama'] ?? '-') ?></div>
                        <div class="small text-muted"><?= bersihkan($poDetail['supplier_alamat'] ?? '') ?></div>
                        <div class="small text-muted"><?= bersihkan($poDetail['supplier_kota'] ?? '') ?></div>
                        <div class="small text-muted mt-1"><i class="fas fa-phone fa-xs me-1"></i><?= bersihkan($poDetail['supplier_telepon'] ?? '-') ?> (PIC: <?= bersihkan($poDetail['kontak_nama'] ?? '-') ?>)</div>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="card bg-light border-0 h-100">
                    <div class="card-body">
                        <h6 class="fw-700 text-muted small text-uppercase mb-2"><i class="fas fa-info-circle me-1"></i>Informasi PO</h6>
                        <table class="table table-sm table-borderless mb-0 small">
                            <tr><td class="text-muted" width="130">Dibuat Oleh</td><td>: <?= bersihkan($poDetail['admin_nama'] ?? 'Admin') ?></td></tr>
                            <tr><td class="text-muted">Tgl Dipesan</td><td>: <?= date('d M Y', strtotime($poDetail['tanggal_pesan'])) ?></td></tr>
                            <tr><td class="text-muted">Tgl Diterima</td><td>: <?= $poDetail['tanggal_terima'] ? date('d M Y', strtotime($poDetail['tanggal_terima'])) : '<span class="text-muted italic">Belum diterima</span>' ?></td></tr>
                            <tr><td class="text-muted">Catatan</td><td>: <?= bersihkan($poDetail['catatan'] ?? '-') ?></td></tr>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tabel Item PO -->
        <div class="table-responsive mb-4">
            <table class="table table-bordered align-middle">
                <thead class="table-light">
                    <tr>
                        <th width="40">#</th>
                        <th>Item Material</th>
                        <th>SKU</th>
                        <th class="text-center" width="120">Jumlah</th>
                        <th class="text-end" width="160">Harga Beli</th>
                        <th class="text-end" width="180">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($poItems as $idx => $it): ?>
                    <tr>
                        <td><?= $idx + 1 ?></td>
                        <td>
                            <div class="fw-600"><?= bersihkan($it['produk_nama']) ?></div>
                            <small class="text-muted">Stok saat ini di gudang: <?= $it['stok_saat_ini'] ?> <?= bersihkan($it['satuan']) ?></small>
                        </td>
                        <td><code><?= bersihkan($it['sku']) ?></code></td>
                        <td class="text-center fw-600"><?= $it['jumlah'] ?> <?= bersihkan($it['satuan']) ?></td>
                        <td class="text-end"><?= formatRupiah($it['harga_beli']) ?></td>
                        <td class="text-end fw-700 text-success"><?= formatRupiah($it['subtotal']) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="5" class="text-end fs-6">TOTAL PEMBELIAN:</th>
                        <th class="text-end fs-5 fw-800 text-primary"><?= formatRupiah($poDetail['total']) ?></th>
                    </tr>
                </tfoot>
            </table>
        </div>

        <!-- Alur Status & Tombol Aksi (Hanya di layar, sembunyikan saat print) -->
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-3 border-top no-print">
            <div class="d-flex gap-2 flex-wrap">
                <button type="button" class="btn btn-outline-dark" onclick="window.print()">
                    <i class="fas fa-print me-1"></i>Cetak PO
                </button>

                <!-- Form Ubah Status -->
                <?php if ($poDetail['status'] === 'draft'): ?>
                <form method="POST" class="d-inline">
                    <input type="hidden" name="update_status" value="1">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="po_id" value="<?= $poDetail['id'] ?>">
                    <input type="hidden" name="status" value="dipesan">
                    <button type="submit" class="btn btn-warning" onclick="return confirm('Kirim/Pesan PO ini ke supplier?')">
                        <i class="fas fa-paper-plane me-1"></i>Tandai Dipesan
                    </button>
                </form>
                <?php endif; ?>

                <?php if ($poDetail['status'] === 'dipesan'): ?>
                <form method="POST" class="d-inline">
                    <input type="hidden" name="update_status" value="1">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="po_id" value="<?= $poDetail['id'] ?>">
                    <input type="hidden" name="status" value="diterima">
                    <button type="submit" class="btn btn-success" onclick="return confirm('Apakah barang dari supplier sudah sampai dan sesuai? Tindakan ini akan otomatis menambah stok produk di sistem!')">
                        <i class="fas fa-check-double me-1"></i>Terima Barang (Masuk Stok)
                    </button>
                </form>
                <?php endif; ?>

                <?php if (in_array($poDetail['status'], ['draft', 'dipesan'])): ?>
                <form method="POST" class="d-inline">
                    <input type="hidden" name="update_status" value="1">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="po_id" value="<?= $poDetail['id'] ?>">
                    <input type="hidden" name="status" value="dibatalkan">
                    <button type="submit" class="btn btn-outline-danger" onclick="return confirm('Batalkan PO ini?')">
                        <i class="fas fa-times me-1"></i>Batalkan PO
                    </button>
                </form>
                <?php endif; ?>
            </div>

            <?php if (in_array($poDetail['status'], ['draft', 'dibatalkan'])): ?>
            <a href="barang-masuk.php?aksi=hapus&id=<?= $poDetail['id'] ?>" class="btn btn-danger" onclick="return confirm('Hapus permanen PO ini?')">
                <i class="fas fa-trash me-1"></i>Hapus PO
            </a>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- ====== FORM BUAT PO BARU ====== -->
    <?php if ($aksi === 'tambah'): ?>
    <div class="bg-white rounded-lg shadow-sm p-4 mb-4">
        <h5 class="fw-700 mb-3"><i class="fas fa-file-invoice me-2 text-warning"></i>Buat Purchase Order (PO) Baru</h5>
        <form method="POST" id="formPO">
            <input type="hidden" name="simpan_po" value="1">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">

            <div class="row g-3 mb-4">
                <div class="col-md-5">
                    <label class="form-label fw-600">Pilih Supplier *</label>
                    <select name="supplier_id" id="supplierSelect" class="form-select" required>
                        <option value="">-- Pilih Supplier --</option>
                        <?php foreach ($suppliersAktif as $s): ?>
                            <option value="<?= $s['id'] ?>"><?= bersihkan($s['nama']) ?> (<?= bersihkan($s['kota'] ?? '-') ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-600">Tanggal Pesan *</label>
                    <input type="date" name="tanggal_pesan" class="form-control" value="<?= date('Y-m-d') ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-600">Catatan / Keterangan</label>
                    <input type="text" name="catatan" class="form-control" placeholder="Contoh: Pengiriman via armada truk supplier">
                </div>
            </div>

            <!-- Tabel Baris Produk Dinamis -->
            <h6 class="fw-700 mb-2">Item Pembelian Material</h6>
            <div class="table-responsive mb-3">
                <table class="table table-bordered align-middle" id="itemTable">
                    <thead class="table-light">
                        <tr>
                            <th width="45%">Produk Material *</th>
                            <th width="15%">Jumlah *</th>
                            <th width="20%">Harga Beli Satuan (Rp) *</th>
                            <th width="15%">Subtotal (Rp)</th>
                            <th width="5%" class="text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="itemRows">
                        <!-- Baris Pertama -->
                        <tr class="item-row">
                            <td>
                                <select name="items[0][produk_id]" class="form-select form-select-sm produk-select" required onchange="hitungRow(this)">
                                    <option value="">-- Pilih Produk --</option>
                                    <?php foreach ($produkAktif as $pr): ?>
                                        <option value="<?= $pr['id'] ?>" data-harga="<?= $pr['harga'] ?>" data-satuan="<?= bersihkan($pr['satuan']) ?>">
                                            <?= bersihkan($pr['nama']) ?> (Stok: <?= $pr['stok'] ?> <?= bersihkan($pr['satuan']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </td>
                            <td>
                                <input type="number" name="items[0][jumlah]" class="form-control form-control-sm qty-input" min="1" value="1" required oninput="hitungRow(this)">
                            </td>
                            <td>
                                <input type="number" name="items[0][harga_beli]" class="form-control form-control-sm harga-input" min="0" step="500" value="0" required oninput="hitungRow(this)">
                            </td>
                            <td>
                                <input type="text" class="form-control form-control-sm subtotal-input bg-light" readonly value="Rp 0">
                            </td>
                            <td class="text-center">
                                <button type="button" class="btn btn-sm btn-outline-danger" onclick="hapusRow(this)"><i class="fas fa-times"></i></button>
                            </td>
                        </tr>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="3" class="text-end fw-700 fs-6">Grand Total Pembelian:</td>
                            <td colspan="2"><span id="grandTotal" class="fw-800 text-success fs-6">Rp 0</span></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <div class="d-flex justify-content-between align-items-center">
                <button type="button" class="btn btn-outline-primary btn-sm" id="btnTambahBaris">
                    <i class="fas fa-plus me-1"></i>Tambah Baris Produk
                </button>
                <div>
                    <button type="submit" class="btn btn-warning px-4 me-2">
                        <i class="fas fa-save me-1"></i>Simpan PO (Draft)
                    </button>
                    <a href="barang-masuk.php" class="btn btn-outline-secondary">Batal</a>
                </div>
            </div>
        </form>
    </div>

    <script>
    let rowIdx = 1;
    const produkOptions = `
        <option value="">-- Pilih Produk --</option>
        <?php foreach ($produkAktif as $pr): ?>
            <option value="<?= $pr['id'] ?>" data-harga="<?= $pr['harga'] ?>" data-satuan="<?= bersihkan($pr['satuan']) ?>">
                <?= addslashes(bersihkan($pr['nama'])) ?> (Stok: <?= $pr['stok'] ?> <?= addslashes(bersihkan($pr['satuan'])) ?>)
            </option>
        <?php endforeach; ?>
    `;

    document.getElementById('btnTambahBaris').addEventListener('click', function() {
        const tbody = document.getElementById('itemRows');
        const tr = document.createElement('tr');
        tr.className = 'item-row';
        tr.innerHTML = `
            <td>
                <select name="items[${rowIdx}][produk_id]" class="form-select form-select-sm produk-select" required onchange="hitungRow(this)">
                    ${produkOptions}
                </select>
            </td>
            <td>
                <input type="number" name="items[${rowIdx}][jumlah]" class="form-control form-control-sm qty-input" min="1" value="1" required oninput="hitungRow(this)">
            </td>
            <td>
                <input type="number" name="items[${rowIdx}][harga_beli]" class="form-control form-control-sm harga-input" min="0" step="500" value="0" required oninput="hitungRow(this)">
            </td>
            <td>
                <input type="text" class="form-control form-control-sm subtotal-input bg-light" readonly value="Rp 0">
            </td>
            <td class="text-center">
                <button type="button" class="btn btn-sm btn-outline-danger" onclick="hapusRow(this)"><i class="fas fa-times"></i></button>
            </td>
        `;
        tbody.appendChild(tr);
        rowIdx++;
    });

    function hapusRow(btn) {
        const tbody = document.getElementById('itemRows');
        if (tbody.querySelectorAll('tr').length > 1) {
            btn.closest('tr').remove();
            hitungGrandTotal();
        } else {
            alert('Minimal harus ada satu baris produk.');
        }
    }

    function hitungRow(elem) {
        const tr = elem.closest('tr');
        const qty = parseFloat(tr.querySelector('.qty-input').value) || 0;
        const harga = parseFloat(tr.querySelector('.harga-input').value) || 0;
        const subtotal = qty * harga;
        tr.querySelector('.subtotal-input').value = 'Rp ' + subtotal.toLocaleString('id-ID');
        hitungGrandTotal();
    }

    function hitungGrandTotal() {
        let total = 0;
        document.querySelectorAll('.item-row').forEach(tr => {
            const qty = parseFloat(tr.querySelector('.qty-input').value) || 0;
            const harga = parseFloat(tr.querySelector('.harga-input').value) || 0;
            total += (qty * harga);
        });
        document.getElementById('grandTotal').innerText = 'Rp ' + total.toLocaleString('id-ID');
    }
    </script>
    <?php endif; ?>

    <!-- ====== DAFTAR PO (BARANG MASUK) ====== -->
    <?php if ($aksi === 'list'): ?>
    <div class="bg-white rounded-lg shadow-sm p-4">
        <!-- Filter Bar -->
        <div class="row g-2 mb-3 align-items-center">
            <div class="col-md-9">
                <form method="GET" class="d-flex gap-2 flex-wrap">
                    <input type="text" name="q" class="form-control form-control-sm" style="max-width: 220px;" placeholder="Cari Kode PO / Supplier..." value="<?= bersihkan($q) ?>">
                    <select name="status" class="form-select form-select-sm" style="max-width: 150px;">
                        <option value="">Semua Status</option>
                        <option value="draft" <?= $fStatus === 'draft' ? 'selected' : '' ?>>Draft</option>
                        <option value="dipesan" <?= $fStatus === 'dipesan' ? 'selected' : '' ?>>Dipesan</option>
                        <option value="diterima" <?= $fStatus === 'diterima' ? 'selected' : '' ?>>Diterima</option>
                        <option value="dibatalkan" <?= $fStatus === 'dibatalkan' ? 'selected' : '' ?>>Dibatalkan</option>
                    </select>
                    <select name="supplier_id" class="form-select form-select-sm" style="max-width: 180px;">
                        <option value="">Semua Supplier</option>
                        <?php foreach ($filterSuppliers as $fs): ?>
                            <option value="<?= $fs['id'] ?>" <?= $fSup === (int)$fs['id'] ? 'selected' : '' ?>><?= bersihkan($fs['nama']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-warning btn-sm px-3"><i class="fas fa-filter me-1"></i>Filter</button>
                    <?php if ($q !== '' || $fStatus !== '' || $fSup > 0): ?>
                        <a href="barang-masuk.php" class="btn btn-outline-secondary btn-sm">Reset</a>
                    <?php endif; ?>
                </form>
            </div>
            <div class="col-md-3 text-md-end text-muted small">
                Total: <?= count($poList) ?> PO tercatat
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th width="40">#</th>
                        <th>Kode PO</th>
                        <th>Tgl Pesan</th>
                        <th>Supplier</th>
                        <th class="text-center">Item</th>
                        <th class="text-end">Total Pembelian</th>
                        <th class="text-center">Status</th>
                        <th>Tgl Terima</th>
                        <th width="120" class="text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($poList)): ?>
                        <tr><td colspan="9" class="text-center py-4 text-muted">Belum ada data barang masuk (PO).</td></tr>
                    <?php else: ?>
                        <?php foreach ($poList as $i => $po): ?>
                        <tr>
                            <td><?= $i + 1 ?></td>
                            <td>
                                <a href="barang-masuk.php?aksi=detail&id=<?= $po['id'] ?>" class="fw-700 font-monospace text-decoration-none">
                                    <?= bersihkan($po['kode_po']) ?>
                                </a>
                                <div class="small text-muted">Admin: <?= bersihkan($po['admin_nama'] ?? 'Admin') ?></div>
                            </td>
                            <td><?= date('d M Y', strtotime($po['tanggal_pesan'])) ?></td>
                            <td class="fw-600"><?= bersihkan($po['supplier_nama'] ?? '-') ?></td>
                            <td class="text-center"><span class="badge bg-light text-dark border"><?= $po['total_item'] ?> produk</span></td>
                            <td class="text-end fw-700 text-primary"><?= formatRupiah($po['total']) ?></td>
                            <td class="text-center">
                                <?php
                                    $badge = match($po['status']) {
                                        'draft'      => 'bg-secondary',
                                        'dipesan'    => 'bg-warning text-dark',
                                        'diterima'   => 'bg-success',
                                        'dibatalkan' => 'bg-danger',
                                        default      => 'bg-info',
                                    };
                                ?>
                                <span class="badge <?= $badge ?>"><?= ucfirst($po['status']) ?></span>
                            </td>
                            <td><?= $po['tanggal_terima'] ? date('d M Y', strtotime($po['tanggal_terima'])) : '<span class="text-muted">-</span>' ?></td>
                            <td class="text-center">
                                <a href="barang-masuk.php?aksi=detail&id=<?= $po['id'] ?>" class="btn btn-sm btn-outline-primary" title="Lihat Detail & Proses">
                                    <i class="fas fa-eye me-1"></i>Detail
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

</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>

