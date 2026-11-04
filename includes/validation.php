<?php

/**
 * ============================================================
 * FILE: includes/validation.php
 * Helper validasi Regex terpusat (Server-side PHP)
 * Digunakan oleh semua halaman User & Admin
 * ============================================================
 */

// ---- Konstanta Regex ----
define('REGEX_NAMA',    '/^[a-zA-Z\s]+$/');                  // Nama: huruf & spasi saja
define('REGEX_ALAMAT',  '/^[a-zA-Z0-9\s]+$/');              // Alamat: huruf, angka, spasi
define('REGEX_KOTA',    '/^[a-zA-Z\s]+$/');                  // Kota/Provinsi: huruf & spasi
define('REGEX_TELEPON', '/^(08|628)[0-9]{8,13}$/');          // Telepon: 08/628 + 8-13 digit
define('REGEX_KODEPOS', '/^[0-9]{5}$/');                     // Kode pos: tepat 5 digit
define('REGEX_USERNAME','/^[a-zA-Z0-9]{4,30}$/');            // Username admin: alfanumerik 4-30
define('REGEX_PRODUK',  '/^[a-zA-Z0-9\s]+$/');              // Nama produk: huruf, angka, spasi
define('REGEX_SKU',     '/^[A-Z0-9\-]+$/');                  // SKU: huruf kapital, angka, -
define('REGEX_ANGKA',   '/^[0-9]+$/');                       // Angka bulat positif
define('REGEX_DESIMAL', '/^[0-9]+(\.[0-9]+)?$/');            // Angka desimal positif

/**
 * Validasi satu nilai terhadap pola regex.
 * Mengembalikan pesan error dalam Bahasa Indonesia, atau '' jika valid.
 *
 * @param string      $nilai   Nilai yang akan divalidasi (sudah di-trim)
 * @param string      $pola    Konstanta REGEX_* atau pola manual
 * @param string      $label   Nama field untuk pesan error
 * @param bool        $wajib   Jika true, nilai kosong juga dianggap error
 * @return string              Pesan error, atau '' jika valid
 */
function validasiRegex(string $nilai, string $pola, string $label, bool $wajib = true): string
{
    $nilai = trim($nilai);

    if ($nilai === '') {
        return $wajib ? "$label wajib diisi." : '';
    }

    if (!preg_match($pola, $nilai)) {
        return match ($pola) {
            REGEX_NAMA     => "$label hanya boleh berisi huruf dan spasi (tanpa angka atau simbol).",
            REGEX_ALAMAT   => "$label hanya boleh berisi huruf, angka, dan spasi (tanpa simbol seperti @#\$%!).",
            REGEX_KOTA     => "$label hanya boleh berisi huruf dan spasi.",
            REGEX_TELEPON  => "$label harus diawali 08 atau 628 dan terdiri dari 10–15 digit angka (tanpa spasi atau simbol).",
            REGEX_KODEPOS  => "$label harus berupa 5 digit angka.",
            REGEX_USERNAME => "$label hanya boleh berisi huruf dan angka (alfanumerik), panjang 4–30 karakter.",
            REGEX_PRODUK   => "$label hanya boleh berisi huruf, angka, dan spasi.",
            REGEX_SKU      => "$label hanya boleh berisi huruf kapital, angka, dan tanda hubung (-).",
            REGEX_ANGKA    => "$label harus berupa angka positif.",
            REGEX_DESIMAL  => "$label harus berupa angka positif (boleh menggunakan titik desimal).",
            default        => "$label mengandung karakter yang tidak diizinkan.",
        };
    }

    return '';
}

/**
 * Validasi banyak field sekaligus.
 *
 * @param array $rules  Array rule dalam format:
 *                      [
 *                        ['nilai' => $val, 'pola' => REGEX_NAMA, 'label' => 'Nama', 'wajib' => true],
 *                        ...
 *                      ]
 * @return array  Array pesan error (kosong jika semua valid)
 */
function validasiForm(array $rules): array
{
    $errors = [];
    foreach ($rules as $rule) {
        $nilai = trim($rule['nilai'] ?? '');
        $pola  = $rule['pola'];
        $label = $rule['label'];
        $wajib = $rule['wajib'] ?? true;

        $err = validasiRegex($nilai, $pola, $label, $wajib);
        if ($err !== '') {
            $errors[] = $err;
        }
    }
    return $errors;
}

/**
 * Render pesan error form sebagai HTML alert Bootstrap.
 * Berguna untuk menampilkan error di atas form.
 */
function renderErrorAlert(array $errors): string
{
    if (empty($errors)) return '';

    $items = array_map(
        fn($e) => '<li>' . htmlspecialchars($e, ENT_QUOTES, 'UTF-8') . '</li>',
        $errors
    );

    return '<div class="alert alert-danger mb-3" role="alert">
        <i class="fas fa-exclamation-triangle me-2"></i>
        <strong>Perbaiki kesalahan berikut:</strong>
        <ul class="mb-0 mt-1 ps-3">' . implode('', $items) . '</ul>
    </div>';
}
