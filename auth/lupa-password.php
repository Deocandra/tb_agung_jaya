<?php
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/functions.php';

if (cekLogin()) { header('Location: ' . APP_URL); exit; }

$sukses = $error = '';
$csrf   = generateCSRF();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validasiCSRF($_POST['csrf_token'] ?? '')) {
        $error = 'Token keamanan tidak valid.';
    } else {
        $email = trim($_POST['email'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Masukkan alamat email yang valid.';
        } else {
            $db   = getDB();
            $stmt = $db->prepare('SELECT id, nama FROM pengguna WHERE email = ? AND aktif = 1 LIMIT 1');
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            // Selalu tampilkan pesan sukses meski email tidak ditemukan
            // (mencegah user enumeration / email harvesting)
            if ($user) {
                // Buat token unik yang aman
                $token     = bin2hex(random_bytes(32));
                $kadaluarsa = date('Y-m-d H:i:s', strtotime('+1 hour'));

                // Hapus token lama milik user ini
                $db->prepare('DELETE FROM token_reset_password WHERE pengguna_id = ?')
                   ->execute([$user['id']]);

                // Simpan token baru
                $db->prepare(
                    'INSERT INTO token_reset_password (pengguna_id, token, kadaluarsa)
                     VALUES (?, ?, ?)'
                )->execute([$user['id'], $token, $kadaluarsa]);

                // URL reset password
                $resetUrl = APP_URL . '/auth/reset-password.php?token=' . $token;

                // =========================================================
                // Kirim email (gunakan PHPMailer atau fungsi mail() bawaan)
                // Uncomment dan sesuaikan jika sudah ada konfigurasi SMTP
                // =========================================================
                // mail(
                //     $email,
                //     'Reset Password — ' . APP_NAME,
                //     "Klik tautan berikut untuk mereset password Anda:\n\n$resetUrl\n\n" .
                //     "Tautan berlaku 1 jam. Abaikan jika Anda tidak meminta reset.",
                //     "From: noreply@tbagungjaya.com"
                // );

                // Untuk tahap development: tampilkan link reset langsung
                // Hapus baris ini di production!
                $_SESSION['dev_reset_url'] = $resetUrl;
            }

            $sukses = 'Jika email terdaftar, tautan reset password telah dikirim. Periksa kotak masuk Anda.';
        }
    }
}

// Ambil URL debug (hanya development)
$devResetUrl = $_SESSION['dev_reset_url'] ?? null;
unset($_SESSION['dev_reset_url']);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Lupa Password — <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/style.css">
    <style>
        body {
            background: linear-gradient(135deg, #0f172a 0%, #1e293b 55%, #1e3a5f 100%);
            min-height: 100vh;
            font-family: 'Poppins', sans-serif;
        }
        .auth-card {
            background: white;
            border-radius: 20px;
            padding: 40px;
            max-width: 440px;
            width: 100%;
            box-shadow: 0 20px 60px rgba(0,0,0,.35);
        }
        .icon-box {
            width: 72px; height: 72px;
            background: #fef3c7;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            margin: 0 auto 16px;
            font-size: 30px; color: #f59e0b;
        }
        .step-item {
            
            display: flex; 
            align-items: center; /* Mengubah flex-start ke center agar nomor dan teks sejajar */
            gap: 12px;
            padding: 12px 0; /* Memberi sedikit ruang napas */
            border-bottom: 1px solid #f9fafb;
            font-size: 13px;
            width: 100%; /* Memastikan border hanya selebar kontainer */
            box-sizing: border-box; /* Mencegah padding merusak lebar */
}
        /* Menghapus paksa garis yang muncul otomatis */
        .step-item::before, 
        .step-item::after {
            content: none !important;
            display: none !important;
}
        .step-item:last-child { 
            border-bottom: none; 
        }

        .step-num {
            width: 24px; 
            height: 24px; 
            border-radius: 50%;
            background: #f59e0b; 
            color: white;
            display: flex; 
            align-items: center; 
            justify-content: center;
            font-size: 11px; 
            font-weight: 700; 
            flex-shrink: 0; /* Mencegah lingkaran menjadi gepeng */
}
        
    </style>
</head>
<body class="d-flex align-items-center justify-content-center py-5">
<div class="auth-card">

    <!-- Ikon & judul -->
    <div class="text-center mb-4">
        <div class="icon-box">
            <i class="fas fa-unlock-alt"></i>
        </div>
        <h5 class="fw-800 mb-1" style="color:#1e293b">Lupa Password?</h5>
        <p class="text-muted mb-0" style="font-size:13px">
            Masukkan email Anda dan kami akan mengirimkan tautan untuk mereset password.
        </p>
    </div>

    <?php if ($sukses): ?>
        <!-- Tampilan sukses -->
        <div class="alert alert-success d-flex align-items-center gap-2 mb-4">
            <i class="fas fa-check-circle fa-lg"></i>
            <div><?= bersihkan($sukses) ?></div>
        </div>

        

        <div class="bg-light rounded-3 p-3 mb-4">
            <div class="fw-600 mb-2" style="font-size:13px">Langkah selanjutnya:</div>
            <div class="step-item">
                <div class="step-num">1</div>
                <div>Periksa kotak masuk email Anda (termasuk folder spam)</div>
            </div>
            <div class="step-item">
                <div class="step-num">2</div>
                <div>Klik tautan reset password dalam email</div>
            </div>
            <div class="step-item">
                <div class="step-num">3</div>
                <div>Buat password baru yang kuat</div>
            </div>
        </div>

        <a href="<?= APP_URL ?>/auth/lupa-password.php"
           class="btn btn-outline-warning w-100 mb-2 fw-600">
            <i class="fas fa-redo me-2"></i>Kirim Ulang Email
        </a>

    <?php else: ?>
        <!-- Form input email -->
        <?php if ($error): ?>
            <div class="alert alert-danger d-flex align-items-center gap-2 mb-3">
                <i class="fas fa-exclamation-circle"></i>
                <?= bersihkan($error) ?>
            </div>
        <?php endif ?>

        <form method="POST" action="">
            <input type="hidden" name="csrf_token" value="<?= $csrf ?>">

            <div class="mb-4">
                <label class="form-label fw-600">Alamat Email</label>
                <div class="input-group">
                    <span class="input-group-text bg-light border-end-0">
                        <i class="fas fa-envelope text-muted"></i>
                    </span>
                    <input type="email" name="email" class="form-control border-start-0"
                           placeholder="email@contoh.com"
                           value="<?= bersihkan($_POST['email'] ?? '') ?>"
                           required autofocus>
                </div>
                <div class="form-text">Masukkan email yang Anda gunakan saat mendaftar.</div>
            </div>

            <button type="submit" class="btn btn-warning w-100 py-2 fw-700" style="border-radius:10px">
                <i class="fas fa-paper-plane me-2"></i>Kirim Tautan Reset
            </button>
        </form>
    <?php endif ?>

    <!-- Kembali ke login -->
    <div class="text-center mt-4">
        <a href="<?= APP_URL ?>/auth/login.php"
           class="text-muted text-decoration-none d-inline-flex align-items-center gap-1"
           style="font-size:13px">
            <i class="fas fa-arrow-left"></i> Kembali ke Halaman Masuk
        </a>
    </div>

</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
