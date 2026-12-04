<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle      = 'Toko Bahan Bangunan Terlengkap';
$produkTerlaris = getProdukUnggulan(8);
$kategoriList   = getKategori();

require_once __DIR__ . '/includes/header.php';
?>

<!-- ====== HERO BANNER ====== -->
<section class="hero-banner">
    <div class="container position-relative z-1">
        <div class="row align-items-center">
            <div class="col-lg-6">
                <span class="hero-badge">🏗️ Terpercaya Sejak 2010</span>
                <h1 class="hero-title">
                    Bangun Impian Anda<br>
                    <span style="color:var(--primary)">Bersama TB Agung Jaya</span>
                </h1>
                <p class="hero-sub">
                    Ribuan produk bahan bangunan berkualitas SNI tersedia untuk Anda.
                    Pesan online, diantar ke lokasi konstruksi Anda.
                </p>
                <div class="d-flex gap-3 flex-wrap">
                    <a href="katalog.php" class="btn btn-warning btn-lg px-4">
                        <i class="fas fa-store me-2"></i>Belanja Sekarang
                    </a>
                    <a href="kalkulator.php" class="btn btn-outline-light btn-lg px-4">
                        <i class="fas fa-calculator me-2"></i>Kalkulator Material
                    </a>
                </div>
                <div class="row mt-4 g-3">
                    <?php
                    $stats = [
                        ['500+',   'Produk Tersedia', 'box'],
                        ['5.000+', 'Pelanggan Puas',  'users'],
                        ['Gratis', 'Ongkir s/d 5km',  'truck'],
                    ];
                    foreach ($stats as [$angka, $label, $icon]):
                    ?>
                        <div class="col-4">
                            <div class="text-center">
                                <div class="h4 mb-0 text-warning fw-800"><?= $angka ?></div>
                                <div class="small text-white-50"><?= $label ?></div>
                            </div>
                        </div>
                    <?php endforeach ?>
                </div>
            </div>
            <div class="col-lg-6 d-none d-lg-flex justify-content-center">
                <img src="https://images.unsplash.com/photo-1504307651254-35680f356dfd?w=600"
                     alt="Bahan Bangunan" class="img-fluid rounded-lg shadow-lg"
                     style="max-height:380px; object-fit:cover;">
            </div>
        </div>
    </div>
</section>

<!-- ====== FITUR UNGGULAN ====== -->
<section class="py-4 bg-white border-bottom">
    <div class="container">
        <div class="row text-center g-3">
            <?php
            $fitur = [
                ['truck',      '#22c55e', 'Pengiriman Cepat', 'Diantar ke lokasi Anda'],
                ['shield-alt', '#3b82f6', 'Produk Bergaransi', '100% asli dan SNI'],
                ['headset',    '#f59e0b', 'CS 24/7',           'Siap via WhatsApp'],
                ['undo',       '#ef4444', 'Retur Mudah',       'Barang rusak dapat diretur'],
            ];
            foreach ($fitur as [$icon, $color, $judul, $sub]):
            ?>
                <div class="col-6 col-md-3">
                    <div class="d-flex align-items-center gap-3 p-2">
                        <div style="width:44px;height:44px;background:<?= $color ?>20;border-radius:10px;
                             display:flex;align-items:center;justify-content:center;flex-shrink:0">
                            <i class="fas fa-<?= $icon ?>" style="color:<?= $color ?>;font-size:18px"></i>
                        </div>
                        <div class="text-start">
                            <div class="fw-600" style="font-size:13px"><?= $judul ?></div>
                            <div class="text-muted" style="font-size:11px"><?= $sub ?></div>
                        </div>
                    </div>
                </div>
            <?php endforeach ?>
        </div>
    </div>
</section>

<!-- ====== KATEGORI PRODUK ====== -->
<section class="py-5">
    <div class="container">
        <div class="d-flex align-items-end justify-content-between mb-4">
            <div>
                <h2 class="section-title">Kategori Produk</h2>
                <p class="section-subtitle">Temukan bahan bangunan berdasarkan kategori</p>
            </div>
            <a href="katalog.php" class="btn btn-outline-warning btn-sm">
                Semua Produk <i class="fas fa-arrow-right ms-1"></i>
            </a>
        </div>

        <div class="row row-cols-2 row-cols-md-4 row-cols-lg-8 g-3">
            <?php foreach ($kategoriList as $kat): ?>
                <div class="col">
                    <!--
                        ✅ TAUTAN KATEGORI DIPERBAIKI
                        Setiap kartu mengirimkan slug kategori sebagai parameter GET:
                        katalog.php?kategori={slug}
                        Contoh: katalog.php?kategori=semen
                                katalog.php?kategori=besi-baja
                    -->
                    <a href="katalog.php?kategori=<?= urlencode($kat['slug']) ?>"
                       class="kat-card d-block"
                       title="Lihat produk <?= bersihkan($kat['nama']) ?>">
                        <div class="kat-icon">
                            <i class="fas <?= bersihkan($kat['icon']) ?>"></i>
                        </div>
                        <div class="kat-nama"><?= bersihkan($kat['nama']) ?></div>
                    </a>
                </div>
            <?php endforeach ?>
        </div>
    </div>
</section>

<!-- ====== PRODUK TERLARIS ====== -->
<section class="py-5 bg-white">
    <div class="container">
        <div class="d-flex align-items-end justify-content-between mb-4">
            <div>
                <h2 class="section-title">Produk Terlaris</h2>
                <p class="section-subtitle">Paling banyak dibeli oleh pelanggan kami</p>
            </div>
            <a href="katalog.php" class="btn btn-outline-warning btn-sm">
                Lihat Semua <i class="fas fa-arrow-right ms-1"></i>
            </a>
        </div>
        <div class="row row-cols-2 row-cols-md-3 row-cols-lg-4 g-3">
            <?php foreach ($produkTerlaris as $p): ?>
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
                            <div class="kat-label"><?= bersihkan($p['kategori_nama']) ?></div>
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
                                    Stok: <?= $p['stok'] ?> <?= $p['satuan'] ?>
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
    </div>
</section>

<!-- ====== BANNER KALKULATOR ====== -->
<section class="py-5">
    <div class="container">
        <div class="row align-items-center rounded-lg p-4 p-md-5 text-white"
             style="background:linear-gradient(135deg,#1e293b,#0f172a)">
            <div class="col-md-8">
                <h3 class="fw-700 mb-2">🧮 Tidak Tahu Berapa Kebutuhan Material?</h3>
                <p class="text-white-50 mb-0">
                    Gunakan <strong class="text-warning">Kalkulator Material</strong> kami untuk estimasi
                    kebutuhan semen, pasir, bata, dan cat berdasarkan luas bangunan — gratis!
                </p>
            </div>
            <div class="col-md-4 text-md-end mt-3 mt-md-0">
                <a href="kalkulator.php" class="btn btn-warning btn-lg">
                    <i class="fas fa-calculator me-2"></i>Hitung Sekarang
                </a>
            </div>
        </div>
    </div>
</section>

<!-- ====== TESTIMONI ====== -->
<section class="py-5 bg-white">
    <div class="container">
        <div class="text-center mb-5">
            <h2 class="section-title mx-auto" style="display:block;text-align:center">
                Apa Kata Pelanggan Kami
            </h2>
        </div>
        <div class="row g-4">
            <?php
            $testimoni = [
                ['Ryan', 'Kontraktor',
                 'Harga bersaing, kualitas terjamin. Semen Holcim yang saya beli selalu konsisten mutunya. Recommended!', 5],
                ['Agizni', 'Ibu Rumah Tangga',
                 'Proses checkout mudah, ongkos kirim langsung terhitung otomatis. Barang tiba 2 jam setelah order!', 5],
                ['Firman', 'Developer Perumahan',
                 'Beli dalam jumlah besar tetap dapat harga kompetitif. Staf CS sangat responsif via WhatsApp.', 4],
            ];
            foreach ($testimoni as [$nama, $profesi, $teks, $bintang]):
            ?>
                <div class="col-md-4">
                    <div class="card border-0 shadow-sm h-100 p-4"
                         style="border-radius:var(--radius-lg)">
                        <div class="text-warning mb-3">
                            <?= str_repeat('<i class="fas fa-star"></i>', $bintang) ?>
                        </div>
                        <p class="text-muted mb-4">"<?= $teks ?>"</p>
                        <div class="d-flex align-items-center gap-3">
                            <div style="width:44px;height:44px;background:var(--primary);
                                 border-radius:50%;display:flex;align-items:center;
                                 justify-content:center;color:white;font-weight:700">
                                <?= strtoupper(substr($nama, 4, 1)) ?>
                            </div>
                            <div>
                                <div class="fw-600"><?= $nama ?></div>
                                <div class="text-muted" style="font-size:12px"><?= $profesi ?></div>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach ?>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
