<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/koneksi.php';

// Pastikan form dikirim menggunakan POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: list');
    exit;
}

// Validasi CSRF jika fungsi tersedia di project
if (function_exists('csrf_check')) {
    csrf_check();
}

// Ambil data dari form
$nama = trim($_POST['nama'] ?? '');
$no_telepon = trim($_POST['no_telepon'] ?? '');

// Validasi input
if ($nama === '' || $no_telepon === '') {
    header('Location: list?status=invalid');
    exit;
}

// Simpan data ke PostgreSQL
try {
    $sql = "INSERT INTO pelanggan (nama, no_telepon)
            VALUES (:nama, :no_telepon)";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':nama' => $nama,
        ':no_telepon' => $no_telepon
    ]);

    catat_log_aktifitas(
        $pdo,
        'Operasional',
        'TAMBAH_PELANGGAN',
        "Mendaftarkan pelanggan baru {$nama} ({$no_telepon})"
    );

    // Jika berhasil
    header('Location: list?status=success');
    exit;

} catch (PDOException $e) {

    // Jika nomor telepon sudah digunakan
    if ($e->getCode() === '23505') {
        header('Location: list?status=duplicate');
        exit;
    }

    // Jika terjadi kesalahan lainnya
    error_log($e->getMessage());
    header('Location: list?status=error');
    exit;
}
