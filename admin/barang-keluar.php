<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdminLogin();
$db     = getDB();
$sukses = $error = '';
$csrf   = generateCSRF();

// ---- Simpan Pengeluaran Manual ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_keluar_manual'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid. Silakan refresh halaman.';
    } else {
        $produkId   = (int)($_POST['produk_id'] ?? 0);
        $jumlah     = (int)($_POST['jumlah'] ?? 0);
        $alasan     = trim($_POST['alasan'] ?? 'rusak');
        $keterangan = trim($_POST['keterangan'] ?? '');

        $allowedAlasan = ['rusak', 'hilang', 'sampel', 'kadaluarsa', 'lainnya'];
        if (!in_array($alasan, $allowedAlasan, true)) {
            $alasan = 'lainnya';
        }

        if (!$produkId || $jumlah <= 0) {
            $error = 'Pilih produk dan masukkan jumlah barang yang valid (> 0).';
        } else {
            try {
                $db->beginTransaction();

                // Lock row produk untuk membaca stok terupdate
                $stmtCek = $db->prepare('SELECT id, nama, stok, satuan FROM produk WHERE id = ? FOR UPDATE');
                $stmtCek->execute([$produkId]);
                $produk = $stmtCek->fetch();

                if (!$produk) {
                    throw new Exception('Produk tidak ditemukan.');
                }

                $stokLama = (int)$produk['stok'];
                if ($stokLama < $jumlah) {
                    throw new Exception('Stok tidak mencukupi! Stok saat ini: ' . $stokLama . ' ' . $produk['satuan'] . ', sedangkan pengeluaran yang diinput: ' . $jumlah . ' ' . $produk['satuan'] . '.');
                }

                $stokBaru = $stokLama - $jumlah;

                // Update stok produk
                $updProduk = $db->prepare(
                    'UPDATE produk 
                     SET stok = ?, status = IF(? <= 0, "habis", status) 
                     WHERE id = ?'
                );
                $updProduk->execute([$stokBaru, $stokBaru, $produkId]);

                // Format keterangan & referensi
                $labelAlasan = match($alasan) {
                    'rusak'      => 'Barang Rusak / Cacat',
                    'hilang'     => 'Hilang / Selisih Fisik Gudang',
                    'sampel'     => 'Sampel Proyek / Display Toko',
                    'kadaluarsa' => 'Kadaluarsa / Rusak Cuaca',
                    default      => 'Lainnya',
                };
                $ketLengkap = 'Pengeluaran Manual: [' . $labelAlasan . '] ' . ($keterangan ? '— ' . $keterangan : '');
                $referensi  = 'MANUAL-' . date('Ymd-His');
                $adminId    = $_SESSION['admin_id'] ?? null;

                // Catat ke log_stok
                $insLog = $db->prepare(
                    'INSERT INTO log_stok (produk_id, tipe, jumlah, stok_sebelum, stok_sesudah, keterangan, referensi, admin_id) 
                     VALUES (?, "keluar", ?, ?, ?, ?, ?, ?)'
                );
                $insLog->execute([$produkId, $jumlah, $stokLama, $stokBaru, $ketLengkap, $referensi, $adminId]);

                $db->commit();
                $sukses = 'Pengeluaran material "' . bersihkan($produk['nama']) . '" sebanyak ' . $jumlah . ' ' . bersihkan($produk['satuan']) . ' berhasil dicatat.';
            } catch (Exception $e) {
                $db->rollBack();
                $error = $e->getMessage();
            }
        }
    }
}

// ---- Ambil Daftar Produk Aktif untuk Form Manual ----
$produkList = $db->query(
    'SELECT id, nama, sku, satuan, stok, harga FROM produk WHERE status != "nonaktif" ORDER BY nama ASC'
)->fetchAll();

// Filter Tanggal
$dari   = trim($_GET['dari'] ?? date('Y-m-d', strtotime('-30 days')));
$sampai = trim($_GET['sampai'] ?? date('Y-m-d'));
$q      = trim($_GET['q'] ?? '');

// ---- BAGIAN A: RIWAYAT KELUAR AKIBAT PENJUALAN PESANAN ----
$sqlJual = 'SELECT dp.id, dp.pesanan_id, dp.nama_produk, dp.jumlah, dp.harga, dp.subtotal,
                   p.kode_pesanan, p.status_pesanan, p.status_bayar, p.created_at,
                   pr.sku, pr.satuan
            FROM detail_pesanan dp
            JOIN pesanan p ON p.id = dp.pesanan_id
            LEFT JOIN produk pr ON pr.id = dp.produk_id
            WHERE DATE(p.created_at) BETWEEN ? AND ?';
$paramsJual = [$dari, $sampai];

if ($q !== '') {
    $sqlJual .= ' AND (dp.nama_produk LIKE ? OR p.kode_pesanan LIKE ? OR pr.sku LIKE ?)';
    $paramsJual[] = "%$q%";
    $paramsJual[] = "%$q%";
    $paramsJual[] = "%$q%";
}
$sqlJual .= ' ORDER BY p.created_at DESC';

$stmtJual = $db->prepare($sqlJual);
$stmtJual->execute($paramsJual);
$riwayatPenjualan = $stmtJual->fetchAll();

// ---- BAGIAN B: RIWAYAT PENGELUARAN MANUAL (LOG STOK) ----
$sqlManual = 'SELECT ls.*, pr.nama AS produk_nama, pr.sku, pr.satuan, a.nama AS admin_nama
              FROM log_stok ls
              JOIN produk pr ON pr.id = ls.produk_id
              LEFT JOIN admin a ON a.id = ls.admin_id
              WHERE ls.tipe = "keluar"
                AND ls.keterangan NOT LIKE "Pesanan:%"
                AND DATE(ls.created_at) BETWEEN ? AND ?';
$paramsManual = [$dari, $sampai];

if ($q !== '') {
    $sqlManual .= ' AND (pr.nama LIKE ? OR pr.sku LIKE ? OR ls.keterangan LIKE ?)';
    $paramsManual[] = "%$q%";
    $paramsManual[] = "%$q%";
    $paramsManual[] = "%$q%";
}
$sqlManual .= ' ORDER BY ls.created_at DESC';

$stmtManual = $db->prepare($sqlManual);
$stmtManual->execute($paramsManual);
$riwayatManual = $stmtManual->fetchAll();

// Total akumulasi
$totalItemTerjual = 0;
foreach ($riwayatPenjualan as $rj) {
    $totalItemTerjual += (int)$rj['jumlah'];
}
$totalItemManual = 0;
foreach ($riwayatManual as $rm) {
    $totalItemManual += (int)$rm['jumlah'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Barang Keluar — Admin <?= APP_NAME ?></title>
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
            <h4 class="fw-800 mb-0"><i class="fas fa-arrow-circle-up me-2 text-warning"></i>Manajemen Barang Keluar</h4>
            <small class="text-muted">Monitoring pengeluaran produk dari penjualan pesanan dan pengeluaran manual (rusak / sampel)</small>
        </div>
        <a href="#formManualCard" class="btn btn-warning">
            <i class="fas fa-plus me-1"></i>Input Pengeluaran Manual
        </a>
    </div>

    <?php if ($sukses): ?><div class="alert alert-success alert-dismissible fade show"><i class="fas fa-check-circle me-2"></i><?= bersihkan($sukses) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif ?>
    <?php if ($error):  ?><div class="alert alert-danger alert-dismissible fade show"><i class="fas fa-exclamation-circle me-2"></i><?= bersihkan($error)  ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif ?>

    <!-- Summary Box -->
    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="bg-white p-3 rounded-lg shadow-sm border-start border-4 border-primary">
                <div class="text-muted small">Total Pengeluaran Penjualan (Pesanan)</div>
                <div class="fs-4 fw-800 text-primary"><?= number_format($totalItemTerjual, 0, ',', '.') ?> <span class="fs-6 fw-normal text-muted">unit material</span></div>
                <small class="text-muted">Dari <?= count($riwayatPenjualan) ?> baris transaksi penjualan</small>
            </div>
        </div>
        <div class="col-md-6">
            <div class="bg-white p-3 rounded-lg shadow-sm border-start border-4 border-danger">
                <div class="text-muted small">Total Pengeluaran Non-Penjualan (Manual)</div>
                <div class="fs-4 fw-800 text-danger"><?= number_format($totalItemManual, 0, ',', '.') ?> <span class="fs-6 fw-normal text-muted">unit material</span></div>
                <small class="text-muted">Rusak, hilang, sampel, dan selisih gudang</small>
            </div>
        </div>
    </div>

    <!-- Filter Global Tanggal & Pencarian -->
    <div class="bg-white rounded-lg shadow-sm p-3 mb-4">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small fw-600 mb-1">Cari Nama Material / SKU / Kode Pesanan</label>
                <input type="text" name="q" class="form-control form-control-sm" placeholder="Contoh: Semen, INV-2026..." value="<?= bersihkan($q) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-600 mb-1">Tanggal Dari</label>
                <input type="date" name="dari" class="form-control form-control-sm" value="<?= bersihkan($dari) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-600 mb-1">Tanggal Sampai</label>
                <input type="date" name="sampai" class="form-control form-control-sm" value="<?= bersihkan($sampai) ?>">
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-warning btn-sm flex-grow-1"><i class="fas fa-filter me-1"></i>Filter</button>
                <a href="barang-keluar.php" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </div>

    <!-- Nav Tabs untuk Bagian A dan Bagian B -->
    <ul class="nav nav-pills mb-3" id="pills-tab" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active fw-600" id="tab-jual-btn" data-bs-toggle="pill" data-bs-target="#tab-jual" type="button" role="tab">
                <i class="fas fa-shopping-cart me-2"></i>(A) Keluar Karena Penjualan (<?= count($riwayatPenjualan) ?>)
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link fw-600" id="tab-manual-btn" data-bs-toggle="pill" data-bs-target="#tab-manual" type="button" role="tab">
                <i class="fas fa-dolly-flatbed me-2"></i>(B) Pengeluaran Manual & Riwayat (<?= count($riwayatManual) ?>)
            </button>
        </li>
    </ul>

    <div class="tab-content" id="pills-tabContent">
        <!-- TAB A: RIWAYAT PENJUALAN PESANAN (READ-ONLY) -->
        <div class="tab-pane fade show active" id="tab-jual" role="tabpanel">
            <div class="bg-white rounded-lg shadow-sm p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-700 mb-0">Riwayat Barang Keluar Akibat Pesanan Pelanggan</h5>
                    <span class="badge bg-light text-dark border">Otomatis dicatat oleh sistem checkout</span>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th width="40">#</th>
                                <th>Waktu Pesanan</th>
                                <th>Kode Pesanan</th>
                                <th>Item Material</th>
                                <th>SKU</th>
                                <th class="text-center">Jumlah Keluar</th>
                                <th class="text-end">Harga Satuan</th>
                                <th class="text-end">Subtotal</th>
                                <th class="text-center">Status Pesanan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($riwayatPenjualan)): ?>
                                <tr><td colspan="9" class="text-center py-4 text-muted">Tidak ada catatan barang keluar dari penjualan pada rentang tanggal ini.</td></tr>
                            <?php else: ?>
                                <?php foreach ($riwayatPenjualan as $i => $rj): ?>
                                <tr>
                                    <td><?= $i + 1 ?></td>
                                    <td>
                                        <div><?= date('d M Y', strtotime($rj['created_at'])) ?></div>
                                        <small class="text-muted"><?= date('H:i', strtotime($rj['created_at'])) ?> WIB</small>
                                    </td>
                                    <td>
                                        <a href="pesanan.php?detail=<?= $rj['pesanan_id'] ?>" class="fw-700 font-monospace text-decoration-none">
                                            <?= bersihkan($rj['kode_pesanan']) ?>
                                        </a>
                                    </td>
                                    <td class="fw-600"><?= bersihkan($rj['nama_produk']) ?></td>
                                    <td><code><?= bersihkan($rj['sku'] ?? '-') ?></code></td>
                                    <td class="text-center fw-700 text-danger">-<?= $rj['jumlah'] ?> <?= bersihkan($rj['satuan'] ?? 'unit') ?></td>
                                    <td class="text-end"><?= formatRupiah($rj['harga']) ?></td>
                                    <td class="text-end fw-600"><?= formatRupiah($rj['subtotal']) ?></td>
                                    <td class="text-center">
                                        <span class="badge bg-secondary"><?= ucfirst($rj['status_pesanan']) ?></span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- TAB B: PENGELUARAN MANUAL -->
        <div class="tab-pane fade" id="tab-manual" role="tabpanel">
            <!-- Form Input Manual -->
            <div class="bg-white rounded-lg shadow-sm p-4 mb-4" id="formManualCard">
                <h5 class="fw-700 mb-3"><i class="fas fa-edit me-2 text-warning"></i>Form Pengeluaran Material Manual</h5>
                <form method="POST">
                    <input type="hidden" name="simpan_keluar_manual" value="1">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">

                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label fw-600">Pilih Material *</label>
                            <select name="produk_id" id="produkKeluarSelect" class="form-select" required onchange="cekStokProduk(this)">
                                <option value="">-- Pilih Material / Produk --</option>
                                <?php foreach ($produkList as $pr): ?>
                                    <option value="<?= $pr['id'] ?>" data-stok="<?= $pr['stok'] ?>" data-satuan="<?= bersihkan($pr['satuan']) ?>">
                                        <?= bersihkan($pr['nama']) ?> (Stok: <?= $pr['stok'] ?> <?= bersihkan($pr['satuan']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <div id="infoStokTersedia" class="small text-muted mt-1">Pilih produk untuk melihat sisa stok.</div>
                        </div>

                        <div class="col-md-3">
                            <label class="form-label fw-600">Alasan Pengeluaran *</label>
                            <select name="alasan" class="form-select" required>
                                <option value="rusak">Barang Rusak / Cacat</option>
                                <option value="hilang">Hilang / Selisih Gudang</option>
                                <option value="sampel">Sampel Proyek / Display</option>
                                <option value="kadaluarsa">Kadaluarsa / Rusak Cuaca</option>
                                <option value="lainnya">Lainnya</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-600">Jumlah Keluar *</label>
                            <div class="input-group">
                                <input type="number" name="jumlah" id="inputJumlahKeluar" class="form-control" min="1" value="1" required>
                                <span class="input-group-text" id="labelSatuan">Unit</span>
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-600">Keterangan Tambahan / Detail Berita Acara</label>
                            <input type="text" name="keterangan" class="form-control" placeholder="Contoh: Semen robek terkena air hujan / Display papan kayu di depan toko">
                        </div>

                        <div class="col-12 mt-3">
                            <button type="submit" class="btn btn-warning px-4">
                                <i class="fas fa-save me-1"></i>Proses Pengeluaran Material
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Tabel Riwayat Pengeluaran Manual -->
            <div class="bg-white rounded-lg shadow-sm p-4">
                <h5 class="fw-700 mb-3">Riwayat Pengeluaran Manual & Penyesuaian Gudang</h5>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th width="40">#</th>
                                <th>Waktu</th>
                                <th>Material</th>
                                <th>SKU</th>
                                <th class="text-center">Jumlah Keluar</th>
                                <th>Stok Sebelum</th>
                                <th>Stok Sesudah</th>
                                <th>Keterangan / Alasan</th>
                                <th>Admin Petugas</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($riwayatManual)): ?>
                                <tr><td colspan="9" class="text-center py-4 text-muted">Belum ada riwayat pengeluaran manual pada periode ini.</td></tr>
                            <?php else: ?>
                                <?php foreach ($riwayatManual as $i => $rm): ?>
                                <tr>
                                    <td><?= $i + 1 ?></td>
                                    <td>
                                        <div><?= date('d M Y', strtotime($rm['created_at'])) ?></div>
                                        <small class="text-muted"><?= date('H:i', strtotime($rm['created_at'])) ?> WIB</small>
                                    </td>
                                    <td class="fw-600"><?= bersihkan($rm['produk_nama']) ?></td>
                                    <td><code><?= bersihkan($rm['sku']) ?></code></td>
                                    <td class="text-center fw-700 text-danger">-<?= $rm['jumlah'] ?> <?= bersihkan($rm['satuan']) ?></td>
                                    <td><?= $rm['stok_sebelum'] ?></td>
                                    <td class="fw-600"><?= $rm['stok_sesudah'] ?></td>
                                    <td>
                                        <div class="small"><?= bersihkan($rm['keterangan']) ?></div>
                                        <?php if ($rm['referensi']): ?>
                                            <small class="text-muted font-monospace"><?= bersihkan($rm['referensi']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="badge bg-light text-dark border"><?= bersihkan($rm['admin_nama'] ?? 'Admin') ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function cekStokProduk(select) {
    const opt = select.options[select.selectedIndex];
    const info = document.getElementById('infoStokTersedia');
    const labelSatuan = document.getElementById('labelSatuan');
    const inputJumlah = document.getElementById('inputJumlahKeluar');

    if (opt && opt.value) {
        const stok = parseInt(opt.dataset.stok) || 0;
        const satuan = opt.dataset.satuan || 'Unit';
        labelSatuan.innerText = satuan;
        inputJumlah.max = stok;
        info.innerHTML = `<span class="fw-600 text-primary">Stok gudang tersedia: ${stok} ${satuan}</span>`;
    } else {
        labelSatuan.innerText = 'Unit';
        inputJumlah.removeAttribute('max');
        info.innerText = 'Pilih produk untuk melihat sisa stok.';
    }
}
</script>
</body>
</html>

