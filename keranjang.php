<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Keranjang Belanja';

// Ambil isi keranjang jika sudah login
$keranjangItems = [];
$subtotal       = 0;
if (cekLogin()) {
    $db   = getDB();
    $stmt = $db->prepare(
        'SELECT k.*, p.nama, p.harga, p.stok, p.satuan, p.gambar_utama, p.status, p.slug
         FROM keranjang k JOIN produk p ON p.id = k.produk_id
         WHERE k.pengguna_id = ? ORDER BY k.created_at DESC'
    );
    $stmt->execute([$_SESSION['pengguna_id']]);
    $keranjangItems = $stmt->fetchAll();
    foreach ($keranjangItems as $item) {
        $subtotal += $item['jumlah'] * $item['harga'];
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<div class="container py-4">
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= APP_URL ?>">Beranda</a></li>
            <li class="breadcrumb-item active">Keranjang Belanja</li>
        </ol>
    </nav>

    <h2 class="section-title mb-4">Keranjang Belanja</h2>

    <?php if (!cekLogin()): ?>
        <!-- Belum login -->
        <div class="text-center py-5">
            <i class="fas fa-shopping-cart" style="font-size:60px;color:#e2e8f0"></i>
            <h5 class="mt-3 text-muted">Silakan login untuk melihat keranjang</h5>
            <a href="auth/login.php" class="btn btn-warning mt-3">
                <i class="fas fa-sign-in-alt me-2"></i>Login Sekarang
            </a>
        </div>

    <?php elseif (empty($keranjangItems)): ?>
        <!-- Keranjang kosong -->
        <div class="text-center py-5">
            <i class="fas fa-shopping-cart" style="font-size:60px;color:#e2e8f0"></i>
            <h5 class="mt-3 text-muted">Keranjang Anda masih kosong</h5>
            <a href="katalog.php" class="btn btn-warning mt-3">
                <i class="fas fa-store me-2"></i>Mulai Belanja
            </a>
        </div>

    <?php else: ?>
        <div class="row g-4">
            <!-- ====== DAFTAR ITEM ====== -->
            <div class="col-lg-8">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="text-muted"><?= count($keranjangItems) ?> produk</span>
                    <button class="btn btn-outline-danger btn-sm" onclick="kosongkanKeranjang()">
                        <i class="fas fa-trash me-1"></i>Kosongkan
                    </button>
                </div>

                <?php foreach ($keranjangItems as $item): ?>
                    <div class="keranjang-item" id="item-<?= $item['produk_id'] ?>">
                        <div class="d-flex gap-3 align-items-start">
                            <!-- Gambar -->
                            <a href="produk.php?slug=<?= $item['slug'] ?>">
                                <img src="<?= $item['gambar_utama'] ? UPLOAD_URL . $item['gambar_utama'] : 'https://via.placeholder.com/80?text=img' ?>"
                                     class="rounded" style="width:80px;height:80px;object-fit:cover">
                            </a>

                            <!-- Info -->
                            <div class="flex-grow-1">
                                <a href="produk.php?slug=<?= $item['slug'] ?>" class="text-decoration-none text-dark fw-600">
                                    <?= bersihkan($item['nama']) ?>
                                </a>
                                <div class="text-muted small mb-2">
                                    <?= formatRupiah($item['harga']) ?>/<?= $item['satuan'] ?>
                                </div>

                                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                                    <!-- Qty control -->
                                    <div class="qty-control">
                                        <button class="qty-btn"
                                                onclick="ubahItem(<?= $item['produk_id'] ?>, -1)">−</button>
                                        <input type="number" id="qty-<?= $item['produk_id'] ?>"
                                               class="qty-input" value="<?= $item['jumlah'] ?>"
                                               min="1" max="<?= $item['stok'] ?>"
                                               onchange="updateItem(<?= $item['produk_id'] ?>, this.value)">
                                        <button class="qty-btn"
                                                onclick="ubahItem(<?= $item['produk_id'] ?>, 1)">+</button>
                                    </div>

                                    <!-- Subtotal & hapus -->
                                    <div class="d-flex align-items-center gap-3">
                                        <span class="fw-700 text-warning" id="sub-<?= $item['produk_id'] ?>">
                                            <?= formatRupiah($item['jumlah'] * $item['harga']) ?>
                                        </span>
                                        <button class="btn btn-sm btn-outline-danger" title="Hapus"
                                                onclick="hapusItem(<?= $item['produk_id'] ?>)">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </div>
                                </div>

                                <?php if ($item['stok'] < $item['jumlah']): ?>
                                    <div class="alert alert-danger p-1 mt-2 small mb-0">
                                        <i class="fas fa-exclamation-triangle me-1"></i>
                                        Stok tersisa <?= $item['stok'] ?> unit. Perbarui jumlah.
                                    </div>
                                <?php endif ?>
                            </div>
                        </div>
                    </div>
                <?php endforeach ?>
            </div>

            <!-- ====== RINGKASAN ORDER ====== -->
            <div class="col-lg-4">
                <div class="order-summary">
                    <h5 class="fw-700 mb-3">Ringkasan Pesanan</h5>

                    <div class="summary-row">
                        <span>Subtotal (<span id="total-item"><?= count($keranjangItems) ?></span> produk)</span>
                        <span id="subtotal-txt"><?= formatRupiah($subtotal) ?></span>
                    </div>
                    <div class="summary-row text-muted small">
                        <span>Ongkos Kirim</span>
                        <span>Dihitung saat checkout</span>
                    </div>

                    <hr class="divider">

                    <div class="summary-row total">
                        <span>Total</span>
                        <span id="total-txt"><?= formatRupiah($subtotal) ?></span>
                    </div>

                    <a href="<?= APP_URL ?>/checkout.php" class="btn btn-warning w-100 py-2 mt-3 fw-700">
                        <i class="fas fa-credit-card me-2"></i>Lanjut Checkout
                    </a>
                    <a href="katalog.php" class="btn btn-outline-secondary w-100 mt-2">
                        <i class="fas fa-arrow-left me-2"></i>Lanjut Belanja
                    </a>

                    <!-- Info keamanan -->
                    <div class="mt-3 text-center text-muted" style="font-size:12px">
                        <i class="fas fa-lock text-success me-1"></i>
                        Transaksi aman & terenkripsi
                    </div>
                </div>
            </div>
        </div>
    <?php endif ?>
</div>

<script>
// Format rupiah (untuk update UI)
function fmt(n) {
    return 'Rp ' + Math.round(n).toLocaleString('id-ID');
}

// Kirim perubahan jumlah ke server
function updateItem(produkId, jumlah) {
    jumlah = parseInt(jumlah);
    if (isNaN(jumlah) || jumlah < 1) return;
    fetch(BASE_URL + '/api/keranjang.php', {
        method: 'POST',
        headers: {'Content-Type':'application/json'},
        body: JSON.stringify({aksi:'update', produk_id: produkId, jumlah})
    })
    .then(r => r.json())
    .then(d => {
        if (d.sukses) {
            document.getElementById('sub-' + produkId).textContent = fmt(d.item_subtotal);
            document.getElementById('subtotal-txt').textContent = fmt(d.subtotal);
            document.getElementById('total-txt').textContent    = fmt(d.subtotal);
        } else {
            Swal.fire('Gagal', d.pesan, 'warning');
            // Reset qty ke nilai sebelumnya
            document.getElementById('qty-' + produkId).value =
                document.getElementById('qty-' + produkId).defaultValue;
        }
    });
}

// Tambah / kurang via tombol ±
function ubahItem(produkId, delta) {
    const inp = document.getElementById('qty-' + produkId);
    const max = parseInt(inp.max);
    const val = Math.max(1, Math.min(max, parseInt(inp.value) + delta));
    inp.value = val;
    updateItem(produkId, val);
}

// Hapus item dari keranjang
function hapusItem(produkId) {
    Swal.fire({
        title: 'Hapus produk ini?',
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        cancelButtonText: 'Batal',
        confirmButtonText: 'Hapus',
    }).then(r => {
        if (!r.isConfirmed) return;
        fetch(BASE_URL + '/api/keranjang.php', {
            method: 'POST',
            headers: {'Content-Type':'application/json'},
            body: JSON.stringify({aksi:'hapus', produk_id: produkId})
        })
        .then(r => r.json())
        .then(d => {
            if (d.sukses) {
                document.getElementById('item-' + produkId).remove();
                document.getElementById('subtotal-txt').textContent = fmt(d.subtotal);
                document.getElementById('total-txt').textContent    = fmt(d.subtotal);
                document.getElementById('total-item').textContent   = d.jumlah_keranjang;
                // Badge navbar
                const badge = document.querySelector('.badge-cart');
                if (badge) badge.textContent = d.jumlah_keranjang;
                if (d.jumlah_keranjang === 0) location.reload();
            }
        });
    });
}

// Kosongkan seluruh keranjang
function kosongkanKeranjang() {
    Swal.fire({
        title: 'Kosongkan keranjang?',
        text: 'Semua produk akan dihapus.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#ef4444',
        confirmButtonText: 'Ya, kosongkan',
        cancelButtonText: 'Batal',
    }).then(r => {
        if (!r.isConfirmed) return;
        fetch(BASE_URL + '/api/keranjang.php', {
            method: 'POST',
            headers: {'Content-Type':'application/json'},
            body: JSON.stringify({aksi:'kosongkan'})
        }).then(() => location.reload());
    });
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
