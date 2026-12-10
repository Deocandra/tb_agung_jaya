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

$error = '';
$csrf  = generateCSRF();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid. Silakan refresh halaman.';
    } else {
        $email    = trim($_POST['email']    ?? '');
        $password = $_POST['password']      ?? '';

        if (empty($email) || empty($password)) {
            $error = 'Email dan password wajib diisi.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Format email tidak valid.';
        } else {
            $db   = getDB();
            $stmt = $db->prepare('SELECT * FROM pengguna WHERE email = ? AND aktif = 1 LIMIT 1');
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password'])) {
                session_regenerate_id(true);
                $_SESSION['pengguna_id']   = $user['id'];
                $_SESSION['pengguna_nama'] = $user['nama'];
                sinkronkanKeranjangGuestKeDB($db, (int)$user['id']);

                $redirect = sanitizeRedirectUrl($_SESSION['redirect_after_login'] ?? '', APP_URL);
                unset($_SESSION['redirect_after_login']);
                header('Location: ' . $redirect);
                exit;
            } else {
                $error = 'Email atau password salah.';
                sleep(1);
            }
        }
    }
}

// Pesan sukses dari reset password
$sukses = (isset($_GET['reset']) && $_GET['reset'] === 'ok')
    ? 'Password berhasil direset. Silakan masuk.'
    : '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
    <style>
        body {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 55%, #1e3a5f 100%);
            min-height: 100vh;
        }
        .auth-card {
            background: white;
            border-radius: 20px;
            padding: 40px;
            max-width: 440px;
            width: 100%;
            box-shadow: 0 20px 60px rgba(0,0,0,.35);
        }
        .auth-logo { font-size: 30px; font-weight: 800; color: #1e293b; }
        .auth-logo span { color: #f59e0b; }

        /* Pembatas "atau" */
        .divider-text {
            text-align: center; position: relative;
            color: #94a3b8; font-size: 13px;
        }
        .divider-text::before,
        .divider-text::after {
            content: '';
            display: inline-block;
            width: 38%; height: 1px;
            background: #e2e8f0;
            vertical-align: middle;
        }
        .divider-text::before { margin-right: 10px; }
        .divider-text::after  { margin-left: 10px; }

        /* Tautan lupa password */
        .lupa-pass-link {
            font-size: 13px;
            color: #f59e0b;
            text-decoration: none;
            font-weight: 600;
            transition: color .2s;
        }
        .lupa-pass-link:hover { color: #d97706; text-decoration: underline; }
    </style>
</head>
<body class="d-flex align-items-center justify-content-center py-5">
<div class="auth-card">

    <!-- Logo -->
    <div class="text-center mb-4">
        <div class="auth-logo mb-1">
            <i class="fas fa-hard-hat" style="color:#f59e0b"></i>
            TB.<span> AGUNG JAYA</span>
        </div>
        <p class="text-muted mb-0" style="font-size:14px">Masuk ke akun Anda</p>
    </div>

    <!-- Pesan sukses reset password -->
    <?php if ($sukses): ?>
        <div class="alert alert-success d-flex align-items-center gap-2 mb-3">
            <i class="fas fa-check-circle"></i>
            <?= bersihkan($sukses) ?>
        </div>
    <?php endif ?>

    <!-- Pesan error -->
    <?php if ($error): ?>
        <div class="alert alert-danger d-flex align-items-center gap-2 mb-3">
            <i class="fas fa-exclamation-circle"></i>
            <?= bersihkan($error) ?>
        </div>
    <?php endif ?>

    <!-- Form Login -->
    <form method="POST" action="">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">

        <!-- Email -->
        <div class="mb-3">
            <label class="form-label fw-600">Email</label>
            <div class="input-group">
                <span class="input-group-text bg-light border-end-0">
                    <i class="fas fa-envelope text-muted"></i>
                </span>
                <input type="email" name="email" class="form-control border-start-0"
                       placeholder="email@contoh.com"
                       value="<?= bersihkan($_POST['email'] ?? '') ?>"
                       required autofocus>
            </div>
        </div>

        <!-- Password + Lupa Password -->
        <div class="mb-2">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <label class="form-label mb-0 fw-600">Password</label>
                <!-- ✅ TAUTAN LUPA PASSWORD — ditambahkan di sini -->
                <a href="<?= APP_URL ?>/auth/lupa-password.php"
                   class="lupa-pass-link">
                    <i class="fas fa-key me-1" style="font-size:11px"></i>
                    Lupa Password?
                </a>
            </div>
            <div class="input-group">
                <span class="input-group-text bg-light border-end-0">
                    <i class="fas fa-lock text-muted"></i>
                </span>
                <input type="password" name="password" id="pwd"
                       class="form-control border-start-0 border-end-0"
                       placeholder="••••••••" required>
                <button type="button" class="input-group-text bg-light" onclick="togglePwd()">
                    <i class="fas fa-eye text-muted" id="eyeIcon"></i>
                </button>
            </div>
        </div>

        <!-- Ingat saya (opsional UX) -->
        <div class="mb-4 mt-1">
            <div class="form-check">
                <input type="checkbox" name="ingat" id="ingat" class="form-check-input">
                <label class="form-check-label text-muted" for="ingat" style="font-size:13px">
                    Ingat saya di perangkat ini
                </label>
            </div>
        </div>

        <button type="submit" class="btn btn-warning w-100 py-2 fw-700" style="border-radius:10px">
            <i class="fas fa-sign-in-alt me-2"></i>Masuk
        </button>
    </form>

    <div class="divider-text my-4">atau</div>

    <div class="text-center">
        <p class="mb-2" style="font-size:14px">Belum punya akun?
            <a href="<?= APP_URL ?>/auth/register.php"
               class="fw-600 text-decoration-none" style="color:#f59e0b">
                Daftar Sekarang
            </a>
        </p>
        <a href="<?= APP_URL ?>"
           class="btn btn-link text-muted mt-1 d-inline-flex align-items-center gap-1"
           style="font-size:13px">
            <i class="fas fa-arrow-left"></i> Kembali ke Beranda
        </a>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
function togglePwd() {
    const inp  = document.getElementById('pwd');
    const icon = document.getElementById('eyeIcon');
    if (inp.type === 'password') {
        inp.type = 'text';
        icon.className = 'fas fa-eye-slash text-muted';
    } else {
        inp.type = 'password';
        icon.className = 'fas fa-eye text-muted';
    }
}
</script>
</body>
</html>
