<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

// Semua operasi keranjang butuh login
if (!cekLogin()) {
    echo json_encode(['sukses' => false, 'pesan' => 'Silakan login terlebih dahulu.', 'redirect' => APP_URL . '/auth/login.php']);
    exit;
}

$userId = (int)$_SESSION['pengguna_id'];
$db     = getDB();

// Baca body JSON (dari fetch() di frontend)
$raw   = file_get_contents('php://input');
$body  = json_decode($raw, true) ?? [];
$aksi  = $body['aksi'] ?? ($_GET['aksi'] ?? '');

// ---- Helper: hitung total keranjang ----
function totalKeranjang(PDO $db, int $userId): array {
    $stmt = $db->prepare(
        'SELECT SUM(k.jumlah) AS total_item, SUM(k.jumlah * p.harga) AS subtotal
         FROM keranjang k JOIN produk p ON p.id = k.produk_id
         WHERE k.pengguna_id = ?'
    );
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return [
        'jumlah_keranjang' => (int)($row['total_item'] ?? 0),
        'subtotal'         => (float)($row['subtotal']  ?? 0),
    ];
}

switch ($aksi) {

    // ---- TAMBAH ITEM ----
    case 'tambah':
        $produkId = (int)($body['produk_id'] ?? 0);
        $jumlah   = max(1, (int)($body['jumlah'] ?? 1));

        if (!$produkId) { echo json_encode(['sukses'=>false,'pesan'=>'ID produk tidak valid.']); exit; }

        // Cek produk tersedia
        $stmt = $db->prepare('SELECT id, stok, status, nama FROM produk WHERE id = ? AND status = "aktif"');
        $stmt->execute([$produkId]);
        $produk = $stmt->fetch();
        if (!$produk) { echo json_encode(['sukses'=>false,'pesan'=>'Produk tidak ditemukan atau tidak aktif.']); exit; }

        // Cek stok sudah ada di keranjang
        $cek = $db->prepare('SELECT jumlah FROM keranjang WHERE pengguna_id = ? AND produk_id = ?');
        $cek->execute([$userId, $produkId]);
        $existing = $cek->fetch();

        $jumlahBaru = ($existing ? $existing['jumlah'] : 0) + $jumlah;
        if ($jumlahBaru > $produk['stok']) {
            echo json_encode(['sukses'=>false,'pesan'=>"Stok tidak mencukupi. Tersedia: {$produk['stok']} unit."]);
            exit;
        }

        // INSERT atau UPDATE (ON DUPLICATE KEY)
        $upsert = $db->prepare(
            'INSERT INTO keranjang (pengguna_id, produk_id, jumlah)
             VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE jumlah = jumlah + VALUES(jumlah)'
        );
        $upsert->execute([$userId, $produkId, $jumlah]);

        echo json_encode(array_merge(['sukses'=>true,'pesan'=>'Produk ditambahkan ke keranjang.'], totalKeranjang($db, $userId)));
        break;

    // ---- UPDATE JUMLAH ----
    case 'update':
        $produkId = (int)($body['produk_id'] ?? 0);
        $jumlah   = max(1, (int)($body['jumlah'] ?? 1));

        // Validasi stok
        $stmt = $db->prepare('SELECT stok FROM produk WHERE id = ? AND status = "aktif"');
        $stmt->execute([$produkId]);
        $produk = $stmt->fetch();
        if (!$produk) {
            echo json_encode(['sukses'=>false,'pesan'=>'Produk tidak ditemukan atau tidak aktif.']);
            exit;
        }
        if ($jumlah > $produk['stok']) {
            echo json_encode(['sukses'=>false,'pesan'=>"Stok tidak mencukupi. Tersedia: {$produk['stok']} unit."]);
            exit;
        }

        $up = $db->prepare('UPDATE keranjang SET jumlah = ? WHERE pengguna_id = ? AND produk_id = ?');
        $up->execute([$jumlah, $userId, $produkId]);

        // Hitung subtotal item ini
        $sub = $db->prepare('SELECT k.jumlah * p.harga AS sub FROM keranjang k JOIN produk p ON p.id = k.produk_id WHERE k.pengguna_id = ? AND k.produk_id = ?');
        $sub->execute([$userId, $produkId]);
        $itemSub = $sub->fetchColumn();

        echo json_encode(array_merge([
            'sukses'        => true,
            'item_subtotal' => $itemSub,
        ], totalKeranjang($db, $userId)));
        break;

    // ---- HAPUS SATU ITEM ----
    case 'hapus':
        $produkId = (int)($body['produk_id'] ?? 0);
        $del = $db->prepare('DELETE FROM keranjang WHERE pengguna_id = ? AND produk_id = ?');
        $del->execute([$userId, $produkId]);
        echo json_encode(array_merge(['sukses'=>true], totalKeranjang($db, $userId)));
        break;

    // ---- KOSONGKAN KERANJANG ----
    case 'kosongkan':
        $db->prepare('DELETE FROM keranjang WHERE pengguna_id = ?')->execute([$userId]);
        echo json_encode(['sukses'=>true,'jumlah_keranjang'=>0,'subtotal'=>0]);
        break;

    // ---- LIST ITEM KERANJANG (untuk checkout) ----
    case 'list':
        $stmt = $db->prepare(
            'SELECT k.*, p.nama, p.harga, p.stok, p.satuan, p.gambar_utama, p.status
             FROM keranjang k JOIN produk p ON p.id = k.produk_id
             WHERE k.pengguna_id = ?
             ORDER BY k.created_at DESC'
        );
        $stmt->execute([$userId]);
        $items = $stmt->fetchAll();
        echo json_encode(array_merge(['sukses'=>true,'items'=>$items], totalKeranjang($db, $userId)));
        break;

    default:
        echo json_encode(['sukses'=>false,'pesan'=>'Aksi tidak dikenal.']);
}
