<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdminLogin();
$db     = getDB();
$aksi   = $_GET['aksi'] ?? 'list';
$katId  = (int)($_GET['id'] ?? 0);
$sukses = $error = '';
$csrf   = generateCSRF();

// ---- Hapus ----
if ($aksi === 'hapus' && $katId) {
    $cek = $db->prepare('SELECT COUNT(*) FROM produk WHERE kategori_id = ?');
    $cek->execute([$katId]);
    if ($cek->fetchColumn() > 0) {
        $error = 'Kategori tidak bisa dihapus karena masih memiliki produk.';
    } else {
        $db->prepare('DELETE FROM kategori WHERE id = ?')->execute([$katId]);
        $sukses = 'Kategori berhasil dihapus.';
    }
    $aksi = 'list';
}

// ---- Simpan ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_kategori'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid. Silakan refresh halaman.';
    } else {
    $data = [
        'nama'      => trim($_POST['nama']),
        'slug'      => buatSlug(trim($_POST['nama'])),
        'deskripsi' => trim($_POST['deskripsi'] ?? ''),
        'icon'      => trim($_POST['icon'] ?? 'fa-box'),
        'urutan'    => (int)($_POST['urutan'] ?? 0),
        'aktif'     => isset($_POST['aktif']) ? 1 : 0,
    ];

    if (empty($data['nama'])) {
        $error = 'Nama kategori wajib diisi.';
    } else {
        // ---- Validasi Regex (server-side) ----
        $errNama = validasiRegex($data['nama'], REGEX_NAMA, 'Nama Kategori');
        if ($errNama) {
            $error = $errNama;
        } else {
            if ($katId) {
                $sets = implode(', ', array_map(fn($k) => "$k = ?", array_keys($data)));
                $vals = array_merge(array_values($data), [$katId]);
                $db->prepare("UPDATE kategori SET $sets WHERE id = ?")->execute($vals);
                $sukses = 'Kategori berhasil diperbarui.';
            } else {
                $cols = implode(', ', array_keys($data));
                $phs  = implode(', ', array_fill(0, count($data), '?'));
                $db->prepare("INSERT INTO kategori ($cols) VALUES ($phs)")->execute(array_values($data));
                $sukses = 'Kategori baru berhasil ditambahkan.';
            }
            $aksi = 'list';
        }
    }
    } // end else CSRF
}

// ---- Ambil untuk edit ----
$katEdit = null;
if (($aksi === 'edit' || $aksi === 'tambah') && $katId) {
    $s = $db->prepare('SELECT * FROM kategori WHERE id = ?');
    $s->execute([$katId]);
    $katEdit = $s->fetch();
    if (!$katEdit) $aksi = 'list';
}

// ---- Daftar kategori ----
$kategoriList = $db->query(
    'SELECT k.*, COUNT(p.id) AS jml_produk
     FROM kategori k LEFT JOIN produk p ON p.kategori_id = k.id
     GROUP BY k.id ORDER BY k.urutan, k.id'
)->fetchAll();

// Daftar ikon Font Awesome yang relevan
$iconOptions = ['fa-box','fa-industry','fa-wrench','fa-paint-roller','fa-mountain','fa-th-large','fa-faucet','fa-tree','fa-home','fa-bolt','fa-tools','fa-hard-hat','fa-ruler','fa-cube','fa-fire','fa-water','fa-recycle'];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kategori — Admin <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<div class="admin-content">

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="fw-800 mb-0"><i class="fas fa-tags me-2 text-warning"></i>Manajemen Kategori</h4>
        <a href="kategori.php?aksi=tambah" class="btn btn-warning">
            <i class="fas fa-plus me-2"></i>Tambah Kategori
        </a>
    </div>

    <?php if ($sukses): ?><div class="alert alert-success"><?= bersihkan($sukses) ?></div><?php endif ?>
    <?php if ($error):  ?><div class="alert alert-danger"><?= bersihkan($error)  ?></div><?php endif ?>

    <!-- ====== FORM TAMBAH / EDIT ====== -->
    <?php if ($aksi === 'tambah' || $aksi === 'edit'): ?>
    <div class="bg-white rounded-lg shadow-sm p-4 mb-4">
        <h5 class="fw-700 mb-3"><?= $aksi === 'edit' ? 'Edit Kategori' : 'Tambah Kategori Baru' ?></h5>
        <form method="POST" data-validate-form>
            <input type="hidden" name="simpan_kategori" value="1">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label fw-600">Nama Kategori *</label>
                    <input type="text" name="nama" class="form-control" required
                           value="<?= bersihkan($katEdit['nama'] ?? '') ?>"
                           data-validate="nama" data-label="Nama Kategori"
                           placeholder="Hanya huruf dan spasi">
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-600">Ikon Font Awesome</label>
                    <div class="input-group">
                        <span class="input-group-text" id="icon-preview">
                            <i class="fas <?= bersihkan($katEdit['icon'] ?? 'fa-box') ?>"></i>
                        </span>
                        <select name="icon" class="form-select" id="icon-select"
                                onchange="document.getElementById('icon-preview').innerHTML='<i class=\'fas \'+this.value+\'\'></i>'">
                            <?php foreach ($iconOptions as $ic): ?>
                                <option value="<?= $ic ?>" <?= ($katEdit['icon'] ?? 'fa-box') === $ic ? 'selected' : '' ?>>
                                    <?= $ic ?>
                                </option>
                            <?php endforeach ?>
                        </select>
                    </div>
                </div>
                <div class="col-12">
                    <label class="form-label fw-600">Deskripsi</label>
                    <textarea name="deskripsi" class="form-control" rows="2"><?= bersihkan($katEdit['deskripsi'] ?? '') ?></textarea>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-600">Urutan Tampil</label>
                    <input type="number" name="urutan" class="form-control" min="0"
                           value="<?= $katEdit['urutan'] ?? 0 ?>">
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <div class="form-check">
                        <input type="checkbox" name="aktif" id="aktif" class="form-check-input"
                               <?= ($katEdit['aktif'] ?? 1) ? 'checked' : '' ?>>
                        <label class="form-check-label fw-600" for="aktif">Tampilkan Kategori</label>
                    </div>
                </div>
            </div>
            <div class="d-flex gap-2 mt-3">
                <button type="submit" class="btn btn-warning fw-700">
                    <i class="fas fa-save me-2"></i>Simpan
                </button>
                <a href="kategori.php" class="btn btn-outline-secondary">Batal</a>
            </div>
        </form>
    </div>
    <?php endif ?>

    <!-- ====== TABEL KATEGORI ====== -->
    <div class="admin-table">
        <div class="p-3 fw-700 border-bottom">Daftar Kategori (<?= count($kategoriList) ?>)</div>
        <div class="table-responsive">
            <table class="table mb-0">
                <thead>
                    <tr><th>Ikon</th><th>Nama</th><th>Slug</th><th>Produk</th><th>Urutan</th><th>Status</th><th>Aksi</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($kategoriList as $k): ?>
                        <tr>
                            <td>
                                <div style="width:38px;height:38px;background:#fef3c7;border-radius:8px;display:flex;align-items:center;justify-content:center">
                                    <i class="fas <?= bersihkan($k['icon']) ?> text-warning"></i>
                                </div>
                            </td>
                            <td class="fw-600"><?= bersihkan($k['nama']) ?></td>
                            <td><code style="font-size:11px"><?= bersihkan($k['slug']) ?></code></td>
                            <td>
                                <a href="produk.php?kategori=<?= $k['id'] ?>" class="badge bg-light text-dark text-decoration-none">
                                    <?= $k['jml_produk'] ?> produk
                                </a>
                            </td>
                            <td><?= $k['urutan'] ?></td>
                            <td>
                                <span class="badge <?= $k['aktif'] ? 'bg-success' : 'bg-secondary' ?>">
                                    <?= $k['aktif'] ? 'Aktif' : 'Nonaktif' ?>
                                </span>
                            </td>
                            <td>
                                <a href="kategori.php?aksi=edit&id=<?= $k['id'] ?>" class="btn btn-sm btn-outline-primary me-1">
                                    <i class="fas fa-edit"></i>
                                </a>
                                <a href="kategori.php?aksi=hapus&id=<?= $k['id'] ?>"
                                       class="btn btn-sm btn-outline-danger"
                                       onclick="return confirm('Hapus kategori ini?')">
                                        <i class="fas fa-trash"></i>
                                    </a>
                                <a href="<?= APP_URL ?>/katalog.php?kategori=<?= $k['slug'] ?>" target="_blank"
                                   class="btn btn-sm btn-outline-success me-1"><i class="fas fa-external-link-alt"></i></a>
                                <?php if ($k['jml_produk'] == 0): ?>
                                    <!-- <a href="kategori.php?aksi=hapus&id=<?= $k['id'] ?>"
                                       class="btn btn-sm btn-outline-danger"
                                       onclick="return confirm('Hapus kategori ini?')">
                                        <i class="fas fa-trash"></i>
                                    </a> -->
                                <?php endif ?>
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
