<?php
/**
 * ============================================================
 * TEMPLATE KONFIGURASI SMTP GMAIL (PHPMailer) — TB. Agung Jaya
 * Salin file ini menjadi config/smtp.php (diabaikan Git & diblokir dari browser).
 * Ganti placeholder dengan akun Gmail toko dan App Password (16 karakter).
 * ============================================================
 */
return [
    'host'       => 'smtp.gmail.com',
    'port'       => 587,
    'encryption' => 'tls', // STARTTLS
    'username'   => 'ISI_EMAIL_GMAIL_TOKO@gmail.com',
    'password'   => 'ISI_APP_PASSWORD_GMAIL_DISINI',
    'from_email' => 'ISI_EMAIL_GMAIL_TOKO@gmail.com',
    'from_name'  => 'TB. Agung Jaya',
];
