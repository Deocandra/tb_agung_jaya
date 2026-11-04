<?php
// FILE: auth/logout.php — Hapus session dan redirect ke beranda
require_once __DIR__ . '/../config/db.php';
$_SESSION = [];
session_destroy();
header('Location: ' . APP_URL);
exit;
