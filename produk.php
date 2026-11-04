<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$db   = getDB();
$slug = trim($_GET['slug'] ?? '');

if (!$slug) { header('Location: katalog.php'); exit; }

// Ambil data produk
$stmt = $db->prepare(
    'SELECT p.*, k.nama AS kategori_nama, k.slug AS kategori_slug
     FROM produk p JOIN kategori k ON k.id = p.kategori_id
     WHERE p.slug = ? AND p.status != "nonaktif"'
);
$stmt->execute([$slug]);
$produk = $stmt->fetch();
if (!$produk) { header('Location: katalog.php'); exit; }

// Galeri gambar
$galeri = $db->prepare('SELECT * FROM produk_gambar WHERE produk_id = ? ORDER BY urutan');
$galeri->execute([$produk['id']]);
$gambarList = $galeri->fetchAll();

// Spesifikasi (JSON)
$spesifikasi = json_decode($produk['spesifikasi'] ?? '{}', true) ?: [];

// Produk serupa (kategori sama, bukan dirinya sendiri)
$stmtSerupa = $db->prepare(
    'SELECT p.*, k.nama AS kategori_nama FROM produk p
     JOIN kategori k ON k.id = p.kategori_id
     WHERE p.kategori_id = ? AND p.id != ? AND p.status = "aktif"
     ORDER BY p.terjual DESC LIMIT 4'
);
$stmtSerupa->execute([$produk['kategori_id'], $produk['id']]);
$produkSerupa = $stmtSerupa->fetchAll();

$pageTitle = $produk['nama'];
require_once __DIR__ . '/includes/header.php';
?>

<div class="container py-4">
    <!-- Breadcrumb -->
    <nav aria-label="breadcrumb" class="mb-4">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= APP_URL ?>">Beranda</a></li>
            <li class="breadcrumb-item"><a href="katalog.php">Katalog</a></li>
            <li class="breadcrumb-item">
                <a href="katalog.php?kategori=<?= $produk['kategori_slug'] ?>">
                    <?= bersihkan($produk['kategori_nama']) ?>
                </a>
            </li>
            <li class="breadcrumb-item active"><?= bersihkan($produk['nama']) ?></li>
        </ol>
    </nav>

    <div class="row g-4">
        <!-- ====== KOLOM KIRI: GALERI ====== -->
        <div class="col-lg-5">
            <div class="detail-gallery">
                <!-- Gambar utama -->
                <img id="mainImg"
                     src="<?= $produk['gambar_utama'] ? UPLOAD_URL . $produk['gambar_utama'] : 'https://via.placeholder.com/500x380?text=' . urlencode($produk['nama']) ?>"
                     alt="<?= bersihkan($produk['nama']) ?>"
                     class="main-img mb-2">
                <!-- Thumbnail -->
                <?php if (!empty($gambarList)): ?>
                    <div class="thumb-wrap">
                        <?php if ($produk['gambar_utama']): ?>
                            <img src="<?= UPLOAD_URL . $produk['gambar_utama'] ?>"
                                 class="active" onclick="gantiGambar(this)"
                                 alt="Gambar utama">
                        <?php endif ?>
                        <?php foreach ($gambarList as $g): ?>
                            <img src="<?= UPLOAD_URL . $g['path'] ?>"
                                 onclick="gantiGambar(this)"
                                 alt="Galeri">
                        <?php endforeach ?>
                    </div>
                <?php endif ?>
            </div>
        </div>

        <!-- ====== KOLOM KANAN: INFO PRODUK ====== -->
        <div class="col-lg-7">
            <!-- Badge kategori & SKU -->
            <div class="d-flex gap-2 align-items-center mb-2">
                <span class="badge bg-warning text-dark"><?= bersihkan($produk['kategori_nama']) ?></span>
                <?php if ($produk['sku']): ?>
                    <span class="text-muted small">SKU: <?= bersihkan($produk['sku']) ?></span>
                <?php endif ?>
            </div>

            <h1 class="h3 fw-700 mb-2"><?= bersihkan($produk['nama']) ?></h1>

            <!-- Rating (static) -->
            <div class="d-flex align-items-center gap-2 mb-3">
                <div class="text-warning">
                    <i class="fas fa-star"></i><i class="fas fa-star"></i>
                    <i class="fas fa-star"></i><i class="fas fa-star"></i>
                    <i class="fas fa-star-half-alt"></i>
                </div>
                <span class="text-muted small">(<?= rand(20,80) ?> ulasan) &bull; <?= number_format($produk['terjual']) ?> terjual</span>
            </div>

            <!-- Harga -->
            <div class="mb-3">
                <?php if ($produk['harga_coret']): ?>
                    <div class="text-muted" style="text-decoration:line-through;font-size:18px">
                        <?= formatRupiah($produk['harga_coret']) ?>
                    </div>
                <?php endif ?>
                <div class="produk-harga-besar"><?= formatRupiah($produk['harga']) ?></div>
                <div class="text-muted small">per <?= bersihkan($produk['satuan']) ?></div>
            </div>

            <!-- Stok -->
            <div class="mb-3">
                <?php if ($produk['status'] === 'habis' || $produk['stok'] <= 0): ?>
                    <span class="produk-stok-badge bg-danger text-white">
                        <i class="fas fa-times-circle me-1"></i>Stok Habis
                    </span>
                <?php elseif ($produk['stok'] <= 5): ?>
                    <span class="produk-stok-badge bg-warning text-dark">
                        <i class="fas fa-exclamation-triangle me-1"></i>Stok Terbatas: <?= $produk['stok'] ?> <?= $produk['satuan'] ?>
                    </span>
                <?php else: ?>
                    <span class="produk-stok-badge bg-success text-white">
                        <i class="fas fa-check-circle me-1"></i>Tersedia — Stok: <?= $produk['stok'] ?> <?= $produk['satuan'] ?>
                    </span>
                <?php endif ?>
            </div>

            <hr>

            <!-- Kontrol Jumlah & Tambah Keranjang -->
            <?php if ($produk['status'] !== 'habis' && $produk['stok'] > 0): ?>
                <div class="d-flex align-items-center gap-3 mb-3 flex-wrap">
                    <label class="fw-600">Jumlah:</label>
                    <div class="qty-control">
                        <button class="qty-btn" onclick="ubahQty(-1)">−</button>
                        <input type="number" id="qty" class="qty-input" value="1"
                               min="1" max="<?= $produk['stok'] ?>">
                        <button class="qty-btn" onclick="ubahQty(1)">+</button>
                    </div>
                    <span class="text-muted small">Maks: <?= $produk['stok'] ?> <?= $produk['satuan'] ?></span>
                </div>

                <div class="d-flex gap-2 flex-wrap">
                    <button id="btnTambah" class="btn btn-warning px-4"
                            onclick="tambahKeranjangDetail(<?= $produk['id'] ?>)">
                        <i class="fas fa-cart-plus me-2"></i>Tambah ke Keranjang
                    </button>
                    <button class="btn btn-dark px-4" onclick="beliSekarang(<?= $produk['id'] ?>)">
                        <i class="fas fa-bolt me-2"></i>Beli Sekarang
                    </button>
                    <a href="https://wa.me/<?= WA_NUMBER ?>?text=Halo%2C+saya+ingin+tanya+tentang+<?= urlencode($produk['nama']) ?>"
                       target="_blank" class="btn btn-success px-3">
                        <i class="fab fa-whatsapp me-1"></i>Tanya CS
                    </a>
                </div>
            <?php else: ?>
                <button class="btn btn-secondary btn-lg w-100" disabled>
                    <i class="fas fa-times-circle me-2"></i>Stok Habis
                </button>
            <?php endif ?>

            <!-- Info pengiriman -->
            <div class="row g-2 mt-3">
                <div class="col-6">
                    <div class="p-2 bg-light rounded d-flex align-items-center gap-2">
                        <i class="fas fa-truck text-warning"></i>
                        <span style="font-size:12px">Pengiriman ke seluruh Madura</span>
                    </div>
                </div>
                <div class="col-6">
                    <div class="p-2 bg-light rounded d-flex align-items-center gap-2">
                        <i class="fas fa-shield-alt text-success"></i>
                        <span style="font-size:12px">Produk bergaransi SNI</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ====== TABS DETAIL ====== -->
    <div class="mt-5">
        <ul class="nav nav-tabs" id="detailTab">
            <li class="nav-item">
                <a class="nav-link active fw-600" data-bs-toggle="tab" href="#deskripsi">Deskripsi</a>
            </li>
            <?php if (!empty($spesifikasi)): ?>
                <li class="nav-item">
                    <a class="nav-link fw-600" data-bs-toggle="tab" href="#spesifikasi">Spesifikasi Teknis</a>
                </li>
            <?php endif ?>
            <li class="nav-item">
                <a class="nav-link fw-600" data-bs-toggle="tab" href="#pengiriman">Info Pengiriman</a>
            </li>
        </ul>
        <div class="tab-content bg-white border border-top-0 rounded-bottom p-4">
            <div class="tab-pane fade show active" id="deskripsi">
                <p><?= nl2br(bersihkan($produk['deskripsi'])) ?></p>
            </div>
            <?php if (!empty($spesifikasi)): ?>
                <div class="tab-pane fade" id="spesifikasi">
                    <table class="table spesifikasi-tabel mb-0">
                        <?php foreach ($spesifikasi as $key => $val): ?>
                            <tr>
                                <td><?= bersihkan($key) ?></td>
                                <td><?= bersihkan($val) ?></td>
                            </tr>
                        <?php endforeach ?>
                    </table>
                </div>
            <?php endif ?>
            <div class="tab-pane fade" id="pengiriman">
                <div class="row g-3">
                    <div class="col-md-6">
                        <h6 class="fw-700"><i class="fas fa-truck me-2 text-warning"></i>Layanan Pengiriman</h6>
                        <ul class="text-muted small">
                            <li>Pengiriman menggunakan armada sendiri dan mitra ekspedisi</li>
                            <li>Ongkos kirim dihitung otomatis berdasarkan jarak GPS</li>
                            <li>Gratis ongkir untuk jarak ≤ <?= ONGKIR_GRATIS_KM ?> km dari toko</li>
                            <li>Tarif: Rp <?= number_format(ONGKIR_PER_KM,0,',','.') ?>/km</li>
                        </ul>
                    </div>
                    <div class="col-md-6">
                        <h6 class="fw-700"><i class="fas fa-undo me-2 text-warning"></i>Kebijakan Retur</h6>
                        <ul class="text-muted small">
                            <li>Retur diterima dalam 3×24 jam setelah barang diterima</li>
                            <li>Produk harus dalam kondisi belum dipakai</li>
                            <li>Hubungi CS WhatsApp untuk proses retur</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- ====== PRODUK SERUPA ====== -->
    <?php if (!empty($produkSerupa)): ?>
        <div class="mt-5">
            <h4 class="section-title mb-4">Produk Serupa</h4>
            <div class="row row-cols-2 row-cols-md-4 g-3">
                <?php foreach ($produkSerupa as $s): ?>
                    <div class="col">
                        <div class="produk-card">
                            <div class="img-wrap">
                                <a href="produk.php?slug=<?= $s['slug'] ?>">
                                    <img src="<?= $s['gambar_utama'] ? UPLOAD_URL . $s['gambar_utama'] : 'https://via.placeholder.com/300x200?text=' . urlencode($s['nama']) ?>"
                                         alt="<?= bersihkan($s['nama']) ?>" loading="lazy">
                                </a>
                            </div>
                            <div class="card-body">
                                <div class="kat-label"><?= bersihkan($s['kategori_nama']) ?></div>
                                <a href="produk.php?slug=<?= $s['slug'] ?>" class="text-decoration-none text-dark">
                                    <div class="nama"><?= bersihkan($s['nama']) ?></div>
                                </a>
                                <div class="harga"><?= formatRupiah($s['harga']) ?></div>
                                <button class="btn btn-warning btn-add"
                                        onclick="tambahKeranjang(<?= $s['id'] ?>, this)">
                                    <i class="fas fa-cart-plus me-1"></i>Tambah
                                </button>
                            </div>
                        </div>
                    </div>
                <?php endforeach ?>
            </div>
        </div>
    <?php endif ?>
</div>

<script>
// Ganti gambar utama saat klik thumbnail
function gantiGambar(thumb) {
    document.getElementById('mainImg').src = thumb.src;
    document.querySelectorAll('.thumb-wrap img').forEach(t => t.classList.remove('active'));
    thumb.classList.add('active');
}

// Kontrol jumlah
function ubahQty(delta) {
    const inp = document.getElementById('qty');
    const max = parseInt(inp.max);
    const val = Math.max(1, Math.min(max, parseInt(inp.value) + delta));
    inp.value = val;
}

// Tambah ke keranjang dari halaman detail
function tambahKeranjangDetail(produkId) {
    const qty = parseInt(document.getElementById('qty').value);
    const btn = document.getElementById('btnTambah');
    btn.disabled = true;
    btn.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i>Menambahkan...';

    fetch(BASE_URL + '/api/keranjang.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({aksi: 'tambah', produk_id: produkId, jumlah: qty})
    })
    .then(r => r.json())
    .then(data => {
        if (data.sukses) {
            // Update badge keranjang
            document.querySelector('.badge-cart') && (document.querySelector('.badge-cart').textContent = data.jumlah_keranjang);
            Swal.fire({
                icon: 'success', title: 'Ditambahkan!',
                text: 'Produk berhasil masuk keranjang.',
                confirmButtonColor: '#f59e0b',
                showCancelButton: true,
                cancelButtonText: 'Lanjut Belanja',
                confirmButtonText: 'Lihat Keranjang'
            }).then(r => { if (r.isConfirmed) window.location = 'keranjang.php'; });
        } else {
            Swal.fire('Gagal', data.pesan, 'error');
        }
    })
    .catch(() => Swal.fire('Error', 'Koneksi gagal.', 'error'))
    .finally(() => {
        btn.disabled = false;
        btn.innerHTML = '<i class="fas fa-cart-plus me-2"></i>Tambah ke Keranjang';
    });
}

// Beli sekarang: tambah ke keranjang lalu redirect checkout
function beliSekarang(produkId) {
    const qty = parseInt(document.getElementById('qty').value);
    fetch(BASE_URL + '/api/keranjang.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({aksi: 'tambah', produk_id: produkId, jumlah: qty})
    })
    .then(r => r.json())
    .then(data => {
        if (data.sukses) window.location = 'checkout.php';
        else Swal.fire('Gagal', data.pesan, 'error');
    });
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
