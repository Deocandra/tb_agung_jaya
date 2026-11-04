<?php

/**
 * ============================================================
 * Helper Environment Variables (.env Loader)
 * TB Agung Jaya
 * ============================================================
 * Membaca variabel dari file .env tanpa ketergantungan library luar
 * sehingga proyek tetap mandiri (PHP Native).
 */

if (!function_exists('loadEnv')) {
    /**
     * Membaca file .env dan memasukkan variabel ke environment PHP ($_ENV, $_SERVER, putenv)
     *
     * @param string $path Path lengkap ke file .env
     * @return bool True jika file berhasil dimuat, False jika tidak ada/gagal
     */
    function loadEnv(string $path): bool
    {
        if (!file_exists($path)) {
            return false;
        }

        $lines = @file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return false;
        }

        foreach ($lines as $line) {
            $line = trim($line);

            // Abaikan baris kosong atau baris komentar (#)
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            // Pisahkan key dan value berdasarkan tanda '=' pertama
            $parts = explode('=', $line, 2);
            if (count($parts) !== 2) {
                continue;
            }

            $key   = trim($parts[0]);
            $value = trim($parts[1]);

            // Hapus tanda kutip jika value diapit kutip tunggal atau ganda
            if (
                (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
                (str_starts_with($value, "'") && str_ends_with($value, "'"))
            ) {
                $value = substr($value, 1, -1);
            }

            // Simpan ke environment (putenv, $_ENV, dan $_SERVER)
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }

        return true;
    }
}

if (!function_exists('env')) {
    /**
     * Mengambil nilai environment variable dengan dukungan nilai default dan konversi tipe data
     *
     * @param string $key Nama variabel
     * @param mixed $default Nilai default jika variabel tidak ditemukan
     * @return mixed
     */
    function env(string $key, mixed $default = null): mixed
    {
        $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);

        if ($value === false || $value === null) {
            return $default;
        }

        // Normalisasi representasi boolean & null
        $lower = strtolower(trim((string)$value));
        if ($lower === 'true' || $lower === '(true)') {
            return true;
        }
        if ($lower === 'false' || $lower === '(false)') {
            return false;
        }
        if ($lower === 'null' || $lower === '(null)') {
            return null;
        }
        if ($lower === 'empty' || $lower === '(empty)') {
            return '';
        }

        return $value;
    }
}
