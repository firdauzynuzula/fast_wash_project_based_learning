<?php
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $base . 'pesanan');
    exit;
}

csrf_check();

$idPesanan = (int) ($_POST['id_pesanan'] ?? 0);
$metode    = strtolower(trim($_POST['metode'] ?? 'tunai'));
$redirect  = trim($_POST['redirect'] ?? '');

if (!in_array($metode, ['tunai', 'qris', 'transfer'], true)) {
    $metode = 'tunai';
}

$stmt = $pdo->prepare("SELECT id_pesanan, kode_pesanan, total_harga, status_bayar FROM pesanan WHERE id_pesanan = :id");
$stmt->execute(['id' => $idPesanan]);
$pesanan = $stmt->fetch();

if (!$pesanan) {
    $_SESSION['flash_error'] = 'Pesanan tidak ditemukan.';
    header('Location: ' . $base . 'pesanan');
    exit;
}

if ($pesanan['status_bayar'] === 'lunas') {
    $_SESSION['flash_sukses'] = "Pesanan {$pesanan['kode_pesanan']} sudah berstatus Lunas.";
    $target = $redirect ? ($base . $redirect) : ($base . 'pesanan');
    header('Location: ' . $target);
    exit;
}

$idKaryawan = ambil_id_karyawan_sesi($pdo);

try {
    // Catat ke riwayat_transaksi
    // Trigger trg_transaksi_sinkron_bayar di PostgreSQL akan otomatis mengupdate status_bayar di tabel pesanan menjadi 'lunas'
    $stmtBayar = $pdo->prepare("
        INSERT INTO riwayat_transaksi (
            id_karyawan, id_pesanan, tanggal_bayar, jumlah_bayar, jenis_pembayaran, status_transaksi
        ) VALUES (
            :id_karyawan, :id_pesanan, NOW(), :jumlah_bayar, :jenis_pembayaran, 'lunas'
        )
    ");
    $stmtBayar->execute([
        'id_karyawan'      => $idKaryawan,
        'id_pesanan'       => $idPesanan,
        'jumlah_bayar'     => $pesanan['total_harga'],
        'jenis_pembayaran' => $metode,
    ]);

    catat_log_aktifitas(
        $pdo,
        'Transaksi',
        'catat_pembayaran',
        "Pembayaran pesanan {$pesanan['kode_pesanan']} sebesar Rp " . number_format((float) $pesanan['total_harga'], 0, ',', '.') . " (" . strtoupper($metode) . ") dicatat lunas."
    );

    $_SESSION['flash_sukses'] = "Pembayaran pesanan {$pesanan['kode_pesanan']} sebesar Rp " . number_format((float) $pesanan['total_harga'], 0, ',', '.') . " (" . strtoupper($metode) . ") berhasil dikonfirmasi LUNAS.";

} catch (Exception $e) {
    $_SESSION['flash_error'] = 'Gagal mencatat pembayaran: ' . $e->getMessage();
}

$target = $redirect ? ($base . $redirect) : ($base . 'pesanan');
header('Location: ' . $target);
exit;
