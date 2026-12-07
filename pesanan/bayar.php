<?php
/**
 * Fast Wash - Endpoint Pelunasan Pesanan
 * Rute: POST /pesanan/bayar
 */
require_once __DIR__ . '/../includes/bootstrap.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../pembayaran/model.php';

$role = $_SESSION['role'] ?? '';
if (!in_array($role, ['pemilik', 'karyawan', 'admin'], true)) {
    $_SESSION['flash_error'] = 'Akses ditolak.';
    header('Location: ' . $base);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $base . 'pesanan');
    exit;
}

csrf_check();

/**
 * Validasi target redirect internal agar aman dari open redirect.
 */
function resolve_pesanan_bayar_redirect(string $base, string $redirect): string
{
    $clean = trim($redirect);
    if ($clean !== '' && preg_match('#^(pesanan(?:/detail\?id=[0-9]+)?|pembayaran)$#', $clean)) {
        return $base . $clean;
    }
    return $base . 'pesanan';
}

$idPesanan = (int) ($_POST['id_pesanan'] ?? 0);
$metode    = strtolower(trim($_POST['jenis_pembayaran'] ?? ($_POST['metode'] ?? 'tunai')));
$target    = resolve_pesanan_bayar_redirect($base, (string) ($_POST['redirect'] ?? ''));

if (!in_array($metode, ['tunai', 'qris', 'transfer'], true)) {
    $metode = 'tunai';
}

$stmt = $pdo->prepare("
    SELECT p.id_pesanan, p.kode_pesanan, p.total_harga, p.status_bayar,
           COALESCE((
               SELECT SUM(rt.jumlah_bayar)
                 FROM riwayat_transaksi rt
                WHERE rt.id_pesanan = p.id_pesanan
                  AND rt.status_transaksi = 'lunas'
           ), 0) AS terbayar
      FROM pesanan p
     WHERE p.id_pesanan = :id
");
$stmt->execute(['id' => $idPesanan]);
$pesanan = $stmt->fetch();

if (!$pesanan) {
    $_SESSION['flash_error'] = 'Pesanan tidak ditemukan.';
    header('Location: ' . $base . 'pesanan');
    exit;
}

$sisaTagihan = round((float) $pesanan['total_harga'] - (float) $pesanan['terbayar'], 2);

if ($pesanan['status_bayar'] === 'lunas' || $sisaTagihan <= 0) {
    $_SESSION['flash_sukses'] = "Pesanan {$pesanan['kode_pesanan']} sudah berstatus Lunas.";
    header('Location: ' . $target);
    exit;
}

$idKaryawan = ambil_id_karyawan_sesi($pdo);
$idPengguna = (int) ($_SESSION['user_id'] ?? 0);

try {
    pembayaran_catat_transaksi(
        $pdo,
        $idPesanan,
        $sisaTagihan,
        $metode,
        $idKaryawan,
        $idPengguna
    );

    $_SESSION['flash_sukses'] = "Pembayaran pesanan {$pesanan['kode_pesanan']} sebesar Rp " . number_format($sisaTagihan, 0, ',', '.') . " (" . strtoupper($metode) . ") berhasil dikonfirmasi LUNAS.";
} catch (Throwable $e) {
    $_SESSION['flash_error'] = 'Gagal mencatat pembayaran: ' . $e->getMessage();
}

header('Location: ' . $target);
exit;
