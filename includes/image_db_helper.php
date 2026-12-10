<?php

/**
 * ============================================================
 * FILE: includes/image_db_helper.php
 * Helper kompresi & upload gambar ke database (MEDIUMBLOB)
 * Menggunakan ekstensi PHP GD
 * ============================================================
 */

/**
 * Kompres gambar dari path sumber menjadi data biner JPEG.
 *
 * @param string $sourcePath  Path absolut ke file gambar sumber
 * @param int    $maxWidth    Lebar maksimal (px). Gambar > maxWidth akan di-resize proporsional
 * @param int    $quality     Kualitas JPEG 0-100 (default 75)
 * @return array|false  Array ['data' => string, 'mime' => 'image/jpeg', 'size' => int]
 *                      atau false jika gagal
 */
function compressImageToBinary(string $sourcePath, int $maxWidth = 800, int $quality = 75): array|false
{
    if (!extension_loaded('gd')) {
        error_log('[image_db_helper] Ekstensi GD tidak aktif.');
        return false;
    }

    if (!file_exists($sourcePath) || !is_readable($sourcePath)) {
        error_log('[image_db_helper] File tidak ditemukan atau tidak bisa dibaca: ' . $sourcePath);
        return false;
    }

    // Baca informasi gambar
    $info = @getimagesize($sourcePath);
    if ($info === false) {
        error_log('[image_db_helper] Bukan file gambar valid: ' . $sourcePath);
        return false;
    }

    $mime = $info['mime'];
    $srcW = $info[0];
    $srcH = $info[1];

    // Buat resource gambar sesuai MIME
    $src = match ($mime) {
        'image/jpeg' => @imagecreatefromjpeg($sourcePath),
        'image/png'  => @imagecreatefrompng($sourcePath),
        'image/webp' => @imagecreatefromwebp($sourcePath),
        'image/gif'  => @imagecreatefromgif($sourcePath),
        default      => false,
    };

    if ($src === false) {
        error_log('[image_db_helper] Gagal membaca gambar dengan GD: ' . $sourcePath);
        return false;
    }

    // Hitung dimensi target
    if ($srcW > $maxWidth) {
        $dstW = $maxWidth;
        $dstH = (int)round(($srcH / $srcW) * $maxWidth);
    } else {
        $dstW = $srcW;
        $dstH = $srcH;
    }

    // Buat canvas baru dengan background PUTIH (untuk PNG transparan)
    $dst = imagecreatetruecolor($dstW, $dstH);
    $white = imagecolorallocate($dst, 255, 255, 255);
    imagefill($dst, 0, 0, $white);

    // Resize proporsional
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

    // Simpan ke output buffer sebagai JPEG
    ob_start();
    imagejpeg($dst, null, $quality);
    $binaryData = ob_get_clean();

    // Bersihkan memori
    imagedestroy($src);
    imagedestroy($dst);

    if ($binaryData === false || $binaryData === '') {
        error_log('[image_db_helper] Gagal mengompresi gambar ke JPEG: ' . $sourcePath);
        return false;
    }

    return [
        'data' => $binaryData,
        'mime' => 'image/jpeg',
        'size' => strlen($binaryData),
    ];
}

/**
 * Upload gambar dari $_FILES ke tabel media_files di database.
 * Fungsi ini menggantikan uploadGambar() yang lama (move_uploaded_file).
 *
 * @param PDO    $pdo        Koneksi PDO aktif
 * @param array  $fileInput  Elemen dari $_FILES (mis. $_FILES['gambar_utama'])
 * @param string $subFolder  Subfolder logis: 'produk' atau 'bukti'
 * @param int    $maxWidth   Lebar maksimal sebelum resize
 * @param int    $quality    Kualitas JPEG 0-100
 * @return string|false      Path relatif (mis. 'produk/img_xxx.jpg') atau false jika gagal
 */
function uploadImageToDatabase(PDO $pdo, array $fileInput, string $subFolder = 'produk', int $maxWidth = 800, int $quality = 75): string|false
{
    // Validasi dasar upload
    if (!isset($fileInput['error']) || $fileInput['error'] !== UPLOAD_ERR_OK) {
        return false;
    }

    $maxSize = 10 * 1024 * 1024; // 10 MB (sebelum kompresi)
    if ($fileInput['size'] > $maxSize) {
        return false;
    }

    // Verifikasi MIME dari konten file (bukan header browser)
    $imgInfo = @getimagesize($fileInput['tmp_name']);
    if ($imgInfo === false) {
        return false;
    }

    $allowedMime = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
    if (!in_array($imgInfo['mime'], $allowedMime)) {
        return false;
    }

    // Kompres gambar jika ekstensi GD aktif; jika GD tidak aktif, simpan file asli apa adanya
    $extMap = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp',
        'image/gif'  => 'gif',
    ];
    if (extension_loaded('gd')) {
        $compressed = compressImageToBinary($fileInput['tmp_name'], $maxWidth, $quality);
        if ($compressed === false) {
            return false;
        }
        $namaFile = uniqid('img_', true) . '.jpg';
    } else {
        $rawBinary = @file_get_contents($fileInput['tmp_name']);
        if ($rawBinary === false || $rawBinary === '') {
            return false;
        }
        $compressed = [
            'data' => $rawBinary,
            'mime' => $imgInfo['mime'],
            'size' => strlen($rawBinary),
        ];
        $ext      = $extMap[$imgInfo['mime']] ?? 'jpg';
        $namaFile = uniqid('img_', true) . '.' . $ext;
    }

    $relativePath = $subFolder . '/' . $namaFile;

    // Simpan ke database (INSERT atau UPDATE jika path sudah ada)
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO media_files (file_path, mime_type, file_size, image_data)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               mime_type  = VALUES(mime_type),
               file_size  = VALUES(file_size),
               image_data = VALUES(image_data)'
        );
        $stmt->bindValue(1, $relativePath);
        $stmt->bindValue(2, $compressed['mime']);
        $stmt->bindValue(3, $compressed['size'], PDO::PARAM_INT);
        $stmt->bindValue(4, $compressed['data'], PDO::PARAM_LOB);
        $stmt->execute();
    } catch (PDOException $e) {
        error_log('[image_db_helper] Gagal menyimpan ke DB: ' . $e->getMessage());
        return false;
    }

    // Simpan juga salinan fisik di folder uploads/ sebagai backup lokal (best-effort)
    if (defined('UPLOAD_DIR')) {
        $targetFile = rtrim(UPLOAD_DIR, '/\\') . '/' . $relativePath;
        $targetDir  = dirname($targetFile);
        if (!is_dir($targetDir)) {
            @mkdir($targetDir, 0755, true);
        }
        if (is_dir($targetDir) && is_writable($targetDir)) {
            @file_put_contents($targetFile, $compressed['data']);
        }
    }

    return $relativePath;
}

/**
 * Simpan gambar dari file fisik ke tabel media_files (digunakan saat migrasi).
 *
 * @param PDO    $pdo          Koneksi PDO
 * @param string $sourcePath   Path absolut file fisik
 * @param string $relativePath Path relatif yang akan disimpan di DB (mis. 'produk/img_xxx.jpg')
 * @param int    $maxWidth
 * @param int    $quality
 * @return bool
 */
function migrasiGambarKeDatabaseFromFile(PDO $pdo, string $sourcePath, string $relativePath, int $maxWidth = 800, int $quality = 75): bool
{
    $compressed = compressImageToBinary($sourcePath, $maxWidth, $quality);
    if ($compressed === false) {
        return false;
    }

    try {
        $stmt = $pdo->prepare(
            'INSERT INTO media_files (file_path, mime_type, file_size, image_data)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               mime_type  = VALUES(mime_type),
               file_size  = VALUES(file_size),
               image_data = VALUES(image_data)'
        );
        $stmt->bindValue(1, $relativePath);
        $stmt->bindValue(2, $compressed['mime']);
        $stmt->bindValue(3, $compressed['size'], PDO::PARAM_INT);
        $stmt->bindValue(4, $compressed['data'], PDO::PARAM_LOB);
        $stmt->execute();
        return true;
    } catch (PDOException $e) {
        error_log('[migrasi] Gagal simpan ' . $relativePath . ': ' . $e->getMessage());
        return false;
    }
}
