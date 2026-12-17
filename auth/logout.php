<?php
require_once __DIR__ . '/../includes/bootstrap.php';
define('AUTH_PUBLIC', true);
require_once __DIR__ . '/../includes/auth.php';

if (!empty($pdo)) {
    if (!empty($_SESSION['user_id'])) {
        try {
            catat_log_aktifitas(
                $pdo,
                'Keamanan',
                'LOGOUT',
                'Pengguna ' . ($_SESSION['nama'] ?? 'Staf') . ' keluar (logout) dari sistem'
            );
        } catch (Throwable $e) {
            error_log('Gagal mencatat log logout: ' . $e->getMessage());
        }
    }
    akhiri_sesi($pdo);
} else {
    session_destroy();
}

header('Location: ' . $base . '');
exit;
