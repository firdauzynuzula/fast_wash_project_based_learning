<?php
// Guard: require SETELAH bootstrap.php di setiap entry yang butuh login.
// Harus dipanggil sebelum output apa pun agar header() masih bisa.
$base = $base ?? './';

require_once __DIR__ . '/auth_db.php';

if (empty($pdo)) {
    require_once __DIR__ . '/koneksi.php';
}

if (!isset($_SESSION['user_id'])) {
    if (!empty($pdo) && pulihkan_dari_cookie($pdo)) {
        // Sesi berhasil dipulihkan dari remember-me cookie
    } else {
        header('Location: ' . $base . '');
        exit;
    }
} elseif (!empty($pdo) && !empty($_SESSION['id_sesion'])) {
    // Pastikan akun masih aktif dan sesi belum diakhiri (mis. akun dinonaktifkan pemilik)
    try {
        $cekSesi = $pdo->prepare(
            "SELECT 1
               FROM sesi_login s
               JOIN pengguna u ON u.id_pengguna = s.id_pengguna
              WHERE s.id_sesion = :id
                AND s.waktu_logout IS NULL
                AND u.is_active = TRUE
              LIMIT 1"
        );
        $cekSesi->execute([':id' => (int) $_SESSION['id_sesion']]);

        if (!$cekSesi->fetchColumn()) {
            hapus_cookie_remember();
            $_SESSION = ['flash_error' => 'Sesi Anda telah berakhir atau akun dinonaktifkan.'];
            header('Location: ' . $base . '');
            exit;
        }
    } catch (Throwable $e) {
        error_log('Gagal memeriksa sesi: ' . $e->getMessage());
    }
}