<?php
// Guard khusus pemilik: require SETELAH bootstrap.php
// Memastikan halaman karyawan/* hanya bisa dibuka pemilik.
$base = $base ?? './';

require_once __DIR__ . '/auth.php';

$roleSaatIni = $_SESSION['role'] ?? '';
if ($roleSaatIni !== 'pemilik' && $roleSaatIni !== 'admin') {
    $_SESSION['flash_error'] = 'Anda tidak memiliki akses ke halaman ini.';
    header('Location: ' . $base . 'dashboard');
    exit;
}