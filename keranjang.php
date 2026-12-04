<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Keranjang Belanja';
$db        = getDB();
$summary   = getKeranjangSummary($db);

$keranjangItems = $summary['items'];
$subtotal       = $summary['subtotal'];
$totalJenis     = $summary['total_jenis'];
$totalBarang    = $summary['total_barang'];
$totalBerat     = $summary['total_berat'];

$minOrderKirim  = getMinOrderPengiriman();

$persenMinOrder = $minOrderKirim > 0 ? min(100, round(($subtotal / $minOrderKirim) * 100)) : 100;
$kurangMinOrder = max(0, $minOrderKirim - $subtotal);

require_once __DIR__ . '/includes/header.php';
?>

<div class="container py-4">
    <nav aria-label="breadcrumb" class="mb-3">
        <ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="<?= APP_URL ?>">Beranda</a></li>
            <li class="breadcrumb-item active">Keranjang Belanja</li>
        </ol>
    </nav>

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h2 class="section-title mb-1">Keranjang Belanja</h2>
            <?php if (!cekLogin()): ?>
                <div class="text-muted small">
                    <i class="fas fa-user-check text-success me-1"></i>
                    Belanja cepat sebagai <strong>Tamu (Tanpa Login)</strong>.
                    <a href="auth/login.php" class="text-warning fw-600 ms-1">Masuk akun</a> (opsional) untuk simpan riwayat otomatis.
                </div>
            <?php endif ?>
        </div>
        <a href="pesanan.php" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-search-location me-1"></i>Lacak Pesanan
        </a>
    </div>

    <?php if (empty($keranjangItems)): ?>
        <!-- Keranjang kosong -->
        <div class="text-center py-5">
            <i class="fas fa-shopping-cart" style="font-size:60px;color:#e2e8f0"></i>
            <h5 class="mt-3 text-muted">Keranjang Anda masih kosong</h5>
            <p class="text-muted small">Anda dapat langsung memesan produk bahan bangunan tanpa perlu membuat akun.</p>
            <a href="katalog.php" class="btn btn-warning mt-2">
                <i class="fas fa-store me-2"></i>Mulai Belanja
            </a>
        </div>

    <?php else: ?>
        <div class="row g-4">
            <!-- ====== DAFTAR ITEM ====== -->
            <div class="col-lg-8">
                <!-- Banner Ambang Gratis Ongkir -->
                <div class="card border-0 shadow-sm mb-3" style="border-left:4px solid <?= $kurangMinOrder > 0 ? '#f59e0b' : '#22c55e' ?> !important">
                    <div class="card-body py-3">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-1">
                            <span class="fw-700 small">
                                <i class="fas fa-truck me-1 text-warning"></i>
                                Gratis Ongkir Mulai: <?= formatRupiah($minOrderKirim) ?>
                            </span>
                            <span id="badge-min-order" class="badge <?= $kurangMinOrder > 0 ? 'bg-warning text-dark' : 'bg-success' ?>">
                                <?= $kurangMinOrder > 0 ? 'Kurang ' . formatRupiah($kurangMinOrder) . ' untuk gratis ongkir' : 'Gratis Ongkir ✓' ?>
                            </span>
                        </div>
                        <div class="progress mb-2" style="height:8px">
                            <div id="bar-min-order" class="progress-bar <?= $kurangMinOrder > 0 ? 'bg-warning' : 'bg-success' ?>"
                                 style="width: <?= $persenMinOrder ?>%"></div>
                        </div>
                        <div class="text-muted" style="font-size:12px" id="ket-min-order">
                            <?php if ($kurangMinOrder > 0): ?>
                                Layanan antar tersedia dengan ongkir berdasarkan jarak. Tambah belanja <strong class="text-dark"><?= formatRupiah($kurangMinOrder) ?></strong> lagi agar ongkir gratis, atau pilih <strong>Ambil di Toko</strong>.
                            <?php else: ?>
                                Subtotal memenuhi ambang gratis ongkir untuk layanan antar. Anda juga dapat memilih <strong>Ambil di Toko</strong>.
                            <?php endif ?>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-3">
                    <span class="text-muted small">
                        Menampilkan <strong id="hdr-total-jenis"><?= $totalJenis ?></strong> jenis produk
                        (<strong id="hdr-total-barang"><?= $totalBarang ?></strong> total barang · <?= number_format($totalBerat, 1) ?> kg)
                    </span>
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
                                    <?= formatRupiah($item['harga']) ?>/<?= bersihkan($item['satuan']) ?>
                                    <span class="ms-2 badge bg-light text-dark border">Stok: <?= $item['stok'] ?></span>
                                </div>

                                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
                                    <!-- Qty control -->
                                    <div class="qty-control">
                                        <button class="qty-btn" type="button"
                                                onclick="ubahItem(<?= $item['produk_id'] ?>, -1)">−</button>
                                        <input type="number" id="qty-<?= $item['produk_id'] ?>"
                                               class="qty-input" value="<?= $item['jumlah'] ?>"
                                               min="1" max="<?= $item['stok'] ?>"
                                               onchange="updateItem(<?= $item['produk_id'] ?>, this.value)">
                                        <button class="qty-btn" type="button"
                                                onclick="ubahItem(<?= $item['produk_id'] ?>, 1)">+</button>
                                    </div>

                                    <!-- Subtotal & hapus -->
                                    <div class="d-flex align-items-center gap-3">
                                        <span class="fw-700 text-warning" id="sub-<?= $item['produk_id'] ?>">
                                            <?= formatRupiah($item['jumlah'] * $item['harga']) ?>
                                        </span>
                                        <button class="btn btn-sm btn-outline-danger" title="Hapus" type="button"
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
                        <span>Jumlah Produk</span>
                        <span><strong id="total-jenis"><?= $totalJenis ?></strong> jenis (<strong id="total-item"><?= $totalBarang ?></strong> barang)</span>
                    </div>
                    <div class="summary-row">
                        <span>Subtotal</span>
                        <span id="subtotal-txt"><?= formatRupiah($subtotal) ?></span>
                    </div>
                    <div class="summary-row text-muted small">
                        <span>Ongkos Kirim</span>
                        <span>Dihitung saat checkout</span>
                    </div>

                    <hr class="divider">

                    <div class="summary-row total">
                        <span>Total Sementara</span>
                        <span id="total-txt"><?= formatRupiah($subtotal) ?></span>
                    </div>

                    <!-- Estimasi Ditentukan Admin -->
                    <div class="alert alert-light border mt-3 mb-3 p-2 small">
                        <div class="fw-700 text-dark mb-1">
                            <i class="fas fa-clock text-warning me-1"></i>Estimasi Pengiriman / Pengambilan
                        </div>
                        <div class="text-muted">Waktu akan diinformasikan admin setelah pesanan dikonfirmasi.</div>
                    </div>

                    <a href="<?= APP_URL ?>/checkout.php" class="btn btn-warning w-100 py-2 fw-700">
                        <i class="fas fa-credit-card me-2"></i>Lanjut Checkout (<?= cekLogin() ? 'Akun' : 'Tanpa Login' ?>)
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
const MIN_ORDER_KIRIM = <?= (float)$minOrderKirim ?>;

function fmt(n) {
    return 'Rp ' + Math.round(n).toLocaleString('id-ID');
}

function sinkronSummaryUI(d) {
    document.getElementById('subtotal-txt').textContent = fmt(d.subtotal);
    document.getElementById('total-txt').textContent    = fmt(d.subtotal);
    document.getElementById('total-item').textContent   = d.jumlah_keranjang;
    document.getElementById('total-jenis').textContent  = d.total_jenis;

    const hdrJenis  = document.getElementById('hdr-total-jenis');
    const hdrBarang = document.getElementById('hdr-total-barang');
    if (hdrJenis)  hdrJenis.textContent  = d.total_jenis;
    if (hdrBarang) hdrBarang.textContent = d.jumlah_keranjang;

    if (typeof updateBadgeKeranjang === 'function') {
        updateBadgeKeranjang(d.jumlah_keranjang);
    }

    // Update progress toward the free-shipping threshold
    const kurang = Math.max(0, MIN_ORDER_KIRIM - d.subtotal);
    const persen = MIN_ORDER_KIRIM > 0 ? Math.min(100, Math.round((d.subtotal / MIN_ORDER_KIRIM) * 100)) : 100;
    const badge  = document.getElementById('badge-min-order');
    const bar    = document.getElementById('bar-min-order');
    const ket    = document.getElementById('ket-min-order');
    if (badge && bar && ket) {
        bar.style.width = persen + '%';
        if (kurang > 0) {
            badge.className = 'badge bg-warning text-dark';
            badge.textContent = 'Kurang ' + fmt(kurang) + ' untuk gratis ongkir';
            bar.className = 'progress-bar bg-warning';
            ket.innerHTML = 'Layanan antar tersedia dengan ongkir berdasarkan jarak. Tambah belanja <strong class="text-dark">' + fmt(kurang) + '</strong> lagi agar ongkir gratis, atau pilih <strong>Ambil di Toko</strong>.';
        } else {
            badge.className = 'badge bg-success';
            badge.textContent = 'Gratis Ongkir ✓';
            bar.className = 'progress-bar bg-success';
            ket.innerHTML = 'Subtotal memenuhi ambang gratis ongkir untuk layanan antar. Anda juga dapat memilih <strong>Ambil di Toko</strong>.';
        }
    }
}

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
            document.getElementById('qty-' + produkId).defaultValue = jumlah;
            sinkronSummaryUI(d);
        } else {
            Swal.fire('Gagal', d.pesan, 'warning');
            document.getElementById('qty-' + produkId).value =
                document.getElementById('qty-' + produkId).defaultValue;
        }
    });
}

function ubahItem(produkId, delta) {
    const inp = document.getElementById('qty-' + produkId);
    const max = parseInt(inp.max);
    const val = Math.max(1, Math.min(max, parseInt(inp.value) + delta));
    inp.value = val;
    updateItem(produkId, val);
}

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
                sinkronSummaryUI(d);
                if (d.jumlah_keranjang === 0) location.reload();
            }
        });
    });
}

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
