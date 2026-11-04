<?php

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

if (cekAdminLogin()) { header('Location: ' . APP_URL . '/admin/index.php'); exit; }

$error = '';
$csrf  = generateCSRF();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';

        // Validasi Regex username
        if ($username && !preg_match(REGEX_USERNAME, $username)) {
            $error = 'Username hanya boleh berisi huruf dan angka, panjang 4–30 karakter.';
        } elseif ($username && $password) {
            $db   = getDB();
            $stmt = $db->prepare('SELECT * FROM admin WHERE username = ? AND aktif = 1');
            $stmt->execute([$username]);
            $admin = $stmt->fetch();

            if ($admin && password_verify($password, $admin['password'])) {
                session_regenerate_id(true);
                $_SESSION['admin_id']   = $admin['id'];
                $_SESSION['admin_nama'] = $admin['nama'];
                $_SESSION['admin_role'] = $admin['role'];

                $db->prepare('UPDATE admin SET last_login = NOW() WHERE id = ?')->execute([$admin['id']]);
                header('Location: ' . APP_URL . '/admin/index.php');
                exit;
            } else {
                $error = 'Username atau password salah.';
                sleep(1);
            }
        } else {
            $error = 'Isi username dan password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Admin — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { background:linear-gradient(135deg,#0f172a,#1e293b); min-height:100vh; font-family:'Poppins',sans-serif; }
        .login-box { background:white; border-radius:20px; padding:40px; max-width:400px; width:100%; box-shadow:0 20px 60px rgba(0,0,0,.35); }
    </style>
</head>
<body class="d-flex align-items-center justify-content-center">
<div class="login-box">
    <div class="text-center mb-4">
        <div style="font-size:48px;color:#f59e0b"><i class="fas fa-hard-hat"></i></div>
        <h5 class="fw-800 mt-2">Admin Panel</h5>
        <p class="text-muted small"><?= APP_NAME ?></p>
    </div>
    <?php if ($error): ?>
        <div class="alert alert-danger small"><i class="fas fa-exclamation-circle me-2"></i><?= bersihkan($error) ?></div>
    <?php endif ?>
    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= $csrf ?>">
        <div class="mb-3">
            <label class="form-label fw-600">Username</label>
            <div class="input-group">
                <span class="input-group-text"><i class="fas fa-user text-muted"></i></span>
                <input type="text" name="username" class="form-control" required autofocus
                       value="<?= bersihkan($_POST['username'] ?? '') ?>"
                       pattern="[a-zA-Z0-9]{4,30}" title="Huruf dan angka saja, 4-30 karakter"
                       data-validate="username" data-label="Username">
            </div>
        </div>
        <div class="mb-4">
            <label class="form-label fw-600">Password</label>
            <div class="input-group">
                <span class="input-group-text"><i class="fas fa-lock text-muted"></i></span>
                <input type="password" name="password" class="form-control" required>
            </div>
        </div>
        <button type="submit" class="btn w-100 py-2 fw-700" style="background:#f59e0b;color:white">
            <i class="fas fa-sign-in-alt me-2"></i>Masuk
        </button>
    </form>
    <div class="text-center mt-3">
        <a href="<?= APP_URL ?>" class="text-muted small"><i class="fas fa-arrow-left me-1"></i>Kembali ke Toko</a>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
