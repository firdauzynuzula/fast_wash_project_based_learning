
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
$id_pelanggan = filter_input(INPUT_POST, 'id_pelanggan', FILTER_VALIDATE_INT);
$nama = trim($_POST['nama'] ?? '');
$no_telepon = trim($_POST['no_telepon'] ?? '');

// Validasi input
if (!$id_pelanggan || $nama === '' || $no_telepon === '') {
    header('Location: list?status=invalid');
    exit;
}

// Update data pelanggan di PostgreSQL
try {
    $sql = "UPDATE pelanggan
            SET nama = :nama,
                no_telepon = :no_telepon
            WHERE id_pelanggan = :id_pelanggan";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        ':nama' => $nama,
        ':no_telepon' => $no_telepon,
        ':id_pelanggan' => $id_pelanggan
    ]);

    if ($stmt->rowCount() === 0) {
        header('Location: list?status=notfound');
        exit;
    }

    header('Location: list?status=updated');
    exit;

} catch (PDOException $e) {

    // Jika nomor telepon sudah digunakan
    if ($e->getCode() === '23505') {
        header('Location: list?status=duplicate');
        exit;
    }

    error_log($e->getMessage());
    header('Location: list?status=error');
    exit;
}
