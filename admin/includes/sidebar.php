<?php
// FILE: admin/includes/sidebar.php
$currentPage = basename($_SERVER['PHP_SELF']);

// Hitung badge
$db          = getDB();
$pendVerif   = (int)$db->query("SELECT COUNT(*) FROM pesanan WHERE status_bayar='pending' AND metode_bayar='transfer'")->fetchColumn();
$refundCount = (int)$db->query("SELECT COUNT(*) FROM refund WHERE refund_status IN ('menunggu','diproses')")->fetchColumn();
$isSuperadmin = (($_SESSION['admin_role'] ?? '') === 'superadmin');
?>
<div class="admin-sidebar" id="sidebar">
    <!-- Brand -->
    <div class="sidebar-brand">
        <div class="icon"><i class="fas fa-hard-hat"></i></div>
        <div>
            <div class="name">TB AGUNG JAYA</div>
            <div style="font-size:10px;color:rgba(255,255,255,.4)">Admin Panel</div>
        </div>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-label">Utama</div>
        <a href="<?= APP_URL ?>/admin/index.php"
           class="<?= $currentPage === 'index.php' ? 'active' : '' ?>">
            <i class="fas fa-tachometer-alt"></i> Dashboard
        </a>

        <div class="nav-label mt-2">Inventori</div>
        <a href="<?= APP_URL ?>/admin/produk.php"
           class="<?= $currentPage === 'produk.php' ? 'active' : '' ?>">
            <i class="fas fa-boxes"></i> Produk
        </a>
        <a href="<?= APP_URL ?>/admin/kategori.php"
           class="<?= $currentPage === 'kategori.php' ? 'active' : '' ?>">
            <i class="fas fa-tags"></i> Kategori
        </a>

        <div class="nav-label mt-2">Stok &amp; Pengadaan</div>
        <a href="<?= APP_URL ?>/admin/supplier.php"
           class="<?= $currentPage === 'supplier.php' ? 'active' : '' ?>">
            <i class="fas fa-truck-loading"></i> Supplier
        </a>
        <a href="<?= APP_URL ?>/admin/barang-masuk.php"
           class="<?= $currentPage === 'barang-masuk.php' ? 'active' : '' ?>">
            <i class="fas fa-arrow-circle-down"></i> Barang Masuk (PO)
        </a>
        <a href="<?= APP_URL ?>/admin/barang-keluar.php"
           class="<?= $currentPage === 'barang-keluar.php' ? 'active' : '' ?>">
            <i class="fas fa-arrow-circle-up"></i> Barang Keluar
        </a>
        <a href="<?= APP_URL ?>/admin/laporan-stok.php"
           class="<?= $currentPage === 'laporan-stok.php' ? 'active' : '' ?>">
            <i class="fas fa-clipboard-list"></i> Laporan Stok
        </a>

        <div class="nav-label mt-2">Transaksi</div>
        <a href="<?= APP_URL ?>/admin/pesanan.php"
           class="<?= $currentPage === 'pesanan.php' ? 'active' : '' ?>">
            <i class="fas fa-shopping-bag"></i> Pesanan
            <?php if ($pendVerif > 0): ?>
                <span class="badge bg-danger ms-auto"><?= $pendVerif ?></span>
            <?php endif ?>
        </a>
        <a href="<?= APP_URL ?>/admin/refund.php"
           class="<?= $currentPage === 'refund.php' ? 'active' : '' ?>">
            <i class="fas fa-undo-alt"></i> Refund
            <?php if ($refundCount > 0): ?>
                <span class="badge bg-warning text-dark ms-auto"><?= $refundCount ?></span>
            <?php endif ?>
        </a>

        <?php if ($isSuperadmin): ?>
        <div class="nav-label mt-2">SDM &amp; Penggajian</div>
        <a href="<?= APP_URL ?>/admin/karyawan.php"
           class="<?= $currentPage === 'karyawan.php' ? 'active' : '' ?>">
            <i class="fas fa-id-card"></i> Karyawan
        </a>
        <a href="<?= APP_URL ?>/admin/mutasi-gaji.php"
           class="<?= $currentPage === 'mutasi-gaji.php' ? 'active' : '' ?>">
            <i class="fas fa-money-bill-wave"></i> Mutasi Gaji
        </a>
        <a href="<?= APP_URL ?>/admin/laporan-gaji.php"
           class="<?= $currentPage === 'laporan-gaji.php' ? 'active' : '' ?>">
            <i class="fas fa-file-invoice-dollar"></i> Laporan &amp; Slip Gaji
        </a>
        <?php endif; ?>

        <div class="nav-label mt-2">CRM &amp; Laporan</div>
        <a href="<?= APP_URL ?>/admin/pelanggan.php"
           class="<?= $currentPage === 'pelanggan.php' ? 'active' : '' ?>">
            <i class="fas fa-users"></i> Pelanggan
        </a>
        <a href="<?= APP_URL ?>/admin/laporan.php"
           class="<?= $currentPage === 'laporan.php' ? 'active' : '' ?>">
            <i class="fas fa-chart-bar"></i> Laporan Penjualan
        </a>
        <a href="<?= APP_URL ?>/admin/laporan-keuangan.php"
           class="<?= $currentPage === 'laporan-keuangan.php' ? 'active' : '' ?>">
            <i class="fas fa-file-invoice-dollar"></i> Laporan Keuangan
        </a>

        <div class="nav-label mt-2">Sistem</div>
        <a href="<?= APP_URL ?>/admin/pengaturan.php"
           class="<?= $currentPage === 'pengaturan.php' ? 'active' : '' ?>">
            <i class="fas fa-sliders-h"></i> Pengaturan SOP
        </a>
        <a href="<?= APP_URL ?>" target="_blank">
            <i class="fas fa-external-link-alt"></i> Lihat Toko
        </a>
        <a href="<?= APP_URL ?>/admin/logout.php" style="color:#ef4444">
            <i class="fas fa-sign-out-alt"></i> Keluar
        </a>
    </nav>
</div>
