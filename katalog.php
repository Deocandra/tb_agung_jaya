<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$db = getDB();

$kategoriSlug = trim($_GET['kategori'] ?? '');  // slug kategori (ex: semen, besi-baja)
$q            = trim($_GET['q']        ?? '');  // kata kunci pencarian
$sort         = $_GET['sort']          ?? 'terlaris';
$page         = max(1, (int)($_GET['page']  ?? 1));
$perPage      = 12;

// Mode debug EXPLAIN — hanya aktif jika di-set & user adalah developer
$showExplain  = !empty($_GET['explain']) && defined('APP_DEBUG') && APP_DEBUG;

$kategoriAktif = null;
if ($kategoriSlug !== '') {
    /*
     * Prepared statement mencegah SQL Injection.
     * Query WHERE slug = ? menggunakan index UQ (slug adalah UNIQUE),
     * sehingga pencarian sangat cepat O(log n).
     */
    $stmtKat = $db->prepare('SELECT * FROM kategori WHERE slug = ? AND aktif = 1 LIMIT 1');
    $stmtKat->execute([$kategoriSlug]);
    $kategoriAktif = $stmtKat->fetch();

    // Jika slug tidak ditemukan di database, reset filter (tampilkan semua)
    if (!$kategoriAktif) {
        $kategoriSlug = '';
    }
}

$conditions = [
    'p.status != "nonaktif"',          // produk aktif/habis saja, bukan yang dinonaktifkan
    '(p.stok > 0 OR p.status = "habis")', // tampilkan produk habis tapi jangan yang stok=0 tanpa status habis
];
$params = [];

// ✅ Filter berdasarkan kategori — KLAUSA WHERE utama
if ($kategoriAktif) {
    $conditions[] = 'p.kategori_id = ?';
    $params[]     = $kategoriAktif['id'];
}

// Filter pencarian teks
if ($q !== '') {
    $conditions[] = '(p.nama LIKE ? OR p.deskripsi LIKE ? OR p.sku LIKE ?)';
    $like         = '%' . $q . '%';
    $params       = array_merge($params, [$like, $like, $like]);
}

// Gabungkan semua kondisi
$whereClause = 'WHERE ' . implode(' AND ', $conditions);


$orderBy = match($sort) {
    'harga_asc'  => 'p.harga ASC',
    'harga_desc' => 'p.harga DESC',
    'terbaru'    => 'p.created_at DESC',
    'stok'       => 'p.stok DESC',
    default      => 'p.terjual DESC, p.created_at DESC',  // default: terlaris
};

$sqlCount = "SELECT COUNT(*)
             FROM produk p
             JOIN kategori k ON k.id = p.kategori_id
             $whereClause";
$stmtCount = $db->prepare($sqlCount);
$stmtCount->execute($params);
$totalProduk = (int)$stmtCount->fetchColumn();
$totalPage   = max(1, (int)ceil($totalProduk / $perPage));
$page        = min($page, $totalPage);
$offset      = ($page - 1) * $perPage;


$sqlProduk = "SELECT
                p.id,
                p.nama,
                p.slug,
                p.sku,
                p.harga,
                p.harga_coret,
                p.stok,
                p.satuan,
                p.gambar_utama,
                p.status,
                p.terjual,
                p.rating_avg,
                p.jumlah_ulasan,
                k.nama   AS kategori_nama,
                k.slug   AS kategori_slug
              FROM   produk p
              JOIN   kategori k ON k.id = p.kategori_id
              $whereClause
              ORDER  BY $orderBy
              LIMIT  ? OFFSET ?";

$stmtProduk = $db->prepare($sqlProduk);

// Bind WHERE params terlebih dahulu
foreach ($params as $i => $val) {
    $stmtProduk->bindValue($i + 1, $val);
}
// Bind LIMIT dan OFFSET sebagai integer (WAJIB dengan EMULATE_PREPARES=true)
$stmtProduk->bindValue(count($params) + 1, $perPage, PDO::PARAM_INT);
$stmtProduk->bindValue(count($params) + 2, $offset,  PDO::PARAM_INT);
$stmtProduk->execute();
$produkList = $stmtProduk->fetchAll();

$explainResult = [];
if ($showExplain && !empty($kategoriAktif)) {

    $sqlExplain = "EXPLAIN SELECT p.id, p.nama, p.harga, p.stok, p.status,
                            k.nama AS kategori_nama
                   FROM   produk p
                   JOIN   kategori k ON k.id = p.kategori_id
                   $whereClause
                   ORDER  BY $orderBy
                   LIMIT  $perPage OFFSET $offset";
    $stmtEx = $db->prepare($sqlExplain);
    $stmtEx->execute($params);
    $explainResult = $stmtEx->fetchAll();
}


if ($kategoriAktif) {
    $pageTitle = 'Produk ' . $kategoriAktif['nama'];
} elseif ($q) {
    $pageTitle = 'Hasil: "' . bersihkan($q) . '"';
} else {
    $pageTitle = 'Semua Produk';
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="container py-4">

    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= APP_URL ?>">Beranda</a></li>
            <li class="breadcrumb-item"><a href="katalog.php">Katalog</a></li>
            <?php if ($kategoriAktif): ?>
                <li class="breadcrumb-item active"><?= bersihkan($kategoriAktif['nama']) ?></li>
            <?php elseif ($q): ?>
                <li class="breadcrumb-item active">Hasil: "<?= bersihkan($q) ?>"</li>
            <?php else: ?>
                <li class="breadcrumb-item active">Semua Produk</li>
            <?php endif ?>
        </ol>
    </nav>

    <!-- ====== PANEL EXPLAIN (hanya development) ====== -->
    <?php if ($showExplain && !empty($explainResult)): ?>
        <div class="card border-warning mb-4">
            <div class="card-header bg-warning text-dark fw-700 d-flex align-items-center gap-2">
                <i class="fas fa-microscope"></i>
                EXPLAIN SELECT — Analisis Performa Query
                <span class="badge bg-dark ms-2">Developer Mode</span>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm table-hover mb-0" style="font-size:12px;font-family:monospace">
                        <thead class="table-dark">
                            <tr>
                                <th>id</th>
                                <th>select_type</th>
                                <th>table</th>
                                <th>type</th>
                                <th>possible_keys</th>
                                <th>key</th>
                                <th>key_len</th>
                                <th>rows</th>
                                <th>filtered</th>
                                <th>Extra</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($explainResult as $ex): ?>
                                <tr>
                                    <td><?= $ex['id'] ?></td>
                                    <td><?= $ex['select_type'] ?></td>
                                    <td><strong><?= $ex['table'] ?></strong></td>
                                    <td>
                                        <?php
                                        // Warna tipe join: ALL=merah (full scan), ref/eq_ref=hijau (pakai indeks)
                                        $tipeBadge = match($ex['type'] ?? '') {
                                            'ALL'           => 'danger',
                                            'index'         => 'warning',
                                            'range'         => 'info',
                                            'ref','eq_ref'  => 'success',
                                            'const','system'=> 'success',
                                            default         => 'secondary',
                                        };
                                        ?>
                                        <span class="badge bg-<?= $tipeBadge ?>"><?= $ex['type'] ?></span>
                                    </td>
                                    <td><?= $ex['possible_keys'] ?? '–' ?></td>
                                    <td>
                                        <?php if ($ex['key']): ?>
                                            <strong class="text-success"><?= $ex['key'] ?></strong>
                                        <?php else: ?>
                                            <span class="text-danger">NULL</span>
                                        <?php endif ?>
                                    </td>
                                    <td><?= $ex['key_len'] ?? '–' ?></td>
                                    <td class="<?= ($ex['rows'] ?? 0) > 1000 ? 'text-danger fw-700' : '' ?>">
                                        <?= number_format($ex['rows'] ?? 0) ?>
                                    </td>
                                    <td><?= ($ex['filtered'] ?? 0) . '%' ?></td>
                                    <td style="max-width:200px"><?= $ex['Extra'] ?? '' ?></td>
                                </tr>
                            <?php endforeach ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="card-footer bg-light" style="font-size:11px;color:#64748b">
                <strong>type=ref/eq_ref</strong> = optimal (pakai indeks) &nbsp;|&nbsp;
                <strong>type=ALL</strong> = full table scan (perlu optimasi) &nbsp;|&nbsp;
                <strong>key=NULL</strong> = tidak ada indeks yang dipakai
            </div>
        </div>
    <?php endif ?>

    <div class="row g-4">
        <!-- ====== SIDEBAR FILTER ====== -->
        <div class="col-lg-3">
            <div class="card border-0 shadow-sm sticky-top" style="top:90px;border-radius:var(--radius-lg)">
                <div class="card-body">
                    <h6 class="fw-700 mb-3">
                        <i class="fas fa-filter me-2 text-warning"></i>Filter Produk
                    </h6>

                    <!-- Filter Kategori -->
                    <div class="mb-3">
                        <div class="fw-600 mb-2" style="font-size:13px">Kategori</div>
                        <div class="list-group list-group-flush">

                            <!-- Semua produk (tidak ada filter kategori) -->
                            <a href="katalog.php<?= $q ? '?q=' . urlencode($q) : '' ?>"
                               class="list-group-item list-group-item-action d-flex justify-content-between
                                      align-items-center py-2 px-0 border-0
                                      <?= !$kategoriAktif ? 'fw-700 text-warning' : '' ?>">
                                <span><i class="fas fa-border-all me-2"></i>Semua</span>
                            </a>

                            <?php foreach ($kategoriList as $kat): ?>
                                <!--
                                    Setiap item kategori di sidebar mengirim slug via URL
                                    Contoh: katalog.php?kategori=semen
                                            katalog.php?kategori=besi-baja&q=hollow
                                -->
                                <a href="katalog.php?kategori=<?= urlencode($kat['slug']) ?><?= $q ? '&q=' . urlencode($q) : '' ?>"
                                   class="list-group-item list-group-item-action d-flex justify-content-between
                                          align-items-center py-2 px-0 border-0
                                          <?= ($kategoriAktif && $kategoriAktif['id'] == $kat['id'])
                                              ? 'fw-700 text-warning' : '' ?>">
                                    <span>
                                        <i class="fas <?= $kat['icon'] ?> me-2"></i>
                                        <?= bersihkan($kat['nama']) ?>
                                    </span>
                                </a>
                            <?php endforeach ?>
                        </div>
                    </div>

                    <!-- Link aktifkan Explain (development) -->
                    <?php if (defined('APP_DEBUG') && APP_DEBUG): ?>
                        <hr>
                        <a href="?<?= http_build_query(array_merge($_GET, ['explain'=>'1'])) ?>"
                           class="btn btn-outline-warning btn-sm w-100" style="font-size:11px">
                            <i class="fas fa-microscope me-1"></i>Lihat EXPLAIN Query
                        </a>
                    <?php endif ?>
                </div>
            </div>
        </div>

        <!-- ====== DAFTAR PRODUK ====== -->
        <div class="col-lg-9">

            <!-- Toolbar: info hasil + sort -->
            <div class="d-flex flex-wrap align-items-center justify-content-between mb-3 gap-2">
                <div>
                    <p class="mb-0 text-muted" style="font-size:13px">
                        <?php if ($kategoriAktif): ?>
                            Kategori: <strong class="text-warning"><?= bersihkan($kategoriAktif['nama']) ?></strong> —
                        <?php endif ?>
                        Menampilkan <strong><?= count($produkList) ?></strong>
                        dari <strong><?= $totalProduk ?></strong> produk
                        <?= $q ? '— kata kunci: "<strong>' . bersihkan($q) . '</strong>"' : '' ?>
                    </p>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <label class="mb-0 fw-600" style="font-size:13px">Urutkan:</label>
                    <select class="form-select form-select-sm" style="width:auto"
                            onchange="
                                const params = new URLSearchParams(window.location.search);
                                params.set('sort', this.value);
                                params.delete('page');
                                window.location = 'katalog.php?' + params.toString();
                            ">
                        <?php
                        $sortOptions = [
                            'terlaris'   => 'Terlaris',
                            'terbaru'    => 'Terbaru',
                            'harga_asc'  => 'Harga: Termurah',
                            'harga_desc' => 'Harga: Termahal',
                            'stok'       => 'Stok Terbanyak',
                        ];
                        foreach ($sortOptions as $val => $label):
                        ?>
                            <option value="<?= $val ?>" <?= $sort === $val ? 'selected' : '' ?>>
                                <?= $label ?>
                            </option>
                        <?php endforeach ?>
                    </select>
                </div>
            </div>

            <!-- ====== GRID PRODUK ====== -->
            <?php if (empty($produkList)): ?>
                <div class="text-center py-5">
                    <div style="font-size:60px;color:#e2e8f0;margin-bottom:16px">
                        <i class="fas fa-search"></i>
                    </div>
                    <h5 class="text-muted">
                        <?php if ($kategoriAktif): ?>
                            Belum ada produk di kategori "<?= bersihkan($kategoriAktif['nama']) ?>"
                        <?php elseif ($q): ?>
                            Tidak ditemukan produk untuk "<?= bersihkan($q) ?>"
                        <?php else: ?>
                            Belum ada produk tersedia
                        <?php endif ?>
                    </h5>
                    <a href="katalog.php" class="btn btn-warning mt-3">
                        <i class="fas fa-th me-2"></i>Lihat Semua Produk
                    </a>
                </div>

            <?php else: ?>
                <div class="row row-cols-2 row-cols-md-3 g-3">
                    <?php foreach ($produkList as $p): ?>
                        <div class="col">
                            <div class="produk-card">
                                <div class="img-wrap">
                                    <a href="produk.php?slug=<?= $p['slug'] ?>">
                                        <img src="<?= $p['gambar_utama']
                                            ? UPLOAD_URL . $p['gambar_utama']
                                            : 'https://via.placeholder.com/300x200?text=' . urlencode($p['nama'])
                                        ?>" alt="<?= bersihkan($p['nama']) ?>" loading="lazy">
                                    </a>
                                    <?php if ($p['status'] === 'habis'): ?>
                                        <span class="badge-stok-habis">Stok Habis</span>
                                    <?php elseif ($p['harga_coret']): ?>
                                        <?php $disc = round((1 - $p['harga']/$p['harga_coret']) * 100) ?>
                                        <span class="badge-diskon">-<?= $disc ?>%</span>
                                    <?php endif ?>
                                </div>
                                <div class="card-body">
                                    <!--
                                        Tautan kategori produk — klik nama kategori → filter kategori tsb
                                    -->
                                    <a href="katalog.php?kategori=<?= $p['kategori_slug'] ?>"
                                       class="kat-label text-decoration-none">
                                        <?= bersihkan($p['kategori_nama']) ?>
                                    </a>
                                    <a href="produk.php?slug=<?= $p['slug'] ?>"
                                       class="text-decoration-none text-dark">
                                        <div class="nama"><?= bersihkan($p['nama']) ?></div>
                                    </a>
                                    <?php if ($p['harga_coret']): ?>
                                        <div class="harga-coret"><?= formatRupiah($p['harga_coret']) ?></div>
                                    <?php endif ?>
                                    <div class="harga"><?= formatRupiah($p['harga']) ?></div>
                                    <div class="stok-info">
                                        <?php if ($p['status'] === 'habis'): ?>
                                            <span class="text-danger">
                                                <i class="fas fa-times-circle me-1"></i>Stok Habis
                                            </span>
                                        <?php else: ?>
                                            <i class="fas fa-check-circle text-success me-1"></i>
                                            Stok: <?= $p['stok'] ?> <?= bersihkan($p['satuan']) ?>
                                        <?php endif ?>
                                    </div>
                                    <?php $qtyCart = (int)($cartSummary['qty_map'][$p['id']] ?? 0); ?>
                                    <div class="mb-2">
                                        <span id="cart-qty-badge-<?= $p['id'] ?>" class="badge bg-info text-dark"
                                              style="display:<?= $qtyCart > 0 ? 'inline-block' : 'none' ?>;font-size:11px">
                                            <i class="fas fa-shopping-bag me-1"></i>Dipesan: <?= $qtyCart ?>
                                        </span>
                                    </div>
                                    <?= renderKartuAksiKeranjang($p, $qtyCart) ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach ?>
                </div>

                <!-- ====== PAGINASI ====== -->
                <?php if ($totalPage > 1): ?>
                    <nav class="mt-4" aria-label="Paginasi produk">
                        <ul class="pagination justify-content-center">
                            <!-- Tombol sebelumnya -->
                            <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                                <a class="page-link" href="katalog.php?<?= http_build_query(array_filter(
                                    ['kategori'=>$kategoriSlug,'q'=>$q,'sort'=>$sort,'page'=>$page-1]
                                )) ?>">
                                    <i class="fas fa-chevron-left"></i>
                                </a>
                            </li>

                            <?php
                            // Tampilkan maks 5 halaman di sekitar halaman aktif
                            $start = max(1, $page - 2);
                            $end   = min($totalPage, $page + 2);
                            if ($start > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="katalog.php?<?= http_build_query(array_filter(
                                        ['kategori'=>$kategoriSlug,'q'=>$q,'sort'=>$sort,'page'=>1]
                                    )) ?>">1</a>
                                </li>
                                <?php if ($start > 2): ?>
                                    <li class="page-item disabled"><span class="page-link">…</span></li>
                                <?php endif ?>
                            <?php endif ?>

                            <?php for ($i = $start; $i <= $end; $i++): ?>
                                <li class="page-item <?= $i === $page ? 'active' : '' ?>">
                                    <a class="page-link" href="katalog.php?<?= http_build_query(array_filter(
                                        ['kategori'=>$kategoriSlug,'q'=>$q,'sort'=>$sort,'page'=>$i]
                                    )) ?>"><?= $i ?></a>
                                </li>
                            <?php endfor ?>

                            <?php if ($end < $totalPage): ?>
                                <?php if ($end < $totalPage - 1): ?>
                                    <li class="page-item disabled"><span class="page-link">…</span></li>
                                <?php endif ?>
                                <li class="page-item">
                                    <a class="page-link" href="katalog.php?<?= http_build_query(array_filter(
                                        ['kategori'=>$kategoriSlug,'q'=>$q,'sort'=>$sort,'page'=>$totalPage]
                                    )) ?>"><?= $totalPage ?></a>
                                </li>
                            <?php endif ?>

                            <!-- Tombol berikutnya -->
                            <li class="page-item <?= $page >= $totalPage ? 'disabled' : '' ?>">
                                <a class="page-link" href="katalog.php?<?= http_build_query(array_filter(
                                    ['kategori'=>$kategoriSlug,'q'=>$q,'sort'=>$sort,'page'=>$page+1]
                                )) ?>">
                                    <i class="fas fa-chevron-right"></i>
                                </a>
                            </li>
                        </ul>

                        <p class="text-center text-muted mt-2" style="font-size:12px">
                            Halaman <?= $page ?> dari <?= $totalPage ?>
                            (<?= $totalProduk ?> produk total)
                        </p>
                    </nav>
                <?php endif ?>
            <?php endif ?>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
