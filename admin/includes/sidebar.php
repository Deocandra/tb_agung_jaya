<?php
// FILE: admin/includes/sidebar.php
$currentPage = basename($_SERVER['PHP_SELF']);

$db           = getDB();
$pendVerif    = (int)$db->query("SELECT COUNT(*) FROM pesanan WHERE status_bayar='pending' AND metode_bayar='transfer'")->fetchColumn();
$refundCount  = (int)$db->query("SELECT COUNT(*) FROM refund WHERE refund_status IN ('menunggu','diproses')")->fetchColumn();
$returCount   = 0;
try {
    $returCount = (int)$db->query("SELECT COUNT(*) FROM retur WHERE status IN ('diajukan','diproses')")->fetchColumn();
} catch (Throwable $e) {}

$isSuperadmin     = (($_SESSION['admin_role'] ?? '') === 'superadmin');
$adminNamaTampil  = (string)($_SESSION['admin_nama'] ?? 'Admin');
$adminRoleTampil  = ucfirst((string)($_SESSION['admin_role'] ?? 'admin'));

$transaksiBadge   = $pendVerif + $refundCount + $returCount;

$grupTransaksi = ['pesanan.php', 'refund.php', 'retur.php'];
$grupProduk    = ['produk.php', 'kategori.php', 'supplier.php', 'barang-masuk.php', 'barang-keluar.php'];
$grupPelanggan = ['pelanggan.php'];
$grupSdm       = ['karyawan.php', 'mutasi-gaji.php', 'laporan-gaji.php'];
$grupLaporan   = ['laporan.php', 'laporan-stok.php', 'laporan-keuangan.php'];
$grupAtur      = ['pengaturan.php'];

$isGrupTransaksi = in_array($currentPage, $grupTransaksi, true);
$isGrupProduk    = in_array($currentPage, $grupProduk, true);
$isGrupPelanggan = in_array($currentPage, $grupPelanggan, true);
$isGrupSdm       = in_array($currentPage, $grupSdm, true);
$isGrupLaporan   = in_array($currentPage, $grupLaporan, true);
$isGrupAtur      = in_array($currentPage, $grupAtur, true);
?>
<div class="admin-sidebar-backdrop no-print" id="adminSidebarBackdrop"></div>

<div class="admin-sidebar no-print" id="sidebar">
    <!-- Brand -->
    <div class="sidebar-brand">
        <div class="icon"><i class="fas fa-hard-hat"></i></div>
        <div class="brand-text">
            <div class="name">TB. AGUNG JAYA</div>
            <div style="font-size:10px;color:rgba(255,255,255,.45)">Admin Panel</div>
        </div>
    </div>

    <nav class="sidebar-nav">
        <!-- Dashboard (Menu Utama) -->
        <a href="<?= APP_URL ?>/admin/index.php"
           class="<?= $currentPage === 'index.php' ? 'active' : '' ?>"
           title="Dashboard">
            <i class="fas fa-tachometer-alt"></i>
            <span class="nav-text">Dashboard</span>
        </a>

        <!-- Grup: Transaksi -->
        <div class="sidebar-group <?= $isGrupTransaksi ? 'open is-active' : '' ?>" data-group="transaksi">
            <button type="button" class="sidebar-group-btn" title="Transaksi" aria-expanded="<?= $isGrupTransaksi ? 'true' : 'false' ?>">
                <span class="group-left">
                    <i class="fas fa-shopping-bag"></i>
                    <span class="group-text">Transaksi</span>
                </span>
                <span class="d-flex align-items-center gap-1">
                    <?php if ($transaksiBadge > 0): ?>
                        <span class="badge bg-danger group-badge"><?= $transaksiBadge ?></span>
                    <?php endif ?>
                    <i class="fas fa-chevron-down group-chevron"></i>
                </span>
            </button>
            <div class="sidebar-group-items">
                <a href="<?= APP_URL ?>/admin/pesanan.php"
                   class="<?= $currentPage === 'pesanan.php' ? 'active' : '' ?>"
                   title="Pesanan &amp; Verifikasi Transfer">
                    <i class="fas fa-receipt"></i>
                    <span class="nav-text">Pesanan</span>
                    <?php if ($pendVerif > 0): ?>
                        <span class="badge bg-danger ms-auto nav-badge" title="Verifikasi transfer menunggu"><?= $pendVerif ?></span>
                    <?php endif ?>
                </a>
                <a href="<?= APP_URL ?>/admin/retur.php"
                   class="<?= $currentPage === 'retur.php' ? 'active' : '' ?>"
                   title="Pengembalian Barang">
                    <i class="fas fa-exchange-alt"></i>
                    <span class="nav-text">Pengembalian Barang</span>
                    <?php if ($returCount > 0): ?>
                        <span class="badge bg-warning text-dark ms-auto nav-badge"><?= $returCount ?></span>
                    <?php endif ?>
                </a>
                <a href="<?= APP_URL ?>/admin/refund.php"
                   class="<?= $currentPage === 'refund.php' ? 'active' : '' ?>"
                   title="Refund">
                    <i class="fas fa-undo-alt"></i>
                    <span class="nav-text">Refund</span>
                    <?php if ($refundCount > 0): ?>
                        <span class="badge bg-warning text-dark ms-auto nav-badge"><?= $refundCount ?></span>
                    <?php endif ?>
                </a>
            </div>
        </div>

        <!-- Grup: Produk & Stok -->
        <div class="sidebar-group <?= $isGrupProduk ? 'open is-active' : '' ?>" data-group="produk">
            <button type="button" class="sidebar-group-btn" title="Produk &amp; Stok" aria-expanded="<?= $isGrupProduk ? 'true' : 'false' ?>">
                <span class="group-left">
                    <i class="fas fa-boxes"></i>
                    <span class="group-text">Produk &amp; Stok</span>
                </span>
                <i class="fas fa-chevron-down group-chevron"></i>
            </button>
            <div class="sidebar-group-items">
                <a href="<?= APP_URL ?>/admin/produk.php"
                   class="<?= $currentPage === 'produk.php' ? 'active' : '' ?>"
                   title="Produk">
                    <i class="fas fa-box"></i>
                    <span class="nav-text">Produk</span>
                </a>
                <a href="<?= APP_URL ?>/admin/kategori.php"
                   class="<?= $currentPage === 'kategori.php' ? 'active' : '' ?>"
                   title="Kategori">
                    <i class="fas fa-tags"></i>
                    <span class="nav-text">Kategori</span>
                </a>
                <a href="<?= APP_URL ?>/admin/supplier.php"
                   class="<?= $currentPage === 'supplier.php' ? 'active' : '' ?>"
                   title="Supplier">
                    <i class="fas fa-truck-loading"></i>
                    <span class="nav-text">Supplier</span>
                </a>
                <a href="<?= APP_URL ?>/admin/barang-masuk.php"
                   class="<?= $currentPage === 'barang-masuk.php' ? 'active' : '' ?>"
                   title="Barang Masuk (PO)">
                    <i class="fas fa-arrow-circle-down"></i>
                    <span class="nav-text">Barang Masuk (PO)</span>
                </a>
                <a href="<?= APP_URL ?>/admin/barang-keluar.php"
                   class="<?= $currentPage === 'barang-keluar.php' ? 'active' : '' ?>"
                   title="Barang Keluar">
                    <i class="fas fa-arrow-circle-up"></i>
                    <span class="nav-text">Barang Keluar</span>
                </a>
            </div>
        </div>

        <!-- Grup: Pelanggan -->
        <div class="sidebar-group <?= $isGrupPelanggan ? 'open is-active' : '' ?>" data-group="pelanggan">
            <button type="button" class="sidebar-group-btn" title="Pelanggan" aria-expanded="<?= $isGrupPelanggan ? 'true' : 'false' ?>">
                <span class="group-left">
                    <i class="fas fa-users"></i>
                    <span class="group-text">Pelanggan</span>
                </span>
                <i class="fas fa-chevron-down group-chevron"></i>
            </button>
            <div class="sidebar-group-items">
                <a href="<?= APP_URL ?>/admin/pelanggan.php"
                   class="<?= $currentPage === 'pelanggan.php' ? 'active' : '' ?>"
                   title="Data Pelanggan">
                    <i class="fas fa-address-book"></i>
                    <span class="nav-text">Data Pelanggan</span>
                </a>
            </div>
        </div>

        <?php if ($isSuperadmin): ?>
        <!-- Grup: SDM & Penggajian (Khusus Superadmin) -->
        <div class="sidebar-group <?= $isGrupSdm ? 'open is-active' : '' ?>" data-group="sdm">
            <button type="button" class="sidebar-group-btn" title="SDM &amp; Penggajian" aria-expanded="<?= $isGrupSdm ? 'true' : 'false' ?>">
                <span class="group-left">
                    <i class="fas fa-id-card"></i>
                    <span class="group-text">SDM &amp; Gaji</span>
                </span>
                <i class="fas fa-chevron-down group-chevron"></i>
            </button>
            <div class="sidebar-group-items">
                <a href="<?= APP_URL ?>/admin/karyawan.php"
                   class="<?= $currentPage === 'karyawan.php' ? 'active' : '' ?>"
                   title="Karyawan">
                    <i class="fas fa-user-tie"></i>
                    <span class="nav-text">Karyawan</span>
                </a>
                <a href="<?= APP_URL ?>/admin/mutasi-gaji.php"
                   class="<?= $currentPage === 'mutasi-gaji.php' ? 'active' : '' ?>"
                   title="Mutasi Gaji">
                    <i class="fas fa-money-bill-wave"></i>
                    <span class="nav-text">Mutasi Gaji</span>
                </a>
                <a href="<?= APP_URL ?>/admin/laporan-gaji.php"
                   class="<?= $currentPage === 'laporan-gaji.php' ? 'active' : '' ?>"
                   title="Laporan &amp; Slip Gaji">
                    <i class="fas fa-file-invoice-dollar"></i>
                    <span class="nav-text">Laporan &amp; Slip Gaji</span>
                </a>
            </div>
        </div>
        <?php endif; ?>

        <!-- Grup: Laporan -->
        <div class="sidebar-group <?= $isGrupLaporan ? 'open is-active' : '' ?>" data-group="laporan">
            <button type="button" class="sidebar-group-btn" title="Laporan" aria-expanded="<?= $isGrupLaporan ? 'true' : 'false' ?>">
                <span class="group-left">
                    <i class="fas fa-chart-bar"></i>
                    <span class="group-text">Laporan</span>
                </span>
                <i class="fas fa-chevron-down group-chevron"></i>
            </button>
            <div class="sidebar-group-items">
                <a href="<?= APP_URL ?>/admin/laporan.php"
                   class="<?= $currentPage === 'laporan.php' ? 'active' : '' ?>"
                   title="Laporan Penjualan">
                    <i class="fas fa-chart-line"></i>
                    <span class="nav-text">Laporan Penjualan</span>
                </a>
                <a href="<?= APP_URL ?>/admin/laporan-stok.php"
                   class="<?= $currentPage === 'laporan-stok.php' ? 'active' : '' ?>"
                   title="Laporan Stok">
                    <i class="fas fa-clipboard-list"></i>
                    <span class="nav-text">Laporan Stok</span>
                </a>
                <a href="<?= APP_URL ?>/admin/laporan-keuangan.php"
                   class="<?= $currentPage === 'laporan-keuangan.php' ? 'active' : '' ?>"
                   title="Laporan Keuangan">
                    <i class="fas fa-coins"></i>
                    <span class="nav-text">Laporan Keuangan</span>
                </a>
            </div>
        </div>

        <!-- Grup: Pengaturan -->
        <div class="sidebar-group <?= $isGrupAtur ? 'open is-active' : '' ?>" data-group="pengaturan">
            <button type="button" class="sidebar-group-btn" title="Pengaturan" aria-expanded="<?= $isGrupAtur ? 'true' : 'false' ?>">
                <span class="group-left">
                    <i class="fas fa-sliders-h"></i>
                    <span class="group-text">Pengaturan</span>
                </span>
                <i class="fas fa-chevron-down group-chevron"></i>
            </button>
            <div class="sidebar-group-items">
                <?php if ($isSuperadmin): ?>
                <a href="<?= APP_URL ?>/admin/pengaturan.php"
                   class="<?= $currentPage === 'pengaturan.php' ? 'active' : '' ?>"
                   title="Pengaturan SOP">
                    <i class="fas fa-cog"></i>
                    <span class="nav-text">Pengaturan SOP</span>
                </a>
                <?php endif; ?>
                <a href="<?= APP_URL ?>" target="_blank" title="Lihat Toko">
                    <i class="fas fa-external-link-alt"></i>
                    <span class="nav-text">Lihat Toko</span>
                </a>
            </div>
        </div>

        <!-- Tombol Logout (tepat di bawah grup Pengaturan) -->
        <div class="sidebar-logout-wrap">
            <a href="<?= APP_URL ?>/admin/logout.php"
               class="sidebar-logout-btn"
               title="Logout dari Admin Panel"
               onclick="return confirm('Apakah Anda yakin ingin keluar dari Admin Panel?');">
                <i class="fas fa-sign-out-alt"></i>
                <span class="nav-text">Logout</span>
            </a>
        </div>
    </nav>
</div>

<!-- ====== TOPBAR ADMIN ====== -->
<header class="admin-topbar no-print">
    <div class="d-flex align-items-center gap-2">
        <button type="button" class="btn btn-outline-secondary btn-sm d-lg-none" id="btnSidebarMobile" aria-label="Buka menu">
            <i class="fas fa-bars"></i>
        </button>
        <button type="button" class="btn btn-outline-secondary btn-sm d-none d-lg-inline-flex align-items-center gap-1" id="btnSidebarCollapse" title="Ciutkan / Lebarkan Sidebar">
            <i class="fas fa-bars"></i>
        </button>
        <span class="fw-700 text-dark d-none d-sm-inline" style="font-size:14px">
            TB. Agung Jaya
        </span>
        <?php if ($pendVerif > 0): ?>
            <a href="<?= APP_URL ?>/admin/pesanan.php?filter=transfer_pending" class="badge bg-danger text-decoration-none ms-1">
                <i class="fas fa-bell me-1"></i><?= $pendVerif ?> Verifikasi Transfer
            </a>
        <?php endif ?>
    </div>

    <div class="d-flex align-items-center gap-2">
        <div class="d-flex align-items-center gap-2 text-muted small">
            <i class="fas fa-user-shield text-warning"></i>
            <span><strong><?= bersihkan($adminNamaTampil) ?></strong> <span class="d-none d-sm-inline">(<?= bersihkan($adminRoleTampil) ?>)</span></span>
        </div>
    </div>
</header>

<script>
(function() {
    const sidebar  = document.getElementById('sidebar');
    const backdrop = document.getElementById('adminSidebarBackdrop');
    const btnMob   = document.getElementById('btnSidebarMobile');
    const btnDesk  = document.getElementById('btnSidebarCollapse');

    // Restore status sidebar ciut/lebar di desktop
    try {
        if (window.innerWidth >= 992 && localStorage.getItem('tb_admin_sidebar_collapsed') === '1') {
            document.body.classList.add('sidebar-collapsed');
        }
    } catch (e) {}

    if (btnDesk) {
        btnDesk.addEventListener('click', function() {
            document.body.classList.toggle('sidebar-collapsed');
            try {
                localStorage.setItem('tb_admin_sidebar_collapsed', document.body.classList.contains('sidebar-collapsed') ? '1' : '0');
            } catch (e) {}
        });
    }

    function closeMobileSidebar() {
        if (sidebar) sidebar.classList.remove('open');
        if (backdrop) backdrop.classList.remove('show');
    }

    if (btnMob) {
        btnMob.addEventListener('click', function() {
            if (!sidebar) return;
            const willOpen = !sidebar.classList.contains('open');
            sidebar.classList.toggle('open', willOpen);
            if (backdrop) backdrop.classList.toggle('show', willOpen);
        });
    }
    if (backdrop) {
        backdrop.addEventListener('click', closeMobileSidebar);
    }

    // Accordion grup menu: delegasi klik di dalam sidebar agar selalu responsif di desktop & HP
    if (sidebar) {
        sidebar.addEventListener('click', function(e) {
            const btn = e.target.closest('.sidebar-group-btn');
            if (!btn || !sidebar.contains(btn)) return;
            e.preventDefault();
            const grp = btn.closest('.sidebar-group');
            if (!grp) return;

            // Jika sedang ciut di desktop, lebarkan dulu saat klik grup dan buka grup tersebut
            if (window.innerWidth >= 992 && document.body.classList.contains('sidebar-collapsed')) {
                document.body.classList.remove('sidebar-collapsed');
                grp.classList.add('open');
                btn.setAttribute('aria-expanded', 'true');
                try { localStorage.setItem('tb_admin_sidebar_collapsed', '0'); } catch (err) {}
                return;
            }
            const isOpen = grp.classList.toggle('open');
            btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });
    }
})();
</script>
