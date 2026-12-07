<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $base . 'pesanan');
    exit;
}

csrf_check();

$idPesanan    = (int) ($_POST['id_pesanan'] ?? 0);
$statusTujuan = strtolower(trim($_POST['status_tujuan'] ?? ''));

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

$nextMap = [
    'diterima'    => 'diproses',
    'diproses'    => 'selesai',
    'selesai'     => 'diambil',
    'diambil'     => null,
];

$idPetugas = ambil_id_petugas($pdo);

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare("
        SELECT id_pesanan, kode_pesanan, status, status_bayar
          FROM pesanan
         WHERE id_pesanan = :id
         FOR UPDATE
    ");
    $stmt->execute(['id' => $idPesanan]);
    $pesanan = $stmt->fetch();

    if (!$pesanan) {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'Pesanan tidak ditemukan.';
        header('Location: ' . $base . 'pesanan');
        exit;
    }

    $statusSekarang = strtolower($pesanan['status']);
    $statusBerikut  = $nextMap[$statusSekarang] ?? null;

    if ($statusBerikut === null || $statusTujuan !== $statusBerikut) {
        $pdo->rollBack();
        kembaliDetail($idPesanan, 'flash_error', 'Perubahan status tidak valid atau pesanan sudah berubah. Silakan muat ulang halaman.');
    }

    // Cek pelunasan hanya untuk pesanan ini (pesanan kilat boleh diambil jika sudah lunas tanpa menunggu pesanan reguler)
    if ($statusBerikut === 'diambil' && $pesanan['status_bayar'] !== 'lunas') {
        $pdo->rollBack();
        $_SESSION['flash_popup'] = "Pesanan {$pesanan['kode_pesanan']} belum dibayar, silakan lunasi terlebih dahulu sebelum diambil.";
        kembaliDetail($idPesanan, 'flash_error', "Pesanan {$pesanan['kode_pesanan']} belum dibayar, tidak dapat diambil.");
    }

    $upd = $pdo->prepare("
        UPDATE pesanan
           SET status = :status,
               waktu_selesai = CASE WHEN :status = 'selesai' AND waktu_selesai IS NULL THEN NOW() ELSE waktu_selesai END
         WHERE id_pesanan = :id
    ");
    $upd->execute(['status' => $statusBerikut, 'id' => $idPesanan]);

    $riwayat = $pdo->prepare("
        INSERT INTO riwayat_status_pesanan (id_pesanan, id_karyawan, status, waktu)
        VALUES (:id_pesanan, :id_karyawan, :status, NOW())
    ");
    $riwayat->execute([
        'id_pesanan'  => $idPesanan,
        'id_karyawan' => $idPetugas,
        'status'      => $statusBerikut,
    ]);

    $logStmt = $pdo->prepare("
        INSERT INTO log_aktifitas (id_pengguna, id_pesanan, waktu, kategori, aksi, deskripsi, ip_address)
        VALUES (:id_pengguna, :id_pesanan, NOW(), 'Status Pesanan', 'UBAH_STATUS', :deskripsi, :ip)
    ");
    $logStmt->execute([
        'id_pengguna' => $idPetugas,
        'id_pesanan'  => $idPesanan,
        'deskripsi'   => "Memperbarui status pesanan {$pesanan['kode_pesanan']} menjadi " . ucfirst($statusBerikut),
        'ip'          => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
    ]);

    $pdo->commit();

    kembaliDetail($idPesanan, 'flash_sukses', "Status pesanan {$pesanan['kode_pesanan']} berhasil diubah menjadi " . ucfirst($statusBerikut) . '.');

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    kembaliDetail($idPesanan, 'flash_error', 'Gagal mengubah status: ' . $e->getMessage());
}
