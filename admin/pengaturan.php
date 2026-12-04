<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdminLogin();
$db     = getDB();
$csrf   = generateCSRF();
$sukses = $error = '';

$kunciSOP = [
    'gratis_ongkir_minimum' => ['label' => 'Ambang Gratis Ongkir (Rp)', 'tipe' => 'angka', 'grup' => 'pengiriman', 'ket' => 'Ongkir otomatis gratis jika subtotal produk mencapai nilai ini. Pengiriman di bawah ambang ini tetap tersedia dengan ongkir berdasarkan jarak.'],
    'ongkir_per_km'         => ['label' => 'Tarif Ongkir per KM (Rp)', 'tipe' => 'angka', 'grup' => 'pengiriman', 'ket' => 'Biaya per km jika subtotal belum memenuhi ambang gratis ongkir.'],
    'ongkir_minimum'        => ['label' => 'Ongkir Minimum Pengiriman (Rp)', 'tipe' => 'angka', 'grup' => 'pengiriman', 'ket' => 'Biaya minimum pengiriman jika subtotal belum mencapai ambang gratis ongkir.'],
    'jam_cutoff_kirim'      => ['label' => 'Batas Jam Kirim Hari yang Sama (WIB)', 'tipe' => 'teks', 'grup' => 'operasional', 'ket' => 'Format HH:MM, misal 14:00. Pesanan lunas setelah jam ini dikirim hari kerja berikutnya.'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_sop'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid.';
    } else {
        try {
            $stmt = $db->prepare(
                'INSERT INTO pengaturan (kunci, nilai, tipe, label, grup, keterangan)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE nilai = VALUES(nilai), label = VALUES(label)'
            );
            foreach ($kunciSOP as $kunci => $meta) {
                $val = trim((string)($_POST[$kunci] ?? ''));
                if ($meta['tipe'] === 'angka') {
                    $val = (string)max(0, (float)preg_replace('/[^0-9.]/', '', $val));
                }
                $stmt->execute([$kunci, $val, $meta['tipe'], $meta['label'], $meta['grup'], $meta['ket']]);
            }
            $sukses = 'Pengaturan pengiriman dan estimasi berhasil disimpan.';
            header('Location: pengaturan.php?saved=1');
            exit;
        } catch (Throwable $e) {
            $error = 'Gagal menyimpan pengaturan: ' . $e->getMessage();
        }
    }
}

if (isset($_GET['saved'])) {
    $sukses = 'Pengaturan pengiriman dan estimasi berhasil disimpan.';
}

$migrasiGuestOk = tabelPunyaKolom($db, 'pesanan', 'is_guest');
$migrasiEstimasiOk = tabelPunyaKolom($db, 'pesanan', 'estimasi_kirim');
$migrasiOpsOk   = false;
try {
    $migrasiOpsOk = (bool)$db->query("SHOW TABLES LIKE 'pengeluaran_operasional'")->fetchColumn();
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan SOP — Admin <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<div class="admin-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-800 mb-0"><i class="fas fa-sliders-h me-2 text-warning"></i>Pengaturan SOP Toko &amp; Pengiriman</h4>
            <p class="text-muted small mb-0">Atur ambang gratis ongkir, tarif pengiriman, dan estimasi operasional</p>
        </div>
    </div>

    <?php if ($sukses): ?><div class="alert alert-success"><i class="fas fa-check-circle me-2"></i><?= bersihkan($sukses) ?></div><?php endif ?>
    <?php if ($error):  ?><div class="alert alert-danger"><i class="fas fa-exclamation-circle me-2"></i><?= bersihkan($error)  ?></div><?php endif ?>

    <?php if (!$migrasiGuestOk || !$migrasiEstimasiOk || !$migrasiOpsOk): ?>
        <div class="alert alert-warning">
            <i class="fas fa-database me-2"></i>
            <strong>Info Migrasi Database:</strong> Beberapa kolom baru (<code>is_guest</code>, <code>estimasi_kirim</code>, atau tabel <code>pengeluaran_operasional</code>) belum terdeteksi.
            Silakan impor file <code>database/migration_revisi.sql</code> di phpMyAdmin agar seluruh fitur revisi berjalan optimal.
        </div>
    <?php endif ?>

    <form method="POST" class="bg-white rounded-lg shadow-sm p-4">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="simpan_sop" value="1">

        <div class="row g-3">
            <?php foreach ($kunciSOP as $kunci => $meta):
                $defaultMap = [
                    'gratis_ongkir_minimum' => '300000',
                    'ongkir_per_km'         => (string)ONGKIR_PER_KM,
                    'ongkir_minimum'        => (string)ONGKIR_MINIMUM,
                    'jam_cutoff_kirim'      => '14:00',
                ];
                $nilaiSkr = (string)getPengaturan($kunci, $defaultMap[$kunci] ?? '');
            ?>
            <div class="col-md-6">
                <label class="form-label fw-600"><?= bersihkan($meta['label']) ?></label>
                <input type="<?= $meta['tipe'] === 'angka' ? 'number' : 'text' ?>"
                       name="<?= $kunci ?>"
                       class="form-control"
                       value="<?= bersihkan($nilaiSkr) ?>"
                       <?= $meta['tipe'] === 'angka' ? 'min="0" step="1"' : '' ?>
                       required>
                <div class="form-text"><?= bersihkan($meta['ket']) ?></div>
            </div>
            <?php endforeach ?>
        </div>

        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-warning fw-700 px-4">
                <i class="fas fa-save me-2"></i>Simpan Pengaturan
            </button>
        </div>
    </form>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
