<?php
/**
 * Fast Wash - Modul Log Aktivitas: Lapisan Controller
 * Mengatur otorisasi, filter, paginasi (maks 3 per halaman), dan streaming ekspor CSV.
 */

require_once __DIR__ . '/model.php';

/**
 * Mengirimkan berkas CSV audit trail ke browser berdasarkan filter aktif.
 *
 * @param array<int, array<string, mixed>> $rows
 */
function log_activity_kirim_csv(array $rows): void
{
    $filename = 'log_aktivitas_' . date('Ymd_His') . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $out = fopen('php://output', 'w');
    if ($out === false) {
        exit;
    }

    // UTF-8 BOM agar karakter terbaca rapi di Microsoft Excel
    fwrite($out, "\xEF\xBB\xBF");

    fputcsv($out, [
        'ID Log',
        'Waktu',
        'Nama Pengguna',
        'Peran',
        'Kategori',
        'Aksi',
        'Deskripsi Aktivitas',
        'Alamat IP',
    ]);

    foreach ($rows as $row) {
        fputcsv($out, [
            $row['id_log'] ?? '',
            $row['waktu'] ?? '',
            $row['nama_pengguna'] ?? '',
            ucfirst((string) ($row['role'] ?? '')),
            $row['kategori'] ?? '',
            $row['aksi'] ?? '',
            $row['deskripsi'] ?? '',
            $row['ip_address'] ?? '',
        ]);
    }

    fclose($out);
    exit;
}

/**
 * Controller utama halaman Log Aktivitas (GET /log-activity).
 */
function log_activity_controller_index(PDO $pdo): void
{
    global $base;

    $roleSesi = $_SESSION['role'] ?? '';
    if (!in_array($roleSesi, ['pemilik', 'karyawan'], true)) {
        header('Location: ' . $base . '');
        exit;
    }

    $filterRole     = trim((string) ($_GET['role'] ?? ''));
    $filterKategori = trim((string) ($_GET['kategori'] ?? ''));
    $keyword        = trim((string) ($_GET['q'] ?? ''));
    $ekspor         = strtolower(trim((string) ($_GET['ekspor'] ?? '')));

    $filter = [
        'role'     => $filterRole,
        'kategori' => $filterKategori,
        'q'        => $keyword,
    ];

    // Tangani permintaan unduhan CSV nyata
    if ($ekspor === 'csv') {
        $rows = log_activity_ambil_semua_ekspor($pdo, $filter);
        log_activity_kirim_csv($rows);
    }

    // Paginasi dengan dukungan dropdown per_page (default 3 entri per halaman)
    $allowedPerPage = [3, 5, 10, 25];
    $perPageReq     = (int) ($_GET['per_page'] ?? 3);
    $perPage        = in_array($perPageReq, $allowedPerPage, true) ? $perPageReq : 3;
    $totalLogs      = log_activity_hitung_total($pdo, $filter);
    $totalPages     = max(1, (int) ceil($totalLogs / $perPage));
    $page           = max(1, min((int) ($_GET['page'] ?? 1), $totalPages));
    $offset         = ($page - 1) * $perPage;

    $pagedLogs   = log_activity_ambil_daftar($pdo, $filter, $perPage, $offset);
    $countOnPage = count($pagedLogs);
    $totalHariIni = log_activity_hitung_hari_ini($pdo);

    $title = 'Log Aktivitas';
    $route = 'log-activity';
    $breadcrumb = [
        ['label' => 'Dasbor', 'url' => 'dashboard'],
        ['label' => 'Log Aktivitas', 'url' => ''],
    ];

    require __DIR__ . '/view.php';
}
