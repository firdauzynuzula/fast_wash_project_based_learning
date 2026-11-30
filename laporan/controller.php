<?php
/**
 * Fast Wash - Controller Modul Laporan
 * Mengelola otorisasi peran pemilik, normalisasi periode tanggal, pengambilan data analitik,
 * serialisasi data grafik ApexCharts, dan pemanggilan view laporan.
 */

/**
 * Controller utama halaman Laporan Pendapatan (GET /laporan).
 *
 * @param PDO $pdo
 * @return void
 */
function laporan_controller_index(PDO $pdo): void
{
    global $base;

    // 1. Guard Otorisasi: Khusus Pemilik Toko
    $role = $_SESSION['role'] ?? '';
    if ($role !== 'pemilik' && $role !== 'admin') {
        $_SESSION['flash_error'] = 'Akses ditolak: Halaman laporan pendapatan hanya dapat diakses oleh Pemilik Toko.';
        header('Location: ' . $base . 'dashboard');
        exit;
    }

    // 2. Normalisasi Filter Periode & Rentang Tanggal
    $periode = strtolower(trim($_GET['periode'] ?? 'bulanan'));
    $mulai   = trim($_GET['mulai'] ?? '');
    $akhir   = trim($_GET['akhir'] ?? '');

    $today = date('Y-m-d');

    switch ($periode) {
        case 'harian':
            $mulai = $today;
            $akhir = $today;
            break;

        case 'mingguan':
            $mulai = date('Y-m-d', strtotime('-6 days'));
            $akhir = $today;
            break;

        case 'tahunan':
            $mulai = date('Y-01-01');
            $akhir = date('Y-12-31');
            break;

        case 'kustom':
            // Validasi format tanggal YYYY-MM-DD
            $validMulai = preg_match('/^\d{4}-\d{2}-\d{2}$/', $mulai);
            $validAkhir = preg_match('/^\d{4}-\d{2}-\d{2}$/', $akhir);

            if (!$validMulai || !$validAkhir || $mulai > $akhir) {
                $periode = 'bulanan';
                $mulai   = date('Y-m-01');
                $akhir   = date('Y-m-t');
            } else {
                // Batasi rentang maksimal 366 hari untuk performa dan keterbacaan grafik
                $diffDays = (strtotime($akhir) - strtotime($mulai)) / 86400;
                if ($diffDays > 366) {
                    $mulai = date('Y-m-d', strtotime($akhir . ' -365 days'));
                }
            }
            break;

        case 'bulanan':
        default:
            $periode = 'bulanan';
            $mulai   = date('Y-m-01');
            $akhir   = date('Y-m-t');
            break;
    }

    // 3. Query Data Analitik dari Model
    $kpi               = laporan_ambil_kpi_pendapatan($pdo, $mulai, $akhir);
    $deretHarian       = laporan_ambil_deret_harian($pdo, $mulai, $akhir);
    $pendapatanLayanan = laporan_ambil_pendapatan_per_layanan($pdo, $mulai, $akhir);

    // 4. Siapkan Data Serialisasi JSON untuk ApexCharts Flowbite
    $chartCategories = [];
    $chartSeries     = [];
    foreach ($deretHarian as $d) {
        $chartCategories[] = date('d M', strtotime($d['tanggal']));
        $chartSeries[]     = (float) $d['total_pendapatan'];
    }

    $jsonCategories = json_encode($chartCategories, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
    $jsonSeries     = json_encode($chartSeries, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);

    // 5. Label Periode
    if ($mulai === $akhir) {
        $labelPeriode = date('d F Y', strtotime($mulai));
    } else {
        $labelPeriode = date('d M Y', strtotime($mulai)) . ' – ' . date('d M Y', strtotime($akhir));
    }

    // 6. Muat View
    $title = 'Laporan Pendapatan';
    require __DIR__ . '/view.php';
}
