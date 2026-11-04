<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/image_db_helper.php';
require_once __DIR__ . '/includes/validation.php';

requireLogin();
$db       = getDB();
$pengguna = getPengguna();
$sukses   = $error = '';
$csrf     = generateCSRF();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid.';
    } else {
        $aksi = $_POST['aksi'] ?? '';

        if ($aksi === 'update_profil') {
            $data = [
                'nama'          => trim($_POST['nama'] ?? ''),
                'telepon'       => trim($_POST['telepon'] ?? ''),
                'tanggal_lahir' => trim($_POST['tanggal_lahir'] ?? ''),
                'jenis_kelamin' => trim($_POST['jenis_kelamin'] ?? ''),
                'alamat'        => trim($_POST['alamat'] ?? ''),
                'kota'          => trim($_POST['kota'] ?? ''),
                'provinsi'      => trim($_POST['provinsi'] ?? ''),
                'kode_pos'      => trim($_POST['kode_pos'] ?? ''),
            ];

            // ---- Validasi Regex server-side ----
            $errList = validasiForm([
                ['nilai' => $data['nama'],     'pola' => REGEX_NAMA,    'label' => 'Nama Lengkap'],
                ['nilai' => $data['telepon'],  'pola' => REGEX_TELEPON, 'label' => 'Nomor Telepon',  'wajib' => false],
                ['nilai' => $data['alamat'],   'pola' => REGEX_ALAMAT,  'label' => 'Alamat',          'wajib' => false],
                ['nilai' => $data['kota'],     'pola' => REGEX_KOTA,    'label' => 'Kota',            'wajib' => false],
                ['nilai' => $data['provinsi'], 'pola' => REGEX_KOTA,    'label' => 'Provinsi',        'wajib' => false],
                ['nilai' => $data['kode_pos'], 'pola' => REGEX_KODEPOS, 'label' => 'Kode Pos',        'wajib' => false],
            ]);

            // Validasi jenis kelamin & tanggal lahir jika diisi
            if ($data['jenis_kelamin'] !== '' && !in_array($data['jenis_kelamin'], ['L', 'P'])) {
                $errList[] = 'Pilihan jenis kelamin tidak valid.';
            }

            if ($data['tanggal_lahir'] !== '') {
                $d = DateTime::createFromFormat('Y-m-d', $data['tanggal_lahir']);
                if (!$d || $d->format('Y-m-d') !== $data['tanggal_lahir']) {
                    $errList[] = 'Format tanggal lahir tidak valid.';
                }
            }

            // Upload foto profil ke database (jika ada file diupload)
            $fotoPath = null;
            if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
                $uploadedFoto = uploadImageToDatabase($db, $_FILES['foto'], 'profil', 500, 75);
                if ($uploadedFoto) {
                    $fotoPath = $uploadedFoto;
                } else {
                    $errList[] = 'Upload foto profil gagal. Pastikan format JPG/PNG/WEBP dan ukuran maks 10MB.';
                }
            }

            if (!empty($errList)) {
                $error = implode(' ', $errList);
            } else {
                $params = [
                    $data['nama'],
                    $data['telepon'] !== '' ? $data['telepon'] : null,
                    $data['tanggal_lahir'] !== '' ? $data['tanggal_lahir'] : null,
                    $data['jenis_kelamin'] !== '' ? $data['jenis_kelamin'] : null,
                    $data['alamat'] !== '' ? $data['alamat'] : null,
                    $data['kota'] !== '' ? $data['kota'] : null,
                    $data['provinsi'] !== '' ? $data['provinsi'] : null,
                    $data['kode_pos'] !== '' ? $data['kode_pos'] : null,
                ];

                if ($fotoPath) {
                    $sql = 'UPDATE pengguna SET nama=?, telepon=?, tanggal_lahir=?, jenis_kelamin=?, alamat=?, kota=?, provinsi=?, kode_pos=?, foto=? WHERE id=?';
                    $params[] = $fotoPath;
                    $params[] = $pengguna['id'];
                } else {
                    $sql = 'UPDATE pengguna SET nama=?, telepon=?, tanggal_lahir=?, jenis_kelamin=?, alamat=?, kota=?, provinsi=?, kode_pos=? WHERE id=?';
                    $params[] = $pengguna['id'];
                }

                $db->prepare($sql)->execute($params);
                $_SESSION['pengguna_nama'] = $data['nama'];
                $sukses = 'Profil berhasil diperbarui.';
                $pengguna = getPengguna(); // refresh
            }
        }

        if ($aksi === 'ganti_password') {
            $lama  = $_POST['password_lama'] ?? '';
            $baru  = $_POST['password_baru'] ?? '';
            $ulang = $_POST['password_ulang'] ?? '';

            if (!password_verify($lama, $pengguna['password'])) {
                $error = 'Password lama tidak sesuai.';
            } elseif (strlen($baru) < 8) {
                $error = 'Password baru minimal 8 karakter.';
            } elseif ($baru !== $ulang) {
                $error = 'Konfirmasi password tidak cocok.';
            } else {
                $hash = password_hash($baru, PASSWORD_BCRYPT, ['cost' => 12]);
                $db->prepare('UPDATE pengguna SET password = ? WHERE id = ?')->execute([$hash, $pengguna['id']]);
                $sukses = 'Password berhasil diganti.';
            }
        }
    }
}

$pageTitle = 'Profil Saya';
require_once __DIR__ . '/includes/header.php';

// Statistik pesanan pelanggan ini
$stmtStats = $db->prepare(
    "SELECT
        COUNT(*) AS total,
        SUM(status_pesanan = 'selesai') AS selesai,
        COALESCE(SUM(CASE WHEN status_bayar='lunas' THEN total ELSE 0 END),0) AS total_belanja
     FROM pesanan WHERE pengguna_id = ?"
);
$stmtStats->execute([$pengguna['id']]);
$stats = $stmtStats->fetch();

$fotoProfilUrl = (!empty($pengguna['foto'])) ? (UPLOAD_URL . $pengguna['foto']) : null;
?>

<style>
/* Styling visual Mode Lihat (Read-Only) */
.profile-form-locked .form-control:disabled,
.profile-form-locked .form-select:disabled {
    background-color: #f1f5f9 !important;
    border-color: #e2e8f0 !important;
    color: #334155 !important;
    cursor: not-allowed;
    opacity: 0.95;
    box-shadow: none !important;
}

.profile-form-locked .form-control[readonly] {
    background-color: #f8fafc !important;
    border-color: #e2e8f0 !important;
    color: #475569 !important;
    cursor: not-allowed;
}

.profile-form-locked .form-file-disabled {
    opacity: 0.6;
    pointer-events: none;
    cursor: not-allowed;
}

.avatar-wrapper {
    width: 90px;
    height: 90px;
    border-radius: 50%;
    margin: 0 auto 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 34px;
    font-weight: 800;
    color: white;
    background: var(--primary, #f59e0b);
    overflow: hidden;
    border: 3px solid #fff;
    box-shadow: 0 4px 12px rgba(0,0,0,0.08);
}
.avatar-wrapper img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
</style>

<div class="container py-4">
    <h2 class="section-title mb-4">Profil Saya</h2>

    <?php if ($sukses): ?><div class="alert alert-success alert-dismissible fade show" role="alert"><i class="fas fa-check-circle me-2"></i><?= bersihkan($sukses) ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif ?>
    <?php if ($error):  ?><div class="alert alert-danger alert-dismissible fade show" role="alert"><i class="fas fa-exclamation-circle me-2"></i><?= bersihkan($error)  ?><button type="button" class="btn-close" data-bs-dismiss="alert"></button></div><?php endif ?>

    <div class="row g-4">

        <!-- ====== SIDEBAR PROFIL ====== -->
        <div class="col-lg-3">
            <div class="card border-0 shadow-sm p-4 text-center" style="border-radius:var(--radius-lg)">
                <!-- Avatar -->
                <div class="avatar-wrapper" id="sidebarAvatar">
                    <?php if ($fotoProfilUrl): ?>
                        <img src="<?= htmlspecialchars($fotoProfilUrl) ?>" alt="<?= bersihkan($pengguna['nama']) ?>">
                    <?php else: ?>
                        <?= strtoupper(mb_substr($pengguna['nama'], 0, 1)) ?>
                    <?php endif ?>
                </div>
                <div class="fw-700 fs-5"><?= bersihkan($pengguna['nama']) ?></div>
                <div class="text-muted small mb-3"><?= bersihkan($pengguna['email']) ?></div>

                <!-- Statistik -->
                <div class="row g-2 text-center">
                    <div class="col-4">
                        <div class="fw-800 text-warning"><?= (int)$stats['total'] ?></div>
                        <div style="font-size:10px" class="text-muted">Pesanan</div>
                    </div>
                    <div class="col-4">
                        <div class="fw-800 text-success"><?= (int)$stats['selesai'] ?></div>
                        <div style="font-size:10px" class="text-muted">Selesai</div>
                    </div>
                    <div class="col-4">
                        <div class="fw-800" style="font-size:11px;color:var(--primary)"><?= $stats['total_belanja'] > 0 ? 'Rp' . number_format($stats['total_belanja']/1000, 0, ',', '.') . 'k' : '–' ?></div>
                        <div style="font-size:10px" class="text-muted">Belanja</div>
                    </div>
                </div>

                <hr>
                <ul class="list-unstyled text-start small mb-0">
                    <li class="mb-2"><a href="pesanan.php" class="text-decoration-none text-dark"><i class="fas fa-box me-2 text-warning"></i>Pesanan Saya</a></li>
                    <li><a href="auth/logout.php" class="text-decoration-none text-danger"><i class="fas fa-sign-out-alt me-2"></i>Keluar</a></li>
                </ul>
            </div>
        </div>

        <!-- ====== FORM PROFIL ====== -->
        <div class="col-lg-9">
            <!-- Tab navigasi -->
            <ul class="nav nav-tabs mb-4">
                <li class="nav-item"><a class="nav-link active fw-600" data-bs-toggle="tab" href="#tab-profil"><i class="fas fa-user me-2"></i>Data Diri</a></li>
                <li class="nav-item"><a class="nav-link fw-600" data-bs-toggle="tab" href="#tab-password"><i class="fas fa-key me-2"></i>Ubah Password</a></li>
            </ul>

            <div class="tab-content">
                <!-- TAB DATA DIRI -->
                <div class="tab-pane fade show active" id="tab-profil">
                    <div class="card border-0 shadow-sm p-4" style="border-radius:var(--radius-lg)">
                        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                            <div>
                                <h5 class="fw-700 mb-0">Data Diri Pengguna</h5>
                                <div class="text-muted small" id="modeStatusText"><i class="fas fa-lock me-1"></i> Mode Lihat (Terkunci)</div>
                            </div>
                            <!-- Tombol Edit Profil -->
                            <button type="button" id="btnEditProfil" class="btn btn-warning btn-sm fw-700 px-3 py-2">
                                <i class="fas fa-pencil-alt me-1"></i> Edit Profil
                            </button>
                        </div>

                        <form method="POST" enctype="multipart/form-data" id="formProfil" class="profile-form-locked" data-validate-form>
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="aksi" value="update_profil">

                            <div class="row g-3">
                                <!-- Foto Profil -->
                                <div class="col-12">
                                    <label class="form-label fw-600">Foto Profil</label>
                                    <div class="d-flex align-items-center gap-3">
                                        <div style="width:60px;height:60px;border-radius:50%;overflow:hidden;background:#e2e8f0;display:flex;align-items:center;justify-content:center;border:2px solid #cbd5e1" id="fotoPreviewContainer">
                                            <?php if ($fotoProfilUrl): ?>
                                                <img src="<?= htmlspecialchars($fotoProfilUrl) ?>" alt="Foto" id="previewImg" style="width:100%;height:100%;object-fit:cover">
                                            <?php else: ?>
                                                <span id="previewFallback" class="fw-bold text-muted"><?= strtoupper(mb_substr($pengguna['nama'], 0, 1)) ?></span>
                                            <?php endif ?>
                                        </div>
                                        <div class="flex-grow-1">
                                            <input type="file" name="foto" id="inputFoto" class="form-control form-control-sm form-editable" accept="image/*" disabled>
                                            <div class="form-text" style="font-size:11px">Format: JPG, PNG, atau WEBP (Maksimal 10MB). Kompresi otomatis saat disimpan.</div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Nama Lengkap -->
                                <div class="col-md-6">
                                    <label class="form-label fw-600">Nama Lengkap *</label>
                                    <input type="text" name="nama" id="inputNama" class="form-control form-editable" required disabled
                                           value="<?= bersihkan($pengguna['nama']) ?>"
                                           pattern="[a-zA-Z\s]+" title="Hanya huruf dan spasi"
                                           data-validate="nama" data-label="Nama Lengkap">
                                </div>

                                <!-- Email (Selalu Read-Only) -->
                                <div class="col-md-6">
                                    <label class="form-label fw-600">Email</label>
                                    <input type="email" class="form-control" disabled readonly
                                           value="<?= bersihkan($pengguna['email']) ?>">
                                    <div class="form-text" style="font-size:11px"><i class="fas fa-info-circle me-1"></i>Email akun tidak dapat diubah.</div>
                                </div>

                                <!-- Telepon -->
                                <div class="col-md-6">
                                    <label class="form-label fw-600">Nomor Telepon / WhatsApp</label>
                                    <input type="tel" name="telepon" id="inputTelepon" class="form-control form-editable" disabled
                                           value="<?= bersihkan($pengguna['telepon'] ?? '') ?>"
                                           placeholder="08xxxxxxxxxx" pattern="(08|628)[0-9]{8,13}"
                                           data-validate="telepon" data-label="Nomor Telepon" data-required="false">
                                </div>

                                <!-- Tanggal Lahir -->
                                <div class="col-md-6">
                                    <label class="form-label fw-600">Tanggal Lahir</label>
                                    <input type="date" name="tanggal_lahir" id="inputTglLahir" class="form-control form-editable" disabled
                                           max="<?= date('Y-m-d') ?>"
                                           value="<?= bersihkan($pengguna['tanggal_lahir'] ?? '') ?>">
                                </div>

                                <!-- Jenis Kelamin -->
                                <div class="col-md-6">
                                    <label class="form-label fw-600">Jenis Kelamin</label>
                                    <select name="jenis_kelamin" id="selectGender" class="form-select form-editable" disabled>
                                        <option value="">-- Pilih Jenis Kelamin --</option>
                                        <option value="L" <?= (($pengguna['jenis_kelamin'] ?? '') === 'L') ? 'selected' : '' ?>>Laki-laki</option>
                                        <option value="P" <?= (($pengguna['jenis_kelamin'] ?? '') === 'P') ? 'selected' : '' ?>>Perempuan</option>
                                    </select>
                                </div>

                                <!-- Kode Pos -->
                                <div class="col-md-6">
                                    <label class="form-label fw-600">Kode Pos</label>
                                    <input type="text" name="kode_pos" id="inputKodePos" class="form-control form-editable" disabled
                                           value="<?= bersihkan($pengguna['kode_pos'] ?? '') ?>"
                                           maxlength="5" placeholder="5 digit angka" pattern="[0-9]{5}"
                                           data-validate="kodepos" data-label="Kode Pos" data-required="false">
                                </div>

                                <!-- Alamat -->
                                <div class="col-12">
                                    <label class="form-label fw-600">Alamat Lengkap</label>
                                    <textarea name="alamat" id="inputAlamat" class="form-control form-editable" rows="2" disabled
                                              data-validate="alamat" data-label="Alamat" data-required="false"
                                              placeholder="Nama jalan nomor rumah RT/RW"><?= bersihkan($pengguna['alamat'] ?? '') ?></textarea>
                                </div>

                                <!-- Kota -->
                                <div class="col-md-6">
                                    <label class="form-label fw-600">Kota / Kabupaten</label>
                                    <input type="text" name="kota" id="inputKota" class="form-control form-editable" disabled
                                           value="<?= bersihkan($pengguna['kota'] ?? '') ?>"
                                           pattern="[a-zA-Z\s]+" title="Hanya huruf dan spasi"
                                           data-validate="kota" data-label="Kota" data-required="false">
                                </div>

                                <!-- Provinsi -->
                                <div class="col-md-6">
                                    <label class="form-label fw-600">Provinsi</label>
                                    <input type="text" name="provinsi" id="inputProvinsi" class="form-control form-editable" disabled
                                           value="<?= bersihkan($pengguna['provinsi'] ?? '') ?>"
                                           pattern="[a-zA-Z\s]+" title="Hanya huruf dan spasi"
                                           data-validate="kota" data-label="Provinsi" data-required="false">
                                </div>
                            </div>

                            <!-- Tombol Aksi (Simpan & Batal) - Sembunyi secara default -->
                            <div id="btnGroupAksi" class="mt-4 gap-2 align-items-center" style="display: none;">
                                <button type="submit" id="btnSimpan" class="btn btn-warning fw-700 px-4 py-2">
                                    <i class="fas fa-save me-2"></i>Simpan Perubahan
                                </button>
                                <button type="button" id="btnBatal" class="btn btn-outline-secondary fw-600 px-3 py-2">
                                    <i class="fas fa-times me-2"></i>Batal
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- TAB PASSWORD -->
                <div class="tab-pane fade" id="tab-password">
                    <div class="card border-0 shadow-sm p-4" style="border-radius:var(--radius-lg)">
                        <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
                            <div>
                                <h5 class="fw-700 mb-0">Ubah Password Akun</h5>
                                <div class="text-muted small" id="modePasswordStatusText"><i class="fas fa-lock me-1"></i> Mode Lihat (Terkunci)</div>
                            </div>
                            <!-- Tombol Edit Password -->
                            <button type="button" id="btnEditPassword" class="btn btn-warning btn-sm fw-700 px-3 py-2">
                                <i class="fas fa-key me-1"></i> Edit Password
                            </button>
                        </div>

                        <form method="POST" id="formPassword" class="profile-form-locked" style="max-width:480px">
                            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
                            <input type="hidden" name="aksi" value="ganti_password">
                            <div class="mb-3">
                                <label class="form-label fw-600">Password Lama / Saat Ini *</label>
                                <input type="password" name="password_lama" id="inputPassLama" class="form-control form-password-editable" required disabled placeholder="Masukkan password lama">
                            </div>
                            <div class="mb-3">
                                <label class="form-label fw-600">Password Baru *</label>
                                <input type="password" name="password_baru" id="inputPassBaru" class="form-control form-password-editable"
                                       minlength="8" required disabled placeholder="Minimal 8 karakter">
                            </div>
                            <div class="mb-4">
                                <label class="form-label fw-600">Konfirmasi Password Baru *</label>
                                <input type="password" name="password_ulang" id="inputPassUlang" class="form-control form-password-editable"
                                       minlength="8" required disabled placeholder="Ulangi password baru">
                            </div>

                            <!-- Tombol Aksi Password (Simpan & Batal) - Sembunyi secara default -->
                            <div id="btnGroupAksiPassword" class="gap-2 align-items-center" style="display: none;">
                                <button type="submit" id="btnSimpanPassword" class="btn btn-warning fw-700 px-4 py-2">
                                    <i class="fas fa-save me-2"></i>Simpan Password
                                </button>
                                <button type="button" id="btnBatalPassword" class="btn btn-outline-secondary fw-600 px-3 py-2">
                                    <i class="fas fa-times me-2"></i>Batal
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // ============================================================
    // MODE EDIT VS LIHAT: FORM DATA DIRI PROFIL
    // ============================================================
    const formProfil     = document.getElementById('formProfil');
    const btnEditProfil  = document.getElementById('btnEditProfil');
    const btnBatal       = document.getElementById('btnBatal');
    const btnGroupAksi   = document.getElementById('btnGroupAksi');
    const modeStatusText = document.getElementById('modeStatusText');
    const editableInputs = document.querySelectorAll('.form-editable');
    const inputFoto      = document.getElementById('inputFoto');
    const previewImg     = document.getElementById('previewImg');
    const originalAvatarSrc = previewImg ? previewImg.src : null;

    // Fungsi Masuk Mode Edit Profil
    function aktifkanModeEdit() {
        formProfil.classList.remove('profile-form-locked');
        editableInputs.forEach(input => {
            input.removeAttribute('disabled');
            input.disabled = false;
        });

        btnEditProfil.style.display = 'none';
        btnGroupAksi.style.display = 'inline-flex';
        modeStatusText.innerHTML = '<i class="fas fa-edit text-warning me-1"></i> <span class="text-warning fw-bold">Mode Edit (Silakan ubah data diri Anda)</span>';

        // Fokus ke input nama
        const inputNama = document.getElementById('inputNama');
        if (inputNama) inputNama.focus();
    }

    // Fungsi Kembali ke Mode Lihat / Kunci Profil
    function batalkanModeEdit() {
        // Reset nilai input ke keadaan semula
        formProfil.reset();

        formProfil.classList.add('profile-form-locked');
        editableInputs.forEach(input => {
            input.setAttribute('disabled', 'disabled');
            input.disabled = true;
            input.classList.remove('is-valid-regex', 'is-invalid-regex');
        });

        // Bersihkan feedback error regex
        formProfil.querySelectorAll('.field-feedback').forEach(fb => {
            fb.innerHTML = '';
            fb.className = 'field-feedback';
        });

        // Kembalikan preview avatar jika ada
        if (previewImg && originalAvatarSrc) {
            previewImg.src = originalAvatarSrc;
        }

        btnGroupAksi.style.display = 'none';
        btnEditProfil.style.display = 'inline-block';
        modeStatusText.innerHTML = '<i class="fas fa-lock me-1"></i> Mode Lihat (Terkunci)';
    }

    // Event Listener Form Profil
    if (btnEditProfil) {
        btnEditProfil.addEventListener('click', aktifkanModeEdit);
    }

    if (btnBatal) {
        btnBatal.addEventListener('click', batalkanModeEdit);
    }

    // Preview Foto Saat Dipilih
    if (inputFoto) {
        inputFoto.addEventListener('change', function() {
            const file = this.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    if (previewImg) {
                        previewImg.src = e.target.result;
                    } else {
                        const container = document.getElementById('fotoPreviewContainer');
                        if (container) {
                            container.innerHTML = '<img src="' + e.target.result + '" id="previewImg" style="width:100%;height:100%;object-fit:cover">';
                        }
                    }
                };
                reader.readAsDataURL(file);
            }
        });
    }

    // ============================================================
    // MODE EDIT VS LIHAT: FORM UBAH PASSWORD
    // ============================================================
    const formPassword           = document.getElementById('formPassword');
    const btnEditPassword        = document.getElementById('btnEditPassword');
    const btnBatalPassword       = document.getElementById('btnBatalPassword');
    const btnGroupAksiPassword   = document.getElementById('btnGroupAksiPassword');
    const modePasswordStatusText = document.getElementById('modePasswordStatusText');
    const passwordInputs         = document.querySelectorAll('.form-password-editable');
    const inputPassLama          = document.getElementById('inputPassLama');

    // Fungsi Masuk Mode Edit Password
    function aktifkanModeEditPassword() {
        formPassword.classList.remove('profile-form-locked');
        passwordInputs.forEach(input => {
            input.removeAttribute('disabled');
            input.removeAttribute('readonly');
            input.disabled = false;
        });

        btnEditPassword.style.display = 'none';
        btnGroupAksiPassword.style.display = 'inline-flex';
        modePasswordStatusText.innerHTML = '<i class="fas fa-key text-warning me-1"></i> <span class="text-warning fw-bold">Mode Edit (Silakan ubah password Anda)</span>';

        // Fokus ke input password lama
        if (inputPassLama) inputPassLama.focus();
    }

    // Fungsi Kembali ke Mode Lihat / Kunci Password
    function batalkanModeEditPassword() {
        formPassword.reset();
        formPassword.classList.add('profile-form-locked');
        passwordInputs.forEach(input => {
            input.setAttribute('disabled', 'disabled');
            input.disabled = true;
        });

        btnGroupAksiPassword.style.display = 'none';
        btnEditPassword.style.display = 'inline-block';
        modePasswordStatusText.innerHTML = '<i class="fas fa-lock me-1"></i> Mode Lihat (Terkunci)';
    }

    // Event Listener Form Password
    if (btnEditPassword) {
        btnEditPassword.addEventListener('click', aktifkanModeEditPassword);
    }

    if (btnBatalPassword) {
        btnBatalPassword.addEventListener('click', batalkanModeEditPassword);
    }

    // Validasi Client-side Form Password saat Submit
    if (formPassword) {
        formPassword.addEventListener('submit', function(e) {
            if (formPassword.classList.contains('profile-form-locked')) {
                e.preventDefault();
                return false;
            }
            const passBaru = document.getElementById('inputPassBaru')?.value || '';
            const passUlang = document.getElementById('inputPassUlang')?.value || '';

            if (passBaru.length < 8) {
                e.preventDefault();
                alert('Password baru minimal 8 karakter.');
                document.getElementById('inputPassBaru')?.focus();
                return false;
            }

            if (passBaru !== passUlang) {
                e.preventDefault();
                alert('Konfirmasi password tidak cocok.');
                document.getElementById('inputPassUlang')?.focus();
                return false;
            }
        });
    }
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
