<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');

function jsonKeluar(array $data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonKeluar(['ok' => false, 'message' => 'Metode tidak diizinkan.'], 405);
}

csrf_check();

$nama    = trim($_POST['nama'] ?? '');
$telepon = trim($_POST['telepon'] ?? '');

if ($nama === '') {
    jsonKeluar(['ok' => false, 'message' => 'Nama lengkap wajib diisi.'], 422);
}
if ($telepon === '') {
    jsonKeluar(['ok' => false, 'message' => 'Nomor WhatsApp wajib diisi.'], 422);
}
if (!preg_match('/^[0-9+\-\s()]{8,20}$/', $telepon)) {
    jsonKeluar(['ok' => false, 'message' => 'Format nomor WhatsApp tidak valid.'], 422);
}

$telBersih = normalisasi_telepon($telepon);
if ($telBersih === '') {
    jsonKeluar(['ok' => false, 'message' => 'Format nomor WhatsApp tidak valid.'], 422);
}

try {
    $stmtCek = $pdo->prepare("SELECT id_pengguna FROM pengguna WHERE no_telepon = :telp LIMIT 1");
    $stmtCek->execute([':telp' => $telBersih]);
    if ($stmtCek->fetch()) {
        jsonKeluar(['ok' => false, 'message' => 'Nomor WhatsApp sudah terdaftar di sistem.'], 409);
    }

    $idRole = (int) ($pdo->query("SELECT id_role FROM role WHERE nama_role = 'pelanggan' LIMIT 1")->fetchColumn() ?: 3);

    $stmt = $pdo->prepare(
        "INSERT INTO pengguna (id_role, nama, no_telepon, is_active, waktu_dibuat)
         VALUES (:id_role, :nama, :telp, TRUE, NOW())
         RETURNING id_pengguna"
    );
    $stmt->execute([
        ':id_role' => $idRole,
        ':nama'    => $nama,
        ':telp'    => $telBersih,
    ]);
    $id = (int) $stmt->fetchColumn();

    jsonKeluar([
        'ok'   => true,
        'id'   => $id,
        'nama' => $nama,
        'telp' => $telBersih,
    ]);
} catch (Exception $e) {
    jsonKeluar(['ok' => false, 'message' => 'Gagal menyimpan pelanggan: ' . $e->getMessage()], 500);
}
