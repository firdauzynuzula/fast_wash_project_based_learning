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

// Ambil status saat ini
$stmt = $pdo->prepare("SELECT id_pesanan, kode_pesanan, status, status_bayar FROM pesanan WHERE id_pesanan = :id");
$stmt->execute(['id' => $idPesanan]);
$pesanan = $stmt->fetch();

if (!$pesanan) {
    $_SESSION['flash_error'] = 'Pesanan tidak ditemukan.';
    header('Location: ' . $base . 'pesanan');
    exit;
}

$statusSaatIni = $pesanan['status'];

// Validasi urutan transisi: diterima -> diproses -> selesai -> diambil
// Mendukung transisi dari status lama/detail: dicuci/dikeringkan/disetrika -> selesai
$urutanValid = [
    'diterima'    => 'diproses',
    'diproses'    => 'selesai',
    'dicuci'      => 'selesai',
    'dikeringkan' => 'selesai',
    'disetrika'   => 'selesai',
    'selesai'     => 'diambil',
];

$nextMap = [
    'diterima'    => 'diproses',
    'diproses'    => 'selesai',
    'dicuci'      => 'selesai',
    'dikeringkan' => 'selesai',
    'disetrika'   => 'selesai',
    'selesai'     => 'diambil',
    'diambil'     => null,
];

// Petugas yang mengubah status
$idPengguna = ambil_id_pengguna_sesi($pdo);
if (!$idPengguna) {
    $idPengguna = (int) $pdo->query("SELECT id_pengguna FROM pengguna ORDER BY id_pengguna ASC LIMIT 1")->fetchColumn() ?: 1;
}

try {
    $pdo->beginTransaction();

    // Kunci baris supaya dua klik bersamaan tidak melompati tahap
    $stmt = $pdo->prepare("SELECT status, status_bayar FROM pesanan WHERE id_pesanan = :id FOR UPDATE");
    $stmt->execute(['id' => $idPesanan]);
    $lockedRow = $stmt->fetch();

    if (!$lockedRow) {
        $pdo->rollBack();
        $_SESSION['flash_error'] = 'Pesanan tidak ditemukan.';
        header('Location: ' . $base . 'pesanan');
        exit;
    }

    $statusSekarang = strtolower((string) $lockedRow['status']);
    $statusBayarNow = strtolower((string) $lockedRow['status_bayar']);
    $statusBerikut  = $nextMap[$statusSekarang] ?? null;

    if ($statusBerikut === null || $statusTujuan !== $statusBerikut) {
        $pdo->rollBack();
        kembaliDetail($idPesanan, 'flash_error', 'Perubahan status tidak valid atau pesanan sudah berubah. Silakan muat ulang halaman.');
    }

    if ($statusBerikut === 'diambil' && $statusBayarNow !== 'lunas') {
        $pdo->rollBack();
        kembaliDetail($idPesanan, 'flash_error', "Pesanan {$pesanan['kode_pesanan']} belum lunas. Lunasi pembayaran sub-pesanan ini terlebih dahulu sebelum diambil.");
    }

    $upd = $pdo->prepare("UPDATE pesanan SET status = :status WHERE id_pesanan = :id");
    $upd->execute(['status' => $statusBerikut, 'id' => $idPesanan]);

    $riwayat = $pdo->prepare("
        INSERT INTO riwayat_status_pesanan (id_pesanan, id_pengguna, status, waktu)
        VALUES (:id_pesanan, :id_pengguna, :status, NOW())
    ");
    $riwayat->execute([
        'id_pesanan'  => $idPesanan,
        'id_pengguna' => $idPengguna,
        'status'      => $statusBerikut,
    ]);

    catat_log_aktifitas(
        $pdo,
        'Status Pesanan',
        'UPDATE_STATUS',
        "Memperbarui status pesanan {$pesanan['kode_pesanan']} dari " . ucfirst($statusSekarang) . ' menjadi ' . ucfirst($statusBerikut)
    );

    $pdo->commit();

    kembaliDetail($idPesanan, 'flash_sukses', 'Status pesanan berhasil diubah menjadi ' . ucfirst($statusBerikut) . '.');

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    kembaliDetail($idPesanan, 'flash_error', 'Gagal mengubah status: ' . $e->getMessage());
}
