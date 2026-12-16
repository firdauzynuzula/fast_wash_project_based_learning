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
$id         = filter_var($_POST['id_pelanggan'] ?? '', FILTER_VALIDATE_INT);
$nama       = trim($_POST['nama'] ?? '');
$no_telepon = trim($_POST['no_telepon'] ?? '');

// Validasi input
if (!$id || $nama === '' || $no_telepon === ''
    || mb_strlen($nama) > 100 || mb_strlen($no_telepon) > 20) {
    header('Location: list?status=edit_invalid');
    exit;
}

// Perbarui data di PostgreSQL
try {
    // Ambil data lama terlebih dahulu untuk memastikan keberadaan data & audit trail
    $stmtLama = $pdo->prepare("SELECT nama, no_telepon FROM pelanggan WHERE id_pelanggan = :id");
    $stmtLama->execute([':id' => $id]);
    $pelangganLama = $stmtLama->fetch();

    if (!$pelangganLama) {
        header('Location: list?status=edit_notfound');
        exit;
    }

    $sql = "UPDATE pelanggan
               SET nama = :nama, no_telepon = :no_telepon
             WHERE id_pelanggan = :id";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':nama'       => $nama,
        ':no_telepon' => $no_telepon,
        ':id'         => $id,
    ]);

    $namaLama = (string) ($pelangganLama['nama'] ?? '');
    $telpLama = (string) ($pelangganLama['no_telepon'] ?? '');
    $perubahan = [];
    if ($namaLama !== $nama) {
        $perubahan[] = "Nama: {$namaLama} -> {$nama}";
    }
    if ($telpLama !== $no_telepon) {
        $perubahan[] = "No. HP: {$telpLama} -> {$no_telepon}";
    }
    $deskripsiLog = !empty($perubahan)
        ? "Memperbarui data pelanggan #{$id} (" . implode(', ', $perubahan) . ")"
        : "Memperbarui data pelanggan #{$id}: {$nama} ({$no_telepon})";

    catat_log_aktifitas(
        $pdo,
        'Operasional',
        'EDIT_PELANGGAN',
        $deskripsiLog
    );

    header('Location: list?status=edit_success');
    exit;

} catch (PDOException $e) {

    // Nomor telepon sudah dipakai pelanggan lain
    if ($e->getCode() === '23505') {
        header('Location: list?status=edit_duplicate');
        exit;
    }

    error_log($e->getMessage());
    header('Location: list?status=edit_error');
    exit;
}