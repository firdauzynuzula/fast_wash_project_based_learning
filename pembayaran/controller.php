<?php
/**
 * Fast Wash - Controller Modul Pembayaran
 * Mengelola orkestrasi request GET dan POST, validasi, otorisasi peran, pesan sesi, dan pemanggilan view.
 */

/**
 * Controller untuk menangani halaman utama Pembayaran (GET /pembayaran).
 *
 * @param PDO $pdo
 * @return void
 */
function pembayaran_controller_index(PDO $pdo): void
{
    global $base;

    // Otorisasi: pemilik dan karyawan
    $role = $_SESSION['role'] ?? '';
    if (!in_array($role, ['pemilik', 'karyawan', 'admin'], true)) {
        header('Location: ' . $base . '');
        exit;
    }

    $isPemilik = in_array($role, ['pemilik', 'admin'], true);

    // 1. Ambil pesan notifikasi sesi
    $flash_sukses = $_SESSION['flash_sukses'] ?? null;
    $flash_error  = $_SESSION['flash_error'] ?? null;
    unset($_SESSION['flash_sukses'], $_SESSION['flash_error']);

    // 2. Tab aktif (default: riwayat)
    $activeTab = in_array($_GET['tab'] ?? '', ['riwayat', 'tagihan'], true) ? $_GET['tab'] : 'riwayat';

    // 3. Filter Riwayat Transaksi
    $filter = [
        'q'      => trim($_GET['q'] ?? ''),
        'metode' => trim($_GET['metode'] ?? ''),
        'status' => trim($_GET['status'] ?? ''),
        'dari'   => trim($_GET['dari'] ?? ''),
        'sampai' => trim($_GET['sampai'] ?? ''),
    ];

    // 4. Paginasi Riwayat Transaksi
    $page  = max(1, (int) ($_GET['page'] ?? 1));
    $limit = 10;
    $totalRiwayat = pembayaran_hitung_total_riwayat($pdo, $filter);
    $totalPages   = max(1, (int) ceil($totalRiwayat / $limit));
    if ($page > $totalPages && $totalRiwayat > 0) {
        $page = $totalPages;
    }
    $offset = ($page - 1) * $limit;

    // 5. Query Data Model
    $kpi              = pembayaran_ambil_kpi_harian($pdo);
    $riwayatTransaksi = pembayaran_ambil_riwayat($pdo, $filter, $limit, $offset);

    // Render ke View
    $title = 'Pembayaran';
    require __DIR__ . '/view.php';
}

/**
 * Controller untuk memproses penambahan pembayaran baru (POST /pembayaran/proses_tambah).
 *
 * @param PDO $pdo
 * @return void
 */
function pembayaran_controller_tambah(PDO $pdo): void
{
    global $base;

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: ' . $base . 'pembayaran');
        exit;
    }

    csrf_check();

    $role = $_SESSION['role'] ?? '';
    if (!in_array($role, ['pemilik', 'karyawan', 'admin'], true)) {
        $_SESSION['flash_error'] = 'Akses ditolak.';
        header('Location: ' . $base . 'pembayaran');
        exit;
    }

    $idPesanan       = (int) ($_POST['id_pesanan'] ?? 0);
    $jumlahBayar     = (float) str_replace(['.', ','], ['', '.'], trim($_POST['jumlah_bayar'] ?? '0'));
    $jenisPembayaran = strtolower(trim($_POST['jenis_pembayaran'] ?? 'tunai'));
    $idPengguna      = ambil_id_pengguna_sesi($pdo) ?? (int) ($_SESSION['user_id'] ?? 0);

    try {
        $res = pembayaran_catat_transaksi(
            $pdo,
            $idPesanan,
            $jumlahBayar,
            $jenisPembayaran,
            $idPengguna > 0 ? $idPengguna : null,
            $idPengguna
        );

        $_SESSION['flash_sukses'] = "Pembayaran pesanan {$res['kode_pesanan']} sebesar Rp " .
            number_format($jumlahBayar, 0, ',', '.') . " (" . strtoupper($jenisPembayaran) . ") berhasil dicatat.";
    } catch (Throwable $e) {
        $_SESSION['flash_error'] = 'Gagal mencatat pembayaran: ' . $e->getMessage();
    }

    header('Location: ' . $base . 'pembayaran?tab=tagihan');
    exit;
}

/**
 * Controller untuk memproses pembatalan / void transaksi (POST /pembayaran/proses_void).
 * Khusus pengguna dengan role 'pemilik'.
 *
 * @param PDO $pdo
 * @return void
 */
function pembayaran_controller_void(PDO $pdo): void
{
    global $base;

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: ' . $base . 'pembayaran');
        exit;
    }

    csrf_check();

    // Verifikasi otorisasi ketat khusus pemilik
    $role = $_SESSION['role'] ?? '';
    if ($role !== 'pemilik' && $role !== 'admin') {
        $_SESSION['flash_error'] = 'Akses ditolak: Hanya pemilik toko yang berhak membatalkan (void) transaksi.';
        header('Location: ' . $base . 'pembayaran');
        exit;
    }

    $idTransaksi = (int) ($_POST['id_transaksi'] ?? 0);
    $alasan      = trim($_POST['alasan'] ?? '');
    $idPengguna  = (int) ($_SESSION['user_id'] ?? 0);

    try {
        pembayaran_void_transaksi($pdo, $idTransaksi, $alasan, $idPengguna);
        $_SESSION['flash_sukses'] = "Transaksi #{$idTransaksi} berhasil dibatalkan (void).";
    } catch (Throwable $e) {
        $_SESSION['flash_error'] = 'Gagal membatalkan transaksi: ' . $e->getMessage();
    }

    header('Location: ' . $base . 'pembayaran?tab=riwayat');
    exit;
}
