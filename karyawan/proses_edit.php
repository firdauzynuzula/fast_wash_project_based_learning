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

// Ambil data dari form
$id       = filter_var($_POST['id_pengguna'] ?? '', FILTER_VALIDATE_INT);
$nama     = trim($_POST['nama'] ?? '');
$username = strtolower(trim($_POST['username'] ?? ''));
$telepon  = normalisasi_telepon(trim($_POST['no_telepon'] ?? ''));
$email    = strtolower(trim($_POST['email'] ?? ''));
$password = (string) ($_POST['password'] ?? '');

// Validasi input
if (!$id || $nama === '' || mb_strlen($nama) > 100
    || $telepon === '' || strlen($telepon) > 20
    || !username_valid($username)
    || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL))) {
    header('Location: list?status=edit_invalid');
    exit;
}

if ($password !== '' && strlen($password) < 8) {
    header('Location: list?status=edit_weak_password');
    exit;
}

try {
    // Pastikan target memang akun karyawan
    $cek = $pdo->prepare("SELECT 1 FROM pengguna WHERE id_pengguna = :id AND role = 'karyawan'");
    $cek->execute([':id' => $id]);
    if (!$cek->fetchColumn()) {
        header('Location: list?status=edit_notfound');
        exit;
    }

    // Cek duplikasi terhadap akun lain
    $stmt = $pdo->prepare("SELECT 1 FROM pengguna WHERE LOWER(username) = :v AND id_pengguna <> :id LIMIT 1");
    $stmt->execute([':v' => $username, ':id' => $id]);
    if ($stmt->fetchColumn()) {
        header('Location: list?status=edit_dup_username');
        exit;
    }

    if ($email !== '') {
        $stmt = $pdo->prepare("SELECT 1 FROM pengguna WHERE LOWER(email) = :v AND id_pengguna <> :id LIMIT 1");
        $stmt->execute([':v' => $email, ':id' => $id]);
        if ($stmt->fetchColumn()) {
            header('Location: list?status=edit_dup_email');
            exit;
        }
    }

    $stmt = $pdo->prepare("SELECT 1 FROM pengguna WHERE no_telepon = :v AND id_pengguna <> :id LIMIT 1");
    $stmt->execute([':v' => $telepon, ':id' => $id]);
    if ($stmt->fetchColumn()) {
        header('Location: list?status=edit_dup_telepon');
        exit;
    }

    $pdo->beginTransaction();

    $sql = "UPDATE pengguna
               SET nama = :nama, username = :username, no_telepon = :telepon, email = :email";
    $params = [
        ':nama'     => $nama,
        ':username' => $username,
        ':telepon'  => $telepon,
        ':email'    => $email !== '' ? $email : null,
        ':id'       => $id,
    ];

    if ($password !== '') {
        $sql .= ", password_hash = :hash";
        $params[':hash'] = password_hash($password, PASSWORD_BCRYPT);
    }

    $sql .= " WHERE id_pengguna = :id AND role = 'karyawan'";
    $pdo->prepare($sql)->execute($params);

    // Jika kata sandi diganti, akhiri semua sesi aktif karyawan tersebut
    if ($password !== '') {
        $pdo->prepare("UPDATE sesi_login SET waktu_logout = NOW() WHERE id_pengguna = :id AND waktu_logout IS NULL")
            ->execute([':id' => $id]);
    }

    $pdo->commit();

    // Catat log (gagal mencatat tidak boleh membatalkan perubahan)
    try {
        catat_log_aktifitas($pdo, 'Keamanan', 'UBAH_KARYAWAN', "Pemilik memperbarui data akun karyawan {$nama} (@{$username})");
    } catch (Throwable $e) {
        error_log('Log ubah karyawan gagal: ' . $e->getMessage());
    }

    header('Location: list?status=edit_success');
    exit;

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($e->getCode() === '23505') {
        header('Location: list?status=edit_dup_username');
        exit;
    }

    error_log($e->getMessage());
    header('Location: list?status=edit_error');
    exit;
}