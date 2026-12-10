<?php
$halamanFooter = basename($_SERVER['PHP_SELF'] ?? '');
$tampilMiniCart = !in_array($halamanFooter, ['keranjang.php', 'checkout.php'], true);
$miniCartData   = $cartSummary ?? getKeranjangSummary();
$miniTier1      = $minOrderKirim ?? getMinOrderPengiriman();
$miniTier2      = getTier2Ongkir();
$miniSub        = (float)$miniCartData['subtotal'];
$miniKurangT1   = max(0, $miniTier1 - $miniSub);
$miniKurangT2   = max(0, ($miniTier2 + 1) - $miniSub);
?>
<?php if ($tampilMiniCart): ?>
<!-- ====== FLOATING MINI-CART BAR (Keterangan Jumlah Pesanan Langsung) ====== -->
<div id="mini-cart-bar"
     style="position:fixed;bottom:18px;left:50%;transform:translateX(-50%);z-index:1040;
            width:min(94vw,680px);background:#0f172a;color:#fff;border-radius:14px;
            padding:12px 16px;box-shadow:0 10px 30px rgba(15,23,42,.35);
            border:1px solid rgba(245,158,11,.45);
            display:<?= $miniCartData['total_barang'] > 0 ? 'flex' : 'none' ?>;
            align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
    <div style="min-width:0">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="badge bg-warning text-dark fw-700" id="mc-count">
                <?= $miniCartData['total_jenis'] ?> jenis · <?= $miniCartData['total_barang'] ?> barang
            </span>
            <span class="fw-700 text-warning" id="mc-subtotal">
                <?= formatRupiah($miniSub) ?>
            </span>
        </div>
        <div style="font-size:11.5px;color:#cbd5e1;margin-top:2px" id="mc-sop-info">
            <?php if ($miniSub > $miniTier2): ?>
                <span class="text-success fw-600">✓ Gratis ongkir s.d. 40 km</span>
            <?php elseif ($miniSub >= $miniTier1): ?>
                <span class="text-success fw-600">✓ Gratis ongkir s.d. 20 km</span> · tambah <?= formatRupiah($miniKurangT2) ?> lagi untuk gratis s.d. 40 km
            <?php else: ?>
                Tarif normal · tambah <?= formatRupiah($miniKurangT1) ?> lagi untuk gratis ongkir s.d. 20 km
            <?php endif ?>
        </div>
    </div>
    <div class="d-flex align-items-center gap-2 ms-auto">
        <a href="<?= APP_URL ?>/keranjang.php" class="btn btn-sm btn-outline-light fw-600">
            Keranjang
        </a>
        <?php if (cekLogin()): ?>
            <a href="<?= APP_URL ?>/checkout.php" class="btn btn-sm btn-warning fw-700">
                Checkout <i class="fas fa-arrow-right ms-1"></i>
            </a>
        <?php else: ?>
            <a href="<?= APP_URL ?>/auth/login.php?next=checkout.php" class="btn btn-sm btn-warning fw-700">
                <i class="fas fa-sign-in-alt me-1"></i>Login &amp; Bayar
            </a>
        <?php endif ?>
    </div>
</div>
<?php endif ?>

<!-- ====== FLOATING WHATSAPP BUTTON ====== -->
<a href="https://wa.me/<?= WA_NUMBER ?>?text=Halo%20TB.%20Agung%20Jaya%2C%20saya%20ingin%20bertanya%20tentang%20produk."
   class="wa-float" target="_blank" title="Chat CS via WhatsApp">
    <i class="fab fa-whatsapp"></i>
    <span class="wa-tooltip">Hubungi CS</span>
</a>

<!-- ====== FOOTER ====== -->
<footer class="footer mt-5">
    <div class="footer-top">
        <div class="container">
            <div class="row g-4">

                <!-- Brand & Deskripsi -->
                <div class="col-lg-4 col-md-6">
                    <div class="footer-brand mb-3">
                        <i class="fas fa-hard-hat me-2"></i>
                        <span>TB. AGUNG JAYA</span>
                    </div>
                    <p class="footer-desc">
                        Toko bahan bangunan terlengkap dan terpercaya di Ngrambe, Kabupaten Ngawi.
                        Melayani pembelian grosir maupun eceran dengan kualitas terbaik.
                    </p>
                    <div class="footer-contact mt-3">
                        <p><i class="fas fa-map-marker-alt me-2 text-warning"></i><?= bersihkan(TOKO_ALAMAT) ?> (Plus Code: <?= bersihkan(TOKO_PLUS_CODE) ?>)</p>
                        <p><i class="fas fa-clock me-2 text-warning"></i><?= bersihkan(TOKO_JAM_BUKA) ?></p>
                        <p><i class="fab fa-whatsapp me-2 text-warning"></i>
                            <a href="https://wa.me/<?= WA_NUMBER ?>" target="_blank" class="text-white">
                                <?= bersihkan(APP_PHONE) ?>
                            </a>
                        </p>
                    </div>
                </div>

                <!-- Kategori Produk -->
                <div class="col-lg-2 col-md-3 col-6">
                    <h6 class="footer-title">Kategori</h6>
                    <ul class="footer-links">
                        <?php foreach ($kategoriList as $kat): ?>
                            <li>
                                <a href="<?= APP_URL ?>/katalog.php?kategori=<?= $kat['slug'] ?>">
                                    <?= bersihkan($kat['nama']) ?>
                                </a>
                            </li>
                        <?php endforeach ?>
                    </ul>
                </div>

                <!-- Informasi -->
                <div class="col-lg-2 col-md-3 col-6">
                    <h6 class="footer-title">Informasi</h6>
                    <ul class="footer-links">
                        <li><a href="<?= APP_URL ?>">Beranda</a></li>
                        <li><a href="<?= APP_URL ?>/katalog.php">Semua Produk</a></li>
                        <li><a href="<?= APP_URL ?>/kalkulator.php">Kalkulator Material</a></li>
                        <li><a href="<?= APP_URL ?>/pesanan.php">Lacak Pesanan</a></li>
                        <li><a href="<?= APP_URL ?>/retur.php">Pengembalian Barang</a></li>
                        <li><a href="<?= APP_URL ?>/auth/login.php">Login</a></li>
                        <li><a href="<?= APP_URL ?>/auth/register.php">Daftar Akun</a></li>
                    </ul>
                </div>

                <!-- Pembayaran & Pengiriman -->
                <div class="col-lg-4 col-md-6">
                    <h6 class="footer-title">Metode Pembayaran</h6>
                    <div class="payment-badges">
                        <span class="payment-badge">Transfer Bank</span>
                        <span class="payment-badge">BCA</span>
                        <span class="payment-badge">Mandiri</span>
                        <span class="payment-badge">BNI</span>
                        <span class="payment-badge">GoPay</span>
                        <span class="payment-badge">OVO</span>
                        <span class="payment-badge">DANA</span>
                        <span class="payment-badge">QRIS</span>
                    </div>

                    <h6 class="footer-title mt-3">Lokasi Toko</h6>
                    <!-- Peta mini menggunakan Leaflet + OpenStreetMap — tanpa API key -->
                    <div id="peta-footer" style="height:130px;border-radius:8px;overflow:hidden;border:1px solid rgba(255,255,255,.1)"></div>
                </div>

            </div>
        </div>
    </div>

    <div class="footer-bottom">
        <div class="container d-flex flex-wrap justify-content-between align-items-center">
            <p class="mb-0">&copy; <?= date('Y') ?> <?= APP_NAME ?>. Hak cipta dilindungi.</p>
        </div>
    </div>
</footer>

<!-- ====== SCRIPTS ====== -->
<!-- Bootstrap 5 JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<!-- SweetAlert2 untuk notifikasi cantik -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<!-- JavaScript Utama -->
<script src="<?= APP_URL ?>/assets/js/main.js"></script>

<?php if (isset($extraScript)) echo $extraScript; ?>

<!-- Peta Mini Footer — Leaflet + OpenStreetMap (tanpa API key) -->
<?php if (!defined('SKIP_FOOTER_MAP')): ?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js"></script>
<script>
(function() {
    const el = document.getElementById('peta-footer');
    if (!el) return;

    const LAT = <?= TOKO_LAT ?>;
    const LNG = <?= TOKO_LNG ?>;

    const m = L.map('peta-footer', {
        center: [LAT, LNG],
        zoom: 15,
        zoomControl: false,
        dragging: false,
        scrollWheelZoom: false,
        doubleClickZoom: false,
        touchZoom: false,
        attributionControl: false,
    });

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19
    }).addTo(m);

    // Marker toko di peta footer
    const ikon = L.divIcon({
        className: '',
        html: `<div style="width:26px;height:26px;background:#f59e0b;border-radius:50% 50% 50% 0;
                transform:rotate(-45deg);border:3px solid white;
                box-shadow:0 2px 8px rgba(0,0,0,.4)">
                <div style="position:absolute;width:10px;height:10px;background:white;
                border-radius:50%;top:50%;left:50%;transform:translate(-50%,-50%)"></div>
                </div>`,
        iconSize: [26,26], iconAnchor: [13,26],
    });

    L.marker([LAT, LNG], { icon: ikon })
     .addTo(m)
     .bindPopup('<b>TB. Agung Jaya</b><br><?= addslashes(TOKO_ALAMAT) ?><br><small>Plus Code: <?= addslashes(TOKO_PLUS_CODE) ?></small>');

    // Klik peta footer → buka OpenStreetMap di tab baru
    el.style.cursor = 'pointer';
    el.addEventListener('click', () => {
        window.open(
            `https://www.openstreetmap.org/?mlat=${LAT}&mlon=${LNG}#map=16/${LAT}/${LNG}`,
            '_blank'
        );
    });

    el.title = 'Klik untuk buka peta lebih besar';
})();
</script>
<?php endif ?>

<?php
$cfgPopupOngkir = getOngkirConfig();
$tarifKmFmt     = formatRupiah($cfgPopupOngkir['per_km']);
$minNormalFmt   = formatRupiah($cfgPopupOngkir['minimum']);
$contoh20Km     = formatRupiah(tarifNormalOngkir(20));
$contoh5Km      = formatRupiah(tarifNormalOngkir(5));
$contoh5KmDisc  = formatRupiah(round(0.5 * tarifNormalOngkir(5)));
$contoh1KmDisc  = formatRupiah(round(0.5 * tarifNormalOngkir(1)));
?>
<!-- ====== MODAL POPUP INFORMASI ATURAN ONGKOS KIRIM (Tugas 6) ====== -->
<div class="modal fade" id="modalInfoOngkir" tabindex="-1" aria-labelledby="modalInfoOngkirLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content border-0 shadow-lg" style="border-radius:16px;overflow:hidden;">
            <div class="modal-header bg-dark text-white border-0">
                <h5 class="modal-title fw-700" id="modalInfoOngkirLabel">
                    <i class="fas fa-truck text-warning me-2"></i>Aturan &amp; Perhitungan Ongkos Kirim
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-3 p-md-4">
                <p class="text-muted small mb-3">
                    Ongkos kirim dihitung dari <strong>total harga barang sebelum ongkir</strong> dan <strong>jarak pengantaran dari toko</strong>
                    (<?= bersihkan(TOKO_ALAMAT) ?>).
                    Tarif normal yang berlaku saat ini adalah <strong><?= $tarifKmFmt ?>/km</strong> dengan tarif minimum <strong><?= $minNormalFmt ?></strong>.
                </p>

                <div class="table-responsive mb-3">
                    <table class="table table-bordered table-sm align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Total Belanja Barang</th>
                                <th>Jarak Kirim</th>
                                <th>Biaya Ongkir</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="fw-600">Di bawah Rp 300.000</td>
                                <td>Berapa pun</td>
                                <td><strong>Tarif normal</strong> (<?= $tarifKmFmt ?>/km, min. <?= $minNormalFmt ?>)</td>
                            </tr>
                            <tr>
                                <td class="fw-600" rowspan="2">Rp 300.000 s.d. Rp 700.000</td>
                                <td>Sampai 20 km</td>
                                <td><span class="badge bg-success">GRATIS (Rp 0)</span></td>
                            </tr>
                            <tr>
                                <td>Lebih dari 20 km</td>
                                <td><strong>50% &times; tarif normal</strong> untuk kelebihan jarak <code>(jarak - 20) km</code></td>
                            </tr>
                            <tr>
                                <td class="fw-600" rowspan="2">Di atas Rp 700.000</td>
                                <td>Sampai 40 km</td>
                                <td><span class="badge bg-success">GRATIS (Rp 0)</span></td>
                            </tr>
                            <tr>
                                <td>Lebih dari 40 km</td>
                                <td><strong>50% &times; tarif normal</strong> untuk kelebihan jarak <code>(jarak - 40) km</code></td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="bg-light rounded-3 p-3 border small">
                    <div class="fw-700 text-dark mb-2">
                        <i class="fas fa-calculator text-warning me-1"></i>Contoh Perhitungan Ongkir:
                    </div>
                    <ul class="mb-0 ps-3 d-grid gap-1 text-secondary">
                        <li>
                            <strong>Belanja Rp 200.000, jarak 20 km:</strong>
                            Di bawah Rp 300.000 &rarr; kena tarif normal 20 km &times; <?= $tarifKmFmt ?> = <strong><?= $contoh20Km ?></strong>.
                        </li>
                        <li>
                            <strong>Belanja Rp 450.000, jarak 15 km:</strong>
                            Rentang Rp 300 rb–700 rb dan jarak &le; 20 km &rarr; <strong>GRATIS (Rp 0)</strong>.
                        </li>
                        <li>
                            <strong>Belanja Rp 450.000, jarak 25 km:</strong>
                            Kelebihan jarak = 25 - 20 = 5 km. Tarif normal 5 km = <?= $contoh5Km ?> &rarr; bayar 50% &times; <?= $contoh5Km ?> = <strong><?= $contoh5KmDisc ?></strong>.
                        </li>
                        <li>
                            <strong>Belanja Rp 800.000, jarak 35 km:</strong>
                            Di atas Rp 700 rb dan jarak &le; 40 km &rarr; <strong>GRATIS (Rp 0)</strong>.
                        </li>
                        <li>
                            <strong>Belanja Rp 800.000, jarak 41 km:</strong>
                            Kelebihan jarak = 41 - 40 = 1 km. Tarif normal 1 km (minimum) = <?= $minNormalFmt ?> &rarr; bayar 50% &times; <?= $minNormalFmt ?> = <strong><?= $contoh1KmDisc ?></strong>.
                        </li>
                    </ul>
                </div>
            </div>
            <div class="modal-footer border-0 bg-light">
                <span class="text-muted small me-auto"><i class="fas fa-store me-1 text-warning"></i>Ambil sendiri di toko: selalu Rp 0</span>
                <button type="button" class="btn btn-warning fw-700 px-4" data-bs-dismiss="modal">Mengerti</button>
            </div>
        </div>
    </div>
</div>

</body>
</html>
