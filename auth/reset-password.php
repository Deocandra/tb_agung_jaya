<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

if (cekLogin()) { header('Location: ' . APP_URL); exit; }

$db    = getDB();
$token = trim($_GET['token'] ?? '');
$error = $sukses = '';

// Validasi token
$tokenData = null;
if ($token) {
    $stmt = $db->prepare(
        'SELECT t.*, pg.email, pg.nama
         FROM token_reset_password t
         JOIN pengguna pg ON pg.id = t.pengguna_id
         WHERE t.token = ? AND t.dipakai = 0 AND t.kadaluarsa > NOW()
         LIMIT 1'
    );
    $stmt->execute([$token]);
    $tokenData = $stmt->fetch();
}

if (!$token || !$tokenData) {
    $error = 'Tautan reset password tidak valid atau sudah kadaluarsa. Silakan minta ulang.';
}

$csrf = generateCSRF();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $tokenData) {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid.';
    } else {
        $baru  = $_POST['password_baru']  ?? '';
        $ulang = $_POST['password_ulang'] ?? '';

        if (strlen($baru) < 8) {
            $error = 'Password minimal 8 karakter.';
        } elseif ($baru !== $ulang) {
            $error = 'Konfirmasi password tidak cocok.';
        } else {
            $hash = password_hash($baru, PASSWORD_BCRYPT, ['cost' => 12]);

            // Update password
            $db->prepare('UPDATE pengguna SET password = ? WHERE id = ?')
               ->execute([$hash, $tokenData['pengguna_id']]);

            // Tandai token sudah dipakai
            $db->prepare('UPDATE token_reset_password SET dipakai = 1 WHERE token = ?')
               ->execute([$token]);

            // Redirect ke login dengan pesan sukses
            header('Location: ' . APP_URL . '/auth/login.php?reset=ok');
            exit;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
    <style>
        body {
            background: linear-gradient(135deg, #0f172a, #1e293b);
            min-height: 100vh;
            font-family: 'Poppins', sans-serif;
        }
        .auth-card {
            background: white; border-radius: 20px;
            padding: 40px; max-width: 440px; width: 100%;
            box-shadow: 0 20px 60px rgba(0,0,0,.35);
        }
        .strength-bar { height: 4px; border-radius: 2px; transition: all .3s; background: #e2e8f0; }
    </style>
</head>
<body class="d-flex align-items-center justify-content-center py-5">
<div class="auth-card">

    <div class="text-center mb-4">
        <div style="width:64px;height:64px;background:#fef3c7;border-radius:50%;display:flex;
             align-items:center;justify-content:center;margin:0 auto 12px;font-size:26px;color:#f59e0b">
            <i class="fas fa-shield-alt"></i>
        </div>
        <h5 class="fw-800 mb-1" style="color:#1e293b">Buat Password Baru</h5>
        <?php if ($tokenData): ?>
            <p class="text-muted mb-0" style="font-size:13px">
                Halo <strong><?= bersihkan($tokenData['nama']) ?></strong>, buat password baru Anda.
            </p>
        <?php endif ?>
    </div>

    <?php if ($error): ?>
        <div class="alert alert-danger d-flex align-items-center gap-2 mb-4">
            <i class="fas fa-exclamation-circle"></i>
            <div>
                <?= bersihkan($error) ?>
                <?php if (!$tokenData): ?>
                    <br><a href="<?= APP_URL ?>/auth/lupa-password.php" class="alert-link">
                        Minta tautan reset baru →
                    </a>
                <?php endif ?>
            </div>
        </div>
    <?php endif ?>

    <?php if ($tokenData): ?>
        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
            <input type="hidden" name="token" value="<?= bersihkan($token) ?>">

            <div class="mb-3">
                <label class="form-label fw-600">Password Baru</label>
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0">
                        <i class="fas fa-lock text-muted"></i>
                    </span>
                    <input type="password" name="password_baru" id="pwd1"
                           class="form-control border-start-0 border-end-0"
                           placeholder="Min. 8 karakter"
                           oninput="cekStrength(this.value)" required minlength="8">
                    <button type="button" class="input-group-text bg-light"
                            onclick="toggle('pwd1','eye1')">
                        <i class="fas fa-eye text-muted" id="eye1"></i>
                    </button>
                </div>
                <div class="mt-1">
                    <div class="strength-bar" id="sBar" style="width:0%"></div>
                    <span id="sText" style="font-size:11px"></span>
                </div>
            </div>

            <div class="mb-4">
                <label class="form-label fw-600">Konfirmasi Password Baru</label>
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0">
                        <i class="fas fa-lock text-muted"></i>
                    </span>
                    <input type="password" name="password_ulang" id="pwd2"
                           class="form-control border-start-0 border-end-0"
                           placeholder="Ulangi password" required minlength="8">
                    <button type="button" class="input-group-text bg-light"
                            onclick="toggle('pwd2','eye2')">
                        <i class="fas fa-eye text-muted" id="eye2"></i>
                    </button>
                </div>
            </div>

            <button type="submit" class="btn btn-warning w-100 py-2 fw-700" style="border-radius:10px">
                <i class="fas fa-check-circle me-2"></i>Simpan Password Baru
            </button>
        </form>
    <?php endif ?>

    <div class="text-center mt-4">
        <a href="<?= APP_URL ?>/auth/login.php"
           class="text-muted text-decoration-none d-inline-flex align-items-center gap-1"
           style="font-size:13px">
            <i class="fas fa-arrow-left"></i> Kembali ke Halaman Masuk
        </a>
    </div>

</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggle(id, eye) {
    const i = document.getElementById(id);
    const e = document.getElementById(eye);
    i.type  = i.type === 'password' ? 'text' : 'password';
    e.className = i.type === 'text' ? 'fas fa-eye-slash text-muted' : 'fas fa-eye text-muted';
}
function cekStrength(v) {
    let s = 0;
    if (v.length >= 8)           s++;
    if (/[A-Z]/.test(v))         s++;
    if (/[0-9]/.test(v))         s++;
    if (/[^A-Za-z0-9]/.test(v)) s++;
    const cfg = [
        ['0%','','#e2e8f0',''],
        ['25%','Lemah','#ef4444','#ef4444'],
        ['50%','Cukup','#f97316','#f97316'],
        ['75%','Kuat','#22c55e','#22c55e'],
        ['100%','Sangat Kuat','#15803d','#15803d'],
    ];
    const [w, lbl, bg, col] = cfg[s];
    const bar  = document.getElementById('sBar');
    const txt  = document.getElementById('sText');
    bar.style.width      = w;
    bar.style.background = bg;
    txt.textContent      = lbl;
    txt.style.color      = col;
}
</script>
</body>
</html>
