<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

$isLoggedIn = cekLogin();
$userId     = $isLoggedIn ? (int)$_SESSION['pengguna_id'] : 0;
$db         = getDB();

// Baca body JSON (dari fetch() di frontend)
$raw  = file_get_contents('php://input');
$body = json_decode($raw, true) ?? [];
$aksi = $body['aksi'] ?? ($_GET['aksi'] ?? '');

// ---- Helper: bangun payload ringkasan keranjang ----
function responKeranjang(PDO $db, int $produkId = 0, array $extra = []): string {
    $summary = getKeranjangSummary($db);
    $payload = array_merge([
        'sukses'           => true,
        'jumlah_keranjang' => $summary['total_barang'],
        'total_jenis'      => $summary['total_jenis'],
        'subtotal'         => $summary['subtotal'],
        'total_berat'      => $summary['total_berat'],
        'min_order_kirim'  => getMinOrderPengiriman(),
        'qty_map'          => $summary['qty_map'],
    ], $extra);
    if ($produkId > 0) {
        $payload['produk_qty'] = (int)($summary['qty_map'][$produkId] ?? 0);
    }
    return json_encode($payload);
}

switch ($aksi) {

    // ---- TAMBAH ITEM ----
    case 'tambah':
        $produkId = (int)($body['produk_id'] ?? 0);
        $jumlah   = max(1, (int)($body['jumlah'] ?? 1));

        if (!$produkId) {
            echo json_encode(['sukses' => false, 'pesan' => 'ID produk tidak valid.']);
            exit;
        }

        // Cek produk tersedia
        $stmt = $db->prepare('SELECT id, stok, status, nama, harga FROM produk WHERE id = ? AND status = "aktif"');
        $stmt->execute([$produkId]);
        $produk = $stmt->fetch();
        if (!$produk || (int)$produk['stok'] <= 0) {
            echo json_encode(['sukses' => false, 'pesan' => 'Produk tidak ditemukan atau stok habis.']);
            exit;
        }

        if ($isLoggedIn) {
            $cek = $db->prepare('SELECT jumlah FROM keranjang WHERE pengguna_id = ? AND produk_id = ?');
            $cek->execute([$userId, $produkId]);
            $existing = (int)($cek->fetchColumn() ?: 0);

            $jumlahBaru = $existing + $jumlah;
            if ($jumlahBaru > (int)$produk['stok']) {
                echo json_encode(['sukses' => false, 'pesan' => "Stok tidak mencukupi. Tersedia: {$produk['stok']} unit (di keranjang: {$existing})."]);
                exit;
            }

            $upsert = $db->prepare(
                'INSERT INTO keranjang (pengguna_id, produk_id, jumlah)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE jumlah = jumlah + VALUES(jumlah)'
            );
            $upsert->execute([$userId, $produkId, $jumlah]);
        } else {
            if (!isset($_SESSION['guest_cart']) || !is_array($_SESSION['guest_cart'])) {
                $_SESSION['guest_cart'] = [];
            }
            $existing = (int)($_SESSION['guest_cart'][$produkId] ?? 0);
            $jumlahBaru = $existing + $jumlah;
            if ($jumlahBaru > (int)$produk['stok']) {
                echo json_encode(['sukses' => false, 'pesan' => "Stok tidak mencukupi. Tersedia: {$produk['stok']} unit (di keranjang: {$existing})."]);
                exit;
            }
            $_SESSION['guest_cart'][$produkId] = $jumlahBaru;
        }

        echo responKeranjang($db, $produkId, [
            'pesan'       => 'Produk ditambahkan ke keranjang.',
            'nama_produk' => $produk['nama'],
        ]);
        break;

    // ---- UPDATE JUMLAH ----
    case 'update':
        $produkId = (int)($body['produk_id'] ?? 0);
        $jumlah   = (int)($body['jumlah'] ?? 1);

        if (!$produkId) {
            echo json_encode(['sukses' => false, 'pesan' => 'ID produk tidak valid.']);
            exit;
        }

        // Jika jumlah <= 0, hapus item dari keranjang
        if ($jumlah <= 0) {
            if ($isLoggedIn) {
                $db->prepare('DELETE FROM keranjang WHERE pengguna_id = ? AND produk_id = ?')
                   ->execute([$userId, $produkId]);
            } else {
                unset($_SESSION['guest_cart'][$produkId]);
            }
            echo responKeranjang($db, $produkId, ['item_subtotal' => 0]);
            exit;
        }

        $stmt = $db->prepare('SELECT stok, harga FROM produk WHERE id = ? AND status = "aktif"');
        $stmt->execute([$produkId]);
        $produk = $stmt->fetch();
        if (!$produk) {
            echo json_encode(['sukses' => false, 'pesan' => 'Produk tidak ditemukan atau tidak aktif.']);
            exit;
        }
        if ($jumlah > (int)$produk['stok']) {
            echo json_encode(['sukses' => false, 'pesan' => "Stok tidak mencukupi. Tersedia: {$produk['stok']} unit."]);
            exit;
        }

        if ($isLoggedIn) {
            $up = $db->prepare(
                'INSERT INTO keranjang (pengguna_id, produk_id, jumlah)
                 VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE jumlah = VALUES(jumlah)'
            );
            $up->execute([$userId, $produkId, $jumlah]);
        } else {
            if (!isset($_SESSION['guest_cart']) || !is_array($_SESSION['guest_cart'])) {
                $_SESSION['guest_cart'] = [];
            }
            $_SESSION['guest_cart'][$produkId] = $jumlah;
        }

        $itemSub = $jumlah * (float)$produk['harga'];
        echo responKeranjang($db, $produkId, ['item_subtotal' => $itemSub]);
        break;

    // ---- HAPUS SATU ITEM ----
    case 'hapus':
        $produkId = (int)($body['produk_id'] ?? 0);
        if ($isLoggedIn) {
            $del = $db->prepare('DELETE FROM keranjang WHERE pengguna_id = ? AND produk_id = ?');
            $del->execute([$userId, $produkId]);
        } else {
            unset($_SESSION['guest_cart'][$produkId]);
        }
        echo responKeranjang($db, $produkId);
        break;

    // ---- KOSONGKAN KERANJANG ----
    case 'kosongkan':
        if ($isLoggedIn) {
            $db->prepare('DELETE FROM keranjang WHERE pengguna_id = ?')->execute([$userId]);
        } else {
            unset($_SESSION['guest_cart']);
        }
        echo json_encode([
            'sukses'           => true,
            'jumlah_keranjang' => 0,
            'total_jenis'      => 0,
            'subtotal'         => 0,
            'total_berat'      => 0,
            'min_order_kirim'  => getMinOrderPengiriman(),
            'qty_map'          => [],
        ]);
        break;

    // ---- LIST ITEM KERANJANG ----
    case 'list':
        $summary = getKeranjangSummary($db);
        echo json_encode([
            'sukses'           => true,
            'items'            => $summary['items'],
            'jumlah_keranjang' => $summary['total_barang'],
            'total_jenis'      => $summary['total_jenis'],
            'subtotal'         => $summary['subtotal'],
            'total_berat'      => $summary['total_berat'],
            'min_order_kirim'  => getMinOrderPengiriman(),
            'qty_map'          => $summary['qty_map'],
        ]);
        break;

    default:
        echo json_encode(['sukses' => false, 'pesan' => 'Aksi tidak dikenal.']);
}
