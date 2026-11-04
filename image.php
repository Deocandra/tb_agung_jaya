<?php

/**
 * ============================================================
 * FILE: image.php  (letakkan di root proyek)
 * Penampil gambar dari database (media_files)
 *
 * Cara kerja:
 *   - URL asli: /uploads/produk/img_abc.jpg
 *   - .htaccess mengarahkan ke: /image.php?file=produk/img_abc.jpg
 *   - Script ini mengambil data dari tabel media_files lalu
 *     mengirimkan header + binary data ke browser
 * ============================================================
 */

require_once __DIR__ . '/config/db.php';

// ---- Validasi parameter 'file' ----
$filePath = $_GET['file'] ?? '';

// Sanitasi: hanya izinkan karakter aman (alfanumerik, /, _, -, .)
if (!preg_match('/^[a-zA-Z0-9_\-\/\.]+$/', $filePath)) {
    http_response_code(400);
    exit('Parameter tidak valid.');
}

// Cegah path traversal
$filePath = str_replace(['..', '\\'], '', $filePath);
$filePath = ltrim($filePath, '/');

if (empty($filePath)) {
    http_response_code(400);
    exit('Parameter kosong.');
}

// ---- Cek di database ----
$db   = getDB();
$stmt = $db->prepare(
    'SELECT mime_type, file_size, image_data, created_at FROM media_files WHERE file_path = ? LIMIT 1'
);
$stmt->execute([$filePath]);
$row = $stmt->fetch();

if (!$row) {
    // Fallback: coba tampilkan dari file fisik jika masih ada di uploads/
    $physicalPath = __DIR__ . '/uploads/' . $filePath;
    if (file_exists($physicalPath)) {
        $info = @getimagesize($physicalPath);
        $mime = $info['mime'] ?? 'image/jpeg';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($physicalPath));
        header('Cache-Control: public, max-age=2592000'); // 30 hari
        readfile($physicalPath);
        exit;
    }

    // Gambar tidak ditemukan → kirim placeholder 1x1 transparan
    http_response_code(404);
    header('Content-Type: image/gif');
    // 1x1 pixel GIF transparan
    echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
    exit;
}

// ---- Kirim gambar dari DB ----
$etag = md5($filePath . $row['created_at']);

// Cek If-None-Match (ETag cache)
if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && $_SERVER['HTTP_IF_NONE_MATCH'] === $etag) {
    http_response_code(304);
    exit;
}

header('Content-Type: ' . $row['mime_type']);
header('Content-Length: ' . $row['file_size']);
header('Cache-Control: public, max-age=2592000'); // Cache 30 hari
header('ETag: ' . $etag);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', strtotime($row['created_at'])) . ' GMT');
header('X-Content-Type-Options: nosniff');

echo $row['image_data'];
exit;
