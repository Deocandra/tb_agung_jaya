<?php

/**
 * ============================================================
 * FILE: migrasi_foto.php  (letakkan di root proyek)
 * Script sekali pakai: memindahkan semua gambar dari folder
 * uploads/ ke tabel media_files di database.
 *
 * CARA PAKAI:
 *   Buka browser → http://localhost/jaya-material/migrasi_foto.php
 *   atau jalankan via CLI: php migrasi_foto.php
 *
 * HAPUS file ini setelah migrasi selesai!
 * ============================================================
 */

// Batasi akses hanya dari localhost (keamanan dasar)
$ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
if (!in_array($ip, ['127.0.0.1', '::1']) && PHP_SAPI !== 'cli') {
    http_response_code(403);
    die('Akses ditolak. Script ini hanya bisa dijalankan dari localhost.');
}

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/image_db_helper.php';

$pdo = getDB();

// Pastikan tabel sudah ada
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS `media_files` (
            `id`         INT          NOT NULL AUTO_INCREMENT,
            `file_path`  VARCHAR(255) NOT NULL,
            `mime_type`  VARCHAR(50)  NOT NULL DEFAULT 'image/jpeg',
            `file_size`  INT          NOT NULL,
            `image_data` MEDIUMBLOB   NOT NULL,
            `created_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uq_file_path` (`file_path`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
} catch (PDOException $e) {
    die('Gagal membuat tabel: ' . $e->getMessage());
}

// Folder yang akan dipindai
$uploadRoot  = __DIR__ . '/uploads/';
$subFolders  = ['produk', 'bukti'];
$allowedExts = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

$totalFile     = 0;
$berhasil      = 0;
$gagal         = 0;
$totalAsliKB   = 0;
$totalKomprKB  = 0;
$log           = [];

foreach ($subFolders as $sub) {
    $dir = $uploadRoot . $sub . '/';
    if (!is_dir($dir)) {
        $log[] = ['type' => 'warning', 'msg' => "Folder tidak ditemukan, dilewati: $dir"];
        continue;
    }

    $files = glob($dir . '*');
    foreach ($files as $filePath) {
        if (!is_file($filePath)) continue;

        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts)) continue;

        $totalFile++;
        $fileName     = basename($filePath);
        $relativePath = $sub . '/' . $fileName;
        $sizeAsli     = filesize($filePath);
        $totalAsliKB += $sizeAsli;

        // Cek apakah sudah ada di DB
        $cek = $pdo->prepare('SELECT file_size FROM media_files WHERE file_path = ?');
        $cek->execute([$relativePath]);
        if ($cek->fetch()) {
            $log[] = [
                'type' => 'skip',
                'msg'  => "LEWATI (sudah ada): $relativePath",
            ];
            $berhasil++;
            continue;
        }

        // Kompres & simpan ke DB
        $ok = migrasiGambarKeDatabaseFromFile($pdo, $filePath, $relativePath, 800, 75);

        if ($ok) {
            // Ambil ukuran setelah kompresi
            $cekSize = $pdo->prepare('SELECT file_size FROM media_files WHERE file_path = ?');
            $cekSize->execute([$relativePath]);
            $sizeKompr      = (int)$cekSize->fetchColumn();
            $totalKomprKB  += $sizeKompr;
            $pct            = $sizeAsli > 0 ? round((1 - $sizeKompr / $sizeAsli) * 100, 1) : 0;

            $berhasil++;
            $log[] = [
                'type'    => 'ok',
                'msg'     => "OK: $relativePath",
                'asli'    => round($sizeAsli / 1024, 1) . ' KB',
                'kompr'   => round($sizeKompr / 1024, 1) . ' KB',
                'hemat'   => "$pct%",
            ];
        } else {
            $gagal++;
            $log[] = [
                'type' => 'error',
                'msg'  => "GAGAL: $relativePath",
            ];
        }
    }
}

// ---- Output ----
$isHtml = PHP_SAPI !== 'cli';
?>
<?php if ($isHtml): ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Migrasi Foto — TB Agung Jaya</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
<style>
body { font-family: 'Courier New', monospace; background: #0f172a; color: #e2e8f0; padding: 20px; }
.log-box { background: #1e293b; border-radius: 10px; padding: 20px; max-height: 500px; overflow-y: auto; }
.log-ok    { color: #4ade80; }
.log-error { color: #f87171; }
.log-skip  { color: #94a3b8; }
.log-warn  { color: #fbbf24; }
</style>
</head>
<body>
<div class="container py-3">
<h3 class="text-warning mb-3">🖼️ Migrasi Foto ke Database — TB Agung Jaya</h3>
<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="card bg-dark text-center p-3"><div class="fw-800 fs-3 text-info"><?= $totalFile ?></div><div class="text-muted small">Total File</div></div></div>
    <div class="col-md-3"><div class="card bg-dark text-center p-3"><div class="fw-800 fs-3 text-success"><?= $berhasil ?></div><div class="text-muted small">Berhasil</div></div></div>
    <div class="col-md-3"><div class="card bg-dark text-center p-3"><div class="fw-800 fs-3 text-danger"><?= $gagal ?></div><div class="text-muted small">Gagal</div></div></div>
    <div class="col-md-3"><div class="card bg-dark text-center p-3">
        <div class="fw-800 fs-5 text-warning"><?= round($totalAsliKB/1024,1) ?> MB → <?= round($totalKomprKB/1024,1) ?> MB</div>
        <div class="text-muted small">Ukuran (Asli → Kompresi)</div>
    </div></div>
</div>
<h5 class="text-info">Log Proses:</h5>
<div class="log-box">
<?php foreach ($log as $entry): ?>
    <?php $cls = match($entry['type']) { 'ok'=>'log-ok','error'=>'log-error','skip'=>'log-skip', default=>'log-warn' }; ?>
    <div class="<?= $cls ?>">
        <?= htmlspecialchars($entry['msg']) ?>
        <?php if ($entry['type'] === 'ok'): ?>
            <span class="text-muted">(<?= $entry['asli'] ?> → <?= $entry['kompr'] ?>, hemat <?= $entry['hemat'] ?>)</span>
        <?php endif ?>
    </div>
<?php endforeach ?>
</div>

<?php if ($gagal === 0 && $totalFile > 0): ?>
<div class="alert alert-success mt-4">
    ✅ Semua gambar berhasil dimigrasikan! Sekarang Anda dapat menghapus file <code>migrasi_foto.php</code> ini.
</div>
<?php elseif ($totalFile === 0): ?>
<div class="alert alert-warning mt-4">
    ⚠️ Tidak ada file gambar yang ditemukan di <code>uploads/produk/</code> dan <code>uploads/bukti/</code>.
</div>
<?php endif ?>
</div>
</body>
</html>
<?php else:
    // Output CLI
    echo "=== MIGRASI FOTO TB AGUNG JAYA ===\n";
    echo "Total File  : $totalFile\n";
    echo "Berhasil    : $berhasil\n";
    echo "Gagal       : $gagal\n";
    echo "Ukuran Asli : " . round($totalAsliKB/1024, 1) . " MB\n";
    echo "Ukuran Kompr: " . round($totalKomprKB/1024, 1) . " MB\n";
    echo "\n--- LOG ---\n";
    foreach ($log as $entry) {
        echo $entry['msg'];
        if ($entry['type'] === 'ok') {
            echo " ({$entry['asli']} → {$entry['kompr']}, hemat {$entry['hemat']})";
        }
        echo "\n";
    }
endif;
