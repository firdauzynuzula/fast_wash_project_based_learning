<?php
/**
 * Fast Wash - Endpoint Pelunasan Pesanan (Tunggal maupun Multi Sub-Pesanan)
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

$rawList = $_POST['id_pesanan_list'] ?? [];
if (is_array($rawList) && !empty($rawList)) {
    $targetIds = array_values(array_unique(array_filter(array_map('intval', $rawList), fn($v) => $v > 0)));
} else {
    $singleId  = (int) ($_POST['id_pesanan'] ?? 0);
    $targetIds = $singleId > 0 ? [$singleId] : [];
}

$metode = strtolower(trim($_POST['jenis_pembayaran'] ?? ($_POST['metode'] ?? 'tunai')));
$target = resolve_pesanan_bayar_redirect($base, (string) ($_POST['redirect'] ?? ''));

if (!in_array($metode, ['tunai', 'qris', 'transfer'], true)) {
    $metode = 'tunai';
}

if (empty($targetIds)) {
    $_SESSION['flash_error'] = 'Pilih minimal satu pesanan yang akan dilunasi.';
    header('Location: ' . $target);
    exit;
}

$stmtPesanan = $pdo->prepare("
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

$idPengguna   = ambil_id_pengguna_sesi($pdo) ?? (int) ($_SESSION['user_id'] ?? 0);
$kodeLunas    = [];
$kodeSudah    = [];
$totalDibayar = 0.0;
$ditemukan    = 0;

try {
    foreach ($targetIds as $idPesanan) {
        $stmtPesanan->execute(['id' => $idPesanan]);
        $pesanan = $stmtPesanan->fetch();
        if (!$pesanan) {
            continue;
        }
        $ditemukan++;

        $sisaTagihan = round((float) $pesanan['total_harga'] - (float) $pesanan['terbayar'], 2);
        if ($pesanan['status_bayar'] === 'lunas' || $sisaTagihan <= 0) {
            $kodeSudah[] = $pesanan['kode_pesanan'];
            continue;
        }

        pembayaran_catat_transaksi(
            $pdo,
            $idPesanan,
            $sisaTagihan,
            $metode,
            $idPengguna > 0 ? $idPengguna : null,
            $idPengguna
        );

        $kodeLunas[]   = $pesanan['kode_pesanan'];
        $totalDibayar += $sisaTagihan;
    }

    if ($ditemukan === 0) {
        $_SESSION['flash_error'] = 'Pesanan tidak ditemukan.';
    } elseif (!empty($kodeLunas)) {
        $daftarKode = implode(', ', $kodeLunas);
        $_SESSION['flash_sukses'] = "Pembayaran pesanan {$daftarKode} sebesar Rp "
            . number_format($totalDibayar, 0, ',', '.')
            . " (" . strtoupper($metode) . ") berhasil dikonfirmasi LUNAS.";
    } elseif (!empty($kodeSudah)) {
        $daftarKode = implode(', ', $kodeSudah);
        $_SESSION['flash_sukses'] = "Pesanan {$daftarKode} sudah berstatus Lunas.";
    }
} catch (Throwable $e) {
    $_SESSION['flash_error'] = 'Gagal mencatat pembayaran: ' . $e->getMessage();
}

header('Location: ' . $target);
exit;
