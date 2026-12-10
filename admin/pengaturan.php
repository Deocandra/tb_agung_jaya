<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

requireSuperadmin();
$db           = getDB();
$csrf         = generateCSRF();
$isSuperadmin = true;
$sukses       = $error = '';

$kunciSOP = [
    'gratis_ongkir_minimum' => ['label' => 'Ambang Gratis Ongkir Tier 1 (Rp)', 'tipe' => 'angka', 'grup' => 'pengiriman', 'ket' => 'Belanja Rp300.000 s.d. Rp700.000: gratis ongkir s.d. 20 km (di atas 20 km = 50% tarif normal kelebihan jarak).'],
    'gratis_ongkir_tier2'   => ['label' => 'Ambang Gratis Ongkir Tier 2 (Rp)', 'tipe' => 'angka', 'grup' => 'pengiriman', 'ket' => 'Belanja di atas Rp700.000: gratis ongkir s.d. 40 km (di atas 40 km = 50% tarif normal kelebihan jarak).'],
    'ongkir_per_km'         => ['label' => 'Tarif Ongkir Normal per KM (Rp)', 'tipe' => 'angka', 'grup' => 'pengiriman', 'ket' => 'Tarif normal per kilometer untuk belanja di bawah Rp300.000 atau kelebihan jarak.'],
    'ongkir_minimum'        => ['label' => 'Ongkir Minimum Tarif Normal (Rp)', 'tipe' => 'angka', 'grup' => 'pengiriman', 'ket' => 'Biaya dasar minimum pada tarif normal pengiriman.'],
    'jam_buka'              => ['label' => 'Jam Buka Toko (WIB)', 'tipe' => 'teks', 'grup' => 'operasional', 'ket' => 'Format HH:MM, misal 06:45 (berlaku setiap hari).'],
    'jam_tutup'             => ['label' => 'Jam Tutup Normal (WIB)', 'tipe' => 'teks', 'grup' => 'operasional', 'ket' => 'Format HH:MM, misal 16:30 (Senin–Kamis, Sabtu, Minggu).'],
    'jam_tutup_jumat'       => ['label' => 'Jam Tutup Khusus Jumat (WIB)', 'tipe' => 'teks', 'grup' => 'operasional', 'ket' => 'Format HH:MM, misal 11:30.'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['simpan_sop'])) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid.';
    } else {
        try {
            $stmt = $db->prepare(
                'INSERT INTO pengaturan (kunci, nilai, tipe, label, grup, keterangan)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE nilai = VALUES(nilai), label = VALUES(label)'
            );
            foreach ($kunciSOP as $kunci => $meta) {
                $val = trim((string)($_POST[$kunci] ?? ''));
                if ($meta['tipe'] === 'angka') {
                    $val = (string)max(0, (float)preg_replace('/[^0-9.]/', '', $val));
                }
                $stmt->execute([$kunci, $val, $meta['tipe'], $meta['label'], $meta['grup'], $meta['ket']]);
            }
            $sukses = 'Pengaturan pengiriman dan operasional toko berhasil disimpan.';
            header('Location: pengaturan.php?saved=1');
            exit;
        } catch (Throwable $e) {
            $error = 'Gagal menyimpan pengaturan: ' . $e->getMessage();
        }
    }
}

if (isset($_GET['saved'])) {
    $sukses = 'Pengaturan pengiriman dan operasional toko berhasil disimpan.';
}

// ---- Manajemen Rekening Bank Transfer ----
$tabelBankOk = false;
try {
    $tabelBankOk = (bool)$db->query("SHOW TABLES LIKE 'rekening_bank'")->fetchColumn();
} catch (Throwable $e) {}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tabelBankOk && (isset($_POST['tambah_bank']) || isset($_POST['ubah_bank']) || isset($_POST['toggle_bank']))) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid.';
    } elseif (isset($_POST['tambah_bank']) && !$isSuperadmin) {
        $error = 'Akses ditolak. Penambahan rekening bank baru hanya dapat dilakukan oleh Superadmin.';
    } elseif (isset($_POST['toggle_bank'])) {
        $bankId = (int)($_POST['bank_id'] ?? 0);
        if ($bankId > 0) {
            $stCek = $db->prepare('SELECT id, nama_bank, nomor_rekening, atas_nama, aktif FROM rekening_bank WHERE id = ? LIMIT 1');
            $stCek->execute([$bankId]);
            $rowBank = $stCek->fetch();
            if ($rowBank) {
                $akanAktif = ((int)$rowBank['aktif'] === 0);
                if ($akanAktif && (trim((string)$rowBank['nomor_rekening']) === '' || trim((string)$rowBank['atas_nama']) === '')) {
                    $error = 'Isi nomor rekening dan nama pemilik terlebih dahulu sebelum mengaktifkan bank ' . $rowBank['nama_bank'] . '.';
                } else {
                    $db->prepare('UPDATE rekening_bank SET aktif = ? WHERE id = ?')
                       ->execute([$akanAktif ? 1 : 0, $bankId]);
                    header('Location: pengaturan.php?bank_msg=toggle#rekening-bank');
                    exit;
                }
            }
        }
    } else {
        $bankId     = (int)($_POST['bank_id'] ?? 0);
        $namaBank   = trim((string)($_POST['nama_bank'] ?? ''));
        $norek      = preg_replace('/\s+/', '', trim((string)($_POST['nomor_rekening'] ?? '')));
        $atasNama   = trim((string)($_POST['atas_nama'] ?? ''));
        $ketBank    = trim((string)($_POST['keterangan'] ?? ''));
        $urutanBank = max(0, (int)($_POST['urutan'] ?? 0));
        $aktifBank  = isset($_POST['aktif']) ? 1 : 0;

        if ($namaBank === '' || mb_strlen($namaBank) > 60) {
            $error = 'Nama bank wajib diisi (maksimal 60 karakter).';
        } elseif ($aktifBank === 1 && $norek === '') {
            $error = 'Nomor rekening wajib diisi jika bank berstatus Aktif.';
        } elseif ($norek !== '' && !preg_match('/^[0-9\-]{4,50}$/', $norek)) {
            $error = 'Format nomor rekening tidak valid (4–50 karakter angka/tanda hubung).';
        } elseif ($aktifBank === 1 && $atasNama === '') {
            $error = 'Nama pemilik rekening (Atas Nama) wajib diisi jika bank berstatus Aktif.';
        } elseif (mb_strlen($atasNama) > 120) {
            $error = 'Nama pemilik rekening maksimal 120 karakter.';
        } else {
            try {
                if (isset($_POST['tambah_bank'])) {
                    $db->prepare(
                        'INSERT INTO rekening_bank (nama_bank, nomor_rekening, atas_nama, keterangan, aktif, urutan)
                         VALUES (?, ?, ?, ?, ?, ?)'
                    )->execute([$namaBank, $norek, $atasNama, $ketBank !== '' ? $ketBank : null, $aktifBank, $urutanBank]);
                    header('Location: pengaturan.php?bank_msg=add#rekening-bank');
                    exit;
                } elseif (isset($_POST['ubah_bank']) && $bankId > 0) {
                    $db->prepare(
                        'UPDATE rekening_bank
                         SET nama_bank = ?, nomor_rekening = ?, atas_nama = ?, keterangan = ?, aktif = ?, urutan = ?
                         WHERE id = ?'
                    )->execute([$namaBank, $norek, $atasNama, $ketBank !== '' ? $ketBank : null, $aktifBank, $urutanBank, $bankId]);
                    header('Location: pengaturan.php?bank_msg=edit#rekening-bank');
                    exit;
                }
            } catch (PDOException $e) {
                $error = ($e->getCode() === '23000')
                    ? 'Kombinasi nama bank dan nomor rekening tersebut sudah terdaftar.'
                    : 'Gagal menyimpan data rekening: ' . $e->getMessage();
            }
        }
    }
}

$bankMsgMap = [
    'add'    => 'Rekening bank baru berhasil ditambahkan.',
    'edit'   => 'Data rekening bank berhasil diperbarui.',
    'toggle' => 'Status aktif rekening bank berhasil diubah.',
];
if (isset($_GET['bank_msg']) && isset($bankMsgMap[$_GET['bank_msg']])) {
    $sukses = $bankMsgMap[$_GET['bank_msg']];
}

$daftarRekening = $tabelBankOk ? getDaftarRekeningBank($db, false) : [];

$migrasiEstimasiOk = tabelPunyaKolom($db, 'pesanan', 'estimasi_tanggal_kirim');
$migrasiReturOk    = tabelPunyaKolom($db, 'retur', 'barang_diterima_toko');
$migrasiOpsOk      = false;
try {
    $migrasiOpsOk = (bool)$db->query("SHOW TABLES LIKE 'pengeluaran_operasional'")->fetchColumn();
} catch (Throwable $e) {}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan SOP — Admin <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css?v=<?= @filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head>
<body>
<?php include __DIR__ . '/includes/sidebar.php'; ?>
<div class="admin-content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-800 mb-0"><i class="fas fa-sliders-h me-2 text-warning"></i>Pengaturan SOP Toko &amp; Pengiriman</h4>
            <p class="text-muted small mb-0">Atur ambang gratis ongkir, tarif pengiriman, dan jam operasional toko</p>
        </div>
    </div>

    <?php if ($sukses): ?><div class="alert alert-success"><i class="fas fa-check-circle me-2"></i><?= bersihkan($sukses) ?></div><?php endif ?>
    <?php if ($error):  ?><div class="alert alert-danger"><i class="fas fa-exclamation-circle me-2"></i><?= bersihkan($error)  ?></div><?php endif ?>

    <?php if (!$migrasiEstimasiOk || !$migrasiReturOk || !$migrasiOpsOk): ?>
        <div class="alert alert-warning">
            <i class="fas fa-database me-2"></i>
            <strong>Info Migrasi Database:</strong> Beberapa kolom baru (<code>estimasi_tanggal_kirim</code>, <code>barang_diterima_toko</code>, atau tabel <code>pengeluaran_operasional</code>) belum terdeteksi.
            Silakan impor file <code>database/migration_20261208.sql</code> di phpMyAdmin agar seluruh fitur berjalan optimal.
        </div>
    <?php endif ?>

    <form method="POST" class="bg-white rounded-lg shadow-sm p-4">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <input type="hidden" name="simpan_sop" value="1">

        <div class="row g-3">
            <?php foreach ($kunciSOP as $kunci => $meta):
                $defaultMap = [
                    'gratis_ongkir_minimum' => '300000',
                    'gratis_ongkir_tier2'   => '700000',
                    'ongkir_per_km'         => (string)ONGKIR_PER_KM,
                    'ongkir_minimum'        => (string)ONGKIR_MINIMUM,
                    'jam_buka'              => '06:45',
                    'jam_tutup'             => '16:30',
                    'jam_tutup_jumat'       => '11:30',
                ];
                $nilaiSkr = (string)getPengaturan($kunci, $defaultMap[$kunci] ?? '');
            ?>
            <div class="col-md-6">
                <label class="form-label fw-600"><?= bersihkan($meta['label']) ?></label>
                <input type="<?= $meta['tipe'] === 'angka' ? 'number' : 'text' ?>"
                       name="<?= $kunci ?>"
                       class="form-control"
                       value="<?= bersihkan($nilaiSkr) ?>"
                       <?= $meta['tipe'] === 'angka' ? 'min="0" step="1"' : '' ?>
                       required>
                <div class="form-text"><?= bersihkan($meta['ket']) ?></div>
            </div>
            <?php endforeach ?>
        </div>

        <div class="mt-4 d-flex gap-2">
            <button type="submit" class="btn btn-warning fw-700 px-4">
                <i class="fas fa-save me-2"></i>Simpan Pengaturan
            </button>
        </div>
    </form>

    <!-- Kelola Rekening Bank Transfer -->
    <div id="rekening-bank" class="bg-white rounded-lg shadow-sm p-4 mt-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h5 class="fw-800 mb-0"><i class="fas fa-university me-2 text-warning"></i>Rekening Bank Transfer Toko</h5>
                <p class="text-muted small mb-0">Kelola rekening tujuan transfer pelanggan. Hanya rekening berstatus <strong>Aktif</strong> yang tampil saat checkout.</p>
            </div>
        </div>

        <?php if (!$tabelBankOk): ?>
            <div class="alert alert-warning mb-0">
                Tabel <code>rekening_bank</code> belum tersedia. Jalankan migrasi <code>database/migration_revisi_20261208_v2.sql</code> terlebih dahulu.
            </div>
        <?php else: ?>
            <div class="alert alert-info small mb-3">
                <i class="fas fa-info-circle me-1"></i>
                Pastikan nomor rekening dan nama pemilik rekening sudah diperiksa kebenarannya sebelum diaktifkan untuk transaksi pelanggan.
            </div>

            <?php if ($isSuperadmin): ?>
            <!-- Form Tambah Rekening (Khusus Superadmin) -->
            <form method="POST" class="border rounded-3 p-3 bg-light mb-4">
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                <input type="hidden" name="tambah_bank" value="1">
                <div class="fw-700 small mb-2 text-dark"><i class="fas fa-plus-circle me-1 text-warning"></i>Tambah Rekening Bank <span class="badge bg-dark ms-1">Superadmin</span></div>
                <div class="row g-2 align-items-end">
                    <div class="col-md-2">
                        <label class="form-label small fw-600 mb-1">Nama Bank</label>
                        <input type="text" name="nama_bank" class="form-control form-control-sm" placeholder="Contoh: BCA / BRI" maxlength="60" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-600 mb-1">Nomor Rekening</label>
                        <input type="text" name="nomor_rekening" class="form-control form-control-sm" placeholder="Angka rekening..." maxlength="50" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-600 mb-1">Atas Nama</label>
                        <input type="text" name="atas_nama" class="form-control form-control-sm" placeholder="Pemilik rekening..." maxlength="120" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-600 mb-1">Urutan</label>
                        <input type="number" name="urutan" class="form-control form-control-sm" value="1" min="0">
                    </div>
                    <div class="col-md-2 d-flex align-items-center justify-content-between gap-2">
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" name="aktif" id="chkAktifBaru" checked>
                            <label class="form-check-label small fw-600" for="chkAktifBaru">Aktif</label>
                        </div>
                        <button type="submit" class="btn btn-warning btn-sm fw-700">
                            <i class="fas fa-plus me-1"></i>Tambah
                        </button>
                    </div>
                    <div class="col-12">
                        <input type="text" name="keterangan" class="form-control form-control-sm" maxlength="255" placeholder="Catatan opsional (mis. Cabang / Transfer via m-banking)">
                    </div>
                </div>
            </form>
            <?php else: ?>
            <div class="alert alert-secondary small mb-3">
                <i class="fas fa-user-shield me-1"></i>
                Penambahan rekening bank baru hanya tersedia untuk akun <strong>Superadmin</strong>. Anda tetap dapat mengubah atau mengatur status rekening yang sudah ada.
            </div>
            <?php endif ?>

            <!-- Daftar Rekening -->
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Urutan</th>
                            <th>Bank</th>
                            <th>Nomor Rekening</th>
                            <th>Atas Nama</th>
                            <th>Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($daftarRekening as $rb): ?>
                        <tr>
                            <td class="small text-muted"><?= (int)$rb['urutan'] ?></td>
                            <td class="fw-700"><?= bersihkan($rb['nama_bank']) ?></td>
                            <td class="font-monospace fw-600">
                                <?php if (trim((string)$rb['nomor_rekening']) !== ''): ?>
                                    <?= bersihkan($rb['nomor_rekening']) ?>
                                <?php else: ?>
                                    <span class="badge bg-warning-subtle text-dark border font-sans-serif">Belum diisi</span>
                                <?php endif ?>
                                <?php if (!empty($rb['keterangan'])): ?>
                                    <div class="text-muted small font-sans-serif fw-normal"><?= bersihkan($rb['keterangan']) ?></div>
                                <?php endif ?>
                            </td>
                            <td>
                                <?= trim((string)$rb['atas_nama']) !== '' ? bersihkan($rb['atas_nama']) : '<span class="text-muted small fst-italic">Belum diisi</span>' ?>
                            </td>
                            <td>
                                <?php if ((int)$rb['aktif'] === 1): ?>
                                    <span class="badge bg-success">Aktif</span>
                                <?php else: ?>
                                    <span class="badge bg-secondary">Nonaktif</span>
                                <?php endif ?>
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    <button type="button"
                                            class="btn btn-outline-primary btn-sm js-edit-bank"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalUbahBank"
                                            data-id="<?= (int)$rb['id'] ?>"
                                            data-bank="<?= bersihkan($rb['nama_bank']) ?>"
                                            data-norek="<?= bersihkan($rb['nomor_rekening']) ?>"
                                            data-an="<?= bersihkan($rb['atas_nama']) ?>"
                                            data-ket="<?= bersihkan($rb['keterangan'] ?? '') ?>"
                                            data-urutan="<?= (int)$rb['urutan'] ?>"
                                            data-aktif="<?= (int)$rb['aktif'] ?>">
                                        <i class="fas fa-edit me-1"></i>Ubah
                                    </button>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                                        <input type="hidden" name="toggle_bank" value="1">
                                        <input type="hidden" name="bank_id" value="<?= (int)$rb['id'] ?>">
                                        <button type="submit" class="btn btn-sm <?= (int)$rb['aktif'] === 1 ? 'btn-outline-danger' : 'btn-outline-success' ?>">
                                            <i class="fas fa-power-off me-1"></i><?= (int)$rb['aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; if (empty($daftarRekening)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-4 text-muted">Belum ada rekening bank terdaftar.</td>
                        </tr>
                        <?php endif ?>
                    </tbody>
                </table>
            </div>
        <?php endif ?>
    </div>
</div>

<?php if ($tabelBankOk): ?>
<!-- Modal Ubah Rekening Bank -->
<div class="modal fade" id="modalUbahBank" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="ubah_bank" value="1">
            <input type="hidden" name="bank_id" id="editBankId">
            <div class="modal-header">
                <h5 class="modal-title fw-700"><i class="fas fa-edit me-2 text-warning"></i>Ubah Rekening Bank</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body row g-3">
                <div class="col-md-6">
                    <label class="form-label small fw-600">Nama Bank</label>
                    <input type="text" name="nama_bank" id="editBankNama" class="form-control" maxlength="60" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-600">Urutan Tampil</label>
                    <input type="number" name="urutan" id="editBankUrutan" class="form-control" min="0" value="1">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-600">Nomor Rekening</label>
                    <input type="text" name="nomor_rekening" id="editBankNorek" class="form-control" maxlength="50" placeholder="Kosongkan jika belum dipakai">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-600">Atas Nama</label>
                    <input type="text" name="atas_nama" id="editBankAn" class="form-control" maxlength="120" placeholder="Nama pemilik rekening">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-600">Keterangan (Opsional)</label>
                    <input type="text" name="keterangan" id="editBankKet" class="form-control" maxlength="255">
                </div>
                <div class="col-12">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="aktif" id="editBankAktif">
                        <label class="form-check-label fw-600" for="editBankAktif">Aktif (tampil ke pelanggan saat Transfer Bank)</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-warning fw-700">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>
<script>
document.querySelectorAll('.js-edit-bank').forEach(btn => {
    btn.addEventListener('click', function() {
        document.getElementById('editBankId').value     = this.dataset.id || '';
        document.getElementById('editBankNama').value   = this.dataset.bank || '';
        document.getElementById('editBankNorek').value  = this.dataset.norek || '';
        document.getElementById('editBankAn').value     = this.dataset.an || '';
        document.getElementById('editBankKet').value    = this.dataset.ket || '';
        document.getElementById('editBankUrutan').value = this.dataset.urutan || '0';
        document.getElementById('editBankAktif').checked = (this.dataset.aktif === '1');
    });
});
</script>
<?php endif ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
