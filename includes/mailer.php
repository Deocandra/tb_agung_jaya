<?php
/**
 * ============================================================
 * FILE: includes/mailer.php
 * Helper Pengiriman Email Notifikasi Pelanggan via PHPMailer
 * SMTP Gmail (smtp.gmail.com, port 587, STARTTLS) — TB. Agung Jaya
 * ============================================================
 */

$autoloadPath = dirname(__DIR__) . '/vendor/autoload.php';
if (is_file($autoloadPath)) {
    require_once $autoloadPath;
}

use PHPMailer\PHPMailer\Exception as PHPMailerException;
use PHPMailer\PHPMailer\PHPMailer;

/**
 * Muat konfigurasi SMTP dari config/smtp.php (atau fallback dari konstanta .env).
 */
function getKonfigurasiSmtp(): array
{
    $cfg = [
        'host'       => 'smtp.gmail.com',
        'port'       => 587,
        'encryption' => 'tls',
        'username'   => '',
        'password'   => '',
        'from_email' => '',
        'from_name'  => defined('APP_NAME') ? APP_NAME : 'TB. Agung Jaya',
    ];

    $smtpFile = dirname(__DIR__) . '/config/smtp.php';
    if (is_file($smtpFile)) {
        $loaded = require $smtpFile;
        if (is_array($loaded)) {
            $cfg = array_merge($cfg, $loaded);
        }
    } else {
        if (defined('MAIL_HOST') && trim(MAIL_HOST) !== '') {
            $cfg['host'] = trim(MAIL_HOST);
        }
        if (defined('MAIL_PORT') && (int)MAIL_PORT > 0) {
            $cfg['port'] = (int)MAIL_PORT;
        }
        if (defined('MAIL_ENCRYPTION') && trim(MAIL_ENCRYPTION) !== '') {
            $cfg['encryption'] = strtolower(trim(MAIL_ENCRYPTION));
        }
        if (defined('MAIL_USERNAME')) {
            $cfg['username'] = trim(MAIL_USERNAME);
        }
        if (defined('MAIL_PASSWORD')) {
            $cfg['password'] = (string)MAIL_PASSWORD;
        }
        if (defined('MAIL_FROM_ADDRESS')) {
            $cfg['from_email'] = trim(MAIL_FROM_ADDRESS);
        }
        if (defined('MAIL_FROM_NAME') && trim(MAIL_FROM_NAME) !== '') {
            $cfg['from_name'] = trim(MAIL_FROM_NAME);
        }
    }

    return $cfg;
}

/**
 * Cek apakah nilai konfigurasi SMTP masih berupa placeholder / kosong.
 */
function smtpMasihPlaceholder(array $cfg): bool
{
    $user = trim((string)($cfg['username'] ?? ''));
    $pass = trim((string)($cfg['password'] ?? ''));
    if ($user === '' || $pass === '') {
        return true;
    }
    foreach ([$user, $pass] as $val) {
        if (stripos($val, 'ISI_') !== false || stripos($val, 'CONTOH') !== false) {
            return true;
        }
    }
    return false;
}

/**
 * Catat riwayat dan error pengiriman email ke logs/email_konfirmasi.log
 * (terproteksi oleh .htaccess dan diabaikan oleh .gitignore).
 */
function catatLogEmail(string $to, string $subject, string $metode, bool $sukses, string $detail = '', string $htmlPreview = ''): void
{
    try {
        $logDir = dirname(__DIR__) . '/logs';
        if (!is_dir($logDir)) {
            @mkdir($logDir, 0755, true);
        }
        $logFile = $logDir . '/email_konfirmasi.log';
        $status  = $sukses ? 'TERKIRIM' : 'GAGAL';
        $entry   = sprintf(
            "[%s] [%s] [%s] To: %s | Subject: %s | Info: %s%s\n",
            date('Y-m-d H:i:s'),
            $status,
            strtoupper($metode),
            $to !== '' ? $to : '-',
            $subject,
            $detail,
            $htmlPreview !== '' ? "\n  Preview: " . mb_substr(trim(strip_tags($htmlPreview)), 0, 260) . '...' : ''
        );
        @file_put_contents($logFile, $entry, FILE_APPEND | LOCK_EX);
    } catch (Throwable $e) {
        error_log('[Mailer Log Error] ' . $e->getMessage());
    }
}

/**
 * Kirim email HTML menggunakan PHPMailer (SMTP Gmail port 587 STARTTLS).
 *
 * @return array{terkirim:bool, metode:string, pesan:string}
 */
function kirimEmail(string $to, string $subject, string $htmlBody, string $toName = '', string $altBody = ''): array
{
    $to = trim($to);
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL) || str_ends_with(strtolower($to), '.local')) {
        return [
            'terkirim' => false,
            'metode'   => 'skip',
            'pesan'    => 'Pelanggan tidak memiliki alamat email aktif.',
        ];
    }

    if (!class_exists(PHPMailer::class)) {
        $msg = 'Library PHPMailer belum tersedia di vendor/autoload.php.';
        error_log('[PHPMailer Error] ' . $msg);
        catatLogEmail($to, $subject, 'phpmailer', false, $msg);
        return ['terkirim' => false, 'metode' => 'phpmailer_error', 'pesan' => $msg];
    }

    $cfg = getKonfigurasiSmtp();
    if (smtpMasihPlaceholder($cfg)) {
        $msg = 'Konfigurasi SMTP Gmail di config/smtp.php belum diisi (masih berisi placeholder App Password).';
        error_log('[PHPMailer Warning] ' . $msg . ' Target: ' . $to);
        catatLogEmail($to, $subject, 'phpmailer', false, $msg, $htmlBody);
        return ['terkirim' => false, 'metode' => 'phpmailer_unconfigured', 'pesan' => $msg];
    }

    $fromEmail = trim((string)($cfg['from_email'] ?? ''));
    if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        $fromEmail = filter_var($cfg['username'], FILTER_VALIDATE_EMAIL) ? $cfg['username'] : 'noreply@tbagungjaya.com';
    }
    $fromName = trim((string)($cfg['from_name'] ?? '')) ?: (defined('APP_NAME') ? APP_NAME : 'TB. Agung Jaya');

    try {
        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = (string)$cfg['host'];
        $mail->SMTPAuth   = true;
        $mail->Username   = (string)$cfg['username'];
        $mail->Password   = (string)$cfg['password'];
        $mail->Port       = (int)($cfg['port'] ?? 587);
        $mail->SMTPSecure = (strtolower((string)($cfg['encryption'] ?? 'tls')) === 'ssl')
            ? PHPMailer::ENCRYPTION_SMTPS
            : PHPMailer::ENCRYPTION_STARTTLS;
        $mail->CharSet    = PHPMailer::CHARSET_UTF8;
        $mail->Timeout    = 12;

        $mail->setFrom($fromEmail, $fromName);
        $mail->addAddress($to, $toName);
        $mail->addReplyTo($fromEmail, $fromName);

        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = $altBody !== '' ? $altBody : trim(strip_tags($htmlBody));

        $mail->send();

        catatLogEmail($to, $subject, 'phpmailer', true, "Terkirim via {$mail->Host}:{$mail->Port}");
        return [
            'terkirim' => true,
            'metode'   => 'phpmailer',
            'pesan'    => 'Email notifikasi berhasil dikirim via PHPMailer SMTP Gmail.',
        ];
    } catch (PHPMailerException $e) {
        $errMsg = $e->getMessage() ?: 'PHPMailer gagal mengirim email.';
        error_log('[PHPMailer SMTP Error] To=' . $to . ' | ' . $errMsg);
        catatLogEmail($to, $subject, 'phpmailer', false, $errMsg, $htmlBody);
        return [
            'terkirim' => false,
            'metode'   => 'phpmailer_error',
            'pesan'    => 'Gagal mengirim email via SMTP Gmail: ' . $errMsg,
        ];
    } catch (Throwable $e) {
        $errMsg = $e->getMessage();
        error_log('[Mailer Throwable] To=' . $to . ' | ' . $errMsg);
        catatLogEmail($to, $subject, 'phpmailer', false, $errMsg, $htmlBody);
        return [
            'terkirim' => false,
            'metode'   => 'phpmailer_error',
            'pesan'    => 'Gagal mengirim email: ' . $errMsg,
        ];
    }
}

/**
 * Bangun dan kirim notifikasi email ke email akun pelanggan terdaftar.
 * Hanya dipakai untuk kejadian penting admin:
 *   - 'lunas'      : Admin mengonfirmasi pembayaran & mengisi perkiraan kirim
 *   - 'estimasi'   : Admin mengubah perkiraan tanggal/jam kirim
 *   - 'diproses' / 'dikirim' / 'selesai' / 'dibatalkan' : Admin mengubah status pesanan
 *
 * @return array{terkirim:bool, metode:string, pesan:string}
 */
function kirimEmailKonfirmasiPesanan(PDO $db, int $pesananId, string $event = 'estimasi', array $extra = []): array
{
    try {
        $stmt = $db->prepare(
            'SELECT p.*, pg.email AS akun_email, pg.nama AS akun_nama
             FROM pesanan p
             LEFT JOIN pengguna pg ON pg.id = p.pengguna_id
             WHERE p.id = ?
             LIMIT 1'
        );
        $stmt->execute([$pesananId]);
        $pes = $stmt->fetch();
        if (!$pes) {
            return ['terkirim' => false, 'metode' => 'skip', 'pesan' => 'Pesanan tidak ditemukan.'];
        }

        // Prioritaskan email akun pelanggan yang terdaftar (pengguna.email)
        $emailTujuan = trim((string)($pes['akun_email'] ?? ''));
        if ($emailTujuan === '' || !filter_var($emailTujuan, FILTER_VALIDATE_EMAIL) || str_ends_with(strtolower($emailTujuan), '.local')) {
            $fallbackEmail = trim((string)($pes['email_penerima'] ?? ''));
            if ($fallbackEmail !== '' && filter_var($fallbackEmail, FILTER_VALIDATE_EMAIL) && !str_ends_with(strtolower($fallbackEmail), '.local')) {
                $emailTujuan = $fallbackEmail;
            } else {
                $emailTujuan = '';
            }
        }

        if ($emailTujuan === '') {
            catatLogEmail('', "Pesanan #{$pesananId} ({$event})", 'skip', false, 'Pelanggan lama tidak memiliki alamat email aktif; pengiriman dilewati.');
            return [
                'terkirim' => false,
                'metode'   => 'skip',
                'pesan'    => 'Pelanggan tidak memiliki alamat email aktif.',
            ];
        }

        $stDet = $db->prepare('SELECT nama_produk, harga, jumlah, subtotal FROM detail_pesanan WHERE pesanan_id = ?');
        $stDet->execute([$pesananId]);
        $items = $stDet->fetchAll() ?: [];

        $kode      = (string)$pes['kode_pesanan'];
        $nama      = trim((string)($pes['akun_nama'] ?: ($pes['nama_penerima'] ?? 'Pelanggan')));
        $urlLacak  = APP_URL . '/pesanan.php?kode=' . urlencode($kode);

        $statusPesLabelMap = [
            'menunggu'   => 'Menunggu',
            'diproses'   => 'Diproses',
            'dikirim'    => 'Dikirim',
            'selesai'    => 'Selesai',
            'dibatalkan' => 'Dibatalkan',
        ];
        $statusBayarLabelMap = [
            'pending' => 'Menunggu Pembayaran',
            'lunas'   => 'Lunas',
            'gagal'   => 'Gagal',
            'refund'  => 'Refund',
        ];
        $statusPesLabel   = $statusPesLabelMap[$pes['status_pesanan'] ?? ''] ?? ucfirst((string)($pes['status_pesanan'] ?? '-'));
        $statusBayarLabel = $statusBayarLabelMap[$pes['status_bayar'] ?? ''] ?? ucfirst((string)($pes['status_bayar'] ?? '-'));
        $statusTerbaruTxt = "{$statusPesLabel} (Pembayaran: {$statusBayarLabel})";

        $estTglRaw = $pes['estimasi_tanggal_kirim'] ?? null;
        $estJamRaw = trim((string)($pes['estimasi_jam_kirim'] ?? ''));
        $estCatRaw = trim((string)($pes['catatan_estimasi'] ?? ''));
        $estParts  = [];
        if (!empty($estTglRaw)) {
            $estParts[] = formatTanggal($estTglRaw);
        }
        if ($estJamRaw !== '') {
            $estParts[] = $estJamRaw;
        }
        $estimasiTxt = !empty($estParts)
            ? implode(' pukul ', $estParts)
            : (trim((string)($pes['estimasi_kirim'] ?? '')) ?: 'Belum dijadwalkan');

        $eventMeta = match ($event) {
            'lunas' => [
                'subject' => "Pembayaran Dikonfirmasi ({$kode}) - " . APP_NAME,
                'judul'   => 'Pembayaran Dikonfirmasi & Jadwal Pengiriman',
                'intro'   => 'Pembayaran Anda telah kami verifikasi sebagai <strong>Lunas</strong>. Berikut rincian status pesanan dan perkiraan jadwal pengirimannya.',
                'warna'   => '#16a34a',
            ],
            'estimasi' => [
                'subject' => "Perkiraan Pengiriman Diperbarui ({$kode}) - " . APP_NAME,
                'judul'   => 'Perkiraan Tanggal & Jam Kirim Diperbarui',
                'intro'   => 'Admin toko telah memperbarui perkiraan tanggal dan jam pengiriman untuk pesanan Anda.',
                'warna'   => '#d97706',
            ],
            'diproses' => [
                'subject' => "Pesanan Sedang Diproses ({$kode}) - " . APP_NAME,
                'judul'   => 'Pesanan Sedang Disiapkan',
                'intro'   => 'Status pesanan Anda kini <strong>Diproses</strong>. Tim gudang sedang menyiapkan material pesanan Anda.',
                'warna'   => '#0284c7',
            ],
            'dikirim' => [
                'subject' => "Pesanan Sedang Dikirim ({$kode}) - " . APP_NAME,
                'judul'   => 'Pesanan Dalam Pengiriman',
                'intro'   => 'Status pesanan Anda kini <strong>Dikirim</strong>. Armada toko sedang menuju alamat tujuan Anda.',
                'warna'   => '#2563eb',
            ],
            'selesai' => [
                'subject' => "Pesanan Selesai ({$kode}) - " . APP_NAME,
                'judul'   => 'Pesanan Selesai',
                'intro'   => 'Pesanan Anda telah berstatus <strong>Selesai</strong>. Terima kasih telah berbelanja di ' . bersihkan(APP_NAME) . '.',
                'warna'   => '#16a34a',
            ],
            'dibatalkan' => [
                'subject' => "Pesanan Dibatalkan ({$kode}) - " . APP_NAME,
                'judul'   => 'Pesanan Dibatalkan',
                'intro'   => 'Status pesanan Anda diubah menjadi <strong>Dibatalkan</strong>.'
                    . (!empty($extra['alasan']) ? ' Alasan: <strong>' . bersihkan((string)$extra['alasan']) . '</strong>' : ''),
                'warna'   => '#dc2626',
            ],
            default => [
                'subject' => "Pembaruan Pesanan ({$kode}) - " . APP_NAME,
                'judul'   => 'Pembaruan Status Pesanan',
                'intro'   => 'Terdapat pembaruan status atau jadwal pengiriman pada pesanan Anda.',
                'warna'   => '#f59e0b',
            ],
        };

        $bankInfoTxt = '';
        if (($pes['metode_bayar'] ?? '') === 'transfer') {
            $bNama  = trim((string)($pes['bank_tujuan'] ?? '')) ?: TRANSFER_BANK;
            $bNorek = trim((string)($pes['rekening_tujuan'] ?? '')) ?: TRANSFER_NO_REK;
            $bAn    = trim((string)($pes['atas_nama_tujuan'] ?? '')) ?: TRANSFER_ATASNAMA;
            $bankInfoTxt = "Transfer Bank ({$bNama} {$bNorek} a.n. {$bAn})";
        } else {
            $bankInfoTxt = 'Bayar Online (Midtrans)';
        }

        $rowsHtml = '';
        $rowsText = [];
        $totalQty = 0;
        foreach ($items as $it) {
            $qty = (int)$it['jumlah'];
            $totalQty += $qty;
            $rowsHtml .= sprintf(
                '<tr>
                    <td style="padding:8px 10px;border-bottom:1px solid #e2e8f0;">%s</td>
                    <td style="padding:8px 10px;border-bottom:1px solid #e2e8f0;text-align:center;">%d</td>
                    <td style="padding:8px 10px;border-bottom:1px solid #e2e8f0;text-align:right;">%s</td>
                </tr>',
                bersihkan((string)$it['nama_produk']),
                $qty,
                formatRupiah((float)$it['subtotal'])
            );
            $rowsText[] = "- {$it['nama_produk']} x {$qty} = " . formatRupiah((float)$it['subtotal']);
        }

        $waNumberRaw = defined('WA_NUMBER') ? preg_replace('/[^0-9]/', '', (string)WA_NUMBER) : '6285325000600';
        $waDisplay   = defined('APP_PHONE') ? (string)APP_PHONE : '+62 853-2500-0600';
        $waUrl       = 'https://wa.me/' . $waNumberRaw . '?text=' . urlencode("Halo Admin TB. Agung Jaya, saya ingin menanyakan pesanan {$kode}.");

        $html = '<!DOCTYPE html>
<html lang="id"><head><meta charset="UTF-8"></head>
<body style="margin:0;padding:24px 12px;background:#f8fafc;font-family:Arial,Helvetica,sans-serif;color:#1e293b;">
  <div style="max-width:620px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e2e8f0;">
    <div style="background:#0f172a;color:#ffffff;padding:20px 24px;border-bottom:4px solid ' . $eventMeta['warna'] . ';">
      <div style="font-size:12px;letter-spacing:1px;color:#fbbf24;font-weight:700;">' . bersihkan(strtoupper(APP_NAME)) . '</div>
      <h2 style="margin:6px 0 0;font-size:20px;">' . $eventMeta['judul'] . '</h2>
    </div>
    <div style="padding:24px;">
      <p style="margin:0 0 12px;">Halo <strong>' . bersihkan($nama) . '</strong>,</p>
      <p style="margin:0 0 18px;line-height:1.6;color:#475569;">' . $eventMeta['intro'] . '</p>

      <div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:14px 16px;margin-bottom:18px;font-size:13px;line-height:1.7;">
        <div><strong>Kode Pesanan:</strong> <span style="color:#d97706;font-weight:700;">' . bersihkan($kode) . '</span></div>
        <div><strong>Status Terbaru:</strong> ' . bersihkan($statusTerbaruTxt) . '</div>
        <div><strong>Perkiraan Tanggal &amp; Jam Kirim:</strong> <strong>' . bersihkan($estimasiTxt) . '</strong></div>'
        . ($estCatRaw !== '' ? '<div><strong>Catatan Pengiriman:</strong> ' . bersihkan($estCatRaw) . '</div>' : '') . '
        <div><strong>Metode Pembayaran:</strong> ' . bersihkan($bankInfoTxt) . '</div>
      </div>

      <table style="width:100%;border-collapse:collapse;font-size:13px;margin-bottom:16px;">
        <thead>
          <tr style="background:#f1f5f9;">
            <th style="padding:8px 10px;text-align:left;">Produk (' . count($items) . ' jenis · ' . $totalQty . ' barang)</th>
            <th style="padding:8px 10px;text-align:center;">Qty</th>
            <th style="padding:8px 10px;text-align:right;">Subtotal</th>
          </tr>
        </thead>
        <tbody>' . $rowsHtml . '</tbody>
        <tfoot>
          <tr>
            <td colspan="2" style="padding:8px 10px;text-align:right;color:#64748b;">Subtotal Belanja</td>
            <td style="padding:8px 10px;text-align:right;">' . formatRupiah((float)$pes['subtotal']) . '</td>
          </tr>
          <tr>
            <td colspan="2" style="padding:8px 10px;text-align:right;color:#64748b;">Ongkos Kirim</td>
            <td style="padding:8px 10px;text-align:right;">' . ((float)$pes['ongkos_kirim'] > 0 ? formatRupiah((float)$pes['ongkos_kirim']) : 'GRATIS') . '</td>
          </tr>
          <tr>
            <td colspan="2" style="padding:10px;text-align:right;font-weight:700;font-size:15px;">Total Belanja</td>
            <td style="padding:10px;text-align:right;font-weight:700;font-size:15px;color:#d97706;">' . formatRupiah((float)$pes['total']) . '</td>
          </tr>
        </tfoot>
      </table>

      <div style="margin:20px 0;">
        <a href="' . bersihkan($urlLacak) . '" style="display:inline-block;background:#1e293b;color:#ffffff;font-weight:600;text-decoration:none;padding:12px 22px;border-radius:8px;margin-right:8px;">Lihat Status Pesanan</a>
        <a href="' . bersihkan($waUrl) . '" style="display:inline-block;background:#16a34a;color:#ffffff;font-weight:600;text-decoration:none;padding:12px 20px;border-radius:8px;">Hubungi WhatsApp Toko</a>
      </div>

      <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:12px 14px;font-size:12px;color:#78350f;line-height:1.6;">
        <strong>Informasi Toko:</strong><br>
        ' . bersihkan(APP_NAME) . '<br>
        Alamat: ' . bersihkan(TOKO_ALAMAT) . '<br>
        WhatsApp Toko: <strong>' . bersihkan($waDisplay) . '</strong>
      </div>
    </div>
    <div style="background:#f1f5f9;padding:12px 24px;font-size:12px;color:#64748b;text-align:center;">
      &copy; ' . date('Y') . ' ' . bersihkan(APP_NAME) . '
    </div>
  </div>
</body></html>';

        $altBody = "Halo {$nama},\n\n"
            . "{$eventMeta['judul']}\n"
            . "Kode Pesanan: {$kode}\n"
            . "Status Terbaru: {$statusTerbaruTxt}\n"
            . "Metode Pembayaran: {$bankInfoTxt}\n"
            . "Perkiraan Tanggal & Jam Kirim: {$estimasiTxt}\n"
            . ($estCatRaw !== '' ? "Catatan Pengiriman: {$estCatRaw}\n" : '')
            . "\nRingkasan Item:\n" . implode("\n", $rowsText) . "\n"
            . "Subtotal Belanja: " . formatRupiah((float)$pes['subtotal']) . "\n"
            . "Ongkos Kirim: " . ((float)$pes['ongkos_kirim'] > 0 ? formatRupiah((float)$pes['ongkos_kirim']) : 'GRATIS') . "\n"
            . "Total Belanja: " . formatRupiah((float)$pes['total']) . "\n\n"
            . "Alamat Toko: " . TOKO_ALAMAT . "\n"
            . "WhatsApp Toko: {$waDisplay}\n"
            . "Cek Status: {$urlLacak}\n";

        return kirimEmail($emailTujuan, $eventMeta['subject'], $html, $nama, $altBody);
    } catch (Throwable $e) {
        error_log('[Mailer Pesanan Error] ' . $e->getMessage());
        catatLogEmail('', "Pesanan #{$pesananId} ({$event})", 'phpmailer_error', false, $e->getMessage());
        return ['terkirim' => false, 'metode' => 'phpmailer_error', 'pesan' => $e->getMessage()];
    }
}
