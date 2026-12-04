<?php
/**
 * Fast Wash - Router & Dispatcher Modul Pengaturan
 * Mengatur autentikasi, otorisasi peran pemilik, dan pemetaan rute internal modul Pengaturan.
 */

require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';

// Otorisasi ketat: hanya pemilik (dan alias sesi lama admin) yang berhak mengakses modul Pengaturan.
if (!in_array($_SESSION['role'] ?? '', ['pemilik', 'admin'], true)) {
    header('Location: ' . $base . 'dashboard');
    exit;
}

require_once __DIR__ . '/model.php';
require_once __DIR__ . '/controller.php';

// Pastikan $route global terisi agar sidebar menandai menu Pengaturan sebagai aktif.
$route  = $GLOBALS['route'] = $route ?? 'pengaturan';
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

$postHandlers = [
    'pengaturan/proses_tambah' => 'pengaturan_controller_tambah',
    'pengaturan/proses_edit'   => 'pengaturan_controller_edit',
    'pengaturan/hapus'         => 'pengaturan_controller_hapus',
];

if (in_array($route, ['pengaturan', 'pengaturan/index'], true)) {
    pengaturan_controller_index($pdo, $base);
} elseif (isset($postHandlers[$route])) {
    if ($method !== 'POST') {
        pengaturan_redirect_index($base);
    }
    $postHandlers[$route]($pdo, $base);
} else {
    pengaturan_redirect_index($base);
}
