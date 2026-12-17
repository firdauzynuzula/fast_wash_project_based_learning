<?php
require_once __DIR__ . '/../includes/bootstrap.php';
define('AUTH_ROLE_PEMILIK', true);
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/koneksi.php';

// Pastikan form dikirim menggunakan POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: list');
    exit;
}

csrf_check();

$hasil = daftarkan_karyawan(
    $pdo,
    trim($_POST['nama'] ?? ''),
    trim($_POST['username'] ?? ''),
    trim($_POST['no_telepon'] ?? ''),
    (string) ($_POST['password'] ?? ''),
    trim($_POST['email'] ?? '')
);

header('Location: list?status=' . ($hasil['success'] ? 'success' : $hasil['code']));
exit;