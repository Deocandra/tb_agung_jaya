<?php
/**
 * ============================================================
 * FILE: image.php (letakkan di root proyek)
 * Penampil gambar dari database (media_files) dengan fallback
 * ke folder fisik uploads/ dan placeholder SVG lokal.
 * ============================================================
 */

require_once __DIR__ . '/config/db.php';

$filePath = trim((string)($_GET['file'] ?? ''));
$filePath = str_replace('\\', '/', $filePath);
$filePath = ltrim($filePath, '/');

// Cegah path traversal dan karakter tidak valid
if ($filePath === '' || str_contains($filePath, '..') || !preg_match('/^[a-zA-Z0-9_\-\/\.]+$/', $filePath)) {
    $filePath = '';
}

$servePlaceholder = static function (): void {
    $placeholder = __DIR__ . '/assets/img/placeholder.svg';
    header('Content-Type: image/svg+xml; charset=UTF-8');
    header('Cache-Control: public, max-age=3600');
    header('X-Content-Type-Options: nosniff');
    if (file_exists($placeholder)) {
        readfile($placeholder);
    } else {
        echo '<svg xmlns="http://www.w3.org/2000/svg" width="300" height="200"><rect width="300" height="200" fill="#f1f5f9"/><text x="150" y="105" text-anchor="middle" font-family="Arial" font-size="14" fill="#64748b">Gambar Tidak Tersedia</text></svg>';
    }
    exit;
};

if ($filePath === '') {
    $servePlaceholder();
}

try {
    $db   = getDB();
    $stmt = $db->prepare(
        'SELECT mime_type, file_size, image_data, created_at
         FROM media_files
         WHERE file_path = ? OR LOWER(file_path) = LOWER(?)
         LIMIT 1'
    );
    $stmt->execute([$filePath, $filePath]);
    $row = $stmt->fetch();
} catch (Throwable $e) {
    error_log('[image.php] DB error: ' . $e->getMessage());
    $row = false;
}

if (!$row) {
    // Fallback ke file fisik (case-sensitive atau case-insensitive di folder uploads/)
    $physicalPath = __DIR__ . '/uploads/' . $filePath;
    if (!file_exists($physicalPath)) {
        $dir  = dirname($physicalPath);
        $base = strtolower(basename($physicalPath));
        if (is_dir($dir)) {
            foreach (scandir($dir) as $entry) {
                if (strtolower($entry) === $base && is_file($dir . '/' . $entry)) {
                    $physicalPath = $dir . '/' . $entry;
                    break;
                }
            }
        }
    }

    if (is_file($physicalPath)) {
        $info = @getimagesize($physicalPath);
        $mime = $info['mime'] ?? 'image/jpeg';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($physicalPath));
        header('Cache-Control: public, max-age=2592000');
        header('X-Content-Type-Options: nosniff');
        readfile($physicalPath);
        exit;
    }

    $servePlaceholder();
}

$etag = md5($filePath . $row['created_at']);
if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && $_SERVER['HTTP_IF_NONE_MATCH'] === $etag) {
    http_response_code(304);
    exit;
}

header('Content-Type: ' . $row['mime_type']);
header('Content-Length: ' . $row['file_size']);
header('Cache-Control: public, max-age=2592000');
header('ETag: ' . $etag);
header('Last-Modified: ' . gmdate('D, d M Y H:i:s', strtotime($row['created_at'])) . ' GMT');
header('X-Content-Type-Options: nosniff');

echo $row['image_data'];
exit;
