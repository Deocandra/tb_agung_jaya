<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireAdminLogin();
$db    = getDB();
$sukses = $error = $peringatan = '';
$csrf   = generateCSRF();
$estimasiKolomOk = tabelPunyaKolom($db, 'pesanan', 'estimasi_kirim');
$estimasiDetailKolomOk = tabelPunyaKolom($db, 'pesanan', 'estimasi_tanggal_kirim');

function validasiTanggalYmd(?string $tgl): ?string {
    $tgl = trim((string)$tgl);
    if ($tgl === '') return null;
    $d = DateTime::createFromFormat('Y-m-d', $tgl);
    if ($d && $d->format('Y-m-d') === $tgl) {
        return $tgl;
    }
    return null;
}

function daftarSlotJamKirim(?string $tglYmd): array {
    $isJumat = false;
    if ($tglYmd) {
        $dt = DateTime::createFromFormat('Y-m-d', $tglYmd);
        if ($dt && $dt->format('Y-m-d') === $tglYmd) {
            $isJumat = ((int)$dt->format('N') === 5);
        }
    }
    $endMinutes = $isJumat ? (11 * 60 + 30) : (16 * 60 + 30);
    $slots = [];
    for ($m = 7 * 60; $m <= $endMinutes; $m += 30) {
        $hh = str_pad((string)intdiv($m, 60), 2, '0', STR_PAD_LEFT);
        $mm = str_pad((string)($m % 60), 2, '0', STR_PAD_LEFT);
        $slots[] = $hh . ':' . $mm . ' WIB';
    }
    return $slots;
}

function validasiEstimasiTanggalDanJam(string $rawTgl, string $rawJam, bool $wajibKeduanya = false): array {
    $todayYmd = date('Y-m-d');
    $nowTime  = time();

    if ($rawTgl === '' && $rawJam === '') {
        if ($wajibKeduanya) {
            return ['ok' => false, 'error' => 'Tanggal dan jam perkiraan pengiriman wajib dipilih.', 'tgl' => null, 'jam' => ''];
        }
        return ['ok' => true, 'error' => '', 'tgl' => null, 'jam' => ''];
    }
    if ($rawTgl === '' && $rawJam !== '') {
        return ['ok' => false, 'error' => 'Pilih tanggal perkiraan pengiriman terlebih dahulu.', 'tgl' => null, 'jam' => ''];
    }

    $estTgl = validasiTanggalYmd($rawTgl);
    if ($estTgl === null) {
        return ['ok' => false, 'error' => 'Format tanggal perkiraan pengiriman tidak valid.', 'tgl' => null, 'jam' => ''];
    }
    if ($estTgl < $todayYmd) {
        return ['ok' => false, 'error' => 'Tanggal perkiraan pengiriman tidak boleh tanggal yang sudah lewat.', 'tgl' => null, 'jam' => ''];
    }
    if ($rawJam === '') {
        return ['ok' => false, 'error' => 'Perkiraan jam pengiriman wajib dipilih dari daftar yang tersedia.', 'tgl' => null, 'jam' => ''];
    }

    $jamNorm = preg_replace('/^(\d{2})\.(\d{2})/', '$1:$2', trim($rawJam));
    if (!preg_match('/^(\d{2}:\d{2})(?:\s*WIB)?$/i', $jamNorm, $m)) {
        return ['ok' => false, 'error' => 'Perkiraan jam pengiriman harus dipilih dari daftar pilihan yang tersedia.', 'tgl' => null, 'jam' => ''];
    }
    $hhmm = $m[1];
    $jamFinal = $hhmm . ' WIB';

    $allowedSlots = daftarSlotJamKirim($estTgl);
    if (!in_array($jamFinal, $allowedSlots, true)) {
        $isJumat = ((int)DateTime::createFromFormat('Y-m-d', $estTgl)->format('N') === 5);
        $ket = $isJumat ? 'khusus hari Jumat pukul 07.00 - 11.30 WIB' : 'pukul 07.00 - 16.30 WIB';
        return ['ok' => false, 'error' => "Jam pengiriman tidak sesuai jam buka toko ($ket, kelipatan 30 menit).", 'tgl' => null, 'jam' => ''];
    }

    if ($estTgl === $todayYmd) {
        $slotTs = strtotime($estTgl . ' ' . $hhmm . ':00');
        if ($slotTs !== false && $slotTs <= $nowTime) {
            return ['ok' => false, 'error' => 'Jam perkiraan pengiriman sudah lewat untuk hari ini. Silakan pilih jam atau tanggal berikutnya.', 'tgl' => null, 'jam' => ''];
        }
    }

    return ['ok' => true, 'error' => '', 'tgl' => $estTgl, 'jam' => $jamFinal];
}

function tanganiHasilEmailAdmin(array $mailRes, string &$sukses, string &$peringatan): void {
    if (!empty($mailRes['terkirim'])) {
        $sukses .= ' Notifikasi email terkirim ke pelanggan.';
    } elseif (($mailRes['metode'] ?? '') === 'skip') {
        $sukses .= ' (Pelanggan tidak memiliki alamat email aktif; notifikasi email dilewati).';
    } else {
        $peringatan = 'Perubahan berhasil disimpan, namun pengiriman email gagal: '
            . (string)($mailRes['pesan'] ?? 'Kesalahan SMTP.')
            . ' (Error telah dicatat di log).';
    }
}

function bangunRingkasEstimasi(?string $tgl, string $jam, string $manual = ''): ?string {
    $bagian = [];
    if ($tgl) $bagian[] = formatTanggal($tgl);
    if ($jam !== '') $bagian[] = $jam;
    if (!empty($bagian)) return implode(' · ', $bagian);
    return $manual !== '' ? $manual : null;
}

// ---- Proses Refund ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['proses_refund'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid.';
    } else {
        $refundId     = (int)$_POST['refund_id'];
        $refundMethod = $_POST['refund_method'] ?? 'transfer';
        $refundNotes  = trim($_POST['refund_notes'] ?? '');
        $refundStatus = $_POST['refund_status'] ?? 'berhasil';

        // Ambil data refund
        $sr = $db->prepare('SELECT r.*, p.pengguna_id, p.kode_pesanan FROM refund r JOIN pesanan p ON p.id = r.pesanan_id WHERE r.id = ?');
        $sr->execute([$refundId]);
        $refundData = $sr->fetch();

        if ($refundData) {
            $db->prepare('UPDATE refund SET refund_status=?, refund_method=?, refund_notes=?, refund_date=NOW(), updated_at=NOW() WHERE id=?')
               ->execute([$refundStatus, $refundMethod, $refundNotes, $refundId]);

            // Update status bayar pesanan ke refund
            if ($refundStatus === 'berhasil') {
                $db->prepare("UPDATE pesanan SET status_bayar='refund' WHERE id=?")
                   ->execute([$refundData['pesanan_id']]);

                // Kirim notifikasi ke customer (jika punya akun)
                if (!empty($refundData['pengguna_id'])) {
                    $judul = 'Refund Berhasil — ' . $refundData['kode_pesanan'];
                    $isi   = 'Dana sebesar ' . formatRupiah($refundData['refund_amount']) . ' untuk pesanan ' . $refundData['kode_pesanan'] . ' telah berhasil dikembalikan melalui ' . $refundMethod . '. Terima kasih atas pengertian Anda.';
                    $db->prepare('INSERT INTO notifikasi (pengguna_id, judul, isi, tipe, referensi, url) VALUES (?,?,?,?,?,?)')
                       ->execute([$refundData['pengguna_id'], $judul, $isi, 'refund', $refundData['kode_pesanan'], APP_URL . '/pesanan.php']);
                }
            }
            $sukses = 'Refund berhasil diproses.';
        }
    }
}

// ---- Update estimasi pengiriman / pengambilan ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_estimasi'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid. Silakan refresh halaman.';
    } elseif (!$estimasiKolomOk) {
        $error = 'Kolom estimasi belum tersedia. Jalankan migrasi database terlebih dahulu.';
    } else {
        $pesId      = (int)($_POST['pesanan_id'] ?? 0);
        $rawTgl     = trim((string)($_POST['estimasi_tanggal_kirim'] ?? ''));
        $rawJam     = trim((string)($_POST['estimasi_jam_kirim'] ?? ''));
        $estCatatan = trim((string)($_POST['catatan_estimasi'] ?? ''));
        $estManual  = trim((string)($_POST['estimasi_kirim'] ?? ''));

        $valEst = validasiEstimasiTanggalDanJam($rawTgl, $rawJam, true);

        if ($pesId < 1) {
            $error = 'Pesanan tidak valid.';
        } elseif (!$valEst['ok']) {
            $error = $valEst['error'];
        } else {
            $sOldEst = $db->prepare('SELECT * FROM pesanan WHERE id = ? LIMIT 1');
            $sOldEst->execute([$pesId]);
            $pesLamaEst = $sOldEst->fetch();
            if (!$pesLamaEst) {
                $error = 'Pesanan tidak ditemukan.';
            } else {
                $estTgl = $valEst['tgl'];
                $estJam = $valEst['jam'];
                $estimasiVal = bangunRingkasEstimasi($estTgl, $estJam, $estManual);

                $adaPerubahanEst = $estimasiDetailKolomOk
                    ? (
                        $estTgl !== (string)($pesLamaEst['estimasi_tanggal_kirim'] ?? '') ||
                        $estJam !== (string)($pesLamaEst['estimasi_jam_kirim'] ?? '') ||
                        $estCatatan !== (string)($pesLamaEst['catatan_estimasi'] ?? '')
                    )
                    : ((string)$estimasiVal !== (string)($pesLamaEst['estimasi_kirim'] ?? ''));

                if (!$adaPerubahanEst) {
                    $sukses = 'Tidak ada perubahan pada estimasi pengiriman (email tidak dikirim ulang).';
                } else {
                    if ($estimasiDetailKolomOk) {
                        $db->prepare(
                            'UPDATE pesanan SET estimasi_kirim = ?, estimasi_tanggal_kirim = ?, estimasi_jam_kirim = ?, catatan_estimasi = ? WHERE id = ?'
                        )->execute([
                            $estimasiVal,
                            $estTgl,
                            $estJam !== '' ? $estJam : null,
                            $estCatatan !== '' ? $estCatatan : null,
                            $pesId,
                        ]);
                    } else {
                        $db->prepare('UPDATE pesanan SET estimasi_kirim = ? WHERE id = ?')
                           ->execute([$estimasiVal, $pesId]);
                    }
                    $sukses = 'Estimasi pengiriman berhasil diperbarui.';
                    if ($estimasiVal !== null) {
                        $mailEst = kirimEmailKonfirmasiPesanan($db, $pesId, 'estimasi');
                        tanganiHasilEmailAdmin($mailEst, $sukses, $peringatan);
                    }
                }
            }
        }
    }
}

// ---- Update status pesanan (sekaligus opsional isi estimasi saat verifikasi bayar) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_status'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid. Silakan refresh halaman.';
    } else {
        $pesId        = (int)$_POST['pesanan_id'];
        $statusPes    = $_POST['status_pesanan'] ?? '';
        $statusBayar  = $_POST['status_bayar']   ?? '';
        $catatanBatal = trim($_POST['catatan_batal'] ?? '');

        $rawTgl     = trim((string)($_POST['estimasi_tanggal_kirim'] ?? ''));
        $rawJam     = trim((string)($_POST['estimasi_jam_kirim'] ?? ''));
        $estCatatan = trim((string)($_POST['catatan_estimasi'] ?? ''));

        $valEst = validasiEstimasiTanggalDanJam($rawTgl, $rawJam, false);
        $estTgl = $valEst['tgl'];
        $estJam = $valEst['jam'];
        if (!$valEst['ok']) {
            $error = $valEst['error'];
        }

        // Ambil data pesanan lama
        $sOld = $db->prepare('SELECT p.*, pg.nama AS akun_nama FROM pesanan p LEFT JOIN pengguna pg ON pg.id = p.pengguna_id WHERE p.id = ?');
        $sOld->execute([$pesId]);
        $pesLama = $sOld->fetch();

        if (!$pesLama) {
            $error = 'Pesanan tidak ditemukan.';
        } else {
            $bayarBerubah    = ($statusBayar !== (string)($pesLama['status_bayar'] ?? ''));
            $bayarJadiLunas  = ($statusBayar === 'lunas' && (string)($pesLama['status_bayar'] ?? '') !== 'lunas');
            $statusBerubah   = ($statusPes !== (string)($pesLama['status_pesanan'] ?? ''));
            $estimasiBaruDiisi = ($estimasiKolomOk && $estTgl !== null && $estJam !== '');
            $estimasiBerubah = ($estimasiBaruDiisi && (
                $estTgl !== (string)($pesLama['estimasi_tanggal_kirim'] ?? '') ||
                $estJam !== (string)($pesLama['estimasi_jam_kirim'] ?? '') ||
                $estCatatan !== (string)($pesLama['catatan_estimasi'] ?? '')
            ));
            $catatanBerubah  = ($estimasiKolomOk && $estimasiDetailKolomOk && $estCatatan !== (string)($pesLama['catatan_estimasi'] ?? ''));
            $catatanBatalBerubah = ($catatanBatal !== '' && $catatanBatal !== (string)($pesLama['catatan_batal'] ?? ''));

            if ($statusPes === 'selesai' && empty($pesLama['tanggal_selesai'])) {
                $statusPes = $pesLama['status_pesanan']; // rollback jika dipaksa admin
                $error = 'Status "Selesai" hanya bisa dikonfirmasi oleh customer.';
            } elseif (!$bayarBerubah && !$statusBerubah && !$estimasiBerubah && !$catatanBerubah && !$catatanBatalBerubah) {
                $sukses = 'Tidak ada perubahan data pesanan (email tidak dikirim ulang).';
            } else {
                $sets  = 'status_pesanan = ?, status_bayar = ?';
                $prms  = [$statusPes, $statusBayar, $pesId];

                if ($bayarJadiLunas) { $sets .= ', tanggal_bayar = NOW()'; }
                if ($statusPes === 'dikirim' && $pesLama['status_pesanan'] !== 'dikirim') { $sets .= ', tanggal_kirim = NOW()'; }

                if (!$error) {
                    if ($catatanBatal) { $sets .= ', catatan_batal = ?'; array_splice($prms, -1, 0, [$catatanBatal]); }

                    // Jika admin mengisi perkiraan tanggal & jam saat verifikasi/update status
                    if ($estimasiKolomOk && $estTgl !== null && $estJam !== '') {
                        $estRingkas = bangunRingkasEstimasi($estTgl, $estJam);
                        if ($estimasiDetailKolomOk) {
                            $sets .= ', estimasi_kirim = ?, estimasi_tanggal_kirim = ?, estimasi_jam_kirim = ?, catatan_estimasi = ?';
                            array_splice($prms, -1, 0, [
                                $estRingkas,
                                $estTgl,
                                $estJam,
                                $estCatatan !== '' ? $estCatatan : null,
                            ]);
                        } else {
                            $sets .= ', estimasi_kirim = ?';
                            array_splice($prms, -1, 0, [$estRingkas]);
                        }
                    } elseif ($estimasiKolomOk && $estimasiDetailKolomOk && $catatanBerubah) {
                        $sets .= ', catatan_estimasi = ?';
                        array_splice($prms, -1, 0, [$estCatatan !== '' ? $estCatatan : null]);
                    }

                    $db->prepare("UPDATE pesanan SET $sets WHERE id = ?")->execute($prms);

                    // Kirim notifikasi internal berdasarkan perubahan status
                    $notifMap = [
                        'diproses'   => ['Pesanan Sedang Diproses', 'Pesanan Anda sedang kami siapkan. Terima kasih!'],
                        'dikirim'    => ['Pesanan Sedang Dikirim 🚚', 'Pesanan Anda sudah dalam perjalanan menuju lokasi Anda. Segera diterima ya!'],
                        'dibatalkan' => ['Pesanan Dibatalkan', 'Pesanan Anda telah dibatalkan.' . ($catatanBatal ? ' Alasan: ' . $catatanBatal : '')],
                    ];

                    if (isset($notifMap[$statusPes]) && $pesLama['status_pesanan'] !== $statusPes && !empty($pesLama['pengguna_id'])) {
                        [$judul, $isi] = $notifMap[$statusPes];
                        $db->prepare('INSERT INTO notifikasi (pengguna_id, judul, isi, tipe, referensi, url) VALUES (?,?,?,?,?,?)')
                           ->execute([$pesLama['pengguna_id'], $judul, $isi, 'pesanan', $pesLama['kode_pesanan'], APP_URL . '/pesanan.php']);
                    }

                    // Jika dibatalkan, buat data refund otomatis jika statusnya sudah lunas
                    if ($statusPes === 'dibatalkan' && $pesLama['status_bayar'] === 'lunas' && $pesLama['status_pesanan'] !== 'dibatalkan') {
                        $cekRefund = $db->prepare('SELECT id FROM refund WHERE pesanan_id = ?');
                        $cekRefund->execute([$pesId]);
                        if (!$cekRefund->fetch()) {
                            $db->prepare('INSERT INTO refund (pesanan_id, pengguna_id, kode_pesanan, refund_amount, refund_status) VALUES (?,?,?,?,?)')
                               ->execute([$pesId, $pesLama['pengguna_id'] ?: null, $pesLama['kode_pesanan'], $pesLama['total'], 'menunggu']);

                            if (!empty($pesLama['pengguna_id'])) {
                                $db->prepare('INSERT INTO notifikasi (pengguna_id, judul, isi, tipe, referensi, url) VALUES (?,?,?,?,?,?)')
                                   ->execute([
                                       $pesLama['pengguna_id'],
                                       'Pengajuan Refund — ' . $pesLama['kode_pesanan'],
                                       'Pesanan Anda dibatalkan. Proses refund sebesar ' . formatRupiah($pesLama['total']) . ' sedang diajukan dan akan segera diproses oleh tim kami.',
                                       'refund',
                                       $pesLama['kode_pesanan'],
                                       APP_URL . '/pesanan.php'
                                   ]);
                            }
                        }
                    }

                    $sukses = 'Status pesanan berhasil diperbarui.';

                    // Kirim email hanya pada kejadian admin yang ditentukan (konfirmasi bayar, ubah estimasi, ubah status)
                    $mailStatus = null;
                    if ($bayarJadiLunas) {
                        $mailStatus = kirimEmailKonfirmasiPesanan($db, $pesId, 'lunas');
                    } elseif ($statusBerubah && in_array($statusPes, ['diproses', 'dikirim', 'selesai', 'dibatalkan'], true)) {
                        $mailStatus = kirimEmailKonfirmasiPesanan($db, $pesId, $statusPes, ['alasan' => $catatanBatal]);
                    } elseif ($estimasiBerubah) {
                        $mailStatus = kirimEmailKonfirmasiPesanan($db, $pesId, 'estimasi');
                    }

                    if ($mailStatus !== null) {
                        tanganiHasilEmailAdmin($mailStatus, $sukses, $peringatan);
                    }
                }
            }
        }
    }
}

// ---- Filter & Pencarian Utama ----
$filter = $_GET['filter'] ?? '';
$search = trim($_GET['q'] ?? '');
$cond   = 'WHERE 1';
$prms   = [];

if ($filter === 'transfer_pending') {
    $cond .= " AND p.status_bayar = 'pending' AND p.metode_bayar = 'transfer'";
} elseif ($filter === 'refund') {
    $cond .= " AND EXISTS (SELECT 1 FROM refund r WHERE r.pesanan_id = p.id AND r.refund_status = 'menunggu')";
} elseif ($filter) {
    $cond .= ' AND p.status_pesanan = ?'; $prms[] = $filter;
}
if ($search) {
    $cond .= ' AND (p.kode_pesanan LIKE ? OR p.nama_penerima LIKE ? OR pg.nama LIKE ?)';
    $like  = "%$search%"; $prms = array_merge($prms, [$like, $like, $like]);
}

$stmt = $db->prepare(
    "SELECT p.*, COALESCE(pg.nama, p.nama_penerima) AS pembeli, COALESCE(NULLIF(p.email_penerima, ''), pg.email, '-') AS email
     FROM pesanan p LEFT JOIN pengguna pg ON pg.id = p.pengguna_id
     $cond ORDER BY p.created_at DESC LIMIT 50"
);
$stmt->execute($prms);
$pesananList = $stmt->fetchAll();

$refundPending = (int)$db->query("SELECT COUNT(*) FROM refund WHERE refund_status='menunggu'")->fetchColumn();

// ---- Detail modal / Area invoice ----
$detailId = (int)($_GET['detail'] ?? 0);
$pesDetail = $dpItems = $refundDetail = null;
if ($detailId) {
    $s = $db->prepare("SELECT p.*, COALESCE(pg.nama, p.nama_penerima) AS pembeli, COALESCE(NULLIF(p.email_penerima, ''), pg.email, '-') AS email, COALESCE(pg.telepon, p.telepon_penerima) AS telepon FROM pesanan p LEFT JOIN pengguna pg ON pg.id = p.pengguna_id WHERE p.id = ?");
    $s->execute([$detailId]);
    $pesDetail = $s->fetch();
    if ($pesDetail) {
        $si = $db->prepare('SELECT * FROM detail_pesanan WHERE pesanan_id = ?');
        $si->execute([$detailId]);
        $dpItems = $si->fetchAll();

        $sr = $db->prepare('SELECT * FROM refund WHERE pesanan_id = ?');
        $sr->execute([$detailId]);
        $refundDetail = $sr->fetch();
    }
}

$showRefund = ($filter === 'refund');
$refundList = [];
if ($showRefund || isset($_GET['refunds'])) {
    $refundList = $db->query(
        "SELECT r.*, p.kode_pesanan, COALESCE(pg.nama, p.nama_penerima) AS pembeli, COALESCE(NULLIF(p.email_penerima, ''), pg.email, '-') AS email
         FROM refund r
         JOIN pesanan p ON p.id = r.pesanan_id
         LEFT JOIN pengguna pg ON pg.id = r.pengguna_id
         ORDER BY r.created_at DESC LIMIT 50"
    )->fetchAll();
}

// Function helper map status aktif (Identik dengan logic halaman user)
function getActiveStepAdmin(array $p): int {
    $status = $p['status_pesanan'] ?? 'menunggu';
    if ($status === 'selesai') return 4;
    if (!empty($p['received_at'])) return 4;
    $map = ['menunggu'=>0,'diproses'=>1,'dikirim'=>2];
    return $map[$status] ?? 0;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pesanan — Admin <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
    <style>
        /* ===== INVOICE PRINT STYLES ===== */
        @media print {
            .no-print, .admin-sidebar, nav, .admin-content > .d-flex:first-child, .card, .mb-3.row { display:none!important; }
            .admin-content { margin-left:0!important; padding:0!important; }
            #invoice-area { box-shadow:none!important; border:none!important; margin-bottom:0!important; }
            .invoice-header { background:#1a1a2e!important; -webkit-print-color-adjust:exact; }
        }

        /* ===== INVOICE STYLES ===== */
        .invoice-wrapper {
            background:#fff;
            border-radius:12px;
            box-shadow:0 4px 24px rgba(0,0,0,.06);
            overflow:hidden;
            border:1px solid #e2e8f0;
        }
        .invoice-header {
            background:linear-gradient(135deg,#1a1a2e 0%,#16213e 60%,#0f3460 100%);
            color:#fff;
            padding:32px 36px 24px;
        }
        .invoice-header .inv-number { font-size:1.4rem; font-weight:800; letter-spacing:.5px; }
        .invoice-header .inv-date   { opacity:.75; font-size:.875rem; }
        .invoice-logo { font-size:1.6rem; font-weight:800; }
        .invoice-logo span { color:#f59e0b; }

        .invoice-body { padding:28px 36px; }

        .inv-section-label {
            font-size:.7rem;
            font-weight:700;
            letter-spacing:1.2px;
            text-transform:uppercase;
            color:#94a3b8;
            margin-bottom:4px;
        }
        .inv-val { font-weight:600; color:#1e293b; }

        .inv-table thead th {
            background:#f8fafc;
            font-size:.78rem;
            font-weight:700;
            text-transform:uppercase;
            letter-spacing:.8px;
            color:#64748b;
            border:none;
            padding:10px 14px;
        }
        .inv-table tbody td { padding:12px 14px; border-bottom:1px solid #f1f5f9; vertical-align:middle; }
        .inv-table tbody tr:last-child td { border-bottom:none; }

        .inv-total-row { background:#fef9f0; }
        .inv-grand-total { font-size:1.15rem; font-weight:800; color:#f59e0b; }

        .status-badge-inv {
            display:inline-flex; align-items:center; gap:6px;
            padding:6px 14px; border-radius:50px; font-size:.8rem; font-weight:700;
        }

        /* ===== TRACKING STEPPER IDENTIK HALAMAN USER ===== */
        .track-stepper-user {
            display: flex;
            align-items: flex-start;
            position: relative;
            padding: 8px 0 4px;
        }
        .track-user-step {
            flex: 1;
            min-width: 60px;
            display: flex;
            flex-direction: column;
            align-items: center;
            position: relative;
            z-index: 1;
        }
        .track-connector {
            position: absolute;
            top: 17px;
            left: calc(50% + 17px);
            width: calc(100% - 34px);
            height: 3px;
            background: #e2e8f0;
            z-index: 0;
        }
        .track-connector.done    { background: #22c55e; }
        .track-connector.partial { background: linear-gradient(to right, #3b82f6, #e2e8f0); }

        .track-user-dot {
            width: 36px; height: 36px;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: .85rem;
            border: 3px solid #e2e8f0;
            background: #f8fafc;
            color: #94a3b8;
            transition: all .35s;
            z-index: 1;
        }
        .track-user-step.done   .track-user-dot { border-color:#22c55e; background:#22c55e; color:#fff; }
        .track-user-step.active .track-user-dot { border-color:#3b82f6; background:#3b82f6; color:#fff; box-shadow:0 0 0 4px rgba(59,130,246,.2); }

        .track-user-label {
            font-size: .68rem;
            text-align: center;
            margin-top: 5px;
            font-weight: 600;
            color: #cbd5e1;
            line-height: 1.2;
        }
        .track-user-step.done   .track-user-label { color: #22c55e; }
        .track-user-step.active .track-user-label { color: #3b82f6; }

        .track-user-date {
            font-size: .62rem;
            color: #94a3b8;
            text-align: center;
            margin-top: 2px;
        }

        .refund-badge-menunggu { background:#fef9c3; color:#a16207; }
        .refund-badge-diproses { background:#dbeafe; color:#1d4ed8; }
        .refund-badge-berhasil { background:#dcfce7; color:#15803d; }
        .refund-badge-ditolak  { background:#fee2e2; color:#b91c1c; }
    </style>
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<div class="admin-content">

    <div class="d-flex justify-content-between align-items-center mb-4 no-print">
        <h4 class="fw-800 mb-0"><i class="fas fa-shopping-bag me-2 text-warning"></i>Pesanan Pemesanan</h4>
        <?php if ($refundPending > 0): ?>
            <a href="pesanan.php?filter=refund" class="btn btn-danger btn-sm fw-600">
                <i class="fas fa-undo me-1"></i><?= $refundPending ?> Refund Menunggu
            </a>
        <?php endif ?>
    </div>

    <?php if ($sukses): ?><div class="alert alert-success alert-dismissible fade show no-print"><i class="fas fa-check-circle me-2"></i><?= bersihkan($sukses) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif ?>
    <?php if ($peringatan): ?><div class="alert alert-warning alert-dismissible fade show no-print"><i class="fas fa-exclamation-triangle me-2"></i><?= bersihkan($peringatan) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif ?>
    <?php if ($error):  ?><div class="alert alert-danger alert-dismissible fade show no-print"><i class="fas fa-exclamation-circle me-2"></i><?= bersihkan($error) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif ?>

    <?php if ($pesDetail && $dpItems !== null): ?>
    <div id="invoice-area" class="invoice-wrapper mb-4">
        <div class="invoice-header">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-3">
                <div>
                    <div class="invoice-logo">TB. <span>Agung Jaya</span></div>
                    <div class="mt-1" style="opacity:.7;font-size:.82rem;"><?= TOKO_ALAMAT ?></div>
                </div>
                <div class="text-end">
                    <div class="inv-number"><?= bersihkan($pesDetail['kode_pesanan']) ?></div>
                    <div class="inv-date"><i class="fas fa-calendar-alt me-1"></i><?= formatTanggal($pesDetail['created_at'], true) ?></div>
                    <div class="mt-2">
                        <?php
                        $stMap = [
                            'menunggu'   => ['⏳','#f59e0b','#fef9f0'],
                            'diproses'   => ['⚙️','#3b82f6','#eff6ff'],
                            'dikirim'    => ['🚚','#6366f1','#eef2ff'],
                            'selesai'    => ['✅','#22c55e','#f0fdf4'],
                            'dibatalkan' => ['❌','#ef4444','#fef2f2'],
                        ];
                        [$icon,$color,$bg] = $stMap[$pesDetail['status_pesanan']] ?? ['•','#64748b','#f1f5f9'];
                        ?>
                        <span class="status-badge-inv" style="background:<?= $bg ?>;color:<?= $color ?>">
                            <?= $icon ?> <?= ucfirst($pesDetail['status_pesanan']) ?>
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <div class="invoice-body">
            <div class="row g-4 mb-4">
                <div class="col-md-4">
                    <div class="inv-section-label">Customer</div>
                    <div class="inv-val"><?= bersihkan($pesDetail['pembeli']) ?></div>
                    <div class="text-muted small"><?= bersihkan($pesDetail['email']) ?></div>
                    <div class="text-muted small"><?= bersihkan($pesDetail['telepon']) ?></div>
                </div>
                <div class="col-md-4">
                    <div class="inv-section-label">Pengiriman / Pengambilan</div>
                    <div class="inv-val"><?= bersihkan($pesDetail['nama_penerima']) ?></div>
                    <div class="text-muted small"><?= bersihkan($pesDetail['telepon_penerima']) ?></div>
                    <div class="text-muted small"><?= bersihkan($pesDetail['alamat_pengiriman']) ?></div>
                    <div class="text-muted small"><?= bersihkan($pesDetail['kota_pengiriman']) ?><?= $pesDetail['provinsi_pengiriman'] ? ', '.$pesDetail['provinsi_pengiriman'] : '' ?></div>
                    <div class="text-primary small mt-1">
                        <i class="fas fa-clock me-1"></i>Estimasi:
                        <?php
                        $estTglDet = $pesDetail['estimasi_tanggal_kirim'] ?? null;
                        $estJamDet = trim((string)($pesDetail['estimasi_jam_kirim'] ?? ''));
                        $estRingkasDet = trim((string)($pesDetail['estimasi_kirim'] ?? ''));
                        $estLabelDet = bangunRingkasEstimasi($estTglDet, $estJamDet, $estRingkasDet);
                        ?>
                        <?= $estLabelDet ? bersihkan($estLabelDet) : 'Belum ditentukan admin' ?>
                    </div>
                    <?php if (!empty($pesDetail['catatan_estimasi'])): ?>
                        <div class="text-muted small">Catatan Estimasi: <?= bersihkan($pesDetail['catatan_estimasi']) ?></div>
                    <?php endif ?>
                </div>
                <div class="col-md-4">
                    <div class="inv-section-label">Pembayaran</div>
                    <div class="inv-val"><?= $pesDetail['metode_bayar'] === 'midtrans' ? 'Midtrans (Online)' : 'Transfer Bank' ?></div>
                    <?php if ($pesDetail['metode_bayar'] === 'transfer' && !empty($pesDetail['bank_tujuan'])): ?>
                        <div class="text-muted small mt-1">
                            Tujuan: <strong><?= bersihkan($pesDetail['bank_tujuan']) ?></strong> · <span class="font-monospace"><?= bersihkan($pesDetail['rekening_tujuan'] ?? '') ?></span>
                            <?php if (!empty($pesDetail['atas_nama_tujuan'])): ?><br>a.n. <?= bersihkan($pesDetail['atas_nama_tujuan']) ?><?php endif ?>
                        </div>
                    <?php endif ?>
                    <div class="mt-1"><?= badgeStatusBayar($pesDetail['status_bayar']) ?></div>
                    <?php if ($pesDetail['tanggal_bayar']): ?>
                        <div class="text-muted small mt-1">Bayar: <?= formatTanggal($pesDetail['tanggal_bayar'], true) ?></div>
                    <?php endif ?>
                </div>
            </div>

            <?php
            $trackSteps = [
                ['icon'=>'file-alt',     'label'=>'Pesanan Dibuat'],
                ['icon'=>'cog',          'label'=>'Diproses'],
                ['icon'=>'truck',        'label'=>'Dikirim'],
                ['icon'=>'box-open',     'label'=>'Diterima Customer'],
                ['icon'=>'check-circle', 'label'=>'Selesai'],
            ];
            
            $activeStep = getActiveStepAdmin($pesDetail);
            $isBatal    = $pesDetail['status_pesanan'] === 'dibatalkan';
            $isSelesai  = $pesDetail['status_pesanan'] === 'selesai';
            ?>
            <div class="bg-light rounded-3 p-3 mb-4">
                <div class="fw-700 mb-2 small text-uppercase" style="letter-spacing:.8px;color:#64748b"><i class="fas fa-map-marker-alt me-2 text-warning"></i>Tracking Progress</div>
                <?php if (!$isBatal): ?>
                    <div class="track-stepper-user">
                        <?php foreach ($trackSteps as $i => $ts): ?>
                            <?php
                            $stepDone   = ($i < $activeStep);
                            $stepActive = ($i === $activeStep);
                            $stepCls    = $stepDone ? 'done' : ($stepActive ? 'active' : '');
                            
                            if ($i === 3) {
                                if (!empty($pesDetail['received_at'])) { $stepDone = true; $stepCls = 'done'; }
                                elseif ($isSelesai && empty($pesDetail['received_at'])) { $stepDone = true; $stepCls = 'done'; }
                            }
                            if ($i === 4 && $isSelesai) { $stepDone = true; $stepCls = 'done'; }
                            ?>
                            <div class="track-user-step <?= $stepCls ?>">
                                <?php if ($i < count($trackSteps)-1): ?>
                                    <div class="track-connector <?= $stepDone ? 'done' : ($stepActive ? 'partial' : '') ?>"></div>
                                <?php endif ?>
                                <div class="track-user-dot">
                                    <i class="fas fa-<?= $stepDone || $stepActive ? $ts['icon'] : 'circle' ?>"></i>
                                </div>
                                <div class="track-user-label"><?= $ts['label'] ?></div>
                                <?php
                                $tgl = null;
                                if ($i===0 && $pesDetail['created_at'])     $tgl = $pesDetail['created_at'];
                                if ($i===2 && !empty($pesDetail['tanggal_kirim'])) $tgl = $pesDetail['tanggal_kirim'];
                                if ($i===3 && !empty($pesDetail['received_at']))   $tgl = $pesDetail['received_at'];
                                if ($i===4 && !empty($pesDetail['completed_at']))  $tgl = $pesDetail['completed_at'];
                                if ($tgl): ?>
                                    <div class="track-user-date"><?= date('d/m H:i', strtotime($tgl)) ?></div>
                                <?php endif ?>
                            </div>
                        <?php endforeach ?>
                    </div>
                <?php else: ?>
                    <div class="alert alert-danger py-2 mb-0 small">
                        <i class="fas fa-ban me-2"></i>Pesanan dibatalkan.
                        <?php if (!empty($pesDetail['catatan_batal'])): ?>
                            Alasan: <?= bersihkan($pesDetail['catatan_batal']) ?>
                        <?php endif ?>
                    </div>
                <?php endif ?>
            </div>

            <table class="table inv-table mb-3">
                <thead>
                    <tr>
                        <th>Produk</th>
                        <th class="text-end">Harga Satuan</th>
                        <th class="text-center">Qty</th>
                        <th class="text-end">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($dpItems as $di): ?>
                        <tr>
                            <td class="fw-600"><?= bersihkan($di['nama_produk']) ?></td>
                            <td class="text-end text-muted"><?= formatRupiah($di['harga']) ?></td>
                            <td class="text-center"><span class="badge bg-light text-dark border"><?= $di['jumlah'] ?></span></td>
                            <td class="text-end fw-700"><?= formatRupiah($di['subtotal']) ?></td>
                        </tr>
                    <?php endforeach ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="3" class="text-end text-muted">Subtotal Produk</td>
                        <td class="text-end fw-600"><?= formatRupiah($pesDetail['subtotal']) ?></td>
                    </tr>
                    <tr>
                        <td colspan="3" class="text-end text-muted">Ongkos Kirim</td>
                        <td class="text-end fw-600"><?= formatRupiah($pesDetail['ongkos_kirim']) ?></td>
                    </tr>
                    <tr class="inv-total-row">
                        <td colspan="3" class="text-end fw-800 fs-6">Total Pembayaran</td>
                        <td class="text-end inv-grand-total"><?= formatRupiah($pesDetail['total']) ?></td>
                    </tr>
                </tfoot>
            </table>

            <?php if ($pesDetail['bukti_transfer']): ?>
                <div class="mb-4 no-print">
                    <div class="inv-section-label mb-2">Bukti Pembayaran Bank</div>
                    <a href="<?= urlGambar($pesDetail['bukti_transfer']) ?>" target="_blank">
                        <img src="<?= urlGambar($pesDetail['bukti_transfer']) ?>" style="max-height:220px;border-radius:8px;border:1px solid #e2e8f0;box-shadow:0 2px 8px rgba(0,0,0,.05)">
                    </a>
                </div>
            <?php endif ?>

            <?php if ($refundDetail): ?>
                <div class="border rounded-3 p-3 mb-4" style="border-color:#fbbf24!important;background:#fef9f0">
                    <div class="fw-700 mb-2 text-warning"><i class="fas fa-undo-alt me-2"></i>Informasi Refund Sistem</div>
                    <div class="row g-2 small mb-3">
                        <div class="col-6 col-md-3">
                            <span class="text-muted">Nominal:</span> <span class="fw-700 text-warning"><?= formatRupiah($refundDetail['refund_amount']) ?></span>
                        </div>
                        <div class="col-6 col-md-3">
                            <span class="text-muted">Metode:</span> <span class="fw-600"><?= ucfirst($refundDetail['refund_method'] ?? '-') ?></span>
                        </div>
                        <div class="col-6 col-md-3">
                            <span class="text-muted">Tanggal:</span> <span class="fw-600"><?= $refundDetail['refund_date'] ? formatTanggal($refundDetail['refund_date']) : '-' ?></span>
                        </div>
                        <div class="col-6 col-md-3">
                            <span class="badge <?= 'refund-badge-'.$refundDetail['refund_status'] ?>"><?= ucfirst($refundDetail['refund_status']) ?></span>
                        </div>
                    </div>
                    <?php if (in_array($refundDetail['refund_status'], ['menunggu','diproses'])): ?>
                        <form method="POST" class="row g-2 align-items-end no-print border-top pt-2">
                            <input type="hidden" name="proses_refund" value="1"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="refund_id" value="<?= $refundDetail['id'] ?>">
                            <div class="col-md-3">
                                <label class="form-label small fw-600 mb-1">Metode Refund</label>
                                <select name="refund_method" class="form-select form-select-sm">
                                    <option value="transfer">Transfer Bank</option><option value="tunai">Tunai</option><option value="midtrans">Midtrans</option>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-600 mb-1">Status Refund</label>
                                <select name="refund_status" class="form-select form-select-sm">
                                    <option value="diproses">Diproses</option><option value="berhasil">Berhasil ✅</option><option value="ditolak">Ditolak ❌</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-600 mb-1">Catatan Admin</label>
                                <input type="text" name="refund_notes" class="form-control form-control-sm" placeholder="Ref no / notes...">
                            </div>
                            <div class="col-md-2">
                                <button type="submit" class="btn btn-warning btn-sm w-100 fw-700">Update Refund</button>
                            </div>
                        </form>
                    <?php endif ?>
                </div>
            <?php endif ?>

            <div class="d-flex justify-content-between align-items-center mb-4 no-print">
                <div class="d-flex gap-2">
                    <button class="btn btn-dark btn-sm fw-600 px-3" onclick="window.print()"><i class="fas fa-print me-1"></i>Cetak Invoice</button>
                    <a href="pesanan.php" class="btn btn-outline-secondary btn-sm"><i class="fas fa-arrow-left me-1"></i>Tutup Invoice</a>
                </div>
            </div>

            <?php if ($estimasiKolomOk):
                $todayYmd = date('Y-m-d');
                $prefillTgl = (string)($pesDetail['estimasi_tanggal_kirim'] ?? '');
                $prefillJam = (string)($pesDetail['estimasi_jam_kirim'] ?? '');
                $cekPrefill = ($prefillTgl !== '' && $prefillJam !== '')
                    ? validasiEstimasiTanggalDanJam($prefillTgl, $prefillJam, true)
                    : ['ok' => false, 'tgl' => '', 'jam' => ''];
                $initEstTgl = $cekPrefill['ok'] ? $cekPrefill['tgl'] : $todayYmd;
                $initEstJam = $cekPrefill['ok'] ? $cekPrefill['jam'] : '';
                $initVerifTgl = $cekPrefill['ok'] ? $cekPrefill['tgl'] : '';
                $initVerifJam = $cekPrefill['ok'] ? $cekPrefill['jam'] : '';
            ?>
                <form method="POST" class="bg-light rounded-3 p-3 mb-3 no-print border" id="formEstimasiAdmin">
                    <input type="hidden" name="update_estimasi" value="1">
                    <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                    <input type="hidden" name="pesanan_id" value="<?= $pesDetail['id'] ?>">
                    <div class="fw-700 small mb-2 text-dark">
                        <i class="fas fa-clock me-1 text-warning"></i>Atur / Ubah Estimasi Pengiriman
                    </div>
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label small fw-600 mb-1" for="estTglEdit">Perkiraan Tanggal Kirim</label>
                            <input type="date" name="estimasi_tanggal_kirim" id="estTglEdit" class="form-control form-control-sm js-est-date"
                                   min="<?= $todayYmd ?>" required
                                   value="<?= bersihkan($initEstTgl) ?>"
                                   data-target-select="estJamEdit">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-600 mb-1" for="estJamEdit">Perkiraan Jam Kirim</label>
                            <select name="estimasi_jam_kirim" id="estJamEdit" class="form-select form-select-sm js-est-time"
                                    required data-initial="<?= bersihkan($initEstJam) ?>">
                                <option value="">-- Pilih Jam Kirim --</option>
                            </select>
                            <div class="form-text small js-est-hint" id="estJamEditHint">Jam buka: 07.00–16.30 (Jumat 07.00–11.30).</div>
                        </div>
                        <div class="col-md-4 d-flex align-items-end">
                            <button type="submit" class="btn btn-warning btn-sm fw-700 w-100">
                                <i class="fas fa-save me-1"></i>Simpan / Ubah Estimasi
                            </button>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-600 mb-1" for="estCatEdit">Catatan Estimasi (Opsional)</label>
                            <textarea name="catatan_estimasi" id="estCatEdit" class="form-control form-control-sm" rows="2"
                                      placeholder="Contoh: Diantar armada truk engkel, mohon siapkan area bongkar..."><?= bersihkan($pesDetail['catatan_estimasi'] ?? '') ?></textarea>
                        </div>
                    </div>
                    <div class="form-text">Estimasi tanggal, jam, dan catatan ini tampil di halaman pelanggan dan dapat diubah kapan saja.</div>
                </form>
            <?php else:
                $todayYmd = date('Y-m-d');
                $initVerifTgl = '';
                $initVerifJam = '';
            endif ?>

            <div class="bg-light rounded-3 p-3 no-print border">
                <div class="fw-700 mb-3 small text-muted text-uppercase" style="letter-spacing:.8px;"><i class="fas fa-edit me-2 text-warning"></i>Verifikasi Pembayaran &amp; Status Pesanan</div>
                <form method="POST" class="row g-3 align-items-end">
                    <input type="hidden" name="update_status" value="1"><input type="hidden" name="csrf_token" value="<?= $csrf ?>"><input type="hidden" name="pesanan_id" value="<?= $pesDetail['id'] ?>">
                    <div class="col-md-4">
                        <label class="form-label fw-600 small">Status Pembayaran</label>
                        <select name="status_bayar" class="form-select form-select-sm">
                            <option value="pending" <?= $pesDetail['status_bayar']==='pending'?'selected':'' ?>>Pending</option>
                            <option value="lunas"   <?= $pesDetail['status_bayar']==='lunas'?'selected':'' ?>>Lunas (Terverifikasi)</option>
                            <option value="gagal"   <?= $pesDetail['status_bayar']==='gagal'?'selected':'' ?>>Gagal</option>
                            <option value="refund"  <?= $pesDetail['status_bayar']==='refund'?'selected':'' ?>>Refund</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-600 small">Status Alur Logistik</label>
                        <select name="status_pesanan" class="form-select form-select-sm" id="selectStatusPes">
                            <option value="menunggu"   <?= $pesDetail['status_pesanan']==='menunggu'?'selected':'' ?>>Menunggu</option>
                            <option value="diproses"   <?= $pesDetail['status_pesanan']==='diproses'?'selected':'' ?>>Diproses</option>
                            <option value="dikirim"    <?= $pesDetail['status_pesanan']==='dikirim'?'selected':'' ?>>Dikirim 🚚</option>
                            <option value="dibatalkan" <?= $pesDetail['status_pesanan']==='dibatalkan'?'selected':'' ?>>Dibatalkan</option>
                            <?php if ($pesDetail['status_pesanan']==='selesai'): ?><option value="selesai" selected>Selesai ✅</option><?php endif ?>
                        </select>
                    </div>
                    <div class="col-md-4" id="catatanBatalBox" style="display:none">
                        <label class="form-label fw-600 small text-danger">Alasan Pembatalan</label>
                        <input type="text" name="catatan_batal" class="form-control form-control-sm" placeholder="Contoh: Stok bahan material kosong">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-600 small" for="estTglVerif">Perkiraan Tgl Kirim (Saat Verifikasi)</label>
                        <input type="date" name="estimasi_tanggal_kirim" id="estTglVerif" class="form-control form-control-sm js-est-date"
                               min="<?= $todayYmd ?>"
                               value="<?= bersihkan($initVerifTgl) ?>"
                               data-target-select="estJamVerif">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-600 small" for="estJamVerif">Perkiraan Jam Kirim</label>
                        <select name="estimasi_jam_kirim" id="estJamVerif" class="form-select form-select-sm js-est-time"
                                data-initial="<?= bersihkan($initVerifJam) ?>">
                            <option value="">-- Pilih Jam Kirim --</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-600 small">Catatan Pengiriman (Opsional)</label>
                        <input type="text" name="catatan_estimasi" class="form-control form-control-sm"
                               value="<?= bersihkan($pesDetail['catatan_estimasi'] ?? '') ?>" placeholder="Opsional...">
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-warning fw-700 btn-sm w-100"><i class="fas fa-save me-1"></i>Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm no-print">
        <div class="card-body p-4">
            
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
                <div class="d-flex gap-2 flex-wrap">
                    <a href="pesanan.php" class="btn btn-sm <?= !$filter?'btn-warning':'btn-outline-secondary' ?>">Semua</a>
                    <a href="pesanan.php?filter=menunggu" class="btn btn-sm <?= $filter==='menunggu'?'btn-warning':'btn-outline-secondary' ?>">Menunggu</a>
                    <a href="pesanan.php?filter=diproses" class="btn btn-sm <?= $filter==='diproses'?'btn-warning':'btn-outline-secondary' ?>">Diproses</a>
                    <a href="pesanan.php?filter=dikirim" class="btn btn-sm <?= $filter==='dikirim'?'btn-warning':'btn-outline-secondary' ?>">Dikirim</a>
                    <a href="pesanan.php?filter=selesai" class="btn btn-sm <?= $filter==='selesai'?'btn-warning':'btn-outline-secondary' ?>">Selesai</a>
                    <a href="pesanan.php?filter=dibatalkan" class="btn btn-sm <?= $filter==='dibatalkan'?'btn-warning':'btn-outline-secondary' ?>">Dibatalkan</a>
                    <a href="pesanan.php?filter=transfer_pending" class="btn btn-sm <?= $filter==='transfer_pending'?'btn-outline-danger':'btn-outline-secondary' ?>">Transfer Pending</a>
                </div>
                
                <form method="GET" class="d-flex gap-2" style="max-width:300px;">
                    <?php if($filter): ?><input type="hidden" name="filter" value="<?= $filter ?>"><?php endif; ?>
                    <input type="text" name="q" class="form-control form-control-sm" placeholder="Kode pesanan / nama..." value="<?= bersihkan($search) ?>">
                    <button type="submit" class="btn btn-warning btn-sm px-3"><i class="fas fa-search"></i></button>
                </form>
            </div>

            <?php if ($showRefund): ?>
                <h5 class="fw-700 mb-3 text-danger"><i class="fas fa-undo me-2"></i>Daftar Antrean Pengembalian Dana (Refund)</h5>
                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Kode</th><th>Customer</th><th>Nominal</th><th>Status</th><th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($refundList as $r): ?>
                                <tr>
                                    <td class="fw-700"><?= $r['kode_pesanan'] ?></td>
                                    <td><?= bersihkan($r['pembeli']) ?><br><small class="text-muted"><?= $r['email'] ?></small></td>
                                    <td class="fw-600 text-danger"><?= formatRupiah($r['refund_amount']) ?></td>
                                    <td><span class="badge <?= 'refund-badge-'.$r['refund_status'] ?>"><?= $r['refund_status'] ?></span></td>
                                    <td><a href="pesanan.php?detail=<?= $r['pesanan_id'] ?>" class="btn btn-sm btn-light border fw-600">Proses</a></td>
                                </tr>
                            <?php endforeach; if(empty($refundList)): ?>
                                <tr><td colspan="5" class="text-center py-4 text-muted">Tidak ada antrean refund aktif.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>

                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Kode Pesanan</th>
                                <th>Tanggal</th>
                                <th>Customer</th>
                                <th>Total Biaya</th>
                                <th>Pembayaran</th>
                                <th>Status Alur</th>
                                <th class="text-center">Tindakan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($pesananList as $p): ?>
                                <tr class="<?= $detailId === (int)$p['id'] ? 'table-warning' : '' ?>">
                                    <td class="fw-700 text-dark"><?= $p['kode_pesanan'] ?></td>
                                    <td class="small text-muted"><?= date('d M Y H:i', strtotime($p['created_at'])) ?></td>
                                    <td>
                                        <div class="fw-600">
                                            <?= bersihkan($p['pembeli']) ?>
                                            <?php if (!empty($p['is_guest']) || empty($p['pengguna_id'])): ?>
                                                <span class="badge bg-secondary ms-1" style="font-size:10px">Tamu</span>
                                            <?php endif ?>
                                        </div>
                                        <div class="small text-muted" style="font-size:.75rem"><?= bersihkan($p['telepon_penerima'] ?? $p['email']) ?></div>
                                    </td>
                                    <td class="fw-700 text-warning"><?= formatRupiah($p['total']) ?></td>
                                    <td>
                                        <?= badgeStatusBayar($p['status_bayar']) ?>
                                        <div class="small text-muted mt-1" style="font-size:.7rem">
                                            <?= strtoupper($p['metode_bayar']) ?><?= ($p['metode_bayar'] === 'transfer' && !empty($p['bank_tujuan'])) ? ' · ' . bersihkan($p['bank_tujuan']) : '' ?>
                                        </div>
                                    </td>
                                    <td><?= badgeStatusPesanan($p['status_pesanan']) ?></td>
                                    <td class="text-center">
                                        <a href="pesanan.php?detail=<?= $p['id'] ?><?= $filter ? '&filter='.$filter : '' ?><?= $search ? '&q='.$search : '' ?>#invoice-area" class="btn btn-warning btn-sm fw-600 px-3">
                                            <i class="fas fa-folder-open me-1"></i>Buka Detail
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; if (empty($pesananList)): ?>
                                <tr><td colspan="7" class="text-center py-5 text-muted"><i class="fas fa-box-open fa-2x mb-2 d-block"></i>Data transaksi pesanan tidak ditemukan.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Trigger visibility untuk box alasan pembatalan order
const selectStatusPes = document.getElementById('selectStatusPes');
const catatanBatalBox = document.getElementById('catatanBatalBox');
if(selectStatusPes && catatanBatalBox) {
    function toggleBatalBox(){
        if (selectStatusPes.value === 'dibatalkan') {
            catatanBatalBox.style.display = 'block';
        } else {
            catatanBatalBox.style.display = 'none';
        }
    }
    selectStatusPes.addEventListener('change', toggleBatalBox);
    toggleBatalBox(); // jalankan onload check
}

// Dinamis slot perkiraan jam kirim (30 menit sesuai jam buka toko & tidak boleh waktu lampau)
(function() {
    const SERVER_TODAY = <?= json_encode(date('Y-m-d')) ?>;

    function getCurrentHmMinutes() {
        const now = new Date();
        // Konversi ke WIB (UTC+7) secara eksplisit agar konsisten dengan timezone server Asia/Jakarta
        const utcMs = now.getTime() + (now.getTimezoneOffset() * 60000);
        const wib = new Date(utcMs + (7 * 3600000));
        return {
            ymd: wib.getFullYear() + '-' + String(wib.getMonth() + 1).padStart(2, '0') + '-' + String(wib.getDate()).padStart(2, '0'),
            mins: (wib.getHours() * 60) + wib.getMinutes()
        };
    }

    function buildSlotsForDate(ymd) {
        if (!ymd || !/^\d{4}-\d{2}-\d{2}$/.test(ymd)) return { slots: [], isFriday: false, noSlotsToday: false };
        const parts = ymd.split('-').map(Number);
        const d = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2]));
        const isFriday = (d.getUTCDay() === 5);
        const endMin = isFriday ? (11 * 60 + 30) : (16 * 60 + 30);

        const nowWib = getCurrentHmMinutes();
        const isToday = (ymd === nowWib.ymd || ymd === SERVER_TODAY);

        const slots = [];
        for (let m = 7 * 60; m <= endMin; m += 30) {
            if (isToday && m <= nowWib.mins) continue;
            const hh = String(Math.floor(m / 60)).padStart(2, '0');
            const mm = String(m % 60).padStart(2, '0');
            slots.push({
                value: `${hh}:${mm} WIB`,
                label: `${hh}.${mm} WIB`
            });
        }
        return { slots, isFriday, noSlotsToday: (isToday && slots.length === 0) };
    }

    function syncTimeSelect(dateInput) {
        const targetId = dateInput.getAttribute('data-target-select');
        const sel = targetId ? document.getElementById(targetId) : null;
        if (!sel) return;

        const hint = document.getElementById(targetId + 'Hint');
        const ymd = dateInput.value.trim();
        const prevVal = sel.value || sel.getAttribute('data-initial') || '';
        sel.removeAttribute('data-initial');

        sel.innerHTML = '';
        if (!ymd) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = '-- Pilih Tanggal Dahulu --';
            sel.appendChild(opt);
            sel.required = false;
            if (hint) hint.textContent = 'Pilih tanggal terlebih dahulu untuk melihat slot jam.';
            return;
        }

        const res = buildSlotsForDate(ymd);
        if (sel.id === 'estJamEdit' || dateInput.hasAttribute('required')) {
            sel.required = true;
        } else {
            sel.required = true; // Bila tanggal diisi di form verifikasi, jam wajib dipilih
        }

        if (res.noSlotsToday) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = 'Jam operasional hari ini sudah selesai — pilih besok';
            sel.appendChild(opt);
            if (hint) hint.textContent = res.isFriday
                ? 'Khusus Jumat layanan buka 07.00–11.30 WIB. Pilih tanggal besok atau berikutnya.'
                : 'Layanan hari ini tutup pukul 16.30 WIB. Pilih tanggal besok atau berikutnya.';
            return;
        }

        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = '-- Pilih Jam Kirim --';
        sel.appendChild(placeholder);

        let matched = false;
        res.slots.forEach(s => {
            const opt = document.createElement('option');
            opt.value = s.value;
            opt.textContent = s.label;
            if (prevVal && (prevVal === s.value || prevVal.replace('.', ':') === s.value)) {
                opt.selected = true;
                matched = true;
            }
            sel.appendChild(opt);
        });
        if (!matched) sel.value = '';

        if (hint) {
            hint.textContent = res.isFriday
                ? 'Jadwal hari Jumat: 07.00 – 11.30 WIB (per 30 menit).'
                : 'Jadwal hari biasa: 07.00 – 16.30 WIB (per 30 menit).';
        }
    }

    document.querySelectorAll('.js-est-date').forEach(dateInput => {
        syncTimeSelect(dateInput);
        dateInput.addEventListener('change', () => syncTimeSelect(dateInput));
        dateInput.addEventListener('input', () => syncTimeSelect(dateInput));
    });
})();
</script>
</body>
</html>