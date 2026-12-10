<?php

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdminLogin();
$db = getDB();

$aksi     = $_GET['aksi']  ?? 'list';
$produkId = (int)($_GET['id'] ?? 0);
$error    = '';
$sukses   = '';
$csrf     = generateCSRF();

// ---- HAPUS ----
if ($aksi === 'hapus' && $produkId) {
    try {
        $db->prepare('DELETE FROM produk WHERE id = ?')->execute([$produkId]);
        $sukses = 'Produk berhasil dihapus.';
    } catch (Exception $e) { $error = 'Produk tidak bisa dihapus (terkait dengan pesanan).'; }
    $aksi = 'list';
}

// ---- SIMPAN (tambah / edit) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_produk'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid. Silakan refresh halaman.';
    } else {
    $data = [
        'kategori_id'  => (int)$_POST['kategori_id'],
        'nama'         => trim($_POST['nama']),
        'slug'         => buatSlug(trim($_POST['nama'])),
        'sku'          => strtoupper(trim($_POST['sku'])),
        'deskripsi'    => trim($_POST['deskripsi']),
        'spesifikasi'  => (function($raw) {
            $raw = trim($raw);
            if ($raw === '') return null;
            $decoded = json_decode($raw, true);
            if (json_last_error() === JSON_ERROR_NONE) return $raw;
            // Jika tidak valid JSON, abaikan (null) agar tidak trigger CHECK constraint
            return null;
        })(trim($_POST['spesifikasi'] ?? '')),
        'harga'        => (float)str_replace(['.',','], ['',''], $_POST['harga']),
        'harga_beli'   => isset($_POST['harga_beli']) && $_POST['harga_beli'] !== '' ? (float)str_replace(['.',','], ['',''], $_POST['harga_beli']) : 0,
        'harga_coret'  => $_POST['harga_coret'] ? (float)str_replace(['.',','], ['',''], $_POST['harga_coret']) : null,
        'stok'         => (int)$_POST['stok'],
        'satuan'       => trim($_POST['satuan']),
        'berat_kg'     => (float)$_POST['berat_kg'],
        'status'       => $_POST['status'],
        'ditampilkan'  => isset($_POST['ditampilkan']) ? 1 : 0,
    ];

    // ---- Validasi Regex (server-side) ----
    $errValidasi = validasiForm([
        ['nilai' => $data['nama'],    'pola' => REGEX_PRODUK,  'label' => 'Nama Produk'],
        ['nilai' => $data['sku'] ?? '', 'pola' => REGEX_SKU,  'label' => 'SKU',     'wajib' => false],
        ['nilai' => (string)$data['harga'], 'pola' => REGEX_ANGKA, 'label' => 'Harga'],
        ['nilai' => (string)$data['stok'],  'pola' => REGEX_ANGKA, 'label' => 'Stok'],
        ['nilai' => (string)$data['berat_kg'], 'pola' => REGEX_DESIMAL, 'label' => 'Berat', 'wajib' => false],
    ]);
    if (!empty($errValidasi)) {
        $error = implode(' ', $errValidasi);
    }

    // Upload gambar utama
    if (!empty($_FILES['gambar_utama']['name'])) {
        $path = uploadGambar($_FILES['gambar_utama'], 'produk');
        if ($path) $data['gambar_utama'] = $path;
        else $error = 'Gagal upload gambar. Cek format & ukuran file.';
    }

    if (!$error) {
        if ($produkId) {
            // Baca stok lama SEBELUM update (untuk log)
            $lama = $db->prepare('SELECT stok FROM produk WHERE id = ?');
            $lama->execute([$produkId]);
            $stokLama = (int)$lama->fetchColumn();

            // UPDATE
            $sets = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
            $vals = array_values($data);
            $vals[] = $produkId;
            $db->prepare("UPDATE produk SET $sets WHERE id = ?")->execute($vals);

            // Log stok jika berubah
            if ($stokLama !== $data['stok']) {
                $selisih = $data['stok'] - $stokLama;
                $db->prepare(
                    'INSERT INTO log_stok (produk_id,tipe,jumlah,stok_sebelum,stok_sesudah,keterangan,admin_id)
                     VALUES (?,?,?,?,?,?,?)'
                )->execute([
                    $produkId,
                    'koreksi',
                    $selisih,
                    $stokLama, $data['stok'],
                    'Koreksi stok oleh admin', $_SESSION['admin_id'] ?? null
                ]);
            }
            $sukses = 'Produk berhasil diperbarui.';
        } else {
            // INSERT
            $cols = implode(', ', array_keys($data));
            $phs  = implode(', ', array_fill(0, count($data), '?'));
            $db->prepare("INSERT INTO produk ($cols) VALUES ($phs)")->execute(array_values($data));
            $sukses = 'Produk baru berhasil ditambahkan.';
        }
        $aksi = 'list';
    }
    } // end else CSRF
}

// ---- Ambil data untuk form edit ----
$produkEdit = null;
if ($aksi === 'edit' && $produkId) {
    $s = $db->prepare('SELECT * FROM produk WHERE id = ?');
    $s->execute([$produkId]);
    $produkEdit = $s->fetch();
    if (!$produkEdit) { $aksi = 'list'; }
}

// ---- Daftar produk ----
$filterStatus = $_GET['filter'] ?? '';
$search       = trim($_GET['q'] ?? '');
$cond = 'WHERE 1';
$prm  = [];
if ($filterStatus) { $cond .= ' AND p.status = ?'; $prm[] = $filterStatus; }
if ($search)       { $cond .= ' AND (p.nama LIKE ? OR p.sku LIKE ?)'; $like = "%$search%"; $prm = array_merge($prm, [$like, $like]); }

$stmt = $db->prepare("SELECT p.*, k.nama AS kategori FROM produk p JOIN kategori k ON k.id = p.kategori_id $cond ORDER BY p.created_at DESC LIMIT 50");
$stmt->execute($prm);
$produkList = $stmt->fetchAll();

$kategoriList = getKategori();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Produk — Admin <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<div class="admin-content">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="fw-800 mb-0"><i class="fas fa-boxes me-2 text-warning"></i>Manajemen Produk</h4>
        <a href="produk.php?aksi=tambah" class="btn btn-warning">
            <i class="fas fa-plus me-2"></i>Tambah Produk
        </a>
    </div>

    <?php if ($sukses): ?><div class="alert alert-success"><?= bersihkan($sukses) ?></div><?php endif ?>
    <?php if ($error):  ?><div class="alert alert-danger"><?= bersihkan($error)  ?></div><?php endif ?>

    <!-- ====== FORM TAMBAH / EDIT ====== -->
    <?php if ($aksi === 'tambah' || $aksi === 'edit'): ?>
    <div class="bg-white rounded-lg shadow-sm p-4 mb-4">
        <h5 class="fw-700 mb-3"><?= $aksi === 'edit' ? 'Edit Produk' : 'Tambah Produk Baru' ?></h5>
        <form method="POST" enctype="multipart/form-data" data-validate-form>
            <input type="hidden" name="simpan_produk" value="1">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="row g-3">
                <div class="col-md-8">
                    <label class="form-label fw-600">Nama Produk *</label>
                    <input type="text" name="nama" class="form-control" required
                           value="<?= bersihkan($produkEdit['nama'] ?? '') ?>"
                           data-validate="produk" data-label="Nama Produk"
                           placeholder="Contoh: Semen Gresik 40kg">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-600">SKU / Kode Produk</label>
                    <input type="text" name="sku" class="form-control"
                           value="<?= bersihkan($produkEdit['sku'] ?? '') ?>" placeholder="SEM-HLC-40"
                           data-validate="sku" data-label="SKU" data-required="false"
                           style="text-transform:uppercase">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-600">Kategori *</label>
                    <select name="kategori_id" class="form-select" required>
                        <?php foreach ($kategoriList as $k): ?>
                            <option value="<?= $k['id'] ?>" <?= ($produkEdit['kategori_id'] ?? 0) == $k['id'] ? 'selected' : '' ?>>
                                <?= bersihkan($k['nama']) ?>
                            </option>
                        <?php endforeach ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-600">Harga Jual (Rp) *</label>
                    <input type="number" name="harga" class="form-control" required min="0"
                           value="<?= $produkEdit['harga'] ?? '' ?>"
                           data-validate="angka" data-label="Harga">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-600">Harga Beli / HPP (Rp)</label>
                    <input type="number" name="harga_beli" class="form-control" min="0"
                           value="<?= $produkEdit['harga_beli'] ?? 0 ?>" placeholder="Modal beli"
                           data-validate="angka" data-label="Harga Beli" data-required="false">
                </div>
                <div class="col-md-2">
                    <label class="form-label fw-600">Harga Coret (Rp)</label>
                    <input type="number" name="harga_coret" class="form-control" min="0"
                           value="<?= $produkEdit['harga_coret'] ?? '' ?>" placeholder="Opsional"
                           data-validate="angka" data-label="Harga Coret" data-required="false">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-600">Stok *</label>
                    <input type="number" name="stok" class="form-control" required min="0"
                           value="<?= $produkEdit['stok'] ?? 0 ?>"
                           data-validate="angka" data-label="Stok">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-600">Satuan</label>
                    <select name="satuan" class="form-select">
                        <?php foreach (['pcs','sak','kg','batang','dos','meter','m²','m³','ember','liter','roll'] as $s): ?>
                            <option value="<?= $s ?>" <?= ($produkEdit['satuan'] ?? 'pcs') === $s ? 'selected' : '' ?>><?= $s ?></option>
                        <?php endforeach ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-600">Berat per Satuan (kg)</label>
                    <input type="number" name="berat_kg" class="form-control" step="0.01" min="0"
                           value="<?= $produkEdit['berat_kg'] ?? 1 ?>"
                           data-validate="desimal" data-label="Berat" data-required="false">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-600">Status</label>
                    <select name="status" class="form-select">
                        <option value="aktif" <?= ($produkEdit['status'] ?? 'aktif') === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                        <option value="nonaktif" <?= ($produkEdit['status'] ?? '') === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label fw-600">Deskripsi</label>
                    <textarea name="deskripsi" class="form-control" rows="3"><?= bersihkan($produkEdit['deskripsi'] ?? '') ?></textarea>
                </div>
                <div class="col-12">
                    <label class="form-label fw-600">Spesifikasi Teknis (JSON)</label>
                    <textarea name="spesifikasi" id="spesifikasiInput" class="form-control" rows="3"
                              placeholder='{"Berat":"40 kg","Tipe":"Portland Type I"}'><?= bersihkan($produkEdit['spesifikasi'] ?? '') ?></textarea>
                    <div class="form-text">Format JSON. Contoh: <code>{"Berat":"40kg","SNI":"Ya"}</code>. Dikosongkan jika tidak ada.</div>
                    <div id="spesifikasiError" class="text-danger small d-none">Format JSON tidak valid — akan diabaikan saat disimpan.</div>
                    <div class="form-text">Format JSON. Contoh: {"Berat":"40 kg","Standar":"SNI"}</div>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-600">Gambar Utama</label>
                    <input type="file" name="gambar_utama" class="form-control" accept="image/*">
                    <?php if (!empty($produkEdit['gambar_utama'])): ?>
                        <img src="<?= urlGambar($produkEdit['gambar_utama']) ?>" class="mt-2 rounded" style="height:80px;object-fit:cover">
                    <?php endif ?>
                </div>
                <div class="col-md-6 d-flex align-items-end">
                    <div class="form-check">
                        <input type="checkbox" name="ditampilkan" id="ditampilkan" class="form-check-input"
                               <?= ($produkEdit['ditampilkan'] ?? 1) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="ditampilkan">Tampilkan di beranda</label>
                    </div>
                </div>
            </div>
            <div class="d-flex gap-2 mt-4">
                <button type="submit" class="btn btn-warning fw-700">
                    <i class="fas fa-save me-2"></i>Simpan Produk
                </button>
                <a href="produk.php" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
<script>
(function(){
    var ta=document.getElementById('spesifikasiInput');
    var er=document.getElementById('spesifikasiError');
    if(!ta||!er)return;
    ta.addEventListener('input',function(){
        var v=ta.value.trim();
        if(!v){er.classList.add('d-none');return;}
        try{JSON.parse(v);er.classList.add('d-none');}
        catch(e){er.classList.remove('d-none');}
    });
})();
</script>
    </div>
    <?php endif ?>

    <!-- ====== TABEL PRODUK ====== -->
    <div class="admin-table">
        <!-- Toolbar -->
        <div class="p-3 d-flex flex-wrap gap-2 align-items-center justify-content-between border-bottom">
            <form class="d-flex gap-2" method="GET">
                <input type="text" name="q" class="form-control form-control-sm" placeholder="Cari nama/SKU..." value="<?= bersihkan($search) ?>">
                <select name="filter" class="form-select form-select-sm" style="width:auto">
                    <option value="">Semua Status</option>
                    <option value="aktif"    <?= $filterStatus === 'aktif'    ? 'selected' : '' ?>>Aktif</option>
                    <option value="habis"    <?= $filterStatus === 'habis'    ? 'selected' : '' ?>>Habis</option>
                    <option value="nonaktif" <?= $filterStatus === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
                </select>
                <button class="btn btn-sm btn-warning"><i class="fas fa-search"></i></button>
            </form>
            <span class="text-muted small"><?= count($produkList) ?> produk ditemukan</span>
        </div>

        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                    <tr><th>Gambar</th><th>Nama & SKU</th><th>Kategori</th><th>Harga</th><th>Stok</th><th>Status</th><th>Aksi</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($produkList as $p): ?>
                        <tr>
                            <td>
                                <img src="<?= urlGambar($p['gambar_utama']) ?>"
                                     alt="<?= bersihkan($p['nama']) ?>"
                                     style="width:48px;height:48px;object-fit:cover;border-radius:6px">
                            </td>
                            <td>
                                <div class="fw-600" style="font-size:13px"><?= bersihkan($p['nama']) ?></div>
                                <div class="text-muted" style="font-size:11px"><?= bersihkan($p['sku'] ?? '–') ?></div>
                            </td>
                            <td><span class="badge bg-light text-dark"><?= bersihkan($p['kategori']) ?></span></td>
                            <td class="fw-600"><?= formatRupiah($p['harga']) ?></td>
                            <td>
                                <span class="<?= $p['stok'] <= 5 ? 'text-danger fw-700' : '' ?>">
                                    <?= $p['stok'] ?> <?= $p['satuan'] ?>
                                </span>
                            </td>
                            <td>
                                <?php
                                $badgeKelas = match($p['status']) { 'aktif'=>'bg-success', 'habis'=>'bg-danger', default=>'bg-secondary' };
                                ?>
                                <span class="badge <?= $badgeKelas ?>"><?= ucfirst($p['status']) ?></span>
                            </td>
                            <td>
                                <a href="produk.php?aksi=edit&id=<?= $p['id'] ?>" class="btn btn-sm btn-outline-primary me-1">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <a href="<?= APP_URL ?>/produk.php?slug=<?= $p['slug'] ?>" target="_blank"
                                   class="btn btn-sm btn-outline-success me-1"><i class="fas fa-eye"></i></a>
                                <a href="produk.php?aksi=hapus&id=<?= $p['id'] ?>"
                                   class="btn btn-sm btn-outline-danger"
                                   onclick="return confirm('Hapus produk ini?')">
                                    <i class="fas fa-trash"></i>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
