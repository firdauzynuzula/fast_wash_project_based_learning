<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $base . 'pesanan');
    exit;
}

csrf_check();

$idPesanan = (int) ($_POST['id_pesanan'] ?? 0);

function kembaliDetail(int $id, string $kunci, string $pesan): void
{
    global $base;
    $_SESSION[$kunci] = $pesan;
    header('Location: ' . $base . 'pesanan/detail?id=' . $id);
    exit;
}

if ($idPesanan <= 0) {
    $_SESSION['flash_error'] = 'Pesanan tidak valid.';
    header('Location: ' . $base . 'pesanan');
    exit;
}

$prevMap = [
    'diterima'    => null,
    'diproses'    => 'diterima',
    'selesai'     => 'diproses',
    'diambil'     => 'selesai',
];

$idPetugas = ambil_id_petugas($pdo);

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("SELECT kode_pesanan, status FROM pesanan WHERE id_pesanan = :id FOR UPDATE");
    $stmt->execute(['id' => $idPesanan]);
    $row = $stmt->fetch();

    if (!$row) {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'Pesanan tidak ditemukan.';
        header('Location: ' . $base . 'pesanan');
        exit;
    }

    $statusSekarang = strtolower($row['status']);
    $statusSebelum  = $prevMap[$statusSekarang] ?? null;

    if ($statusSebelum === null) {
        $pdo->rollBack();
        kembaliDetail($idPesanan, 'flash_error', 'Status pesanan sudah berada di tahap awal.');
    }

    $upd = $pdo->prepare("UPDATE pesanan SET status = :status WHERE id_pesanan = :id");
    $upd->execute(['status' => $statusSebelum, 'id' => $idPesanan]);

    $riwayat = $pdo->prepare("
        INSERT INTO riwayat_status_pesanan (id_pesanan, id_karyawan, status, waktu)
        VALUES (:id_pesanan, :id_karyawan, :status, NOW())
    ");
    $riwayat->execute([
        'id_pesanan'  => $idPesanan,
        'id_karyawan' => $idPetugas,
        'status'      => $statusSebelum,
    ]);

    $pdo->commit();

    kembaliDetail($idPesanan, 'flash_sukses', "Status pesanan {$row['kode_pesanan']} dikembalikan ke " . ucfirst($statusSebelum) . '.');

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    kembaliDetail($idPesanan, 'flash_error', 'Gagal mengembalikan status: ' . $e->getMessage());
}
