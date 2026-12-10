<?php
// ============================================================
// FILE: includes/header.php
// Header utama — Navbar 2 baris:
//   Baris 1: Logo | Search | Keranjang | Masuk/User
//   Baris 2: Beranda | Kategori | Semua Produk | Kalkulator
// ============================================================
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

$cartSummary     = getKeranjangSummary();
$jumlahKeranjang = (int)$cartSummary['total_barang'];
$kategoriList    = getKategori();
$pengguna        = getPengguna();
$minOrderKirim   = getMinOrderPengiriman();
$pageTitle = isset($pageTitle) ? $pageTitle . ' — ' . APP_NAME : APP_NAME;

// Tentukan halaman aktif untuk highlight nav
$halamanSaat = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="TB. Agung Jaya — Toko Bahan Bangunan Terlengkap dan Terpercaya di Ngrambe, Ngawi">
    <title><?= bersihkan($pageTitle) ?></title>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">

    <style>
        /* ====== TOPBAR ====== */
        .topbar {
            background: var(--dark, #0f172a);
            color: rgba(255,255,255,.8);
            font-size: 12px;
            padding: 6px 0;
            border-bottom: 1px solid rgba(255,255,255,.06);
        }
        .topbar a { color: rgba(255,255,255,.8); text-decoration: none; transition: color .2s; }
        .topbar a:hover { color: #f59e0b; }

        /* ====== HEADER WRAPPER — 2 baris ====== */
        .site-header {
            background: white;
            box-shadow: 0 2px 12px rgba(0,0,0,.08);
            position: sticky;
            top: 0;
            z-index: 1030;
        }

        /* ====== BARIS 1: Logo + Search + Aksi ====== */
        .header-row1 {
            padding: 10px 0;
            border-bottom: 1px solid #f1f5f9;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        /* Logo */
        .navbar-brand {
            display: flex; align-items: center; gap: 10px;
            text-decoration: none; flex-shrink: 0;
        }
        .logo-icon {
            width: 40px; height: 40px;
            background: #f59e0b;
            border-radius: 10px;
            display: flex; align-items: center; justify-content: center;
            color: white; font-size: 18px;
            flex-shrink: 0;
        }
        .logo-name { font-size: 20px; font-weight: 800; color: #1e293b; letter-spacing: .5px; }
        .logo-sub  { font-size: 20px; font-weight: 400; color: #f59e0b; }

        /* Search bar baris 1 */
        .header-search {
            flex: 1;
            min-width: 0;
        }
        .header-search form { display: flex; }
        .header-search input {
            border: 2px solid #f59e0b;
            border-right: none;
            border-radius: 10px 0 0 10px !important;
            padding: 9px 16px;
            font-size: 14px;
            flex: 1;
            min-width: 0;
        }
        .header-search input:focus { box-shadow: none; border-color: #d97706; }
        .header-search button {
            background: #f59e0b; border: 2px solid #f59e0b;
            border-left: none;
            border-radius: 0 10px 10px 0 !important;
            color: white; padding: 9px 18px;
        }
        .header-search button:hover { background: #d97706; }

        /* Aksi kanan baris 1 */
        .header-actions {
            display: flex; align-items: center; gap: 8px; flex-shrink: 0;
        }

        /* Tombol keranjang */
        .btn-cart {
            position: relative; font-size: 18px;
            padding: 8px 12px; border-radius: 10px;
            border: 2px solid #f59e0b; color: #f59e0b;
            background: white; text-decoration: none;
            transition: all .2s;
        }
        .btn-cart:hover { background: #fef3c7; color: #d97706; }
        .badge-cart {
            position: absolute; top: -6px; right: -6px;
            width: 20px; height: 20px; border-radius: 50%;
            background: #ef4444; color: white;
            font-size: 10px; font-weight: 700;
            display: flex; align-items: center; justify-content: center;
        }

        /* Tombol Masuk di kanan atas */
        .btn-masuk {
            background: #f59e0b; border: 2px solid #f59e0b;
            color: white; font-weight: 700; font-size: 13px;
            padding: 8px 18px; border-radius: 10px;
            text-decoration: none; white-space: nowrap;
            transition: all .2s;
        }
        .btn-masuk:hover { background: #d97706; border-color: #d97706; color: white; }

        /* Dropdown user */
        .btn-user {
            background: #f59e0b; border: 2px solid #f59e0b;
            color: white; font-weight: 700; font-size: 13px;
            padding: 8px 14px; border-radius: 10px;
            cursor: pointer;
        }
        .btn-user:hover { background: #d97706; }

        /* Toggle hamburger mobile */
        .btn-toggler {
            display: none;
            background: none; border: 2px solid #e2e8f0;
            border-radius: 8px; padding: 6px 10px;
            color: #64748b; cursor: pointer;
        }

        /* ====== BARIS 2: NAVIGATION MENU ====== */
        .header-row2 {
            background: #f8fafc;
            border-top: 1px solid #f1f5f9;
        }
        .nav-menu {
            display: flex;
            align-items: center;
            list-style: none;
            margin: 0; padding: 0;
            gap: 2px;
        }
        .nav-menu > li > a,
        .nav-menu > li > button {
            display: flex; align-items: center; gap: 5px;
            padding: 10px 16px;
            font-size: 14px; font-weight: 600;
            color: #475569;
            text-decoration: none;
            border-radius: 8px;
            border: none; background: none;
            cursor: pointer;
            transition: all .2s;
            white-space: nowrap;
        }
        .nav-menu > li > a:hover,
        .nav-menu > li > button:hover {
            color: #f59e0b;
            background: #fef3c7;
        }
        .nav-menu > li > a.aktif,
        .nav-menu > li > a.active {
            color: #f59e0b;
            background: #fef3c7;
        }

        /* Dropdown kategori pada nav-menu */
        .nav-dropdown { position: relative; }
        .nav-dropdown-menu {
            display: none;
            position: absolute;
            top: 100%; left: 0;
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            box-shadow: 0 8px 32px rgba(0,0,0,.12);
            min-width: 220px;
            padding: 8px 0;
            z-index: 1050;
        }
        .nav-dropdown:hover .nav-dropdown-menu,
        .nav-dropdown.open .nav-dropdown-menu { display: block; }
        .nav-dropdown-menu a {
            display: flex; align-items: center; gap: 10px;
            padding: 9px 18px;
            font-size: 13px; color: #475569;
            text-decoration: none;
            transition: background .15s;
        }
        .nav-dropdown-menu a:hover { background: #fef3c7; color: #f59e0b; }
        .nav-dropdown-menu a i { width: 16px; text-align: center; color: #f59e0b; }

        /* Chevron ikon dropdown */
        .chevron { font-size: 10px; transition: transform .2s; }
        .nav-dropdown:hover .chevron { transform: rotate(180deg); }

        /* ====== MOBILE ====== */
        .mobile-nav {
            display: none;
            padding: 10px 0 14px;
            background: white;
            border-top: 1px solid #f1f5f9;
        }
        .mobile-nav.open { display: block; }
        .mobile-nav a {
            display: flex; align-items: center; gap: 10px;
            padding: 10px 16px;
            font-size: 14px; font-weight: 600; color: #475569;
            text-decoration: none; border-radius: 8px;
            transition: all .2s;
        }
        .mobile-nav a:hover { background: #fef3c7; color: #f59e0b; }
        .mobile-nav .divider { height: 1px; background: #f1f5f9; margin: 6px 0; }
        .mobile-nav .mobile-sub-title {
            font-size: 11px; font-weight: 700; text-transform: uppercase;
            color: #94a3b8; letter-spacing: .8px;
            padding: 6px 16px 2px;
        }
        .mobile-search { padding: 0 12px 8px; }
        .mobile-search form { display: flex; gap: 6px; }
        .mobile-search input {
            flex: 1; border: 2px solid #f59e0b;
            border-radius: 8px; padding: 8px 12px; font-size: 14px;
        }
        .mobile-search button {
            background: #f59e0b; border: 2px solid #f59e0b;
            color: white; border-radius: 8px; padding: 8px 14px;
        }

        @media (max-width: 991px) {
            .header-search { display: none; }
            .btn-toggler  { display: flex; align-items: center; }
            .header-row2  { display: none; }
        }
        @media (max-width: 576px) {
            .logo-name, .logo-sub { font-size: 16px; }
            .logo-icon { width: 34px; height: 34px; font-size: 15px; }
            .btn-masuk { padding: 7px 12px; font-size: 12px; }
        }
    </style>
    <!-- Inject APP_URL ke JavaScript agar tidak hardcoded -->
    <script>
        const APP_URL = '<?= APP_URL ?>';
    </script>
</head>
<body>

<!-- ====== TOPBAR INFO ====== -->
<div class="topbar d-none d-md-block">
    <div class="container d-flex justify-content-between align-items-center">
        <div class="d-flex align-items-center gap-3 flex-wrap">
            <span><i class="fas fa-clock me-1 text-warning"></i> <?= bersihkan(TOKO_JAM_BUKA) ?></span>
            <span><i class="fas fa-map-marker-alt me-1 text-warning"></i> <?= bersihkan(TOKO_ALAMAT) ?> (Plus Code: <?= bersihkan(TOKO_PLUS_CODE) ?>)</span>
        </div>
        <div class="d-flex align-items-center gap-3">
            <a href="https://wa.me/<?= WA_NUMBER ?>" target="_blank">
                <i class="fab fa-whatsapp me-1"></i> <?= bersihkan(APP_PHONE) ?>
            </a>
            <a href="<?= APP_URL ?>/pesanan.php">
                <i class="fas fa-search-location me-1"></i> Lacak Pesanan
            </a>
            <?php if ($pengguna): ?>
                <a href="<?= APP_URL ?>/auth/logout.php">
                    <i class="fas fa-sign-out-alt me-1"></i> Keluar
                </a>
            <?php else: ?>
                <a href="<?= APP_URL ?>/auth/login.php">
                    <i class="fas fa-sign-in-alt me-1"></i> Masuk
                </a>
            <?php endif ?>
        </div>
    </div>
</div>

<!-- ====== SITE HEADER ====== -->
<header class="site-header">
    <div class="container">

        <!-- ===== BARIS 1: Logo | Search | Keranjang | Masuk ===== -->
        <div class="header-row1">

            <!-- Logo -->
            <a class="navbar-brand" href="<?= APP_URL ?>">
                <div class="logo-icon"><i class="fas fa-hard-hat"></i></div>
                <div>
                    <span class="logo-name">TB.</span><span class="logo-sub"> AGUNG JAYA</span>
                </div>
            </a>

            <!-- Search bar (desktop) -->
            <div class="header-search d-none d-lg-block">
                <form action="<?= APP_URL ?>/katalog.php" method="GET">
                    <input type="text" name="q" class="form-control"
                           placeholder="Cari produk bahan bangunan..."
                           value="<?= bersihkan($_GET['q'] ?? '') ?>"
                           autocomplete="off">
                    <button type="submit"><i class="fas fa-search"></i></button>
                </form>
            </div>

            <!-- ✅ AKSI KANAN: Keranjang + Masuk/User + Hamburger -->
            <div class="header-actions ms-auto">

                <!-- Keranjang -->
                <a href="<?= APP_URL ?>/keranjang.php" class="btn-cart" title="Keranjang Belanja">
                    <i class="fas fa-shopping-cart"></i>
                    <span class="badge-cart" style="display:<?= $jumlahKeranjang > 0 ? 'flex' : 'none' ?>"><?= $jumlahKeranjang ?></span>
                </a>

                <!-- ✅ TOMBOL MASUK di kanan atas -->
                <?php if ($pengguna): ?>
                    <div class="dropdown">
                        <button class="btn-user dropdown-toggle" data-bs-toggle="dropdown"
                                aria-expanded="false">
                            <i class="fas fa-user me-1"></i>
                            <?= bersihkan(explode(' ', $pengguna['nama'])[0]) ?>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm"
                            style="border-radius:12px;border:1px solid #e2e8f0;min-width:180px">
                            <li>
                                <a class="dropdown-item d-flex align-items-center gap-2 py-2"
                                   href="<?= APP_URL ?>/pesanan.php">
                                    <i class="fas fa-box text-warning"></i>Pesanan Saya
                                </a>
                            </li>
                            <li>
                                <a class="dropdown-item d-flex align-items-center gap-2 py-2"
                                   href="<?= APP_URL ?>/profil.php">
                                    <i class="fas fa-user-edit text-warning"></i>Profil
                                </a>
                            </li>
                            <li><hr class="dropdown-divider my-1"></li>
                            <li>
                                <a class="dropdown-item d-flex align-items-center gap-2 py-2 text-danger"
                                   href="<?= APP_URL ?>/auth/logout.php">
                                    <i class="fas fa-sign-out-alt"></i>Keluar
                                </a>
                            </li>
                        </ul>
                    </div>
                <?php else: ?>
                    <!-- Tombol Masuk — terlihat jelas di sudut kanan atas -->
                    <a href="<?= APP_URL ?>/auth/login.php" class="btn-masuk">
                        <i class="fas fa-sign-in-alt me-1"></i> Masuk
                    </a>
                <?php endif ?>

                <!-- Hamburger mobile -->
                <button class="btn-toggler" id="mobileToggle"
                        onclick="toggleMobileMenu()"
                        aria-label="Buka menu navigasi">
                    <i class="fas fa-bars"></i>
                </button>
            </div>
        </div><!-- /header-row1 -->

        <!-- ===== BARIS 2: Navigasi menu (desktop) ===== -->
        <!-- ✅ Nav menu dipindahkan ke BAWAH logo dan keranjang -->
        <div class="header-row2 d-none d-lg-block">
            <ul class="nav-menu py-1">

                <!-- Beranda -->
                <li>
                    <a href="<?= APP_URL ?>"
                       class="<?= $halamanSaat === 'index.php' ? 'aktif' : '' ?>">
                        <i class="fas fa-home" style="font-size:13px"></i> Beranda
                    </a>
                </li>

                <!-- Kategori — dropdown -->
                <li class="nav-dropdown">
                    <button>
                        <i class="fas fa-th-large" style="font-size:13px"></i>
                        Kategori
                        <i class="fas fa-chevron-down chevron"></i>
                    </button>
                    <div class="nav-dropdown-menu">
                        <a href="<?= APP_URL ?>/katalog.php">
                            <i class="fas fa-border-all"></i>
                            <strong>Semua Kategori</strong>
                        </a>
                        <hr style="margin:4px 0;border-color:#f1f5f9">
                        <?php foreach ($kategoriList as $kat): ?>
                            <a href="<?= APP_URL ?>/katalog.php?kategori=<?= $kat['slug'] ?>">
                                <i class="fas <?= $kat['icon'] ?>"></i>
                                <?= bersihkan($kat['nama']) ?>
                            </a>
                        <?php endforeach ?>
                    </div>
                </li>

                <!-- Semua Produk -->
                <li>
                    <a href="<?= APP_URL ?>/katalog.php"
                       class="<?= ($halamanSaat === 'katalog.php' && empty($_GET['kategori'])) ? 'aktif' : '' ?>">
                        <i class="fas fa-store" style="font-size:13px"></i> Semua Produk
                    </a>
                </li>

                <!-- Kalkulator -->
                <li>
                    <a href="<?= APP_URL ?>/kalkulator.php"
                       class="<?= $halamanSaat === 'kalkulator.php' ? 'aktif' : '' ?>">
                        <i class="fas fa-calculator" style="font-size:13px"></i> Kalkulator
                    </a>
                </li>

                <!-- Lacak Pesanan -->
                <li>
                    <a href="<?= APP_URL ?>/pesanan.php"
                       class="<?= $halamanSaat === 'pesanan.php' ? 'aktif' : '' ?>">
                        <i class="fas fa-truck" style="font-size:13px"></i> Lacak Pesanan
                    </a>
                </li>

                <!-- Separator visual -->
                <li style="flex:1"></li>

                <!-- Info SOP Pengiriman + Pop-up Aturan Ongkir -->
                <li>
                    <span style="font-size:12px;color:#64748b;padding:0 8px" class="d-inline-flex align-items-center gap-1">
                        <button type="button"
                                class="btn btn-link p-0 border-0 text-warning d-inline-flex align-items-center"
                                data-bs-toggle="modal"
                                data-bs-target="#modalInfoOngkir"
                                title="Klik untuk melihat rincian aturan ongkir"
                                aria-label="Informasi aturan ongkos kirim"
                                style="font-size:15px;line-height:1;">
                            <i class="fas fa-info-circle"></i>
                        </button>
                        <span>Gratis ongkir s.d. 20 km (belanja Rp 300 rb–700 rb) &amp; s.d. 40 km (&gt; Rp 700 rb)</span>
                    </span>
                </li>
            </ul>
        </div><!-- /header-row2 -->

    </div><!-- /container -->

    <!-- ===== MOBILE MENU (collapsible) ===== -->
    <div class="mobile-nav" id="mobileNav">
        <div class="container">

            <!-- Search mobile -->
            <div class="mobile-search mb-2">
                <form action="<?= APP_URL ?>/katalog.php" method="GET">
                    <input type="text" name="q" class="form-control"
                           placeholder="Cari produk..."
                           value="<?= bersihkan($_GET['q'] ?? '') ?>">
                    <button type="submit"><i class="fas fa-search"></i></button>
                </form>
            </div>

            <!-- Nav links mobile -->
            <a href="<?= APP_URL ?>">
                <i class="fas fa-home text-warning"></i> Beranda
            </a>
            <a href="<?= APP_URL ?>/katalog.php">
                <i class="fas fa-store text-warning"></i> Semua Produk
            </a>
            <a href="<?= APP_URL ?>/kalkulator.php">
                <i class="fas fa-calculator text-warning"></i> Kalkulator
            </a>
            <a href="<?= APP_URL ?>/pesanan.php">
                <i class="fas fa-search-location text-warning"></i> Lacak Pesanan
            </a>
            <a href="<?= APP_URL ?>/retur.php">
                <i class="fas fa-undo-alt text-warning"></i> Pengembalian Barang
            </a>
            <a href="#" data-bs-toggle="modal" data-bs-target="#modalInfoOngkir">
                <i class="fas fa-info-circle text-warning"></i> Aturan Ongkos Kirim
            </a>

            <div class="divider"></div>
            <div class="mobile-sub-title">Kategori Produk</div>
            <?php foreach ($kategoriList as $kat): ?>
                <a href="<?= APP_URL ?>/katalog.php?kategori=<?= $kat['slug'] ?>">
                    <i class="fas <?= $kat['icon'] ?> text-warning"></i>
                    <?= bersihkan($kat['nama']) ?>
                </a>
            <?php endforeach ?>

            <?php if ($pengguna): ?>
                <div class="divider"></div>
                <div class="mobile-sub-title">Akun Saya</div>
                <a href="<?= APP_URL ?>/pesanan.php">
                    <i class="fas fa-box text-warning"></i> Pesanan Saya
                </a>
                <a href="<?= APP_URL ?>/profil.php">
                    <i class="fas fa-user-edit text-warning"></i> Profil
                </a>
                <a href="<?= APP_URL ?>/auth/logout.php" style="color:#ef4444">
                    <i class="fas fa-sign-out-alt" style="color:#ef4444"></i> Keluar
                </a>
            <?php else: ?>
                <div class="divider"></div>
                <a href="<?= APP_URL ?>/auth/login.php">
                    <i class="fas fa-sign-in-alt text-warning"></i> Masuk
                </a>
                <a href="<?= APP_URL ?>/auth/register.php">
                    <i class="fas fa-user-plus text-warning"></i> Daftar Akun
                </a>
            <?php endif ?>
        </div>
    </div>
</header>

<!-- Flash Message -->
<div class="container mt-2">
    <?= tampilkanFlash() ?>
</div>
<script>
const BASE_URL = "<?= APP_URL ?>";
window.CART_STATE = <?= json_encode([
    'jumlah_keranjang' => $cartSummary['total_barang'],
    'total_jenis'      => $cartSummary['total_jenis'],
    'subtotal'         => $cartSummary['subtotal'],
    'min_order_kirim'  => $minOrderKirim,
    'tier2_ongkir'     => getTier2Ongkir(),
    'qty_map'          => $cartSummary['qty_map'],
]) ?>;
</script>
<script>
function toggleMobileMenu() {
    const nav = document.getElementById('mobileNav');
    nav.classList.toggle('open');
}
// Tutup mobile menu saat layar diperbesar
window.addEventListener('resize', () => {
    if (window.innerWidth >= 992) {
        document.getElementById('mobileNav').classList.remove('open');
    }
});
</script>
