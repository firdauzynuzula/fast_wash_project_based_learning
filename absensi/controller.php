<?php
/**
 * Fast Wash - Modul Absensi: Lapisan Controller
 * Mengatur alur logika bisnis, otorisasi peran, validasi request, dan delegasi ke Model/View.
 */

require_once __DIR__ . '/model.php';

/**
 * Memastikan hanya pengguna dengan peran 'karyawan' yang dapat mengakses fitur absensi.
 */
function absensi_guard_karyawan(string $base): void
{
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . $base);
        exit;
    }

    $role = $_SESSION['role'] ?? '';
    if ($role !== 'karyawan') {
        header('Location: ' . $base . 'dashboard');
        exit;
    }
}

/**
 * Controller untuk menampilkan halaman utama presensi dan riwayat absensi.
 */
function absensi_tampilkan_halaman(PDO $pdo, string $base): void
{
    absensi_guard_karyawan($base);

    $userId = (int) $_SESSION['user_id'];
    $idKaryawan = absensi_ambil_id_karyawan($pdo, $userId);

    if (!$idKaryawan) {
        http_response_code(403);
        exit('Akun karyawan tidak valid atau data profil karyawan belum terhubung.');
    }

    // Pengaman idempoten: jika karyawan sudah login sejak kemarin (pergantian hari),
    // otomatis lakukan check-in untuk tanggal hari ini.
    absensi_checkin_otomatis($pdo, $idKaryawan, $userId);

    // Ambil data absensi hari ini
    $hariIni     = date('Y-m-d');
    $today       = absensi_hari_ini($pdo, $idKaryawan, $hariIni);
    $sudahMasuk  = $today && !empty($today['jam_masuk']);
    $sudahKeluar = $today && !empty($today['jam_pulang']);

    // Filter dan paginasi riwayat
    $q       = trim($_GET['q'] ?? '');
    $status  = trim($_GET['status'] ?? '');
    $perPage = 7;
    $page    = max(1, (int) ($_GET['page'] ?? 1));
    $offset  = ($page - 1) * $perPage;

    $totalData    = absensi_hitung_riwayat($pdo, $idKaryawan, $q, $status);
    $totalHalaman = max(1, (int) ceil($totalData / $perPage));
    $riwayat      = absensi_daftar_riwayat($pdo, $idKaryawan, $q, $status, $perPage, $offset);

    $pesan = trim($_GET['pesan'] ?? '');
    $title = 'Absensi';
    $route = 'absensi';

    // Panggil View
    require __DIR__ . '/view.php';
}

/**
 * Controller untuk memproses form aksi presensi (check-in / check-out).
 */
function absensi_proses_aksi(PDO $pdo, string $base): void
{
    absensi_guard_karyawan($base);

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        header('Location: ' . $base . 'absensi');
        exit;
    }

    csrf_check();

    $userId     = (int) $_SESSION['user_id'];
    $idKaryawan = absensi_ambil_id_karyawan($pdo, $userId);

    if (!$idKaryawan) {
        header('Location: ' . $base . 'absensi?pesan=' . urlencode('ID karyawan tidak ditemukan.'));
        exit;
    }

    $aksi  = trim($_POST['aksi'] ?? '');
    $pesan = '';

    if ($aksi === 'checkout') {
        $res   = absensi_checkout($pdo, $idKaryawan, $userId);
        $pesan = $res['message'];
    } elseif ($aksi === 'checkin') {
        $res   = absensi_checkin_otomatis($pdo, $idKaryawan, $userId);
        $pesan = $res['message'];
    } else {
        $pesan = 'Aksi presensi tidak dikenali.';
    }

    header('Location: ' . $base . 'absensi?pesan=' . urlencode($pesan));
    exit;
}

/**
 * Memastikan hanya pengguna dengan peran 'pemilik' (atau kompatibilitas 'admin')
 * yang dapat mengakses halaman rekap absensi.
 */
function absensi_guard_pemilik(string $base): void
{
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . $base);
        exit;
    }

    $role = $_SESSION['role'] ?? '';
    if (!in_array($role, ['pemilik', 'admin'], true)) {
        header('Location: ' . $base . 'dashboard');
        exit;
    }
}

/**
 * Pemetaan label dan warna lencana untuk seluruh nilai status absensi pada skema SQL.
 *
 * @return array<string, array{0: string, 1: string, 2: string}>
 */
function absensi_rekap_label_status(): array
{
    return [
        'hadir'     => ['Hadir',     '#E8F7EF', '#0E7A47'],
        'terlambat' => ['Terlambat', '#FEF3DC', '#B45309'],
        'izin'      => ['Izin',      '#DCEBFF', '#0A5CC7'],
        'sakit'     => ['Sakit',     '#F3E8FF', '#7E22CE'],
        'alpha'     => ['Alpha',     '#FEE2E2', '#B91C1C'],
    ];
}

/**
 * Mengubah tanggal YYYY-MM-DD menjadi format ringkas Indonesia (mis. 07 Des 2026).
 */
function absensi_rekap_format_tanggal(?string $tanggal): string
{
    if (!$tanggal) {
        return '-';
    }
    $ts = strtotime($tanggal);
    if ($ts === false) {
        return '-';
    }
    $bulan = ['', 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $m     = (int) date('n', $ts);

    return date('d', $ts) . ' ' . ($bulan[$m] ?? date('M', $ts)) . ' ' . date('Y', $ts);
}

/**
 * Mengubah durasi detik menjadi format ringkas (mis. 9j 4m).
 */
function absensi_rekap_format_durasi(int $detik): string
{
    if ($detik < 0) {
        return '-';
    }
    $jam   = (int) floor($detik / 3600);
    $menit = (int) floor(($detik % 3600) / 60);

    return $jam . 'j ' . $menit . 'm';
}

/**
 * Memformat satu baris hasil view v_laporan_absensi agar seragam dipakai oleh View dan Ekspor CSV.
 *
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function absensi_rekap_format_baris(array $row, string $hariIni): array
{
    $labelStatus   = absensi_rekap_label_status();
    $avatarPalette = ['#DBE8FD', '#D0E0FE', '#A6D5FF', '#E0F2FE', '#E0E7FF'];

    $nama        = (string) ($row['nama_karyawan'] ?? '-');
    $tanggalRaw  = (string) ($row['tanggal'] ?? '');
    $status      = strtolower((string) ($row['status'] ?? ''));
    $isNonHadir  = in_array($status, ['izin', 'sakit', 'alpha'], true);
    $jamMasukRaw = $row['jam_masuk'] ?? null;
    $jamPulangRaw = $row['jam_pulang'] ?? null;

    $tsMasuk  = (!$isNonHadir && !empty($jamMasukRaw)) ? strtotime((string) $jamMasukRaw) : false;
    $tsPulang = (!$isNonHadir && !empty($jamPulangRaw)) ? strtotime((string) $jamPulangRaw) : false;

    $checkin = $tsMasuk !== false ? date('H:i', $tsMasuk) : null;
    $jamSub  = $checkin !== null ? str_replace(':', '.', $checkin) . ' WIB' : '-';

    $telat = 0;
    if ($tsMasuk !== false && $tanggalRaw !== '') {
        $jamStandar      = strtotime($tanggalRaw . ' 08:00:00');
        $batasTepatWaktu = strtotime($tanggalRaw . ' 08:00:59');
        if ($batasTepatWaktu !== false && $jamStandar !== false) {
            if ($tsMasuk > $batasTepatWaktu || ($status === 'terlambat' && $tsMasuk > $jamStandar)) {
                $telat = max(1, (int) floor(($tsMasuk - $jamStandar) / 60));
            }
        }
    }

    $checkout       = null;
    $durasi         = '-';
    $selesai        = false;
    $sedangBertugas = false;

    if (!$isNonHadir && $tsMasuk !== false) {
        if ($tsPulang !== false) {
            $checkout = date('H:i', $tsPulang);
            $durasi   = absensi_rekap_format_durasi(max(0, $tsPulang - $tsMasuk));
            $selesai  = true;
        } elseif ($tanggalRaw === $hariIni) {
            $durasi         = absensi_rekap_format_durasi(max(0, time() - $tsMasuk));
            $sedangBertugas = true;
        }
    }

    $statusMeta = $labelStatus[$status] ?? [ucfirst($status ?: '-'), '#F1F5F9', '#475569'];
    $avatarBg   = $avatarPalette[abs(crc32($nama)) % count($avatarPalette)];

    return [
        'id_absensi'      => (int) ($row['id_absensi'] ?? 0),
        'tanggal_raw'     => $tanggalRaw,
        'tanggal_label'   => absensi_rekap_format_tanggal($tanggalRaw),
        'jam_sub'         => $jamSub,
        'nama'            => $nama,
        'avatar_bg'       => $avatarBg,
        'status'          => $status,
        'status_label'    => $statusMeta[0],
        'status_bg'       => $statusMeta[1],
        'status_color'    => $statusMeta[2],
        'is_non_hadir'    => $isNonHadir,
        'checkin'         => $checkin,
        'checkout'        => $checkout,
        'telat'           => $telat,
        'durasi'          => $durasi,
        'selesai'         => $selesai,
        'sedang_bertugas' => $sedangBertugas,
    ];
}

/**
 * Mengirimkan file CSV rekap absensi hasil filter aktif dari database.
 *
 * @param array<int, array<string, mixed>> $rows
 */
function absensi_rekap_kirim_csv(array $rows): void
{
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="rekap-absensi-' . date('Y-m-d') . '.csv"');

    $out = fopen('php://output', 'w');
    if ($out === false) {
        exit;
    }

    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Tanggal', 'Nama Karyawan', 'Check-in', 'Check-out', 'Durasi', 'Status']);

    foreach ($rows as $r) {
        $checkoutLabel = '-';
        if ($r['checkout'] !== null) {
            $checkoutLabel = $r['checkout'];
        } elseif ($r['sedang_bertugas']) {
            $checkoutLabel = 'Sedang Bertugas';
        } elseif (!$r['is_non_hadir'] && $r['checkin'] !== null) {
            $checkoutLabel = 'Belum tercatat';
        }

        fputcsv($out, [
            $r['tanggal_label'],
            $r['nama'],
            $r['checkin'] ?? '-',
            $checkoutLabel,
            $r['durasi'] ?: '-',
            $r['status_label'],
        ]);
    }

    fclose($out);
    exit;
}

/**
 * Controller untuk menampilkan halaman Rekap Absensi pemilik (atau mengekspor CSV).
 */
function absensi_rekap_tampilkan_halaman(PDO $pdo, string $base): void
{
    absensi_guard_pemilik($base);

    $cari        = trim((string) ($_GET['cari'] ?? ''));
    $fStatusRaw  = strtolower(trim((string) ($_GET['status'] ?? '')));
    $labelStatus = absensi_rekap_label_status();
    $fStatus     = array_key_exists($fStatusRaw, $labelStatus) ? $fStatusRaw : '';
    $hariIni     = date('Y-m-d');

    if (($_GET['export'] ?? '') === 'csv') {
        $rawExport = absensi_rekap_ekspor($pdo, $cari, $fStatus);
        $dataExport = array_map(
            fn(array $row): array => absensi_rekap_format_baris($row, $hariIni),
            $rawExport
        );
        absensi_rekap_kirim_csv($dataExport);
    }

    $allowedPerPage = [6, 10, 25, 50];
    $perPageReq     = (int) ($_GET['per_page'] ?? 6);
    $perPage        = in_array($perPageReq, $allowedPerPage, true) ? $perPageReq : 6;

    $total        = absensi_rekap_hitung($pdo, $cari, $fStatus);
    $totalHalaman = max(1, (int) ceil($total / $perPage));
    $halamanAktif = min(max(1, (int) ($_GET['page'] ?? 1)), $totalHalaman);
    $offset       = ($halamanAktif - 1) * $perPage;

    $rawRows = absensi_rekap_daftar($pdo, $cari, $fStatus, $perPage, $offset);
    $tampil  = array_map(
        fn(array $row): array => absensi_rekap_format_baris($row, $hariIni),
        $rawRows
    );

    $listPath = 'absensi/rekap';
    $title    = 'Rekap Absensi';
    $route    = 'absensi/rekap';
    $breadcrumb = [
        ['label' => 'Rekap Absensi', 'url' => ''],
    ];

    $qs = static fn(int $page, ?int $optPerPage = null): string => $base . $listPath
        . '?page=' . $page
        . '&per_page=' . ($optPerPage ?? $perPage)
        . '&cari=' . urlencode($cari)
        . '&status=' . urlencode($fStatus);
    $urlExport = $base . $listPath . '?export=csv'
        . '&cari=' . urlencode($cari) . '&status=' . urlencode($fStatus);

    require __DIR__ . '/rekap_view.php';
}
