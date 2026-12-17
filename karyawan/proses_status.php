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

$id   = filter_var($_POST['id_pengguna'] ?? '', FILTER_VALIDATE_INT);
$aksi = (string) ($_POST['aksi'] ?? '');

if (!$id || !in_array($aksi, ['aktif', 'nonaktif'], true)) {
    header('Location: list?status=status_error');
    exit;
}

try {
    // Hanya akun berperan karyawan yang bisa diubah statusnya
    $stmt = $pdo->prepare("SELECT nama, username FROM pengguna WHERE id_pengguna = :id AND role = 'karyawan'");
    $stmt->execute([':id' => $id]);
    $target = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$target) {
        header('Location: list?status=edit_notfound');
        exit;
    }

    $aktif = $aksi === 'aktif';

    $pdo->beginTransaction();

    $pdo->prepare("UPDATE pengguna SET is_active = :aktif WHERE id_pengguna = :id AND role = 'karyawan'")
        ->execute([':aktif' => $aktif ? 'true' : 'false', ':id' => $id]);

    // Nonaktif: akhiri semua sesi login yang masih aktif
    if (!$aktif) {
        $pdo->prepare("UPDATE sesi_login SET waktu_logout = NOW() WHERE id_pengguna = :id AND waktu_logout IS NULL")
            ->execute([':id' => $id]);
    }

    $pdo->commit();

    // Catat log (gagal mencatat tidak boleh membatalkan perubahan)
    try {
        catat_log_aktifitas(
            $pdo,
            'Keamanan',
            $aktif ? 'AKTIFKAN_KARYAWAN' : 'NONAKTIFKAN_KARYAWAN',
            ($aktif ? 'Pemilik mengaktifkan' : 'Pemilik menonaktifkan') . " akun karyawan {$target['nama']} (@{$target['username']})"
        );
    } catch (Throwable $e) {
        error_log('Log status karyawan gagal: ' . $e->getMessage());
    }

    header('Location: list?status=' . ($aktif ? 'aktif_success' : 'nonaktif_success'));
    exit;

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log($e->getMessage());
    header('Location: list?status=status_error');
    exit;
}