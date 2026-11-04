<?php
// FILE: admin/logout.php
require_once __DIR__ . '/../config/db.php';
$_SESSION = [];
session_destroy();
header('Location: ' . APP_URL . '/admin/login.php');
exit;
