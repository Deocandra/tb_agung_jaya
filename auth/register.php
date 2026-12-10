<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

if (!empty($_GET['next'])) {
    $_SESSION['redirect_after_login'] = sanitizeRedirectUrl($_GET['next'], APP_URL);
}

if (cekLogin()) {
    $redir = sanitizeRedirectUrl($_SESSION['redirect_after_login'] ?? '', APP_URL);
    unset($_SESSION['redirect_after_login']);
    header('Location: ' . $redir);
    exit;
}

$csrf   = generateCSRF();
$errors = [];
$inputs = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Token keamanan tidak valid.';
    } else {
        // Ambil & sanitasi input
        $inputs = [
            'nama'     => trim($_POST['nama']     ?? ''),
            'email'    => trim($_POST['email']    ?? ''),
            'telepon'  => trim($_POST['telepon']  ?? ''),
            'password' => $_POST['password']      ?? '',
            'konfirm'  => $_POST['konfirm']       ?? '',
        ];

        // ---- Validasi Regex (server-side) ----
        $errNama = validasiRegex($inputs['nama'], REGEX_NAMA, 'Nama Lengkap');
        if ($errNama) $errors[] = $errNama;

        if (!filter_var($inputs['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Format email tidak valid.';
        }

        $errTelepon = validasiRegex($inputs['telepon'], REGEX_TELEPON, 'Nomor Telepon');
        if ($errTelepon) $errors[] = $errTelepon;

        if (strlen($inputs['password']) < 8) {
            $errors[] = 'Password minimal 8 karakter.';
        }
        if ($inputs['password'] !== $inputs['konfirm']) {
            $errors[] = 'Konfirmasi password tidak cocok.';
        }

        if (empty($errors)) {
            $db = getDB();
            // Cek email sudah terdaftar
            $cek = $db->prepare('SELECT id FROM pengguna WHERE email = ?');
            $cek->execute([$inputs['email']]);
            if ($cek->fetch()) {
                $errors[] = 'Email sudah terdaftar. Silakan gunakan email lain atau login.';
            } else {
                // Hash password dengan bcrypt (cost 12)
                $hash = password_hash($inputs['password'], PASSWORD_BCRYPT, ['cost' => 12]);

                $ins = $db->prepare(
                    'INSERT INTO pengguna (nama, email, telepon, password) VALUES (?,?,?,?)'
                );
                $ins->execute([$inputs['nama'], $inputs['email'], $inputs['telepon'], $hash]);

                // Auto-login setelah daftar
                $id_baru = (int)$db->lastInsertId();
                session_regenerate_id(true);
                $_SESSION['pengguna_id']   = $id_baru;
                $_SESSION['pengguna_nama'] = $inputs['nama'];
                sinkronkanKeranjangGuestKeDB($db, $id_baru);

                $redirect = sanitizeRedirectUrl($_SESSION['redirect_after_login'] ?? '', APP_URL);
                unset($_SESSION['redirect_after_login']);
                redirectDenganPesan($redirect, 'sukses', 'Selamat datang, ' . $inputs['nama'] . '! Akun Anda berhasil dibuat.');
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Daftar Akun — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
    <style>
        body { background: linear-gradient(135deg, #0f172a, #1e293b); min-height: 100vh; }
        .auth-card { background: white; border-radius: 20px; padding: 40px; max-width: 480px; width: 100%; box-shadow: 0 20px 60px rgba(0,0,0,.3); }
        .strength-bar { height: 4px; border-radius: 2px; transition: all .3s; }
    </style>
</head>
<body class="d-flex align-items-center justify-content-center py-5">
<div class="auth-card">

    <div class="text-center mb-4">
        <div class="fw-800 mb-1" style="font-size:28px;color:#1e293b">
            <i class="fas fa-hard-hat" style="color:#f59e0b"></i>
            TB. <span style="color:#f59e0b">AGUNG JAYA</span>
        </div>
        <p class="text-muted mb-0">Buat akun baru</p>
    </div>

    <!-- Errors -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger mb-3">
            <i class="fas fa-exclamation-triangle me-2"></i>
            <ul class="mb-0 ps-3">
                <?php foreach ($errors as $e): ?>
                    <li><?= bersihkan($e) ?></li>
                <?php endforeach ?>
            </ul>
        </div>
    <?php endif ?>

    <form method="POST" action="" data-validate-form>
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">

        <div class="mb-3">
            <label class="form-label fw-600">Nama Lengkap</label>
            <div class="input-group">
                <span class="input-group-text bg-light border-end-0"><i class="fas fa-user text-muted"></i></span>
                <input type="text" name="nama" id="reg_nama" class="form-control border-start-0"
                       placeholder="Nama lengkap Anda (huruf dan spasi saja)"
                       value="<?= bersihkan($inputs['nama'] ?? '') ?>"
                       pattern="[a-zA-Z\s]+" title="Hanya huruf dan spasi"
                       data-validate="nama" data-label="Nama Lengkap" required>
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label fw-600">Email</label>
            <div class="input-group">
                <span class="input-group-text bg-light border-end-0"><i class="fas fa-envelope text-muted"></i></span>
                <input type="email" name="email" class="form-control border-start-0"
                       placeholder="email@contoh.com"
                       value="<?= bersihkan($inputs['email'] ?? '') ?>" required>
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label fw-600">Nomor Telepon / WhatsApp</label>
            <div class="input-group">
                <span class="input-group-text bg-light border-end-0"><i class="fab fa-whatsapp text-muted"></i></span>
                <input type="tel" name="telepon" id="reg_telepon" class="form-control border-start-0"
                       placeholder="08xxxxxxxxxx atau 628xxxxxxxxxx"
                       value="<?= bersihkan($inputs['telepon'] ?? '') ?>"
                       pattern="(08|628)[0-9]{8,13}" title="Diawali 08 atau 628, 10-15 digit"
                       data-validate="telepon" data-label="Nomor Telepon" required>
            </div>
        </div>

        <div class="mb-3">
            <label class="form-label fw-600">Password</label>
            <div class="input-group">
                <span class="input-group-text bg-light border-end-0"><i class="fas fa-lock text-muted"></i></span>
                <input type="password" name="password" id="pwd" class="form-control border-start-0 border-end-0"
                       placeholder="Min. 8 karakter" oninput="cekStrength(this.value)" required>
                <button type="button" class="input-group-text bg-light" onclick="togglePwd('pwd','eye1')">
                    <i class="fas fa-eye text-muted" id="eye1"></i>
                </button>
            </div>
            <!-- Indikator kekuatan password -->
            <div class="mt-1">
                <div class="strength-bar" id="strengthBar" style="background:#e2e8f0;width:0%"></div>
                <span id="strengthText" class="text-muted" style="font-size:11px"></span>
            </div>
        </div>

        <div class="mb-4">
            <label class="form-label fw-600">Konfirmasi Password</label>
            <div class="input-group">
                <span class="input-group-text bg-light border-end-0"><i class="fas fa-lock text-muted"></i></span>
                <input type="password" name="konfirm" id="konfirm" class="form-control border-start-0 border-end-0"
                       placeholder="Ulangi password" required>
                <button type="button" class="input-group-text bg-light" onclick="togglePwd('konfirm','eye2')">
                    <i class="fas fa-eye text-muted" id="eye2"></i>
                </button>
            </div>
        </div>

        <button type="submit" class="btn btn-warning w-100 py-2 fw-700">
            <i class="fas fa-user-plus me-2"></i>Buat Akun
        </button>

        <p class="text-center text-muted mt-3 mb-0" style="font-size:12px">
            Dengan mendaftar, Anda menyetujui Syarat & Ketentuan TB. Agung Jaya.
        </p>
    </form>

    <div class="text-center mt-3">
        <p class="mb-0">Sudah punya akun?
            <a href="<?= APP_URL ?>/auth/login.php" class="fw-600 text-warning text-decoration-none">Masuk</a>
        </p>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function togglePwd(id, eye) {
    const inp  = document.getElementById(id);
    const icon = document.getElementById(eye);
    inp.type   = inp.type === 'password' ? 'text' : 'password';
    icon.className = inp.type === 'text' ? 'fas fa-eye-slash text-muted' : 'fas fa-eye text-muted';
}

function cekStrength(val) {
    const bar  = document.getElementById('strengthBar');
    const txt  = document.getElementById('strengthText');
    let score  = 0;
    if (val.length >= 8)             score++;
    if (/[A-Z]/.test(val))           score++;
    if (/[0-9]/.test(val))           score++;
    if (/[^A-Za-z0-9]/.test(val))   score++;

    const cfg = [
        ['0%',   '',                '#e2e8f0', ''],
        ['25%',  'Lemah',           '#ef4444', '#ef4444'],
        ['50%',  'Cukup',           '#f97316', '#f97316'],
        ['75%',  'Kuat',            '#22c55e', '#22c55e'],
        ['100%', 'Sangat Kuat ✓',   '#15803d', '#15803d'],
    ];
    const [w, label, bg, color] = cfg[score];
    bar.style.width      = w;
    bar.style.background = bg;
    txt.textContent      = label;
    txt.style.color      = color;
}
</script>
</body>
</html>
