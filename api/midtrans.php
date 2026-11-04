<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

// Midtrans mengirim JSON ke URL ini
$rawBody = file_get_contents('php://input');
$notif   = json_decode($rawBody, true);

if (!$notif) {
    http_response_code(400);
    echo 'Invalid payload';
    exit;
}

// ---- Verifikasi signature key ----
// Signature = SHA512(order_id + status_code + gross_amount + server_key)
$signatureExpected = hash('sha512',
    $notif['order_id']      .
    $notif['status_code']   .
    $notif['gross_amount']  .
    MIDTRANS_SERVER_KEY
);

if ($signatureExpected !== ($notif['signature_key'] ?? '')) {
    http_response_code(403);
    error_log('Midtrans webhook: signature mismatch for order ' . ($notif['order_id'] ?? ''));
    echo 'Forbidden';
    exit;
}

$db          = getDB();
$orderId     = $notif['order_id'];      // = kode_pesanan
$transStatus = $notif['transaction_status'];
$fraudStatus = $notif['fraud_status']  ?? 'accept';

// ---- Tentukan status berdasarkan notifikasi ----
$statusBayar = 'pending';
if ($transStatus === 'capture' && $fraudStatus === 'accept') {
    $statusBayar = 'lunas';
} elseif ($transStatus === 'settlement') {
    $statusBayar = 'lunas';
} elseif (in_array($transStatus, ['cancel','deny','expire'])) {
    $statusBayar = 'gagal';
} elseif ($transStatus === 'refund') {
    $statusBayar = 'refund';
}

// ---- Update database ----
$pesanan = $db->prepare('SELECT id, status_bayar FROM pesanan WHERE kode_pesanan = ?');
$pesanan->execute([$orderId]);
$row = $pesanan->fetch();

if (!$row) {
    http_response_code(404);
    echo 'Order not found';
    exit;
}

// Hanya update jika status berubah (hindari update berulang)
if ($row['status_bayar'] !== $statusBayar) {
    $sql = 'UPDATE pesanan SET status_bayar = ?';
    $prm = [$statusBayar];

    if ($statusBayar === 'lunas') {
        $sql .= ', tanggal_bayar = NOW(), status_pesanan = "diproses"';
    } elseif ($statusBayar === 'gagal') {
        $sql .= ', status_pesanan = "dibatalkan"';
        // Trigger trg_kembalikan_stok akan otomatis jalan
    }

    $sql .= ' WHERE id = ?';
    $prm[] = $row['id'];

    $db->prepare($sql)->execute($prm);
    error_log("Midtrans webhook: order $orderId updated to $statusBayar");
}

http_response_code(200);
echo 'OK';
